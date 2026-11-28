<?php
declare(strict_types=1);

require __DIR__.'/../games/world-politics/src/InstitutionalRulebook.php';
require __DIR__.'/../games/world-politics/src/CountryCatalog.php';
require __DIR__.'/../games/world-politics/src/InstitutionalSimulation.php';

use Aeternum\WorldPolitics\{CountryCatalog,InstitutionalRulebook,InstitutionalSimulation};

function wp5(bool $condition,string $message):void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS WP05: $message\n";
}
function wp5reject(callable $callback,string $message):void {
    try { $callback(); }
    catch (\DomainException|\InvalidArgumentException $e) {
        wp5(true,$message);return;
    }
    throw new RuntimeException('Expected rejection: '.$message);
}
wp5(count(CountryCatalog::EU_2026)===27 && count(array_unique(CountryCatalog::EU_2026))===27,'27 distinct EU member codes');
wp5(!in_array('CH',CountryCatalog::EU_2026,true) && in_array('GB',CountryCatalog::STRATEGIC_STARTER,true),'Swiss separate; UK strategic and not EU');
$source='https://www.un.org/about-us/member-states';
$records=[];
foreach(['FR'=>'France','DE'=>'Germany','US'=>'United States','CH'=>'Switzerland','CN'=>'China','BR'=>'Brazil','JP'=>'Japan','GB'=>'United Kingdom','ZA'=>'South Africa'] as $code=>$name) {
    $records[]=['iso2'=>$code,'name'=>$name,'un_member'=>true,'as_of'=>'2026-11-24','source'=>$source];
}
$catalog=new CountryCatalog($records);
wp5(count($catalog->all())===9,'subset source import does not fabricate absent countries');
wp5($catalog->country('FR')['institution_rules_ready'] && $catalog->country('DE')['institution_rules_ready'] && !$catalog->country('FR')['human_play_ready'],'FR and DE are eligible and rule-backed');
wp5($catalog->country('US')['institution_rules_ready'] && $catalog->country('CN')['eligible_for_human_play'] && !$catalog->country('US')['human_play_ready'],'major-power selection is configurable');
wp5(!$catalog->country('CH')['institution_rules_ready'] && $catalog->country('CH')['eligible_for_human_play'],'Switzerland is mandatory target but rules not yet implemented');
wp5(!$catalog->country('BR')['human_play_ready'],'do not claim a playable legal simulation before rules exist');
wp5($catalog->unMemberCount()===9,'real count reflects only imported records');
wp5reject(fn()=> $catalog->assertGlobalCoverage(),'global 193-state gate rejects incomplete source import');
wp5reject(fn()=> $catalog->country('PL'),'missing country cannot materialize from eligibility list');
wp5reject(fn()=> new CountryCatalog([$records[0],$records[0]]),'duplicate imported country rejected');
wp5reject(fn()=> new CountryCatalog($records,['CH']),'duplicated mandatory eligibility rejected');
wp5reject(fn()=> InstitutionalRulebook::forCountry('CH'),'country without legal rules fails closed');

$fr=new InstitutionalSimulation('scenario-fr','FR','2026-11-24');
wp5reject(fn()=> $fr->decide('president','submit_bill',['title'=>'Budget fictif'],'bill1'),'French president cannot directly introduce a government bill');
$bill=$fr->decide('prime_minister','submit_bill',['title'=>'Budget fictif'],'bill1');
wp5($bill['status']==='filed' && $fr->snapshot()['bills']['bill1']['status']==='filed','French PM submits bill without instant passage');
wp5reject(fn()=> $fr->decide('president','dissolve_lower_house',[],'diss1'),'French consultations are mandatory');
wp5reject(fn()=> $fr->decide('president','dissolve_lower_house',[],'diss1'),'client boolean is not evidence of consultation');
foreach(['prime_minister','assembly_speaker','senate_speaker'] as $i=>$office) {
    $fr->decide($office,'record_consultation',[],'consult'.($i+1));
}
$diss=$fr->decide('president','dissolve_lower_house',[],'diss1');
wp5($diss['election_earliest']==='2026-12-14' && $diss['election_deadline']==='2027-01-03','article 12 election window 20 to 40 days');
wp5($fr->snapshot()['legislature']==='dissolved','lower house dissolved but election not automatically invented');
wp5reject(fn()=> $fr->decide('president','hold_election',[],'election1'),'president cannot independently record election');
wp5reject(fn()=> $fr->decide('president','cancel_elections',[],'cancel1'),'unconstitutional cancellation is not a normal presidential power');
wp5reject(fn()=> $fr->decide('election_authority','hold_election',[],'election1'),'election cannot be recorded before window');
$day7=$fr->advanceTo('2026-12-01');
wp5(count($day7['processed'])===1 && $fr->snapshot()['bills']['bill1']['status']==='debate_ready','abstract parliamentary debate readiness is deferred');
$fr->advanceTo('2026-12-15');
$election=$fr->decide('election_authority','hold_election',[],'election1');
wp5($election['status']==='voting_recorded_results_pending','only authority records polling without fabricated results');
wp5($fr->snapshot()['legislature']==='sitting','election reopens institutional legislative session');
foreach(['prime_minister','assembly_speaker','senate_speaker'] as $i=>$office) {
    $fr->decide($office,'record_consultation',[],'reconsult'.($i+1));
}
wp5reject(fn()=> $fr->decide('president','dissolve_lower_house',[],'diss2'),'repeat dissolution restricted for one year after the election');
$fr->advanceTo('2027-01-04');
wp5($fr->snapshot()['constitutional_breaches']===0,'a held election prevents deadline breach');

