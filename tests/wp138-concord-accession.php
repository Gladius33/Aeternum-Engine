<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/FrenchConcordAccession.php';
use Aeternum\WorldPolitics\FrenchConcordAccession as A;
function ck138(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function no138(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException('Unexpected authorization');}
$c=A::contract();
ck138($c['tactical_path_modelled']&&!$c['crisis_grants_office']&&$c['concord_grants_office_in_open_window']&&!$c['certified_election_required']&&!$c['unconstitutional_rupture_scored']&&!$c['career_rank_affected']&&!$c['targets_persons']&&!$c['targets_organizations'],'Contract matches the published path and refuses a rupture command');
$p=new A('concord-actor');
$s=$p->holdDoctrine(89);
ck138($s['concord_days']===89&&$s['office']===null&&$s['legitimacy']==='doctrine'&&$s['career_rank_score']===null,'Duration before the window grants nothing');
no138(fn()=>$p->openWindow(true,true,true));
no138(fn()=>$p->openWindow(true,false,false));
no138(fn()=>$p->openWindow(false,true,false));
no138(fn()=>$p->assumeOffice());
$s=$p->openWindow(true,true,false);
ck138($s['window_open']&&$s['office']===null&&$s['legitimacy']==='window','Crisis opens the window and does not confer office');
no138(fn()=>$p->assumeOffice());
$p->holdDoctrine(1);
$s=$p->assumeOffice();
ck138($s['office']==='concord_government'&&$s['election_certified']===false&&$s['assembly_submission_required']===false&&$s['legitimacy']==='concord'&&$s['career_rank_score']===null,'Concord duration confers office without an election or a career rank');
$act=$p->regalianAct('diplomacy');
ck138($act['act']==='diplomacy'&&$act['assembly_vote']===false,'Regalian act is not submitted to an assembly');
no138(fn()=>$p->regalianAct('neutralize'));
no138(fn()=>$p->regalianAct('dissolution'));
$s=$p->shakeConcord();
ck138($s['office']===null&&$s['legitimacy']==='shaken'&&$s['rupture_scored']===false&&$s['career_rank_score']===null,'Shaken concord lapses office and scores nothing');
no138(fn()=>$p->regalianAct('army'));
no138(fn()=>$p->restoreByInitiative(false,true));
no138(fn()=>$p->restoreByInitiative(true,false));
$s=$p->restoreByInitiative(true,true);
ck138($s['office']==='concord_government'&&$s['legitimacy']==='concord'&&$s['assembly_submission_required']===false,'A restricted initiative restores concord; a general election is not the path');
echo "PASS concord accession: window, duration, regalian act, lapse, restricted restore\n";
