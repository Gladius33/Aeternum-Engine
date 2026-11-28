<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/FrenchFiscalQualification.php';
require_once __DIR__.'/../games/world-politics/src/FrenchProgrammeReview.php';
require_once __DIR__.'/../games/world-politics/src/FrenchV1Release.php';
require_once __DIR__.'/../games/world-politics/src/DomesticPolicySimulation.php';
require_once __DIR__.'/../games/world-politics/src/WorldEconomicSimulation.php';
require_once __DIR__.'/../games/world-politics/src/EuCareerTrade.php';
require_once __DIR__.'/../games/world-politics/src/GlobalReferenceBundle.php';
use Aeternum\WorldPolitics\{FrenchFiscalQualification as F,FrenchProgrammeReview as R,FrenchV1Release as V,DomesticPolicySimulation as D,DomesticPolicyAuthority,FinanceBudget,EuCareerTrade as E,WorldEconomicSimulation as W,GlobalReferenceBundle as B,EconomicPolicyPrincipal,FrenchMacroBaseline};
function ck135(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
function no135(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException('Unexpected acceptance');}
ck135(F::grossIncomeTax(1160000)===0&&F::grossIncomeTax(2957900)===197769&&F::grossIncomeTax(3000000)===210399,'Historical progressive brackets');
ck135(F::grossIncomeTax(6000000,8)===420798,'Two tax parts, gross only');
ck135(F::standardTax('vat',100000)===20000&&F::standardTax('corporate_tax',10000000)===2500000,'Standard statutory rates');
$r=F::report(['day'=>'2027-05-14','days'=>[]]);
ck135($r['historical_social_2025']['consolidated_robss_fsv']['balance_million_eur']===-21572&&!$r['social_totals_added_to_apu']&&!$r['actual_2027_observation'],'Social consolidation scope');
ck135(count(R::report()['rows'])===22&&!V::candidateAllowed('campaign2027-jean-luc-melenchon-v2'),'Candidate source recheck does not promote incomplete edition');
class A135 implements DomesticPolicyAuthority{
    public string $day='2027-05-14';
    public function allows(string $w,string $a):bool{return $w==='world-fiscal-test';}
    public function enactedInstrument(string $w,string $p):?string{return str_repeat('a',64);}
    public function clockDay(string $w):string{return $this->day;}
}
$a=new A135();$catalog=FinanceBudget::expandedPolicies();$cat=array_intersect_key($catalog,array_fill_keys(['budget-2028-revenue-increase','social-budget-2028-health-increase'],true));
$b=FrenchMacroBaseline::load();
$make=fn()=>new D('world-fiscal-test','2027-05-14','EUR',$b['assumed_opening_cash'],$b['daily_revenue'],$b['daily_primary_expense'],['workers'=>400,'retired'=>300],$cat,$b);
$sim=$make();$control=$make();
foreach(array_keys($cat) as $id){$sim->propose($a,$id,'2028-01-01');$sim->authorize($a,$id);}
$days=1826;$sumR=0;$sumE=0;$start=new DateTimeImmutable($a->day);
for($i=1;$i<=$days;$i++){
    $a->day=$start->modify('+'.$i.' days')->format('Y-m-d');
    $x=$sim->advance($a,$a->day);$y=$control->advance($a,$a->day);
    $m=$x['macro'];ck135($m['real_gdp']===$m['consumption']+$m['npish_consumption']+$m['investment']+$m['government_consumption']+$m['exports']-$m['imports']+$m['statistical_discrepancy'],'GDP identity '.$i);
    $t=$x['treasury'];ck135($x['closing_balance']===$t['opening_cash']+$x['revenue']-$x['expense']-$t['interest']+$t['new_borrowing']&&$t['debt']===$t['opening_debt']+$t['new_borrowing'],'Treasury identity '.$i);
    if($a->day<'2028-01-01')ck135($x['revenue']===$y['revenue']&&$x['expense']===$y['expense'],'No premature fiscal impact');
    if(in_array('social-budget-2028-health-increase',$x['active_policies'],true))$sumE+=$cat['social-budget-2028-health-increase']['expense_delta'];
    if(in_array('budget-2028-revenue-increase',$x['active_policies'],true))$sumR+=$cat['budget-2028-revenue-increase']['revenue_delta'];
}
ck135($sumE===$cat['social-budget-2028-health-increase']['expense_delta']*366&&$sumR===$cat['budget-2028-revenue-increase']['revenue_delta']*366,'Leap-year finite fiscal deltas');
$snap=$sim->snapshot();$restore=$make();$restore->restore($snap,$sim->hash());ck135($restore->snapshot()===$snap,'Five-year macro fiscal replay');
$report=F::report($snap);ck135(count($report['social_scenario_delta_by_year'])===1&&$report['social_scenario_delta_by_year'][0]['expense_delta_minor']===$sumE,'Committed social delta not double booked');
unset($sim,$control,$restore,$snap);
// The full 7305-day boundary is also exercised with the real domestic
// state machine in its lightweight ledger configuration.
$a->day='2027-05-14';$light=fn()=>new D('world-fiscal-test','2027-05-14','EUR',1000000000,1000000,900000,['workers'=>400,'retired'=>300],[]);
$l=$light();for($i=1;$i<=D::MAX_DAYS;$i++){$a->day=$start->modify('+'.$i.' days')->format('Y-m-d');$l->advance($a,$a->day);}
$ls=$l->snapshot();ck135(count($ls['days'])===7305,'Full horizon committed');$a->day=$start->modify('+7306 days')->format('Y-m-d');no135(fn()=>$l->advance($a,$a->day));$lr=$light();$lr->restore($ls,$l->hash());ck135($lr->snapshot()===$ls,'Full horizon exact replay');
unset($l,$lr,$ls);
class EP135 implements EconomicPolicyPrincipal{
    public function actorId():string{return 'eu-test-clock';}
    public function allows(string $w,string $a,string $p):bool{return $w==='world-eu-test'&&in_array($p,['economy.clock','economy.propose'],true);}
    public function legalApproval(string $w,string $s,string $i):bool{return false;}
}
$votes=array_fill_keys(E::MEMBERS,'yes');
foreach(['de','fr','it'] as $m)$votes[$m]='no';
ck135(E::qualifiedMajority($votes)['qualified_majority'],'Three-member blocking minority insufficient');
$votes['es']='no';ck135(!E::qualifiedMajority($votes)['qualified_majority'],'Four large members block');
$votes=array_fill_keys(E::MEMBERS,'no');foreach(array_slice(E::MEMBERS,0,14) as $m)$votes[$m]='yes';
ck135(!E::qualifiedMajority($votes)['qualified_majority'],'At least fifteen member votes');
$bundle=B::published();$pr=new EP135();$w=new W('world-eu-test','2027-05-14',$bundle->actors,$bundle->references);$w->enableDailyBridge(true);
$internal='daily-bridge-'.str_repeat('a',32);$w->proposeTradeRestriction($pr,'state_fr','state_de',500,100,1000,'2027-05-28',$internal);
$approved=null;$rejected=null;
for($i=0;$i<100&&($approved===null||$rejected===null);$i++){
    $id='daily-bridge-'.substr(hash('sha256',(string)$i),0,32);
    $p=['id'=>$id,'from'=>'state_fr','to'=>'state_us','created_on'=>'2027-05-14','effective_on'=>'2027-05-28'];
    $d=E::decision('world-eu-test',$p,'2027-05-21');
    if($d['approved'])$approved=$id;else $rejected=$id;
}
ck135($approved!==null&&$rejected!==null,'Both fictional council outcomes');
foreach([$approved,$rejected] as $id)$w->proposeTradeRestriction($pr,'state_fr','state_us',500,100,1000,'2027-05-28',$id);
no135(fn()=>$w->settleEuRestriction($pr,$approved));
no135(fn()=>$w->authorizeRestriction($pr,$approved,'unauthorized-test'));
$w->advanceTo($pr,'2027-05-21','clock-day-review');
ck135($w->settleEuRestriction($pr,$internal)['status']==='internal_market_route_unavailable','Internal market blocked');
ck135($w->settleEuRestriction($pr,$approved)['approved']&&!$w->settleEuRestriction($pr,$rejected)['approved'],'Council authorization and refusal');
ck135($w->snapshot()['projections']===[],'No effect before legal date');
$w->advanceTo($pr,'2027-05-28','clock-day-effective');
$s=$w->snapshot();ck135(isset($s['projections'][$approved])&&!isset($s['projections'][$rejected])&&!isset($s['projections'][$internal]),'Only approved scenario effective');
ck135(W::fromSnapshot($s,$bundle->actors,$bundle->references)->snapshot()===$s,'EU decision replay');
echo "PASS fiscal sources, gross income tax, five-year macro and twenty-year ledger, EU decision and programme gates\n";