$replay=new InstitutionalSimulation('scenario-fr','FR','2026-11-24');
$replay->decide('prime_minister','submit_bill',['title'=>'Budget fictif'],'bill1');
foreach(['prime_minister','assembly_speaker','senate_speaker'] as $i=>$office) {
    $replay->decide($office,'record_consultation',[],'consult'.($i+1));
}
$replay->decide('president','dissolve_lower_house',[],'diss1');
$replay->advanceTo('2026-12-01');
$replay->advanceTo('2026-12-15');
$replay->decide('election_authority','hold_election',[],'election1');
foreach(['prime_minister','assembly_speaker','senate_speaker'] as $i=>$office) {
    $replay->decide($office,'record_consultation',[],'reconsult'.($i+1));
}
$replay->advanceTo('2027-01-04');
wp5($fr->hash()===$replay->hash(),'same commands and game dates produce same deterministic snapshot hash');
wp5(InstitutionalSimulation::restore($fr->snapshot())->hash()===$fr->hash(),'trusted rule-pinned aggregate can be restored');
wp5reject(fn()=> $replay->advanceTo('2026-12-31'),'simulation clock cannot move backwards');
$invalid=$fr->snapshot();
$invalid['ruleset']='arbitrary-unpinned-version';
wp5reject(fn()=>InstitutionalSimulation::restore($invalid),'unapproved constitutional ruleset rejected');

$crisis=new InstitutionalSimulation('crisis-fr','FR','2026-11-24');
foreach(['prime_minister','assembly_speaker','senate_speaker'] as $i=>$office) {
    $crisis->decide($office,'record_consultation',[],'crconsult'.($i+1));
}
$crisis->decide('president','dissolve_lower_house',[],'crisis1');
$crisis->advanceTo('2027-01-04');
wp5($crisis->snapshot()['election']['status']==='constitutional_deadline_missed'
  && $crisis->snapshot()['constitutional_breaches']===1,'missed legal election deadline becomes documented crisis, not lawful cancellation');

$de=new InstitutionalSimulation('scenario-de','DE','2026-11-24');
wp5($de->snapshot()['ruleset']==='de-gg-wp05-0.2','Germany has separate constitutional ruleset');
wp5reject(fn()=> $de->decide('federal_president','dissolve_lower_house',[],'diss1'),'German president cannot use French dissolution power');
wp5reject(fn()=> $de->decide('federal_chancellor','submit_bill',['title'=>'Test'],'law1'),'German Chancellor does not bypass federal cabinet introduction process');
$de->decide('federal_government','submit_bill',['title'=>'Projet gouvernemental'],'law2');
wp5($de->snapshot()['bills']['law2']['status']==='filed','Germany federal government can initiate bill');
$us=new InstitutionalSimulation('scenario-us','US','2026-11-24');
wp5reject(fn()=> $us->decide('president','dissolve_lower_house',[],'diss1'),'US president has no congressional dissolution power');
wp5reject(fn()=> $us->decide('president','submit_bill',['title'=>'Presidential decree'],'law1'),'US president cannot file a congressional bill as legislator');
$us->decide('member_of_congress','submit_bill',['title'=>'Congressional legislation'],'law2');
wp5($us->snapshot()['bills']['law2']['initiated_by_role']==='member_of_congress','US Congress alone originates this simplified legislative action');

echo "WP05 country-specific institutional domain tests passed.\n";


