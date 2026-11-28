<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;

/** Fictional ordinary (objection-law) federal supplementary budget route.
 * No claim of complete Article 115 review. Source-based opening reference,
 * separate from cash actuals and the consolidated macro scenario. */
final class GermanBudgetCompletion
{
    public const VERSION='wp130-de-budget-completion-v1';
    public const GDP_CENTS=490980000000000;
    public const EXPENSE_CENTS=55594000000000;
    public const CREDIT_CENTS=12297000000000;
    public const LAND_VOTES=['bw'=>6,'by'=>6,'be'=>4,'bb'=>4,'hb'=>3,'hh'=>3,'he'=>5,'mv'=>3,'ni'=>6,'nw'=>6,'rp'=>4,'sl'=>3,'sn'=>4,'st'=>4,'sh'=>4,'th'=>4];
    public static function reference():array{
        return ['version'=>self::VERSION,'classification'=>'fictional_restricted_external_primary_budget_route',
            'year'=>2027,'budget_stage'=>'Bundestag adopted 2026-11-27; not asserted promulgated',
            'expense_cents'=>self::EXPENSE_CENTS,'net_credit_cents'=>self::CREDIT_CENTS,
            'noncredit_receipts_cents'=>self::EXPENSE_CENTS-self::CREDIT_CENTS,
            'nominal_gdp_forecast_cents'=>self::GDP_CENTS,
            'sources'=>['https://www.bundestag.de/dokumente/textarchiv/2026/kw48-de-haushaltsgesetz-2027-dritte-lesung-1232350',
                'https://www.bundesfinanzministerium.de/Monatsberichte/Ausgabe/2026/11/Inhalte/Kapitel-5-Statistiken/5-3-s25-produktionsluecken-budgetsemielastizitaet.html',
                'https://www.gesetze-im-internet.de/gg/art_77.html','https://www.gesetze-im-internet.de/gg/art_78.html',
                'https://www.gesetze-im-internet.de/gg/art_115.html',
                'https://bundesrat.de/EN/organisation-en/stimmenverteilung-en/stimmenverteilung-en-node.html'],
            'land_votes'=>self::LAND_VOTES,'mediation_days_scenario'=>7,'objection_window_days'=>14,
            'constraint'=>'no_positive_incremental_net_borrowing; 1 percent annual federal envelope prorated to remaining days; no tax law, intergovernmental transfer, interest or financial transaction',
            'normalization'=>'2027 nominal GDP forecast; external primary cash scenario; no actual outturn claim','calibrated'=>false];
    }
    private static function plus(string $day,int $n):string{return (new \DateTimeImmutable($day,new \DateTimeZone('UTC')))->modify('+'.$n.' days')->format('Y-m-d');}
    private static function remaining(string $day):int{
        if(substr($day,0,4)!=='2027')return 0;
        return (int)(new \DateTimeImmutable($day))->diff(new \DateTimeImmutable('2028-01-01'))->format('%a');
    }
    public static function fiscalReview(array $b,array $all,string $effective):bool{
        $days=self::remaining($effective);if($days<30||$b['financing_delta_cents']>0)return false;
        $receipts=$expense=$credit=0;$absolute=0;
        foreach($all as $prior){
            if($prior['id']===$b['id']||$prior['status']!=='promulgated'||$prior['fiscal_year']!==2027)continue;
            $receipts+=$prior['receipts_delta_cents'];$expense+=$prior['expense_delta_cents'];$credit+=$prior['financing_delta_cents'];
            $absolute+=max(abs($prior['receipts_delta_cents']),abs($prior['expense_delta_cents']));
        }
        $limit=intdiv(intdiv(self::EXPENSE_CENTS,100)*$days,365);
        return $absolute+max(abs($b['receipts_delta_cents']),abs($b['expense_delta_cents']))<=$limit
            &&self::EXPENSE_CENTS+$expense+$b['expense_delta_cents']>=0
            &&self::EXPENSE_CENTS-self::CREDIT_CENTS+$receipts+$b['receipts_delta_cents']>=0
            &&self::CREDIT_CENTS+$credit+$b['financing_delta_cents']>=0;
    }
    public static function landBallot(string $world,string $bill,string $stage,int $probability):array{
        $v=[];foreach(self::LAND_VOTES as $land=>$weight){
            $draw=hexdec(substr(hash('sha256',self::VERSION.'|'.$world.'|'.$bill.'|'.$stage.'|'.$land),0,8))%10000;
            $v[$land]=$draw<$probability?'yes':'no';
        }return $v;
    }
    public static function countLand(array $votes):int{
        if(array_keys($votes)!==array_keys(self::LAND_VOTES))throw new \DomainException('Invalid Land roster');
        $n=0;foreach($votes as $land=>$vote){if(!in_array($vote,['yes','no','abstain'],true))throw new \DomainException('Invalid Land vote');if($vote==='yes')$n+=self::LAND_VOTES[$land];}
        return $n;
    }
    public static function due(array $s):array{
        if(($s['german_federal_budget']['version']??null)!==GermanFederalBudget::COMPLETE)return [];
        $day=$s['day'];$out=[];
        foreach($s['german_federal_budget']['bills'] as $b){
            if($b['fiscal_year']!==2027||substr($day,0,4)!=='2027')continue;
            $kind=null;$extra=[];$w=$s['world_id'];$id=$b['id'];
            if($b['status']==='bundestag_passed'&&$day===$b['mediation_until']){
                $votes=self::landBallot($w,$id,'mediation',5500);
                if(self::countLand($votes)>=35){$kind='bundesrat_mediation_ballot';$extra=['land_votes'=>$votes];}
            }elseif($b['status']==='bundestag_passed'&&$day>$b['mediation_until']){
                $kind='bundesrat_no_mediation';
            }elseif($b['status']==='mediation_required'&&isset($b['mediation_requested_on'])&&$day>=self::plus($b['mediation_requested_on'],7)){
                // Only a no-amendment committee outcome is inferred here.
                $kind='mediation_closed_no_amendment';
            }elseif($b['status']==='mediation_concluded'&&$day>$b['objection_until']){
                $kind='bundesrat_objection_ballot';$extra=['land_votes'=>self::landBallot($w,$id,'objection',4500)];
            }elseif($b['status']==='objection_pending'){
                $electorate=GermanBudgetBallot::electorate($s);if($electorate===null)continue;
                $kind='bundestag_override';$extra=GermanBudgetBallot::votes($w,$id.'-override',$electorate);
            }elseif($b['status']==='mediation_clear'){
                if(self::fiscalReview($b,$s['german_federal_budget']['bills'],self::plus($day,1))){
                    $kind='promulgation';$extra=['publication_ref'=>'sim-gazette-'.substr(hash('sha256',$w.'|'.$id),0,24),'fiscal_constraints_reviewed'=>true];
                }else{$kind='scenario_fiscal_review_failed';}
            }
            if($kind!==null)$out[]=['world_id'=>$w,'country'=>'DE','bill_id'=>$id,'day'=>$day,'kind'=>$kind,
                'evidence_id'=>'de-'.substr(hash('sha256',$w.'|'.$id.'|'.$kind),0,40)]+$extra;
        }
        return $out;
    }
    private static function share(int $total,string $effective,string $day):int{
        if($day<$effective||substr($day,0,4)!=='2027')return 0;
        $days=self::remaining($effective);if($days<1)throw new \DomainException('Invalid German budget allocation');
        $offset=(int)(new \DateTimeImmutable($effective))->diff(new \DateTimeImmutable($day))->format('%a');
        // Exact signed integer distribution; one normalized GDP unit = 490,980 cents.
        $n=intdiv(abs($total),490980);$value=intdiv($n,$days)+($offset<$n%$days?1:0);
        return $total<0?-$value:$value;
    }
    public static function bridge(array $budget,string $day):array{
        $receipt=$expense=0;$ids=[];
        if(($budget['version']??null)===GermanFederalBudget::COMPLETE){
            foreach($budget['bills'] as $b){
                if($b['status']!=='promulgated'||$b['fiscal_year']!==2027||$day<$b['effective_on']||substr($day,0,4)!=='2027')continue;
                $receipt+=self::share($b['receipts_delta_cents'],$b['effective_on'],$day);
                $expense+=self::share($b['expense_delta_cents'],$b['effective_on'],$day);$ids[]=$b['id'];
            }
        }
        return ['other_received'=>$receipt,'primary_due'=>$expense,'bill_ids'=>$ids,'classification'=>'synthetic_external_primary_cash_envelope_not_actual_outturn'];
    }
    public static function authorized(array $budget):array{
        $r=0;$e=0;$c=0;
        foreach($budget['bills'] as $b)if($b['status']==='promulgated'&&$b['fiscal_year']===2027&&$b['effective_on']<=$budget['day']){
            $r+=$b['receipts_delta_cents'];$e+=$b['expense_delta_cents'];$c+=$b['financing_delta_cents'];
        }
        return ['expense_cents'=>self::EXPENSE_CENTS+$e,'noncredit_receipts_cents'=>self::EXPENSE_CENTS-self::CREDIT_CENTS+$r,
            'net_credit_cents'=>self::CREDIT_CENTS+$c,'classification'=>'scenario_authorized_envelope_not_cash_execution'];
    }
}
