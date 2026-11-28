<?php
declare(strict_types=1);
require_once __DIR__.'/../../games/world-politics/src/DomesticPolicySimulation.php';
require_once __DIR__.'/../../games/world-politics/src/PublicOpinion.php';
require_once __DIR__.'/../../games/world-politics/src/InstitutionalSimulation.php';
require_once __DIR__.'/../../games/world-politics/src/FrenchV1Release.php';
require_once __DIR__.'/../../games/world-politics/src/CareerProgrammeAutonomy.php';
require_once __DIR__.'/../../games/world-politics/src/DailyLegalActivation.php';
require_once __DIR__.'/../../games/world-politics/src/WageFloorRegime.php';
use Aeternum\WorldPolitics\{DomesticPolicySimulation as D,DomesticPolicyAuthority,FrenchMacroBaseline as M,FrenchDemography,FrenchPublicServices,SocialProgramme,PublicOpinion,InstitutionalSimulation,BicameralLegislation,DailyLegalActivation,FrenchV1Release,CareerProgrammeAutonomy,WageFloorRegime};
function ck(bool $x,string $m):void{if(!$x)throw new RuntimeException($m);}
function denied(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException('Expected rejection');}
final class AuditAuthority implements DomesticPolicyAuthority{
    public string $day='2027-05-14';
    public ?string $proof=null;
    public function allows(string $w,string $a):bool{return $w==='world-programme-audit';}
    public function enactedInstrument(string $w,string $p):?string{return $p===WageFloorRegime::POLICY?$this->proof:null;}
    public function clockDay(string $w):string{return $this->day;}
}
$world='world-programme-audit';$start='2027-05-14';$effective='2027-07-01';$policy=WageFloorRegime::POLICY;
ck(!FrenchV1Release::candidateAllowed('campaign2027-yvan-benedetti'),'Incomplete real programme must remain unavailable');
ck(CareerProgrammeAutonomy::permitted('prime-minister',$policy)&&!CareerProgrammeAutonomy::permitted('president',$policy),'Reviewed mandate route');
$b=M::load();$pop=FrenchDemography::load($start,$b['initial_unemployment_bps']);$services=FrenchPublicServices::load($start,$pop,$b);$debt=\Aeternum\WorldPolitics\SovereignDebtLedger::load($b,$start,true);
$catalog=array_intersect_key(SocialProgramme::policies($b,true),array_fill_keys([$policy,'hist2022-emmanuel-macron-1'],true));
ck(count($catalog)===2,'Pinned policy catalog');
$make=fn()=>new D($world,$start,'EUR',$b['assumed_opening_cash'],$b['daily_revenue'],$b['daily_primary_expense'],['workers'=>400,'retired'=>300],$catalog,macroBaseline:$b,debtModel:$debt,populationModel:$pop,servicesModel:$services,corporationsEnabled:true,wageFeedbackEnabled:true,socialEconomyFrom:$start);
$authority=new AuditAuthority();
$arms=['control'=>$make(),'adopted'=>$make(),'rejected'=>$make()];
$legal=[];
foreach(['adopted'=>true,'rejected'=>false] as $name=>$pass){
    $l=new BicameralLegislation($world,$start);$l->enablePreciseUnits();$l->enableCareerOrdinary('career-ordinary-v2');
    $bill=$l->draft('branch-wage',$policy);$sha=$bill['texts']['standard'];
    $n=0;$cert=function(string $kind,array $data)use($l,$world,&$n){return $l->certify(['world_id'=>$world,'country'=>'FR','day'=>$l->snapshot()['day'],'evidence_id'=>'audit-'.(++$n),'bill_id'=>'branch-wage','kind'=>$kind,'procedure_certified'=>true,'data'=>$data]);};
    $cert('file',['government_project'=>true,'accelerated'=>true,'joint_opposition'=>false,'filing_certified'=>true]);
    foreach(['assembly','senate'] as $ch)$cert('reading',['chamber'=>$ch,'version'=>'standard','text_sha'=>$sha,'yes'=>180,'no'=>140,'abstain'=>20,'blank_invalid'=>0,'amendment_certified'=>true,'reading_delay_certified'=>true]);
    $cert('transmit',['text_sha'=>$sha]);$cert('refer_review',['referral_certified'=>true]);
    denied(fn()=>$cert('promulgate',['text_sha'=>$sha,'presidential_act_certified'=>true]));
    $l->advance('2027-06-01');$cert('review_result',['constitutional'=>$pass,'text_sha'=>$sha]);
    if($pass){$cert('promulgate',['text_sha'=>$sha,'presidential_act_certified'=>true]);$cert('publish',['text_sha'=>$sha,'effective_on'=>$effective,'publication_certified'=>true]);}
    else denied(fn()=>$cert('promulgate',['text_sha'=>$sha,'presidential_act_certified'=>true]));
    ck(BicameralLegislation::restore($l->snapshot())->snapshot()===$l->snapshot(),'Legislative replay');
    $legal[$name]=$l->snapshot();
    $arms[$name]->propose($authority,$policy,$effective);
    denied(fn()=>$arms[$name]->authorize($authority,$policy));
}
$o=[];foreach($arms as $k=>$s){$o[$k]=new PublicOpinion($world,$start,PublicOpinion::fixture());$o[$k]->enableDialogue();$o[$k]->enableSocialPartners();$o[$k]->enableCampaign();$o[$k]->enableCivilCrisis();}
$i=new InstitutionalSimulation($world,'FR',$start);
$diff=[];$timeline=[];$last=[];
for($n=1;$n<=365;$n++){
    $day=(new DateTimeImmutable($start))->modify('+'.$n.' days')->format('Y-m-d');
    if($day===$effective){
        $proof=DailyLegalActivation::candidates($legal['adopted'],$policy,$effective,$authority->day);
        ck(count($proof)===1&&DailyLegalActivation::candidates($legal['rejected'],$policy,$effective,$authority->day)===[],'Exact-date proof and rejected law');
        $authority->proof=$proof[0]['text'];$arms['adopted']->authorize($authority,$policy);$authority->proof=null;
    }
    $authority->day=$day;$i->advanceTo($day);
    foreach($arms as $k=>$s){
        $r=$s->advance($authority,$day);
        $v=$o[$k]->advance(PublicOpinion::observe(['state'=>$s->snapshot(),'etag'=>'"'.$s->hash().'"'],['state'=>$i->snapshot(),'etag'=>'"'.$i->hash().'"'],true,true));
        $m=$r['macro'];$w=$r['social_economy']['wage_floor_regime'];
        ck($m['real_gdp']===$m['consumption']+$m['npish_consumption']+$m['investment']+$m['government_consumption']+$m['exports']-$m['imports']+$m['statistical_discrepancy'],'GDP identity');
        ck($r['treasury']['cash']===$r['closing_balance']&&!$v['regime_changed'],'Treasury and continuity');
        ck(($k==='adopted'&&$day>=$effective)===($w['mode']==='state_validated_branches'),'No premature or rejected implementation');
        $last[$k]=['wage_mode'=>$w['mode'],'wage_floor_minor'=>$r['social_economy']['monthly_net_floor_minor'],'branch_minima'=>$w['branch_minima'],'gdp'=>$m['real_gdp'],'revenue'=>$r['revenue'],'expense'=>$r['expense'],'debt'=>$r['treasury']['debt'],'workers_pressure'=>$r['pressure']['workers'],'approval'=>$v['approval'],'trust'=>$v['trust'],'social_partners'=>$v['social_partners'],'civil_mobilisation'=>$v['civil_mobilisation']];
    }
    ck($last['control']===$last['rejected'],'Rejected proposal must not create domestic effects');
    if($day<$effective)ck($last['control']===$last['adopted'],'No pre-effective effect');
    else foreach($last['adopted'] as $key=>$val)if($val!==$last['control'][$key])$diff[$key]=($diff[$key]??0)+1;
    if($n%30===0||$day===$effective||$n===365)$timeline[$day]=$last;
}
foreach($arms as $k=>$s){$copy=$make();$copy->restore($s->snapshot(),$s->hash());ck($copy->hash()===$s->hash(),'Domestic replay '.$k);ck(PublicOpinion::restore($o[$k]->snapshot())->hash()===$o[$k]->hash(),'Opinion replay '.$k);}
ck(isset($diff['branch_minima']),'Branch mechanism must actually react');
echo json_encode(['scope'=>'one mapped fictional proxy, not whole programme','days'=>365,'arms'=>array_keys($arms),'days_with_differences'=>$diff,'no_difference'=>array_values(array_diff(array_keys($last['control']),array_keys($diff))),'timeline'=>$timeline,'unconnected_domains'=>['international','security','military'],'full_programme_certified'=>false],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
