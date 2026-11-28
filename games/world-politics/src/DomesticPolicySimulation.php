<?php
declare(strict_types=1);

namespace Aeternum\WorldPolitics;
require_once __DIR__.'/SocialProgramme.php';
require_once __DIR__.'/SocialEconomy.php';
require_once __DIR__.'/UkraineAidPolicy.php';
require_once __DIR__.'/FrenchMacroBaseline.php';
require_once __DIR__.'/SovereignDebtLedger.php';
require_once __DIR__.'/FrenchDemography.php';
require_once __DIR__.'/FrenchPublicServices.php';
require_once __DIR__.'/ProfessionalCorporations.php';
require_once __DIR__.'/CorporationWageFeedback.php';
require_once __DIR__.'/TradeMacroFeedback.php';
require_once __DIR__.'/EuropeanTradeFeedback.php';
require_once __DIR__.'/FirmEconomy.php';
require_once __DIR__.'/PublicEquityLedger.php';
require_once __DIR__.'/CollectiveOwnership.php';
require_once __DIR__.'/IndustrialCapital.php';

/**
 * WP29A: scenario-only domestic policy ledger. All monetary amounts are
 * integer minor units in one pinned currency; social pressures are indices,
 * not polls. The trusted enactment verifier is NOT a player-supplied flag.
 * Assembly adoption alone does not authorize implementation.
 */
interface DomesticPolicyAuthority
{
    public function allows(string $world, string $ability): bool;
    public function enactedInstrument(string $world, string $policy): ?string;
    public function clockDay(string $world): string;
}

final class DomesticPolicySimulation
{
    public const VERSION = 'wp29a-domestic-policy-1';
    public const MAX_DAYS=7305;
    private array $policies = [];
    private array $days = [];
    private array $crisisDecisions=[];
    private array $corporationDecisions=[];
    private array $aidDecisions=[];
    private array $pressure;
    private int $balance;
    private string $day;

