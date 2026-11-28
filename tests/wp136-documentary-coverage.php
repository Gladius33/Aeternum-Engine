<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/CampaignCandidate.php';
require_once __DIR__.'/../games/world-politics/src/FrenchV1Release.php';
require_once __DIR__.'/../games/world-politics/src/CareerInstitutionLedger.php';
require_once __DIR__.'/../games/world-politics/src/CampaignLifecycle.php';
use Aeternum\WorldPolitics\{FrenchMovementDocumentReview as R,CampaignCandidate as C,FrenchV1Release as V,CareerInstitutionLedger as L,CampaignLifecycle as CL};
function ck136(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function no136(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException('Unexpected authorization');}
$r=R::report();ck136($r['points_indexed']===50&&$r['fully_implemented_points']===0&&!$r['candidate_admission_granted'],'Coverage cannot authorize admission');
$a=$r['accession_context'];
ck136($a['crisis_grants_office']===false&&$a['tactical_path_modelled']===true&&$a['concord_grants_office_in_open_window']===true
    &&$a['certified_election_required_for_public_career']===false&&$a['career_rank_affected']===false
    &&$a['unconstitutional_rupture_scored']===false&&$a['path']==='fr-concord-accession-v1'&&$a['concord_days_for_office']===90
    &&$a['manifesto_legitimacy_points']===[10,11,12]&&count($a['published_claims'])===4
    &&$a['published_claims'][3]['id']==='concord-not-election','Concord path is playable; crisis and rupture grant neither office nor career rank');
ck136(C::options()['movement_document_review']===$r&&!V::candidateAllowed('campaign2027-yvan-benedetti-v3-public'),'Read-only public evidence and unchanged gate');
$world='world-documentary-audit';$day='2027-05-14';
$s=L::initial($world,'FR','career',$day);
$s['careers']['fictional-a']=['admitted_on'=>$day];$s['careers']['fictional-b']=['admitted_on'=>$day];
$p=['ballot'=>['registered'=>1000,'first'=>['votes'=>['fictional-a'=>550,'fictional-b'=>400],'blank_invalid'=>20],'second'=>null],'first_round_day'=>$day,'second_round_day'=>$day];
$e=['actor'=>'career-election-clerk','day'=>$day,'payload'=>$p,'evidence_sha'=>L::digest(['kind'=>'fictional-presidential-ballot-v1','world'=>$world,'day'=>$day,'payload'=>$p])];
$t=L::ballotTransition($s,$e);ck136($t['grants'][0]['career']==='fictional-a','Certified election determines mandate, not narrative');
no136(fn()=>L::ballotTransition($s,array_replace($e,['actor'=>'unverified-player'])));
$p2=$p;$p2['ballot']['first']['votes']=['fictional-a'=>475,'fictional-b'=>475];$p2['ballot']['second']=['votes'=>['fictional-a'=>475,'fictional-b'=>475],'blank_invalid'=>20];
$e2=array_replace($e,['payload'=>$p2,'evidence_sha'=>L::digest(['kind'=>'fictional-presidential-ballot-v1','world'=>$world,'day'=>$day,'payload'=>$p2])]);
no136(fn()=>L::ballotTransition($s,$e2));
$c=CL::initial($world,$day);
$c=CL::advance($c,'2027-05-15',CL::event($world,'2027-05-15','crisis-audit','constitutional_crisis_opened'));
ck136($c['constitutional_status']==='disputed'&&!$c['regime_changed']&&$c['office_retained'],'Crisis is not accession');
$c=CL::advance($c,'2027-05-16',CL::event($world,'2027-05-16','failure-audit','revolution_attempted'));
$c=CL::advance($c,'2027-05-17',CL::event($world,'2027-05-17','failure-outcome','revolution_failed'));
ck136(!$c['regime_changed']&&$c['office_retained'],'Failed rupture changes no mandate');
$c=CL::advance($c,'2027-05-18',CL::event($world,'2027-05-18','resolve-audit','constitutional_crisis_resolved'));
ck136($c['constitutional_status']==='continuity','Independent scenario outcome restores continuity');
echo "PASS 50 documentary points, admission separation, certified electoral and crisis outcomes\n";