// WP130 Germany: separate federal supplementary bill, trusted evidence,
// conservative no-mediation route, no general-government accounting effect.
$deBudget=new InstitutionalSimulation('de-budget-fixture','DE','2027-05-14');
$deBudget->enableAccountability('initial-government',['bundestag'=>100]);
$deBudget->enableGermanFederalBudget();
$draft=['fiscal_year'=>2027,'receipts_delta_cents'=>100000,'expense_delta_cents'=>300000,'financing_delta_cents'=>200000];
wp5reject(fn()=>$deBudget->legislation('scenario_bill_author','legislation_draft',$draft,'de-budget-invalid'),'German federal government role required');
wp5reject(fn()=>$deBudget->legislation('federal_government','legislation_draft',array_replace($draft,['financing_delta_cents'=>0]),'de-budget-unbalanced'),'German federal financing balance checked');
$r=$deBudget->legislation('federal_government','legislation_draft',$draft,'de-budget-first');
wp5($r['bill']['status']==='filed'&&!$r['policy_authorized']&&$r['bill']['comment_until']==='2027-06-04','German simultaneous filing and consultation interval');
$e=['world_id'=>'de-budget-fixture','country'=>'DE','bill_id'=>'de-budget-first','day'=>'2027-05-14','evidence_id'=>'vote-first','kind'=>'bundestag_vote','yes'=>55,'no'=>35,'abstain'=>5,'absent'=>5];
wp5reject(fn()=>$deBudget->legislation('legislation_clerk','legislation_evidence',$e,'cmd-early'),'German early final vote rejected');
$deBudget->advanceTo('2027-06-04');
$e['day']='2027-06-04';
wp5reject(fn()=>$deBudget->legislation('federal_government','legislation_evidence',$e,'cmd-own-vote'),'German government cannot certify its own vote');
$r=$deBudget->legislation('legislation_clerk','legislation_evidence',$e,'cmd-vote');
wp5($r['bill']['status']==='bundestag_passed'&&$r['bill']['mediation_until']==='2027-06-25','German Bundestag majority and mediation window');
$noM=['world_id'=>'de-budget-fixture','country'=>'DE','bill_id'=>'de-budget-first','day'=>'2027-06-04','evidence_id'=>'mediation-clear','kind'=>'bundesrat_no_mediation'];
wp5reject(fn()=>$deBudget->legislation('legislation_clerk','legislation_evidence',$noM,'cmd-early-clear'),'German no mediation cannot be certified prematurely');
$blocked=InstitutionalSimulation::restore($deBudget->snapshot());
$blocked->legislation('legislation_clerk','legislation_evidence',array_replace($noM,['kind'=>'bundesrat_mediation_requested','evidence_id'=>'mediation-request']),'cmd-block');
wp5($blocked->snapshot()['german_federal_budget']['bills']['de-budget-first']['status']==='mediation_required','German mediation blocks simplified route');
$deBudget->advanceTo('2027-06-26');$noM['day']='2027-06-26';
$deBudget->legislation('legislation_clerk','legislation_evidence',$noM,'cmd-clear');
$pub=['world_id'=>'de-budget-fixture','country'=>'DE','bill_id'=>'de-budget-first','day'=>'2027-06-26','evidence_id'=>'publish-first','kind'=>'promulgation','publication_ref'=>'fictional-gazette-one','fiscal_constraints_reviewed'=>true];
wp5reject(fn()=>$deBudget->legislation('legislation_clerk','legislation_evidence',array_replace($pub,['fiscal_constraints_reviewed'=>false]),'cmd-no-review'),'German fiscal constraints evidence required');
$r=$deBudget->legislation('legislation_clerk','legislation_evidence',$pub,'cmd-publish');
wp5($r['bill']['status']==='promulgated'&&$r['bill']['effective_on']==='2027-06-27'&&!$r['bill']['financial_effect'],'German promulgated simulated instrument does not book general-government amounts');
wp5(InstitutionalSimulation::restore($deBudget->snapshot())->hash()===$deBudget->hash(),'German federal bill exact replay');
$tamper=$deBudget->snapshot();$tamper['german_federal_budget']['bills']['de-budget-first']['expense_delta_cents']++;
wp5reject(fn()=>InstitutionalSimulation::restore($tamper),'German federal bill rejects altered derived state');