    /**
     * Trusted scenario assumptions. Daily revenue, expense and sector
     * pressure targets are explicit inputs, not inferred real-world effects.
     * No policy can be added or edited by player JSON.
     */
    public function __construct(
        private readonly string $world,
        private readonly string $startDay,
        private readonly string $currency,
        private readonly int $openingBalance,
        private readonly int $baselineRevenue,
        private readonly int $baselineExpense,
        private readonly array $cohorts,
        private readonly array $catalog,
        private readonly ?array $macroBaseline=null,
        private readonly ?array $debtModel=null,
        private readonly ?array $populationModel=null,
        private readonly ?array $servicesModel=null,
        private readonly bool $corporationsEnabled=false,
        private readonly bool $wageFeedbackEnabled=false,
        private readonly bool $tradeFeedbackEnabled=false,
        private readonly ?array $firmModel=null,
        private readonly bool $publicEquityEnabled=false,
        private readonly bool $industrialEnabled=false,
        private readonly bool $dailyLegalEnabled=false,
        private readonly bool $euTradeEnabled=false,
        private readonly bool $euTradeV2=false,
        private readonly bool $euTradeV3=false,
        private readonly bool $euTradeV4=false,
        private readonly bool $financeAutonomy=false,
        private readonly ?string $socialEconomyFrom=null
    ) {
        self::id($world); self::date($startDay);
        if($socialEconomyFrom!==null){self::date($socialEconomyFrom);if($socialEconomyFrom<$startDay||$populationModel===null||$servicesModel===null||$macroBaseline===null||!isset($catalog['hist2022-emmanuel-macron-1']))throw new \DomainException('Social economy requires pinned population, services and policy catalogue');}
        if($financeAutonomy&&(!$dailyLegalEnabled||!isset($catalog['budget-2047-defense-maintain'])))throw new \DomainException('Finance autonomy requires annual series and legal activation');
        if($euTradeV4&&(!$euTradeV3||$debtModel===null))throw new \DomainException('EU trade v4 requires v3 and debt ledger');
        if($euTradeV3&&!$euTradeV2)throw new \DomainException('EU trade v3 requires v2');
        if($euTradeV2&&!$euTradeEnabled)throw new \DomainException('EU trade v2 requires enabled trade');
        if($euTradeEnabled&&$macroBaseline===null)throw new \DomainException('EU trade requires macro baseline');
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) throw new \InvalidArgumentException('Invalid currency');
        self::amount($openingBalance, true);
        self::amount($baselineRevenue); self::amount($baselineExpense);
        if (count($cohorts) < 1 || count($cohorts) > 32 || count($catalog) > ($socialEconomyFrom!==null?(isset($catalog['social-budget-2047-health-increase'])?384:256):128)) {
            throw new \InvalidArgumentException('Scenario size');
        }
        foreach ($cohorts as $id => $score) {
            self::id($id); self::score($score);
        }
        foreach ($catalog as $id => $p) {
            self::id($id);
            if (!is_array($p)) throw new \InvalidArgumentException('Invalid assumption');
            $base=['revenue_delta','expense_delta','pressure_delta','duration_days'];
            $extra=['concessions','concession_daily_cost','production_delta_bps','employment_delta_bps'];
            $extended=array_key_exists('concessions',$p);
            self::fields($p,$extended?[...$base,...$extra]:$base);
            if ($extended) {
                self::amount($p['concession_daily_cost']);
                if (!is_array($p['concessions'])) throw new \InvalidArgumentException('Invalid concessions');
                self::fields($p['concessions'],array_keys($cohorts));
                foreach ($p['concessions'] as $v) self::score($v);
                foreach (['production_delta_bps','employment_delta_bps'] as $field) {
                    if (!is_int($p[$field]) || abs($p[$field])>10000) throw new \InvalidArgumentException('Invalid economic index shift');
                }
            }
            self::amount($p['revenue_delta'], true); self::amount($p['expense_delta'], true);
            if (!is_int($p['duration_days']) || $p['duration_days'] < 1 || $p['duration_days'] > (SocialProgramme::isPolicy($id)?7305:3650)
                || !is_array($p['pressure_delta'])) throw new \InvalidArgumentException('Invalid duration or cohort assumptions');
            self::fields($p['pressure_delta'], array_keys($cohorts));
            foreach ($p['pressure_delta'] as $v) {
                if (!is_int($v) || abs($v) > 1000) throw new \InvalidArgumentException('Invalid pressure delta');
            }
        }
        if($this->macroBaseline!==null){
            FrenchMacroBaseline::assertValid($this->macroBaseline);
            if($currency!=='EUR'||$baselineRevenue!==$this->macroBaseline['daily_revenue']
                ||$baselineExpense!==$this->macroBaseline['daily_primary_expense']||$openingBalance!==$this->macroBaseline['assumed_opening_cash'])
                throw new \DomainException('Macro baseline and fiscal assumptions disagree');
        }
        if($this->debtModel!==null){
            if($this->macroBaseline===null)throw new \DomainException('Debt model needs macro baseline');
            SovereignDebtLedger::assertValid($this->debtModel,$this->macroBaseline,$startDay);
        }
        if($this->populationModel!==null){
            if($this->macroBaseline===null)throw new \DomainException('Population model needs macro baseline');
            FrenchDemography::assertValid($this->populationModel,$startDay,$this->macroBaseline['initial_unemployment_bps']);
            if($this->populationModel['opening_indicators']['population']<=0)throw new \DomainException('Invalid opening population');
        }
        if($this->servicesModel!==null){
            if($this->populationModel===null||empty($this->debtModel['crisis_enabled']))throw new \DomainException('Services need population and crisis model');
            FrenchPublicServices::assertValid($this->servicesModel,$startDay,$this->populationModel,$this->macroBaseline);
        }
        if($industrialEnabled&&(!$corporationsEnabled||$debtModel===null))throw new \DomainException('Industrial model requires corporations and debt');
        if($publicEquityEnabled&&($firmModel===null||$debtModel===null||!$corporationsEnabled))throw new \DomainException('Public equity requires firm, corporation and debt models');
        if($firmModel!==null&&($macroBaseline===null||$firmModel!==FirmEconomy::config()))throw new \DomainException('Invalid pinned firm model');
        if($tradeFeedbackEnabled&&$macroBaseline===null)throw new \DomainException('Trade feedback requires macro model');
        if($wageFeedbackEnabled&&!$corporationsEnabled)throw new \DomainException('Wage feedback requires corporations');
        if($corporationsEnabled&&$servicesModel===null)throw new \DomainException('Corporations require services scenario');
        $this->pressure = $cohorts;
        $this->balance = $openingBalance;
        $this->day = $startDay;
    }

    public function propose(DomesticPolicyAuthority $principal, string $id, string $effectiveDay): void
    {
        $this->require($principal, 'domestic.propose');
        self::id($id); self::date($effectiveDay);
        if (SocialProgramme::assumption($id,$this->catalog,$this->socialEconomyFrom!==null&&$this->day>=$this->socialEconomyFrom)===null || $effectiveDay <= $this->day || isset($this->policies[$id]) || ($this->socialEconomyFrom===null?SocialProgramme::conflicts($id,$this->policies):SocialProgramme::sameEffectiveFamily($id,$effectiveDay,$this->policies))) {
            throw new \DomainException('Unknown, duplicate or retroactive proposal');
        }
        $this->policies[$id] = ['proposed_on'=>$this->day,'effective_on'=>$effectiveDay,'authorized_on'=>null,'instrument_sha'=>null];
        ksort($this->policies, SORT_STRING);
    }

    public function authorize(DomesticPolicyAuthority $principal, string $id): void
    {
        $this->require($principal, 'domestic.enact');
        self::id($id);
        $policy = $this->policies[$id] ?? null;
        if ($policy === null || $policy['authorized_on'] !== null || $policy['effective_on'] <= $this->day) {
            throw new \DomainException('No pending timely proposal');
        }
        $proof = $principal->enactedInstrument($this->world, $id);
        if ($proof === null || !preg_match('/^[a-f0-9]{64}$/D', $proof)) {
            throw new \DomainException('Verified enacted instrument required');
        }
        $this->policies[$id]['authorized_on'] = $this->day;
        $this->policies[$id]['instrument_sha'] = $proof;
    }

    /** Advance one day at a time; reject skips, replay and uncertified time. */
    public function advance(DomesticPolicyAuthority $principal, string $target,?array $trade=null,?array $eu=null): array
    {
        $this->require($principal, 'domestic.clock');
        self::date($target);
        if ($principal->clockDay($this->world) !== $target || self::next($this->day) !== $target
            || count($this->days) >= self::MAX_DAYS) throw new \DomainException('Invalid or uncertified daily transition');
        $row = $this->calculate($target, $this->balance, $this->pressure,$trade,$eu);
        $this->days[] = $row;
        $this->balance = $row['closing_balance'];
        $this->pressure = $row['pressure'];
        $this->day = $target;
        return $row;
    }

    /** Explicit fictional world-owner decision, not an enacted legal instrument. */
    public function crisisDecision(DomesticPolicyAuthority $principal,string $action):array
    {
        $this->require($principal,'domestic.crisis');
        if(($this->debtModel['crisis_enabled']??false)!==true)throw new \DomainException('Crisis scenario required');
        $event=['day'=>$this->day,'action'=>$action];
        $next=[...$this->crisisDecisions,$event];
        FinancialCrisis::validate($next,$this->startDay,$this->day);
        $this->crisisDecisions=$next;
        return $event;
    }

    public function corporationDecision(DomesticPolicyAuthority $principal,string $action):array
    {
        $this->require($principal,'domestic.corporation');
        if(str_starts_with($action,'ukraine-aid-')){
            if(!isset($this->macroBaseline['opening_projection']))throw new \DomainException('Investiture aid scenario required');
            $event=['day'=>$this->day,'action'=>$action];$next=[...$this->aidDecisions,$event];UkraineAidPolicy::validate($next,$this->startDay,$this->day);$this->aidDecisions=$next;return $event;
        }
        if(!$this->corporationsEnabled)throw new \DomainException('Corporations scenario required');
        // Retain historic branch events for replay only; new requests select a company.
        if(str_starts_with($action,'request-nationalisation:'))throw new \InvalidArgumentException('Select an individual company');
        $last=$this->corporationDecisions===[]?null:$this->corporationDecisions[array_key_last($this->corporationDecisions)];
        if(($last['day']??null)===$this->day||count($this->corporationDecisions)>=self::MAX_DAYS)throw new \DomainException('One corporation decision per day');
        $state=$this->days===[]?ProfessionalCorporations::initial($this->startDay):$this->days[array_key_last($this->days)]['corporations'];
        ProfessionalCorporations::validateEvent($state,$action);
        if(str_starts_with($action,'offer-voluntary-equity:')){
            if(!$this->publicEquityEnabled)throw new \DomainException('Public equity model unavailable');
            $equity=$this->days===[]?PublicEquityLedger::initial($this->startDay):$this->days[array_key_last($this->days)]['public_equity'];
            PublicEquityLedger::validateAction($equity,$action,$this->firmModel);
        }
        if(IndustrialCapital::isAction($action)){
            if(!$this->industrialEnabled)throw new \DomainException('Industrial programme unavailable');
            IndustrialCapital::validate($this->days===[]?IndustrialCapital::initial($this->startDay):$this->days[array_key_last($this->days)]['industrial'],$action);
        }
        $e=['day'=>$this->day,'action'=>$action];$this->corporationDecisions[]=$e;return $e;
    }

    private function calculate(string $target, int $balance, array $pressure,?array $trade=null,?array $eu=null): array
    {
        if($this->tradeFeedbackEnabled!==($trade!==null))throw new \DomainException('Trade observation must match pinned model');
        if($trade!==null)TradeMacroFeedback::validate($trade,$this->world,$target);
        if($this->euTradeEnabled!==($eu!==null))throw new \DomainException('EU observation must match pinned model');
        if($eu!==null)EuropeanTradeFeedback::validate($eu,$this->world,$target,$this->euTradeV4?EuropeanTradeFeedback::VERSION_V4:($this->euTradeV3?EuropeanTradeFeedback::VERSION_V3:($this->euTradeV2?EuropeanTradeFeedback::VERSION_V2:EuropeanTradeFeedback::VERSION)));
        $revenue = $this->baselineRevenue; $expense = $this->baselineExpense;
        $deltas = array_fill_keys(array_keys($this->cohorts), 0);
        $socialV2=$this->socialEconomyFrom!==null&&$target>=$this->socialEconomyFrom;
        $active = []; $extended=false; $concessionCost=0; $production=10000; $employment=10000;
        foreach ($this->catalog as $a) if (isset($a['concessions'])) $extended=true;
        $socialFamilies=$socialV2?SocialProgramme::effectiveFamilies($this->policies,$target):[];
        foreach ($this->policies as $id => $p) {
            if($socialV2&&SocialProgramme::isPolicy($id)&&!in_array($id,$socialFamilies,true))continue;
            if ($p['authorized_on'] === null || $p['authorized_on'] >= $target || $p['effective_on'] > $target) continue;
            $elapsed = (int)(new \DateTimeImmutable($p['effective_on'], new \DateTimeZone('UTC')))
                ->diff(new \DateTimeImmutable($target, new \DateTimeZone('UTC')))->days;
            $a = SocialProgramme::assumption($id,$this->catalog,$socialV2)??throw new \DomainException('Unknown active policy');
            if ($elapsed >= $a['duration_days']) continue;
            if(SocialProgramme::isPolicy($id)){
                $a=SocialProgramme::phasedPolicy($a,SocialProgramme::phaseBps($id,$elapsed));
                if($socialV2){$a['revenue_delta']=0;$a['expense_delta']=0;$a['production_delta_bps']=0;$a['employment_delta_bps']=0;}
            }
            $active[] = $id;
            $revenue += $a['revenue_delta']; $expense += $a['expense_delta'];
            foreach ($a['pressure_delta'] as $sector => $delta) $deltas[$sector] += $delta-($a['concessions'][$sector]??0);
            $concessionCost+=$a['concession_daily_cost']??0;
            $production+=$a['production_delta_bps']??0; $employment+=$a['employment_delta_bps']??0;
        }
        $social=null;$nationalFloor=null;$branchMinimumActive=false;
        if($socialV2&&isset($this->catalog['frv1-benedetti-branch-wage'])){
            require_once __DIR__.'/WageFloorRegime.php';
            $previous=$this->days===[]?null:$this->days[array_key_last($this->days)];
            $nationalFloor=WageFloorRegime::national($target,$previous);
            foreach($active as $id)if(SocialProgramme::objectiveId($id)===WageFloorRegime::POLICY)$branchMinimumActive=true;
        }
        if($socialV2){
            $social=SocialEconomy::calculate($active,$this->policies,$target,$this->populationModel,$this->servicesModel,$this->macroBaseline,$this->days===[]?null:$this->days[array_key_last($this->days)],[],[],$nationalFloor['monthly_net_minor']??null);
            $revenue+=$social['daily_revenue_delta_minor'];$expense+=$social['daily_expense_delta_minor']-$social['pension_transfer_delta_minor'];$production+=$social['production_delta_bps'];$employment+=$social['employment_delta_bps'];
        }
        if ($revenue < 0 || $expense < 0) throw new \DomainException('Scenario implies negative gross fiscal flow');
        $expense+=$concessionCost;
        $aid=null;if(isset($this->macroBaseline['opening_projection'])){
            $prev=$this->days===[]?null:$this->days[array_key_last($this->days)]['ukraine_aid'];
            $aid=UkraineAidPolicy::step($this->macroBaseline,$this->aidDecisions,$target,$prev);$expense+=$aid['budget_delta_minor'];
            if($expense<0)throw new \DomainException('Aid exceeds primary spending');
        }
        $loop=null;$servicePlan=null;$corporations=null;$firms=null;$equity=null;$industrial=null;$ordinaryTreasury=null;$ordinaryExpense=null;
        $corporationAction=$this->corporationsEnabled?ProfessionalCorporations::actionFor($this->corporationDecisions,$target):null;
        if(!$this->industrialEnabled&&IndustrialCapital::isAction($corporationAction))throw new \DomainException('Unpinned industrial action');
        if(!$this->publicEquityEnabled&&str_starts_with($corporationAction??'','offer-voluntary-equity:'))throw new \DomainException('Unpinned public equity action');
        if($this->firmModel!==null){
            $previous=$this->days===[]?null:$this->days[array_key_last($this->days)];
            $firms=FirmEconomy::advance($previous['firms']??FirmEconomy::initial($this->startDay,$this->firmModel),$target,$this->firmModel,$previous);
            $production+=$firms['production_delta_bps'];$employment+=$firms['employment_delta_bps'];
        }
        if($this->corporationsEnabled){
            $previous=$this->days===[]?null:$this->days[array_key_last($this->days)];
            $corporations=ProfessionalCorporations::step($previous['corporations']??ProfessionalCorporations::initial($this->startDay),$target,$corporationAction,$previous['macro']??null,$nationalFloor===null?null:['active'=>$branchMinimumActive,'opening_floor_minor'=>$previous['social_economy']['monthly_net_floor_minor']??$social['monthly_net_floor_minor']]);
            $deltas['workers']+=intdiv($corporations['worker_opposition'],4);
            $production-=intdiv($corporations['employer_resistance'],2);
        }
        if($nationalFloor!==null&&$social!==null){
            $social['wage_floor_regime']=WageFloorRegime::report($nationalFloor,$social['monthly_net_floor_minor'],$corporations);
            if($branchMinimumActive&&$social['wage_floor_regime']['weighted_branch_floor_minor']!==null){
                $social['monthly_net_floor_minor']=$social['wage_floor_regime']['weighted_branch_floor_minor'];
            }
        }
        if($this->macroBaseline!==null){
            $prior=$this->days===[]?null:$this->days[array_key_last($this->days)];
            if($this->industrialEnabled){
                $installed=$prior['industrial']??IndustrialCapital::initial($this->startDay);
                $production+=$installed['production_delta_bps'];$employment+=$installed['employment_delta_bps'];
            }
            if($this->populationModel!==null)$production+=FrenchDemography::outputAdjustment($this->populationModel,$prior);
            if($this->servicesModel!==null){
                $servicePlan=FrenchPublicServices::plan($this->servicesModel,$prior);
                if($social!==null){
                    $pension=$social['pension_transfer_delta_minor'];
                    $servicePlan['daily_reference_needs_minor']['pensions']+=$pension;
                    $servicePlan['incremental_expense_minor']['pensions']+=$pension;
                    $servicePlan['total_incremental_expense_minor']+=$pension;
                    $servicePlan['pension_transfer_delta_minor']+=$pension;
                    foreach($social['measures'] as $m){
                        $n=$m['additional_recipients_proxy']??0;
                        $servicePlan['pension_recipients_proxy']=max(1,$servicePlan['pension_recipients_proxy']+$n);
                        $servicePlan['contributors_proxy']=max(1,$servicePlan['contributors_proxy']-$n);
                    }
                    if($servicePlan['daily_reference_needs_minor']['pensions']<0)throw new \DomainException('Negative pension need');
                }
                $expense+=$servicePlan['total_incremental_expense_minor'];
                if($expense<=0)throw new \DomainException('Service adjustment exceeds fiscal flow');
                foreach($prior['services']['next_day_pressure_delta']??[] as $k=>$v)if(isset($deltas[$k]))$deltas[$k]+=$v;
            }
            $loop=MacroFiscalLoop::step($this->macroBaseline,$prior,$balance,$revenue,$expense,$production,$employment,$this->debtModel,$target,FinancialCrisis::actionFor($this->crisisDecisions,$target),($servicePlan['pension_transfer_delta_minor']??0)+($aid['external_transfer_delta_proxy_minor']??0),$this->wageFeedbackEnabled?min(3000,CorporationWageFeedback::premium($corporations)+($socialV2?$social['wage_premium_bps']:SocialProgramme::wagePremium($active))):null,$trade['exposure_bps']??null,0,$eu,$branchMinimumActive);
            $nativeSectors=isset($eu['frf_committed_observation']['sector_version']);
            if($this->industrialEnabled){
                $ordinaryTreasury=$loop['treasury'];$ordinaryExpense=$loop['expense'];$tr=$ordinaryTreasury;
                $current=$tr['primary_arrears']===0&&$tr['interest_arrears']===0&&$tr['principal_arrears']===0&&!($tr['crisis']['moratorium']??false);
                $industrial=IndustrialCapital::advance($installed,$target,$corporationAction,$nativeSectors?0:$tr['cash'],$current&&!$nativeSectors,$prior);
                $paid=$industrial['paid_today_minor'];
                if($paid>0){
                    $loop=MacroFiscalLoop::step($this->macroBaseline,$prior,$balance,$revenue,$expense+$paid,$production,$employment,$this->debtModel,$target,FinancialCrisis::actionFor($this->crisisDecisions,$target),($servicePlan['pension_transfer_delta_minor']??0)+($aid['external_transfer_delta_proxy_minor']??0),$this->wageFeedbackEnabled?min(3000,CorporationWageFeedback::premium($corporations)+($socialV2?$social['wage_premium_bps']:SocialProgramme::wagePremium($active))):null,$trade['exposure_bps']??null,$paid,$eu,$branchMinimumActive);
                    if($loop['treasury']['cash']!==$tr['cash']-$paid||$loop['treasury']['new_borrowing']!==$tr['new_borrowing']||$loop['expense']!==$ordinaryExpense+$paid)throw new \DomainException('Industrial fiscal settlement mismatch');
                }
                $loop['treasury']['industrial_capex_minor']=$paid;
            }
            $revenue=$loop['revenue'];$expense=$loop['expense'];
            if($this->publicEquityEnabled){
                $tr=$loop['treasury'];$current=$tr['primary_arrears']===0&&$tr['interest_arrears']===0&&$tr['principal_arrears']===0&&!($tr['crisis']['moratorium']??false);
                $equity=PublicEquityLedger::advance($prior['public_equity']??PublicEquityLedger::initial($this->startDay),$target,$corporationAction,$this->firmModel,$nativeSectors?0:$tr['cash'],$current&&!$nativeSectors);
                if(!$nativeSectors)$equity=CollectiveOwnership::apply($equity,$this->firmModel,$active,$this->policies,$target,$tr['cash'],$current);
                $paid=$equity['paid_today_minor'];$loop['treasury']['cash_before_equity_minor']=$tr['cash'];
                $loop['treasury']['equity_acquisition_minor']=$paid;$loop['treasury']['cash']=$tr['cash']-$paid;
                $loop['treasury']['public_equity_at_cost_minor']=$equity['financial_assets_at_cost_minor'];$loop['balance']=$loop['treasury']['cash'];
            }
        }
        $closing = $loop===null?$balance+$revenue-$expense:$loop['balance'];
        self::amount($closing, true);
        foreach ($pressure as $id => $previous) {
            $desired = max(0, min(1000, $this->cohorts[$id] + $deltas[$id]));
            $diff = $desired - $previous;
            // Deterministic gradual adjustment (one quarter, minimum one).
            $step = $diff === 0 ? 0 : ($diff > 0 ? 1 : -1) * max(1, intdiv(abs($diff), 4));
            $pressure[$id] = $previous + $step;
        }
        ksort($pressure, SORT_STRING);
        $row=['day'=>$target,'classification'=>'fictional_scenario','currency'=>$this->currency,
            'active_policies'=>$active,'opening_balance'=>$balance,'revenue'=>$revenue,'expense'=>$expense,
            'closing_balance'=>$closing,'pressure'=>$pressure];
        if($aid!==null)$row['ukraine_aid']=$aid;
        if($social!==null)$row['social_economy']=$social;
        if ($extended) $row['economic']=['net_flow'=>$revenue-$expense,'concession_cost'=>$concessionCost,
            'production_index_bps'=>max(0,$production),'employment_index_bps'=>max(0,$employment)];
        if($loop!==null){
            $row['macro']=$loop['macro'];$row['treasury']=$loop['treasury'];
            if($this->populationModel!==null)$row['population']=FrenchDemography::step($this->populationModel,$prior,$loop['macro']);
            if($servicePlan!==null)$row['services']=FrenchPublicServices::settle($this->servicesModel,$servicePlan,$prior,$ordinaryTreasury??$loop['treasury'],$ordinaryExpense??$expense);
            $row['classification']='fictional_simulation_observed_anchors';
            $row['economic']['production_index_bps']=$loop['macro']['real_output_index_bps'];
            $row['economic']['employment_index_bps']=max(0,10000-($loop['macro']['unemployment_bps']-$this->macroBaseline['initial_unemployment_bps']));
        }
        if($corporations!==null)$row['corporations']=$corporations;
        if($trade!==null)$row['trade_observation']=$trade;
        if($eu!==null)$row['eu_trade_observation']=$eu;
        if(($eu['frf_fiscal_terms']??null)!==null)$row['frf_fiscal']=FrancFiscalLedger::step($row,$prior,$this->debtModel,$eu['frf_fiscal_terms'],$eu['frf_parity_units_per_eur'],$eu['frf_value_index_bps']);
        if(isset($prior['frf_committed_budget'])&&!isset($eu['frf_committed_observation']))throw new \DomainException('Missing ongoing native budget observation');
        if(isset($eu['frf_committed_observation']))$row['frf_committed_budget']=FrancCommittedBudget::step($row,$prior,$this->debtModel,$eu['frf_committed_observation'],$eu['frf_parity_units_per_eur'],$eu['frf_value_index_bps']);
        if(isset($row['frf_committed_budget']['sector_version'])){
            $ratio=$eu['frf_parity_units_per_eur'];
            if($servicePlan!==null){
                $allocation=FrancNativeSectors::services($row['frf_committed_budget'],$prior,$ordinaryExpense??$expense,$ratio);
                $row['services']=FrenchPublicServices::settle($this->servicesModel,$servicePlan,$prior,['primary_paid'=>$allocation['reference_paid_minor'],'opening_primary_arrears'=>0],$ordinaryExpense??$expense);
                $row['services']['native_payment']=$allocation;
            }
            $full=isset($row['frf_committed_budget']['financial_version']);
            if($full){
                $native=$row['frf_committed_budget'];$cash=intdiv($native['closing_state']['accounts']['treasury_frf_minor'],$ratio);$current=$native['debt_service_current'];
                if($this->industrialEnabled)$industrial=IndustrialCapital::advance($installed,$target,$corporationAction,$cash,$current,$prior);
                $industrialPaid=$industrial['paid_today_minor']??0;
                if($this->publicEquityEnabled)$equity=PublicEquityLedger::advance($prior['public_equity']??PublicEquityLedger::initial($this->startDay),$target,$corporationAction,$this->firmModel,$cash-$industrialPaid,$current);
                $property=null;
                if(isset($eu['frf_committed_observation']['property_order'])){
                    if($equity===null||$corporations===null)throw new \DomainException('Statutory transfer requires pinned ownership model');
                    $transfer=FrancPropertySettlement::apply($equity,$corporations,$eu['frf_committed_observation']['property_order'],$target,$cash-$industrialPaid-$equity['paid_today_minor'],$current);
                    $equity=$transfer['equity'];$corporations=$transfer['corporations'];$row['corporations']=$corporations;$property=$transfer['receipt'];
                }
                if($equity!==null)$equity=CollectiveOwnership::apply($equity,$this->firmModel,$active,$this->policies,$target,$cash-$industrialPaid,$current);
                $row['frf_committed_budget']=FrancFinancialIntegration::capital($native,$ratio,$industrialPaid,$equity['paid_today_minor']??0,$prior['frf_committed_budget']??null);
                if($property!==null)$row['frf_committed_budget']['property_settlement']=[...$property,'compensation_paid_frf_minor'=>$property['compensation_reference_minor']*$ratio];
            }
            $row['frf_committed_budget']['sector_settlement']=['public_services_payment_source'=>$servicePlan===null?'not_enabled':'native_treasury','discretionary_capital_settlement_suspended'=>!$full];
        }
        if($firms!==null)$row['firms']=$firms;
        if($equity!==null)$row['public_equity']=$equity;
        if($industrial!==null)$row['industrial']=$industrial;
        return $row;
    }

    public function assumptionsHash(): string
    {
        $catalog = $this->catalog; $cohorts = $this->cohorts;
        ksort($catalog, SORT_STRING); ksort($cohorts, SORT_STRING);
        foreach ($catalog as &$a) {
            ksort($a, SORT_STRING); ksort($a['pressure_delta'], SORT_STRING);
            if (isset($a['concessions'])) ksort($a['concessions'],SORT_STRING);
        }
        unset($a);
        $primary=array_intersect_key(PrimaryManifestoPolicy::definitions(),$catalog);
        $publicV1=array_intersect_key(FrenchV1Policy::definitions(),$catalog);
        return self::digest([$this->world,$this->startDay,$this->currency,$this->openingBalance,
            $this->baselineRevenue,$this->baselineExpense,$cohorts,$catalog,...($this->macroBaseline===null?[]:[$this->macroBaseline]),...($this->debtModel===null?[]:[$this->debtModel]),...($this->populationModel===null?[]:[$this->populationModel]),...($this->servicesModel===null?[]:[$this->servicesModel]),...($this->corporationsEnabled?[ProfessionalCorporations::VERSION]:[]),...($this->wageFeedbackEnabled?[CorporationWageFeedback::VERSION]:[]),...($this->tradeFeedbackEnabled?[TradeMacroFeedback::VERSION]:[]),...($this->firmModel===null?[]:[FirmEconomy::VERSION,$this->firmModel]),...($this->publicEquityEnabled?[PublicEquityLedger::VERSION]:[]),...($this->industrialEnabled?[IndustrialCapital::VERSION]:[]),...($this->dailyLegalEnabled?['wp54r-daily-legal-activation-v1']:[]),...($this->euTradeEnabled?[$this->euTradeV4?EuropeanTradeFeedback::VERSION_V4:($this->euTradeV3?EuropeanTradeFeedback::VERSION_V3:($this->euTradeV2?EuropeanTradeFeedback::VERSION_V2:EuropeanTradeFeedback::VERSION))]:[]),...($this->financeAutonomy?['wp82-finance-requests-v1']:[]),...($this->socialEconomyFrom===null?[]:[SocialEconomy::VERSION,$this->socialEconomyFrom,SocialEconomy::ASSUMPTIONS]),...($primary===[]?[]:[PrimaryManifestoPolicy::VERSION,$primary]),...($publicV1===[]?[]:[FrenchV1Policy::VERSION,$publicV1]),...(isset($catalog['frv1-benedetti-branch-wage'])?['fr-wage-floor-regime-v1']:[])]);
    }

    public function snapshot(): array
    {
        $pressure = $this->pressure; ksort($pressure, SORT_STRING);
        return ['version'=>self::VERSION,'world_id'=>$this->world,'assumptions_sha'=>$this->assumptionsHash(),
            'day'=>$this->day,'balance'=>$this->balance,'pressure'=>$pressure,
            'policies'=>$this->policies,'days'=>$this->days,...($this->socialEconomyFrom===null?[]:['social_economy_from'=>$this->socialEconomyFrom,'social_economy_version'=>SocialEconomy::VERSION]),...(isset($this->macroBaseline['opening_projection'])?['ukraine_aid_decisions'=>$this->aidDecisions]:[]),...($this->macroBaseline===null?[]:['macro_baseline'=>$this->macroBaseline]),...($this->debtModel===null?[]:['debt_model'=>$this->debtModel]),...(!empty($this->debtModel['crisis_enabled'])?['crisis_decisions'=>$this->crisisDecisions]:[]),...($this->populationModel===null?[]:['population_model'=>$this->populationModel]),...($this->servicesModel===null?[]:['services_model'=>$this->servicesModel]),...($this->corporationsEnabled?['corporations_version'=>ProfessionalCorporations::VERSION,'corporation_decisions'=>$this->corporationDecisions]:[]),...($this->wageFeedbackEnabled?['wage_feedback_version'=>CorporationWageFeedback::VERSION]:[]),...($this->tradeFeedbackEnabled?['trade_feedback_version'=>TradeMacroFeedback::VERSION]:[]),...($this->firmModel===null?[]:['firm_model'=>$this->firmModel,'firm_model_version'=>FirmEconomy::VERSION]),...($this->publicEquityEnabled?['public_equity_version'=>PublicEquityLedger::VERSION]:[]),...($this->industrialEnabled?['industrial_version'=>IndustrialCapital::VERSION]:[]),...($this->dailyLegalEnabled?['daily_legal_version'=>'wp54r-daily-legal-activation-v1']:[]),...($this->euTradeEnabled?['eu_trade_version'=>$this->euTradeV4?EuropeanTradeFeedback::VERSION_V4:($this->euTradeV3?EuropeanTradeFeedback::VERSION_V3:($this->euTradeV2?EuropeanTradeFeedback::VERSION_V2:EuropeanTradeFeedback::VERSION))]:[])];
    }

    public function hash(): string { return self::digest($this->snapshot()); }

    /**
     * Restore only against identical trusted assumptions. Replay all daily
     * rows and reject altered balances, dates, effects and final projections.
     * The caller MUST also verify the externally persisted snapshot digest;
     * a digest inside untrusted JSON cannot establish legal provenance.
     */
    public function restore(array $snapshot, string $trustedSha): void
    {
        if ($this->policies !== [] || $this->days !== []) throw new \DomainException('Restore requires fresh aggregate');
        if (!hash_equals($trustedSha, self::digest($snapshot))) throw new \DomainException('Snapshot checksum mismatch');
        self::fields($snapshot, array_keys($this->snapshot()));
        if ($snapshot['version'] !== self::VERSION || $snapshot['world_id'] !== $this->world
            || $snapshot['assumptions_sha'] !== $this->assumptionsHash()
            || !is_array($snapshot['policies']) || !is_array($snapshot['days'])
            || !array_is_list($snapshot['days']) || count($snapshot['days']) > self::MAX_DAYS) {
            throw new \DomainException('Incompatible scenario snapshot');
        }
        self::date($snapshot['day']);
        // Work on a clone, so failed recovery leaves this object unchanged.
        $copy = clone $this;
        if(isset($this->macroBaseline['opening_projection'])){UkraineAidPolicy::validate($snapshot['ukraine_aid_decisions'],$this->startDay,$snapshot['day']);$copy->aidDecisions=$snapshot['ukraine_aid_decisions'];}
        if(!empty($this->debtModel['crisis_enabled'])){
            if(!is_array($snapshot['crisis_decisions']))throw new \DomainException('Invalid crisis history');
            FinancialCrisis::validate($snapshot['crisis_decisions'],$this->startDay,$snapshot['day']);
            $copy->crisisDecisions=$snapshot['crisis_decisions'];
        }
        if($this->corporationsEnabled){
            $events=$snapshot['corporation_decisions'];
            if(!is_array($events)||!array_is_list($events)||count($events)>self::MAX_DAYS)throw new \DomainException('Invalid corporation journal');
            $last=null;
            foreach($events as $e){
                if(!is_array($e)||array_keys($e)!==['day','action']||!is_string($e['action']))throw new \DomainException('Invalid corporation event');
                self::date($e['day']);
                if($e['day']<$this->startDay||$e['day']>$snapshot['day']||($last!==null&&$e['day']<=$last))throw new \DomainException('Invalid corporation date');
                $last=$e['day'];
            }
            $copy->corporationDecisions=$events;
        }
        foreach ($snapshot['policies'] as $id => $p) {
            self::id($id);
            if (!is_array($p)||SocialProgramme::assumption($id,$this->catalog,$this->socialEconomyFrom!==null&&($p['proposed_on']??'')>=$this->socialEconomyFrom)===null) throw new \DomainException('Unknown persisted policy');
            self::fields($p, ['proposed_on','effective_on','authorized_on','instrument_sha']);
            self::date($p['proposed_on']); self::date($p['effective_on']);
            if ($p['proposed_on'] < $this->startDay || $p['proposed_on'] > $snapshot['day']
                || $p['effective_on'] <= $p['proposed_on']) throw new \DomainException('Invalid persisted proposal dates');
            if ($p['authorized_on'] !== null) {
                self::date($p['authorized_on']);
                if ($p['authorized_on'] < $p['proposed_on'] || $p['authorized_on'] >= $p['effective_on']
                    || $p['authorized_on'] > $snapshot['day'] || !is_string($p['instrument_sha'])
                    || !preg_match('/^[a-f0-9]{64}$/D', $p['instrument_sha'])) throw new \DomainException('Invalid persisted enactment');
            } elseif ($p['instrument_sha'] !== null) throw new \DomainException('Unexpected enactment proof');
            $copy->policies[$id] = $p;
        }
        ksort($copy->policies, SORT_STRING);
        foreach ($snapshot['days'] as $stored) {
            $target = self::next($copy->day);
            $row = $copy->calculate($target, $copy->balance, $copy->pressure,$stored['trade_observation']??null,$stored['eu_trade_observation']??null);
            if ($stored !== $row) throw new \DomainException('Daily ledger replay mismatch');
            $copy->days[] = $row; $copy->day = $target;
            $copy->balance = $row['closing_balance']; $copy->pressure = $row['pressure'];
        }
        if($this->corporationsEnabled&&($lastEvent=$copy->corporationDecisions[array_key_last($copy->corporationDecisions)]??null)!==null&&$lastEvent['day']===$copy->day){
            $state=$copy->days===[]?ProfessionalCorporations::initial($this->startDay):$copy->days[array_key_last($copy->days)]['corporations'];
            ProfessionalCorporations::validateEvent($state,$lastEvent['action']);
            if(IndustrialCapital::isAction($lastEvent['action'])){
                if(!$this->industrialEnabled)throw new \DomainException('Unpinned industrial action');
                IndustrialCapital::validate($copy->days===[]?IndustrialCapital::initial($this->startDay):$copy->days[array_key_last($copy->days)]['industrial'],$lastEvent['action']);
            }
            if(str_starts_with($lastEvent['action'],'offer-voluntary-equity:')){
                if(!$this->publicEquityEnabled)throw new \DomainException('Unpinned public equity action');
                $eq=$copy->days===[]?PublicEquityLedger::initial($this->startDay):$copy->days[array_key_last($copy->days)]['public_equity'];
                PublicEquityLedger::validateAction($eq,$lastEvent['action'],$this->firmModel);
            }
        }
        if ($copy->snapshot() !== $snapshot) throw new \DomainException('Final snapshot replay mismatch');
        $this->policies = $copy->policies; $this->days = $copy->days; $this->crisisDecisions=$copy->crisisDecisions;$this->corporationDecisions=$copy->corporationDecisions;$this->aidDecisions=$copy->aidDecisions;
        $this->day = $copy->day; $this->balance = $copy->balance; $this->pressure = $copy->pressure;
    }

    private function require(DomesticPolicyAuthority $p, string $ability): void
    {
        if (!$p->allows($this->world, $ability)) throw new \DomainException('Unauthorized domestic policy operation');
    }
    private static function id(mixed $v): void {
        if (!is_string($v) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $v)) throw new \InvalidArgumentException('Invalid identifier');
    }
    private static function date(mixed $v): void {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v)
            || ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, new \DateTimeZone('UTC'))) === false
            || $d->format('Y-m-d') !== $v || $v < '1900-01-01' || $v > '2199-12-31') throw new \InvalidArgumentException('Invalid day');
    }
    private static function next(string $v): string {
        return (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }
    private static function amount(mixed $v, bool $signed = false): void {
        if (!is_int($v) || $v < ($signed ? -1000000000000000 : 0) || $v > 1000000000000000)
            throw new \InvalidArgumentException('Amount outside supported range');
    }
    private static function score(mixed $v): void {
        if (!is_int($v) || $v < 0 || $v > 1000) throw new \InvalidArgumentException('Invalid pressure index');
    }
    private static function fields(array $a, array $fields): void {
        $keys = array_keys($a); sort($keys); sort($fields);
        if ($keys !== $fields) throw new \InvalidArgumentException('Unexpected fields');
    }
    private static function digest(array $a): string {
        return hash('sha256', json_encode($a, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
