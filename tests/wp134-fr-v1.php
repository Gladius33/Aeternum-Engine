<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/FrenchCareerProcedures.php';
require_once __DIR__.'/../games/world-politics/src/CareerAssemblyElection.php';
use Aeternum\WorldPolitics\CareerInstitutionLedger as L;
use Aeternum\WorldPolitics\FrenchCareerProcedures as P;
use Aeternum\WorldPolitics\CareerAssemblyElection as E;
use Aeternum\WorldPolitics\FrenchCareerFinance as F;
use Aeternum\WorldPolitics\BicameralLegislation as B;
function ck134(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function event134(array $s,string $day,string $actor,array $p,string $op='fr_procedure'):array{
    $e=['world'=>$s['world'],'country'=>'FR','day'=>$day,'world_revision'=>0,'command'=>'test-'.substr(hash('sha256',L::json([$day,$actor,$p])),0,40),'actor'=>$actor,'operation'=>$op,'payload'=>$p];
    $e['evidence_sha']=P::digest($e);return $e;
}
$s=L::initial('world-fr-v1-test','FR','career','2027-05-14');$s['cabinet_autonomy']=L::CABINET_V6;
P::enable($s,event134($s,'2027-05-14','career-constitutional-clerk',['version'=>P::VERSION],'fr_v1_enable'));
foreach(['president'=>['p','president.request_dissolution','president.request_revision'],'prime-minister'=>['pm','government.coordinate','government.request_confidence','government.present_resignation'],'deputy-1'=>['dep','assembly.vote','assembly.propose'],'minister-economy'=>['min','ministry.economy.propose']] as $o=>$v){
    $id='m-'.$v[0];$s['careers'][$v[0]]=['account'=>'acct-'.$v[0]];$s['active'][$o]=$id;
    $s['mandates'][$id]=['id'=>$id,'office'=>$o,'career'=>$v[0],'generation'=>1,'start'=>'2027-05-14','expires'=>'2032-05-14','end'=>null,'interim'=>false,'powers'=>array_slice($v,1)];
}
$act=static function(array &$s,string $day,string $who,string $kind,?string $value=null):array{return P::apply($s,event134($s,$day,'acct-'.$who,['kind'=>$kind,'mandate'=>'m-'.$who,'generation'=>1,'value'=>$value]));};
$auto=static function(array &$s,string $day):void{$kind=P::due($s,$day);ck134($kind!==null,'Due event');P::apply($s,event134($s,$day,'career-constitutional-clerk',['kind'=>$kind]));};
$original=$s;
$act($s,'2027-05-14','p','request_dissolution');
try{$act($s,'2027-05-14','p','confirm_dissolution');throw new RuntimeException('Unconsulted dissolution accepted');}catch(DomainException $expected){}
$auto($s,'2027-05-15');$result=$act($s,'2027-05-15','p','confirm_dissolution');
ck134($result['close']===['deputy-1']&&$s['assembly']==='dissolved'&&E::next($s,'2027-05-15')==='2027-06-12','Early election 28 days');
ck134(E::due($s,'2027-06-12'),'Early election due');
P::election($s,'2027-06-12');ck134($s['assembly']==='active'&&E::next($s,'2027-06-13')==='2032-06-12','Calendar resets');
try{$act($s,'2027-06-13','p','request_dissolution');throw new RuntimeException('Article 12 interval ignored');}catch(DomainException $expected){}
$act($s,'2027-06-14','dep','file_censure');$m=$s['fr_v1']['motions'][$s['fr_v1']['pending_motion']];
ck134(count($m['signatories'])===58&&$m['resolve_on']==='2027-06-16','Censure signatures and delay');
$act($s,'2027-06-15','dep','vote_censure','yes');ck134(P::due($s,'2027-06-15')===null,'No premature tally');
$auto($s,'2027-06-16');$m=$s['fr_v1']['motions'][$m['id']];
ck134($m['votes_for']>=0&&$m['votes_for']<=577&&($m['status']==='adopted')===($m['votes_for']>=289),'Absolute majority');
$l=new B('world-fr-v1-test','2027-05-14');$l->enablePreciseUnits();$l->enableCareerOrdinary('career-ordinary-v2');
$b=$l->draft('ordinary-test','education-reform');
$l->certify(['world_id'=>'world-fr-v1-test','country'=>'FR','day'=>'2027-05-14','evidence_id'=>'file-ordinary','bill_id'=>'ordinary-test','kind'=>'file','procedure_certified'=>true,'data'=>['government_project'=>true,'accelerated'=>false,'joint_opposition'=>false,'filing_certified'=>true]]);
$l->advance('2027-06-27');$l->certify(['world_id'=>'world-fr-v1-test','country'=>'FR','day'=>'2027-06-27','evidence_id'=>'resolved-49','bill_id'=>'ordinary-test','kind'=>'career_49_3_result','procedure_certified'=>true,'data'=>['text_sha'=>$b['texts']['standard'],'motion_filed'=>false,'votes_for'=>0,'engaged_on'=>'2027-06-25','filed_on'=>null]]);
ck134($l->snapshot()['bills']['ordinary-test']['next_chamber']==='senate'&&B::restore($l->snapshot())->snapshot()===$l->snapshot(),'49.3 adoption replays');
$s=$original;$act($s,'2027-06-17','pm','request_revision','presidential-seven-year-referendum');
ck134($s['fr_v1']['revision']['stage']==='await_president'&&$s['constitution_rules']['next_term_years']===5,'PM proposal alone cannot amend constitution');
$act($s,'2027-06-18','p','approve_revision');ck134($s['fr_v1']['revision']['stage']==='assembly','Identical chamber route');
$s=$original;$options=F::options($s,'2027-10-01');ck134(count($options)===3,'2028 annual options');
try{$act($s,'2027-10-01','dep','file_budget',$options[0]['id']);throw new RuntimeException('Deputy impersonated PM');}catch(DomainException $expected){}
$act($s,'2027-10-01','pm','file_budget',$options[0]['id']);ck134(F::view($s,'2027-10-01')['flow']['stage']==='assembly','Budget filed');
for($i=0;$i<6;$i++){$flow=F::view($s,'2027-10-01')['flow'];if($flow===null)break;$auto($s,$flow['next_on']);}
$b=F::view($s,'2027-12-01')['bills'][0];ck134(in_array($b['status'],['published','rejected'],true),'Budget terminal');
if($b['status']==='published')ck134($b['effective_on']==='2028-01-01','No immediate appropriation');
$s=$original;
$act($s,'2027-06-17','pm','request_confidence');
ck134(P::due($s,'2027-06-19')===null,'Confidence cannot settle prematurely');
$act($s,'2027-06-18','dep','vote_confidence','yes');
try{$act($s,'2027-06-18','dep','vote_confidence','no');throw new RuntimeException('Duplicate confidence vote');}catch(DomainException $expected){}
try{$act($s,'2027-06-18','dep','file_censure');throw new RuntimeException('Concurrent responsibility proceedings');}catch(DomainException $expected){}
$auto($s,'2027-06-20');$conf=$s['fr_v1']['confidence'];
ck134(in_array($conf['status'],['approved','rejected'],true)&&($conf['status']==='approved')===($conf['result']['yes']>$conf['result']['no']),'Expressed confidence majority');
$s=$original;$res=$act($s,'2027-06-17','pm','present_resignation');
ck134($res['reason']==='resignation'&&in_array('prime-minister',$res['close'],true)&&in_array('minister-economy',$res['close'],true),'Government resignation closes cabinet');
$s=$original;$day='2027-06-17';
$rev=new \Aeternum\WorldPolitics\ConstitutionalRevision($s['world'],$day);$rp=$rev->draft('congress-test','remove-presidential-term-limit');
$cert=function(string $kind,array $data)use($rev,$s,$day){return $rev->certify(['world_id'=>$s['world'],'country'=>'FR','day'=>$day,'evidence_id'=>'test-'.substr(hash('sha256',L::json([$kind,$data])),0,32),'revision_id'=>'congress-test','kind'=>$kind,'procedure_certified'=>true,'data'=>$data]);};
$cert('file',['initiative'=>'government_project','sponsor'=>'president','prime_minister_proposal'=>true,'republican_form_preserved'=>true]);
foreach(['assembly','senate'] as $ch)$cert('chamber_vote',['chamber'=>$ch,'text_sha'=>$rp['text_sha'],'yes'=>100,'no'=>20,'abstain'=>0,'blank_invalid'=>0]);
$s['fr_v1']['revision_json']=json_encode($rev->snapshot(),JSON_THROW_ON_ERROR);
$s['fr_v1']['revision']=['id'=>'congress-test','template'=>'remove-presidential-term-limit','sponsor'=>'m-pm','stage'=>'await_referendum','next_on'=>$day,'votes'=>[]];
try{$act($s,$day,'dep','choose_congress');throw new RuntimeException('Deputy selected Congress');}catch(DomainException $expected){}
$act($s,$day,'p','choose_congress');$act($s,'2027-06-18','dep','vote_congress','yes');
$auto($s,'2027-07-17');$r=json_decode($s['fr_v1']['revision_json'],true,64,JSON_THROW_ON_ERROR)['procedures']['congress-test'];$ballot=$r['final_vote'];
ck134($r['route']==='congress'&&$ballot['threshold']===intdiv(3*$ballot['expressed']+4,5)&&$s['constitution_rules']['term_limit']===2,'Congress three fifths; no effect before publication');
if($r['status']==='adopted'){$auto($s,'2027-07-18');ck134($s['constitution_rules']['term_limit']===null,'Congress adopted text published');}
// A separate opening edition pins continuity; historical v1 journals are unchanged.
$new=L::initial('world-fr-v2-test','FR','career','2027-05-14');$new['cabinet_autonomy']=L::CABINET_V6;
P::enable($new,event134($new,'2027-05-14','career-constitutional-clerk',['version'=>P::CONTINUITY_VERSION],'fr_v1_enable'));
foreach(['careers','active','mandates'] as $k)$new[$k]=$original[$k];
foreach($new['mandates'] as &$m)$m['series']=null;unset($m);
$new['government']='in_office';
$act($new,'2027-06-17','dep','declare_support','support');
ck134(P::supportView($new,'2027-06-17')['counts']['support']===1,'Individual parliamentary declaration');
try{$act($new,'2027-06-17','pm','declare_support','support');throw new RuntimeException('Non-deputy declaration');}catch(DomainException $expected){}
$act($new,'2027-06-18','dep','declare_support','oppose');
ck134(P::supportView($new,'2027-06-18')['counts']['support']===0&&P::supportView($new,'2027-06-18')['counts']['oppose']===1,'Position replacement not double counted');
$event=event134($new,'2027-06-19','acct-pm',['kind'=>'present_resignation','mandate'=>'m-pm','generation'=>1,'value'=>null]);
$after=L::apply($new,$event);
ck134($after===L::apply($new,$event)&&$after['government']==='caretaker'&&!isset($after['active']['prime-minister'])&&!L::allows($after,'acct-pm','m-pm',1,'government.coordinate','2027-06-19'),'Caretaker replay and no outgoing legislative authority');
ck134(!P::automaticAppointmentAllowed($after,'2027-06-21')&&P::automaticAppointmentAllowed($after,'2027-06-22')&&P::supportView($after,'2027-06-19')['counts']['oppose']===0,'Bounded autonomous consultation and stale pledges excluded');
$after['active']['prime-minister']='m-new';P::endCaretaker($after);
ck134(!isset($after['fr_v1']['caretaker']),'Successor ends caretaker period');
// Five annual budget campaigns through the same career adapter. No external
// forecast or real fiscal observations are inferred from fictional bills.
$long=$original;
foreach($long['mandates'] as &$m)$m['expires']='2035-05-14';unset($m);
$published=0;
for($year=2028;$year<=2032;$year++){
    $start=($year-1).'-10-01';$options=F::options($long,$start);
    $annual=array_values(array_filter($options,fn($x)=>$x['year']===$year));
    ck134(count($annual)===3,'Annual budget catalogue '.$year);
    $act($long,$start,'pm','file_budget',$annual[0]['id']);
    for($stage=0;$stage<6;$stage++){$flow=F::view($long,$start)['flow'];if($flow===null)break;$auto($long,$flow['next_on']);}
    $b=array_values(array_filter(F::view($long,$year.'-01-01')['bills'],fn($x)=>$x['policy_id']===$annual[0]['id']))[0];
    ck134(in_array($b['status'],['published','rejected'],true),'Annual procedure terminates '.$year);
    if($b['status']==='published'){$published++;ck134($b['effective_on']===$year.'-01-01','Annual effective boundary '.$year);}
}
ck134(count(F::view($long,'2032-01-01')['bills'])===5,'Five distinct annual budget records');
echo "PASS France V2 continuity, support and five-year finance procedure ($published published)\n";
$s=L::initial('world-fr-v3-test','FR','career','2027-05-14');$s['cabinet_autonomy']=L::CABINET_V6;
P::enable($s,event134($s,'2027-05-14','career-constitutional-clerk',['version'=>P::FINANCE_VERSION],'fr_v1_enable'));
foreach(['careers','active','mandates'] as $k)$s[$k]=$original[$k];
$s['active']['minister-health']='m-health';$s['careers']['health']=['account'=>'acct-health'];
$s['mandates']['m-health']=['id'=>'m-health','office'=>'minister-health','career'=>'health','generation'=>1,'start'=>'2027-05-14','expires'=>'2032-05-14','end'=>null,'interim'=>false,'powers'=>['ministry.health.propose']];
$act($s,'2027-06-17','pm','offer_coalition','deputy-1|budget');
$offer=P::view($s,'2027-06-17')['coalition']['offers'][0];
try{$act($s,'2027-06-18','pm','accept_coalition',$offer['id']);throw new RuntimeException('PM impersonated deputy');}catch(DomainException $expected){}
$act($s,'2027-06-18','dep','accept_coalition',$offer['id']);
ck134(P::view($s,'2027-06-18')['coalition']['offers'][0]['status']==='accepted'&&P::supportView($s,'2027-06-18')['counts']['support']===1,'Bilateral support agreement');
$act($s,'2027-06-19','dep','declare_support','oppose');
ck134(P::view($s,'2027-06-19')['coalition']['offers'][0]['status']==='withdrawn','Independent deputy can withdraw support');
$act($s,'2027-06-20','pm','offer_coalition','deputy-1|employment');
$offer=P::view($s,'2027-07-05')['coalition']['offers'][0];
ck134($offer['status']==='expired','Offer expiry');
try{$act($s,'2027-07-05','dep','accept_coalition',$offer['id']);throw new RuntimeException('Expired agreement accepted');}catch(DomainException $expected){}
$day='2027-10-01';$options=F::view($s,$day);
ck134(count($options['options'])===5&&count($options['social_options'])===4,'Distinct annual and social catalogues');
try{$act($s,$day,'pm','file_budget','social-budget-2028-health-increase');throw new RuntimeException('Social bill accepted via state route');}catch(DomainException $expected){}
$act($s,$day,'pm','file_budget','budget-2028-revenue-increase');
$act($s,$day,'pm','file_social_budget','social-budget-2028-health-increase');
$law=F::law($s);$bills=array_column($law['bills'],null,'policy_id');
ck134($bills['budget-2028-revenue-increase']['parliament_deadline']==='2027-12-10'&&$bills['social-budget-2028-health-increase']['assembly_deadline']==='2027-10-21'&&$bills['social-budget-2028-health-increase']['parliament_deadline']==='2027-11-20','Distinct 40/70 and 20/50 legal clocks');
$act($s,'2027-10-02','dep','vote_social_budget','yes');
for($i=1;$i<=60;$i++){
    $date=P::shift($day,$i);for($j=0;$j<3&&P::due($s,$date)!==null;$j++)$auto($s,$date);
}
$law=F::law($s);$view=F::view($s,'2027-12-01');
ck134($view['flow']===null&&$view['social_flow']===null&&count($law['bills'])===2,'Parallel finance proceedings both settle');
foreach($law['bills'] as $bill)ck134(in_array($bill['status'],['published','rejected'],true)&&($bill['status']!=='published'||$bill['effective_on']==='2028-01-01'),'No premature fiscal effect');
require_once __DIR__.'/../games/world-politics/src/DailyLegalActivation.php';
foreach($law['bills'] as $bill){
    $policy=$bill['policy_id'];$match=\Aeternum\WorldPolitics\DailyLegalActivation::candidates(['finance'=>$law],$policy,'2028-01-01','2027-12-31');
    ck134(count($match)===($bill['status']==='published'?1:0),'Exact-date legal activation '.$policy);
    ck134(\Aeternum\WorldPolitics\DailyLegalActivation::candidates(['finance'=>$law],$policy,'2028-01-02','2027-12-31')===[],'Wrong effective date denied');
}
ck134(count(\Aeternum\WorldPolitics\FinanceBudget::expandedPolicies())===180,'Full bounded annual catalogue through 2047');
echo "PASS French V3 social finance and revenue options\n";
echo "PASS French V1 dissolution, censure, ordinary 49.3, constitutional initiative, finance procedure\n";
