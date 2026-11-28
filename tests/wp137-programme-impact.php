<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/FrenchProgrammeImpactAudit.php';
require_once __DIR__.'/../games/world-politics/src/CareerInstitutionLedger.php';
use Aeternum\WorldPolitics\{FrenchProgrammeImpactAudit as A,CareerInstitutionLedger as L,WageFloorRegime as W};
function ck137(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function no137(callable $f):void{try{$f();}catch(DomainException $e){return;}throw new RuntimeException('Expected rejection');}
$world='world-impact-audit';$day='2027-07-01';
$l=L::initial($world,'FR','career',$day);
$d=['world_id'=>$world,'day'=>$day,'days'=>[],'balance'=>0,'policies'=>[]];
$e=['world_id'=>$world,'day'=>$day,'policies'=>[],'eu_trade_decisions'=>[]];
$r=A::report($l,$d,$e);
ck137(count($r['points'])===50&&count(array_unique(array_column($r['points'],'id')))===50,'All numbered points once');
$proof=$r['historical_partial_counterfactual'];
ck137($proof['run_id']==='46194324867'&&$proof['days']===365&&$proof['rejected_equals_control']&&!$proof['full_programme_certified'],'Recorded isolated successful test only');
ck137($proof['selected_files_match']===($proof['changed_or_missing_selected_files']===[])&&!$proof['all_dependencies_certified']&&!$proof['current_world_certified'],'Historical evidence cannot certify a new world');
ck137(count(array_filter($r['points'],fn($p)=>$p['historical_partial_counterfactual']!==null))===1,'Exactly one source point has partial counterfactual evidence');
ck137($r['indicators']['public_revenue']===null&&$r['indicators']['foreign_replies']===null&&$r['indicators']['cash']===0,'Unknown versus actual zero');
foreach($r['points'] as $p)ck137(!$p['effect_attributed_to_point']&&!$p['programme_fully_implemented']&&$p['independent_counterfactual_required'],'No attribution from shared observations');
$dip=['world_id'=>$world,'day'=>$day,'proposals'=>[
    ['from'=>'state_fr','status'=>'accepted','responded_on'=>$day],
    ['from'=>'state_fr','status'=>'pending_response','responded_on'=>null],
    ['from'=>'state_de','status'=>'accepted','responded_on'=>$day]]];
$d['days'][]=['day'=>$day,'currency'=>'EUR','revenue'=>100,'expense'=>120,'active_policies'=>[],'pressure'=>['workers'=>450,'retired'=>400],'macro'=>['real_gdp'=>1000,'unemployment_bps'=>850],
    'social_economy'=>['monthly_net_floor_minor'=>142600,'wage_floor_regime'=>['mode'=>'national_indexed']]];
$d['policies'][W::POLICY]=['proposed_on'=>'2027-06-01','authorized_on'=>null,'effective_on'=>$day,'instrument_sha'=>null];
$r=A::report($l,$d,$e,$dip);$p=array_column($r['points'],null,'id');
ck137($r['indicators']['foreign_replies']===1&&$r['indicators']['foreign_pending']===1,'Only foreign replies to France counted');
ck137($p['programme:18']['implementation_state']==='pending_legal_authorization'&&!$p['programme:18']['legal_authorization_observed'],'Proposal is not enactment');
ck137($p['programme:3']['rights_review_required']&&$p['programme:11']['rights_review_required']&&$p['manifesto:11']['rights_review_required'],'Rights-sensitive points reviewed without execution');
$d['days'][0]['active_policies']=[W::POLICY];
no137(fn()=>A::report($l,$d,$e,$dip));
$d['policies'][W::POLICY]['authorized_on']='2027-06-30';$d['policies'][W::POLICY]['instrument_sha']=str_repeat('a',64);
$d['days'][0]['social_economy']['wage_floor_regime']['mode']='state_validated_branches';
$r=A::report($l,$d,$e,$dip);$p=array_column($r['points'],null,'id');
ck137($p['programme:18']['implementation_state']==='partial_proxy_active'&&$p['programme:18']['legal_authorization_observed']&&!$p['programme:18']['effect_attributed_to_point'],'Authorized partial proxy only');
ck137($p['programme:22']['implementation_state']==='no_executable_mapping'&&in_array('no_operational_military_readiness_model',$p['programme:22']['limitations'],true),'Missing military outcomes explicit');
ck137($r===A::report($l,$d,$e,$dip)&&!$r['changes_world_state'],'Pure deterministic observation');
no137(fn()=>A::report($l,$d,array_replace($e,['day'=>'2027-07-02']),$dip));
no137(fn()=>A::report($l,$d,$e,array_replace($dip,['world_id'=>'world-other'])));
$old=array_replace($l,['day'=>'2027-05-14']);
$legacy=A::report($old,$d,$e,$dip,$day);
ck137($legacy['day']===$day&&$legacy['institutional_event_day']==='2027-05-14'&&$legacy['points_reported']===50,'Legacy journal date is not world clock');
$beforeAdmission=A::report($old,$d,$e,$dip,$day);
$afterAdmission=A::report($l,$d,$e,$dip,$day);
ck137($beforeAdmission['institutional_event_day']<$afterAdmission['institutional_event_day'],'Institutional event date can advance independently');
unset($beforeAdmission['institutional_event_day'],$afterAdmission['institutional_event_day']);
ck137($beforeAdmission===$afterAdmission,'Independent institutional metadata does not reset economy or indicators');
$trade=$e;
$trade['policies']=[
    ['from'=>'state_de','to'=>'state_us','status'=>'effective'],
    ['from'=>'state_fr','to'=>'state_de','status'=>'proposed'],
    ['from'=>'state_fr','to'=>'state_us','status'=>'effective'],
    ['from'=>'state_de','to'=>'state_fr','status'=>'effective']
];
ck137(A::report($l,$d,$trade,$dip,$day)['indicators']['trade_effective']===2,'Only effective restrictions involving France are counted');
$prior=array_replace($l,['day'=>'2027-06-30']);
ck137(A::report($prior,$d,$e,$dip,$day)['institutional_event_day']==='2027-06-30','Participation journal prior day supported');
no137(fn()=>A::report(array_replace($l,['day'=>'2027-07-02']),$d,$e,$dip,$day));
no137(fn()=>A::report($old,$d,$e,$dip,'2027-07-02'));
echo "PASS 50 points, legal gate, committed observations, foreign responses, explicit causal gaps and legacy clock\n";
