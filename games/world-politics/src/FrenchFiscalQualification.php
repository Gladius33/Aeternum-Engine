<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/FinanceBudget.php';
require_once __DIR__.'/HouseholdHistoricalBacktest.php';
require_once __DIR__.'/SocialCalibration.php';

/** Historical accounting anchor, bounded gross tax computation and scenario
 * overlay. Never adds social account totals to consolidated public accounts. */
final class FrenchFiscalQualification
{
    public const VERSION='fr-fiscal-social-anchor-v1';
    public static function pack():array{
        $p=json_decode(file_get_contents(__DIR__.'/../data/fr-fiscal-social-anchor-v1.json'),true,32,JSON_THROW_ON_ERROR);
        if($p['schema']!==self::VERSION||$p['country']!=='FR'||$p['checked_on']!=='2026-11-28'
            ||count($p['apu_series_2020_2025'])!==6||count($p['social_consolidated_2021_2025'])!==5
            ||$p['income_tax_2025_brackets']!==[[11600,0],[29579,1100],[84577,3000],[181917,4100],[null,4500]])
            throw new \DomainException('Invalid fiscal reference pack');
        foreach($p['social_2025'] as $v)if(count($v)!==2||!is_int($v[0])||!is_int($v[1])||min($v)<0)throw new \DomainException('Invalid social account');
        return $p;
    }
    /** Annual taxable EUR cents, integer quarter-parts. Only the gross
     * progressive barème, before family cap, credits or other adjustments. */
    public static function grossIncomeTax(int $incomeMinor,int $quarterParts=4):int{
        if($incomeMinor<0||$incomeMinor>100000000000||$quarterParts<1||$quarterParts>80)throw new \DomainException('Income or parts out of scope');
        $lower=0;$sum=0;
        foreach(self::pack()['income_tax_2025_brackets'] as [$upper,$rate]){
            $cap=$upper===null?$incomeMinor:intdiv($upper*100*$quarterParts,4);
            $width=max(0,min($incomeMinor,$cap)-$lower);
            $sum+=$width*$rate;$lower=$cap;
        }
        return intdiv($sum+5000,10000);
    }
    public static function standardTax(string $kind,int $baseMinor):int{
        $rate=self::pack()['standard_rate_bps_2026'][$kind]??null;
        if($rate===null||$baseMinor<0||$baseMinor>100000000000)throw new \DomainException('Standard tax base out of scope');
        return intdiv($baseMinor*$rate+5000,10000);
    }
    public static function report(array $dom):array{
        $p=self::pack();$branches=[];
        foreach($p['social_2025'] as $k=>[$r,$e])$branches[$k]=['revenue_million_eur'=>$r,'expense_million_eur'=>$e,'balance_million_eur'=>$r-$e];
        $deltas=[];$previous=null;
        foreach($dom['days']??[] as $row){
            $day=$row['day'];
            if($previous!==null&&$day!==(new \DateTimeImmutable($previous))->modify('+1 day')->format('Y-m-d'))throw new \DomainException('Non-contiguous domestic fiscal days');
            $previous=$day;$y=(int)substr($day,0,4);
            foreach($row['active_policies']??[] as $id){
                if(!FinanceBudget::isSocial($id))continue;
                $a=FinanceBudget::socialCatalog($y)[$id]??null;
                if($a===null)throw new \DomainException('Social policy outside annual period');
                $deltas[$y]??=['revenue_delta_minor'=>0,'expense_delta_minor'=>0];
                $deltas[$y]['revenue_delta_minor']+=$a['revenue_delta'];$deltas[$y]['expense_delta_minor']+=$a['expense_delta'];
            }
        }
        if($previous!==null&&$previous!==$dom['day'])throw new \DomainException('Uncommitted fiscal day');
        $annual=[];foreach($deltas as $y=>$a)$annual[]=['year'=>$y,...$a,'balance_delta_minor'=>$a['revenue_delta_minor']-$a['expense_delta_minor']];
        return ['version'=>self::VERSION,'reference_sha'=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
            'sources'=>$p['sources'],'historical_apu_2025'=>$p['apu_2025'],'historical_social_2025'=>$branches,
            'historical_apu_series'=>$p['apu_series_2020_2025'],'historical_social_series'=>$p['social_consolidated_2021_2025'],
            'gross_income_tax_examples_minor'=>['single_30000_eur'=>self::grossIncomeTax(3000000),'two_parts_60000_eur'=>self::grossIncomeTax(6000000,8)],
            'standard_rate_examples_minor'=>['vat_1000_eur_excluding_tax'=>self::standardTax('vat',100000),'corporate_tax_100000_eur_standard'=>self::standardTax('corporate_tax',10000000)],'social_scenario_delta_by_year'=>$annual,'scope'=>'historical_anchors_and_committed_scenario_deltas',
            'social_totals_added_to_apu'=>false,'actual_2027_observation'=>false,'complete_tax_microsimulation'=>false,
            'causal_calibration_qualified'=>false,'household_backtest'=>HouseholdHistoricalBacktest::report(HouseholdIncomeReference::pin())['metrics'],
            'employment_backtest'=>SocialCalibration::benchmark(SocialCalibration::load())['age_band_backtest']];
    }
}