$ballotClass=\Aeternum\WorldPolitics\GermanBudgetBallot::class;
$scaledSeats=$ballotClass::scale($ballotClass::HISTORICAL,100);
wp5(array_sum($ballotClass::HISTORICAL)===630&&array_sum($scaledSeats)===100,'German historical election seat normalization');
$electorate=['seats'=>$scaledSeats,'support'=>['cdu','csu','spd'],'source_day'=>'2025-02-23'];
$votes=$ballotClass::votes('de-budget-fixture','de-budget-first',$electorate);
wp5(array_sum($votes)===100&&$votes===$ballotClass::votes('de-budget-fixture','de-budget-first',$electorate),'German simulated ballots deterministic and seat-conserving');
$draftState=$deBudget->snapshot();$draftState['electoral']=['status'=>'scheduled'];$draftState['foreign_recurring']=['archive'=>[]];
wp5($ballotClass::electorate($draftState)['kind']==='historical_opening_scenario','German opening historical fixture classification');
$draftState['accountability']['status']='caretaker';
wp5($ballotClass::electorate($draftState)===null,'German no automatic vote under caretaker status');


// WP130 complete restricted federal route: weighted Länder, independent
// objection majority, conservative fiscal gate and normalized allocation.
$completion=\Aeternum\WorldPolitics\GermanBudgetCompletion::class;
$gbClass=\Aeternum\WorldPolitics\GermanFederalBudget::class;
wp5(array_sum($completion::LAND_VOTES)===69&&count($completion::LAND_VOTES)===16,'German Bundesrat weighted state roster');
$full=new $gbClass('de-full-fixture','2027-05-14',100,$gbClass::COMPLETE);
$p=['fiscal_year'=>2027,'receipts_delta_cents'=>49098000000,'expense_delta_cents'=>49098000000,'financing_delta_cents'=>0];
$full->draft('federal_government','budget-full',$p);
$full->advance('2027-06-04');
$base=['world_id'=>'de-full-fixture','country'=>'DE','bill_id'=>'budget-full'];
$cert=static fn($kind,$day,$id,$extra=[])=>$base+['kind'=>$kind,'day'=>$day,'evidence_id'=>$id]+$extra;
$full->certify('legislation_clerk',$cert('bundestag_vote','2027-06-04','v1',['yes'=>60,'no'=>35,'abstain'=>5,'absent'=>0]));
$full->advance('2027-06-25');
$land=array_fill_keys(array_keys($completion::LAND_VOTES),'yes');
$full->certify('legislation_clerk',$cert('bundesrat_mediation_ballot','2027-06-25','m1',['land_votes'=>$land]));
$full->advance('2027-07-02');$full->certify('legislation_clerk',$cert('mediation_closed_no_amendment','2027-07-02','m2'));
$full->advance('2027-07-17');$full->certify('legislation_clerk',$cert('bundesrat_objection_ballot','2027-07-17','o1',['land_votes'=>$land]));
$blocked=$gbClass::restore($full->snapshot());
$blocked->certify('legislation_clerk',$cert('bundestag_override','2027-07-17','o2',['yes'=>60,'no'=>40,'abstain'=>0,'absent'=>0]));
wp5($blocked->snapshot()['bills']['budget-full']['status']==='rejected','German two thirds objection not overridden by simple majority');
$full->certify('legislation_clerk',$cert('bundestag_override','2027-07-17','o2',['yes'=>70,'no'=>30,'abstain'=>0,'absent'=>0]));
$full->advance('2027-07-18');$full->certify('legislation_clerk',$cert('promulgation','2027-07-18','p1',['publication_ref'=>'sim-gazette-full','fiscal_constraints_reviewed'=>true]));
wp5($gbClass::restore($full->snapshot())->snapshot()===$full->snapshot(),'German extended route exact replay');
$sum=0;$date=new DateTimeImmutable('2027-07-19');while($date->format('Y')==='2027'){
    $b=$completion::bridge($full->snapshot(),$date->format('Y-m-d'));$sum+=$b['primary_due'];
    wp5($b['other_received']===$b['primary_due'],'German balanced daily bridge');
    $date=$date->modify('+1 day');
}
wp5($sum===100000&&$completion::bridge($full->snapshot(),'2028-01-01')['primary_due']===0,'German exact allocation and fiscal year cutoff');
$full->advance('2027-07-19');$auth=$completion::authorized($full->snapshot());
wp5($auth['expense_cents']===$completion::EXPENSE_CENTS+$p['expense_delta_cents']&&$auth['net_credit_cents']===$completion::CREDIT_CENTS,'German federal authorization separate from cash');
$unsafe=array_replace($full->snapshot()['bills']['budget-full'],['financing_delta_cents'=>1]);
wp5(!$completion::fiscalReview($unsafe,[],'2027-07-19'),'German increased credit blocked without full review');
