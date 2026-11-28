<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/CareerParticipation.php';
require_once __DIR__.'/ResearchInstitutionTransition.php';
require_once __DIR__.'/CareerScoreContract.php';
require_once __DIR__.'/ConstitutionalRevision.php';
require_once __DIR__.'/PresidentialMandate.php';
require_once __DIR__.'/InstitutionalRulebook.php';
require_once __DIR__.'/ComparativeGovernment.php';

/** WP118–119 opt-in institutional ledger. Documentary identities never authorize acts. */
final class CareerInstitutionLedger
{
    public const VERSION='wp118-119-career-ledger-v1';
    public const SOURCE='https://www.legifrance.gouv.fr/loda/id/JORFTEXT000000571356/';
    private const MINISTRIES=['economy','education','health','justice','interior','defence','foreign_affairs'];
    public static function check(bool $ok,string $why):void{if(!$ok)throw new \DomainException('Career: '.$why);}
    public static function id(string $s):void{self::check(preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/D',$s)===1,'invalid identifier');}
    public static function fields(array $r,array $keys):void{$k=array_keys($r);sort($k);sort($keys);self::check($k===$keys,'invalid fields');}
    public static function canonical(mixed $x):mixed{
        if(is_array($x)){if(!array_is_list($x))ksort($x,SORT_STRING);foreach($x as &$v)$v=self::canonical($v);unset($v);}
        else self::check(is_string($x)||is_int($x)||is_bool($x)||$x===null,'noncanonical scalar');
        return $x;
    }
    public static function json(mixed $x):string{return json_encode(self::canonical($x),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    public static function digest(mixed $x):string{return hash('sha256',self::json($x));}
    public static function day(string $s):void{CareerScoreContract::elapsed(CareerScoreContract::START,$s);}
    public static function initial(string $world,string $country,string $mode,string $day):array{
        self::id($world);self::day($day);self::check(in_array($mode,['career','research'],true),'reviewed mode required');
        if(!InstitutionalRulebook::hasRules($country)){
            self::check($mode==='research','reviewed country required');
            require_once __DIR__.'/UniverseIdentityReference.php';
            $reference=UniverseIdentityReference::country($country);
            return ['version'=>self::VERSION,'world'=>$world,'country'=>$country,'mode'=>$mode,'state_id'=>$country,'regime'=>'unclassified_documentary_only','constitution_revision'=>1,
                'constitution_sha'=>self::digest($reference),'constitution_rules'=>['source_blob'=>$reference['source_blob'],'documentary_only'=>true],'day'=>$day,'sequence'=>0,'last_event_sha'=>str_repeat('0',64),
                'careers'=>[],'mandates'=>[],'active'=>[],'generations'=>[],'series'=>[],'assembly'=>'unknown','senate'=>'unknown','assembly_changed_on'=>$day,'government'=>'vacant','research_observation'=>null,'foreign_evidence'=>[]];
        }
        if($country!=='FR'){
            $rules=InstitutionalRulebook::forCountry($country);
            return ['version'=>self::VERSION,'world'=>$world,'country'=>$country,'mode'=>$mode,'state_id'=>$country,'regime'=>$rules['system'],'constitution_revision'=>1,
                'constitution_sha'=>self::digest($rules),'constitution_rules'=>['country_rulebook'=>$rules['version'],'source'=>$rules['policy_source'],'head_of_state'=>$rules['head_of_state'],'head_of_government'=>$rules['head_of_government']],'day'=>$day,'sequence'=>0,'last_event_sha'=>str_repeat('0',64),
                'careers'=>[],'mandates'=>[],'active'=>[],'generations'=>[],'series'=>[],'assembly'=>'active','senate'=>'not_modelled','assembly_changed_on'=>$day,'government'=>'vacant','research_observation'=>null,'foreign_evidence'=>[]];
        }
        return ['version'=>self::VERSION,'world'=>$world,'country'=>$country,'mode'=>$mode,'state_id'=>'FR','regime'=>'fr-fifth-republic','constitution_revision'=>1,
            'constitution_sha'=>self::digest(['source'=>self::SOURCE,'rules'=>'fr-career-v1']),'constitution_rules'=>['term_limit'=>2,'next_term_years'=>5,'effective_clauses'=>[]],'day'=>$day,'sequence'=>0,'last_event_sha'=>str_repeat('0',64),
            'careers'=>[],'mandates'=>[],'active'=>[],'generations'=>[],'series'=>[],'assembly'=>'active','senate'=>'active','assembly_changed_on'=>$day,
            'government'=>'vacant','research_observation'=>null];
    }
    private static function office(string $office):array{
        if($office==='president')return ['kind'=>'president','powers'=>['president.request_appointment','president.request_dissolution','president.request_revision','president.represent']];
        if($office==='prime-minister')return ['kind'=>'pm','powers'=>['government.propose_ministers','government.coordinate','government.request_confidence','government.present_resignation']];
        if(str_starts_with($office,'minister-')&&in_array(substr($office,9),self::MINISTRIES,true))return ['kind'=>'minister','powers'=>['ministry.'.substr($office,9).'.propose']];
        if(preg_match('/^deputy-([1-9][0-9]{0,2})$/D',$office,$m)&&((int)$m[1])<=577)return ['kind'=>'deputy','powers'=>['assembly.vote','assembly.propose']];
        if(preg_match('/^senator-([1-9][0-9]{0,2})$/D',$office,$m)&&((int)$m[1])<=348)return ['kind'=>'senator','powers'=>['senate.vote','senate.propose']];
        throw new \DomainException('Unknown office');
    }
    private static function compatible(string $a,string $b):bool{return $a==='minister'&&$b==='minister';}
    private static function close(array &$s,string $office,string $day,string $reason):array{
        self::check(isset($s['active'][$office]),'vacant office');$id=$s['active'][$office];$m=$s['mandates'][$id];
        self::check($m['start']<=$day&&$day<=$m['expires']&&($reason!=='expiry'||$day===$m['expires']),'invalid closure day');
        $s['mandates'][$id]['end']=$day;$s['mandates'][$id]['end_reason']=$reason;unset($s['active'][$office]);
        if($m['series']!==null){$s['series'][$m['series']]['end']=$day;$s['series'][$m['series']]['end_reason']=$reason;}
        return $m;
    }
    private static function grant(array &$s,array $g,string $day,string $reason,?array $previous,string $command):void{
        self::fields($g,['office','career','expires','interim']);self::id($g['career']);$office=$g['office'];$rule=self::office($office);
        if(isset($s['fr_v1'])&&$office==='president'){
            $expiry=\DateTimeImmutable::createFromFormat('!Y-m-d',$g['expires']);
            self::check($expiry!==false&&$expiry->format('Y-m-d')===$g['expires'],'presidential expiry date');
        }else self::day($g['expires']);
        self::check(isset($s['careers'][$g['career']])&&!isset($s['active'][$office])&&$g['expires']>$day&&is_bool($g['interim']),'grant scope');
        self::check(!$g['interim']||$office==='president','interim scope');
        if($rule['kind']==='deputy')self::check($s['assembly']==='active','assembly not active');
        if($rule['kind']==='minister')self::check(isset($s['active']['prime-minister']),'government not formed');
        foreach($s['active'] as $other=>$mid)if($s['mandates'][$mid]['career']===$g['career'])self::check(self::compatible($rule['kind'],self::office($other)['kind']),'incompatible offices');
        $generation=($s['generations'][$office]??0)+1;$s['generations'][$office]=$generation;
        $id='mandate-'.hash('sha256',self::json([$s['world'],$office,$generation,$command]));
        $series=null;$terms=0;
        if($office==='president'&&!$g['interim']){
            self::check(in_array($reason,['election','renewal','succession'],true),'presidential certification required');
            if($reason==='renewal'){
                self::check($previous!==null&&!$previous['interim']&&$previous['career']===$g['career']&&$previous['expires']===$day&&$previous['series']!==null&&($s['constitution_rules']['term_limit']===null||$previous['terms']<$s['constitution_rules']['term_limit']),'invalid presidential renewal');
                $series=$previous['series'];$terms=$previous['terms']+1;$s['series'][$series]['end']=null;$s['series'][$series]['end_reason']=null;
            }else{
                self::check($previous===null||$previous['career']!==$g['career']||$previous['interim'],'continuous term requires renewal');
                // Track consecutive terms even after an explicitly closed same-day vacancy.
                $latest=null;foreach($s['mandates'] as $old)if($old['office']==='president'&&!$old['interim']&&($latest===null||$old['generation']>$latest['generation']))$latest=$old;
                self::check($latest===null||$latest['career']!==$g['career']||$latest['end']!==$day,'same-day renewal cannot reset terms');
                $series='series-'.hash('sha256',$id);$terms=$latest!==null&&$latest['career']===$g['career']?$latest['terms']+1:1;self::check($s['constitution_rules']['term_limit']===null||$terms<=$s['constitution_rules']['term_limit'],'consecutive presidential term limit');$first=$s['careers'][$g['career']]['first_series']===null;
                $s['series'][$series]=['career'=>$g['career'],'start'=>$day,'end'=>null,'end_reason'=>null,'credit_days'=>null,'credit_verified'=>false,'first'=>$first,'rankable'=>false];
                CareerParticipation::seal($s,$series,$day);
                if($first)$s['careers'][$g['career']]['first_series']=$series;
            }
            $limit=(new \DateTimeImmutable($day))->modify('+'.$s['constitution_rules']['next_term_years'].' years')->format('Y-m-d');
            self::check($g['expires']<=$limit,'presidential term exceeds effective duration');
        }
        if($g['interim'])self::check($reason==='succession','interim requires succession evidence');
        $powers=$g['interim']?['president.represent']:$rule['powers'];
        $s['mandates'][$id]=['id'=>$id,'office'=>$office,'career'=>$g['career'],'generation'=>$generation,'start'=>$day,'expires'=>$g['expires'],'end'=>null,'end_reason'=>null,'interim'=>$g['interim'],'constitution_revision'=>$s['constitution_revision'],'powers'=>$powers,'series'=>$series,'terms'=>$terms];
        $s['active'][$office]=$id;
    }
    /** Deterministic NPC identities, never synthetic authentication accounts.
     * This event is replayable and the roster is scoped to its own world. */
    public static function autonomousRoster(array $s):array{
        self::check($s['country']==='FR'&&$s['mode']==='career','French career AI only');
        $ids=[];
        for($i=1;$i<=3;$i++)$ids[]='ai-'.substr(hash('sha256','wp119-npc-v1|'.$s['world'].'|'.$i),0,40);
        return $ids;
    }
    private static function admitAutonomousRoster(array &$s,array $e):void{
        $p=$e['payload'];self::fields($p,['careers']);
        self::check($e['actor']==='career-ai-clerk'&&$p['careers']===self::autonomousRoster($s)&&
            $e['evidence_sha']===self::digest(['kind'=>'fictional-ai-roster-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'AI roster evidence');
        foreach($p['careers'] as $id){
            self::check(!isset($s['careers'][$id]),'AI roster already admitted');
            foreach($s['careers'] as $c)self::check($c['character']!==$id,'AI identity collision');
            $s['careers'][$id]=['account'=>null,'character'=>$id,'admitted_on'=>$e['day'],'mode'=>$e['day']===CareerScoreContract::START?'opening':'late_takeover','first_series'=>null,'controller'=>'ai'];
        }
    }
    /** Frozen documentary identities; simulated acts are not real statements,
     * a confirmed candidacy or a prediction. Never invent an AI person. */
    public static function realAutonomousRoster(array $s):array{
        self::check($s['mode']==='career'&&InstitutionalRulebook::hasRules($s['country']),'documented AI roster only');
        if($s['country']!=='FR'){
            $r=json_decode(file_get_contents(__DIR__.'/../data/wp119-real-comparative-roster-v1.json'),true,32,JSON_THROW_ON_ERROR);
            self::check($r['version']==='wp119-real-comparative-roster-v1'&&$r['source_git_blob']==='3fab407ba4ac1bf8097baf03b93082ceb3336ab5','comparative roster edition');
            $rows=$r['countries'][$s['country']]??[];$out=[];
            foreach($rows as $p){self::id($p['id']);self::check(!isset($out[$p['id']])&&str_starts_with($p['source'],'https://')&&$p['name']!==''&&$p['programme_complete']===false,'comparative documentary identity');$out[$p['id']]=$p;}
            self::check(count($out)>=2,'missing comparative identity roster');return $out;
        }
        $r=json_decode(file_get_contents(__DIR__.'/../data/wp119-real-fr-roster-v1.json'),true,32,JSON_THROW_ON_ERROR);
        self::check($r['version']==='wp119-real-fr-roster-v1'&&$r['country']==='FR'&&$r['final_ballot_verified']===false,'roster edition');
        $out=[];foreach($r['people'] as $p){self::id($p['id']);self::check(!isset($out[$p['id']])&&str_starts_with($p['source'],'https://')&&$p['name']!=='','documentary identity');$out[$p['id']]=$p;}
        self::check(count($out)===22,'frozen roster count');return $out;
    }
    private static function admitRealAutonomousRoster(array &$s,array $e):void{
        $p=$e['payload'];self::fields($p,['people']);
        self::check($e['actor']==='career-ai-clerk'&&self::json($p['people'])===self::json(self::realAutonomousRoster($s))&&
            $e['evidence_sha']===self::digest(['kind'=>'real-ai-roster-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'documented roster evidence');
        foreach($p['people'] as $id=>$person){
            self::check(!isset($s['careers'][$id]),'real identity already admitted');
            foreach($s['careers'] as $c)self::check($c['character']!==$id,'identity collision');
            $s['careers'][$id]=['account'=>null,'character'=>$id,'admitted_on'=>$e['day'],'mode'=>$e['day']===CareerScoreContract::START?'opening':'late_takeover','first_series'=>null,'controller'=>'ai','person_reference'=>$person['person_reference'],'identity'=>$person];
        }
    }
    private static function admitFrenchSupplement(array &$s,array $e):void{
        require_once __DIR__.'/FrenchPoliticalDirectory.php';
        $p=$e['payload'];self::fields($p,['people']);
        self::check($s['country']==='FR'&&$s['mode']==='career'&&$e['actor']==='career-ai-clerk'&&$e['day']===CareerScoreContract::START
            &&!isset($s['fr_supplementary_roster_version'])&&self::json($p['people'])===self::json(FrenchPoliticalDirectory::runtimeSupplementV1())
            &&$e['evidence_sha']===self::digest(['kind'=>'fr-supplement-roster-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'supplementary roster evidence');
        foreach($p['people'] as $id=>$person){
            self::id($id);self::id($person['person_reference']);self::check(!isset($s['careers'][$id]),'duplicate French supplementary identity');
            foreach($s['careers'] as $c)self::check($c['character']!==$id&&($c['identity']['name']??null)!==$person['name'],'supplementary identity collision');
            $s['careers'][$id]=['account'=>null,'character'=>$id,'admitted_on'=>$e['day'],'mode'=>'opening','first_series'=>null,'controller'=>'ai','person_reference'=>$person['person_reference'],'identity'=>$person];
        }
        $s['fr_supplementary_roster_version']='fr-supplement-roster-v1';
    }
    private static function pinFrenchProgrammes(array &$s,array $e):void{
        require_once __DIR__.'/CampaignCandidate.php';
        $p=$e['payload'];self::fields($p,['editions']);
        self::check($s['country']==='FR'&&$s['mode']==='career'&&$e['actor']==='career-ai-clerk'&&$e['day']===CareerScoreContract::START
            &&isset($s['fr_supplementary_roster_version'])&&!isset($s['fr_programme_pin_version'])
            &&$e['evidence_sha']===self::digest(['kind'=>'fr-programme-pins-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'French programme pin evidence');
        $real=array_filter($s['careers'],fn($c)=>isset($c['person_reference']));
        self::check(is_array($p['editions'])&&count($real)===36&&count($p['editions'])===36,'programme pin coverage');
        foreach($real as $id=>$career){
            $r=$p['editions'][$id]??null;
            self::check(is_array($r)&&$career['account']===null&&($career['controller']??null)==='ai','programme pin identity');
            self::fields($r,['edition','sha']);
            $v=CampaignCandidate::editionEvidence($r['edition']);
            self::check($v!==null&&($v['base']??null)===$career['person_reference']&&($v['provisional']??false)===true
                &&hash_equals($v['document_sha256'],$r['sha']),'programme pin edition mismatch');
            $s['careers'][$id]['programme_edition']=$r['edition'];
            $s['careers'][$id]['programme_sha']=$r['sha'];
        }
        $s['fr_programme_pin_version']='fr-programme-pins-v1';
    }
    private static function ballotCapacity(array $s):int{return ($s['fr_supplementary_roster_version']??null)==='fr-supplement-roster-v1'?48:30;}
    private static function admitPartyAutonomousRoster(array &$s,array $e):void{
        require_once __DIR__.'/DocumentaryForeignBallot.php';
        $p=$e['payload'];self::fields($p,['people']);
        self::check($s['country']!=='FR'&&$s['mode']==='career'&&$e['actor']==='career-ai-clerk'&&$e['day']===CareerScoreContract::START&&
            self::json($p['people'])===self::json(DocumentaryForeignBallot::extraCareers($s['country']))&&
            $e['evidence_sha']===self::digest(['kind'=>'documentary-party-careers-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'party identity evidence');
        foreach($p['people'] as $id=>$person){
            self::id($id);self::id($person['person_reference']);self::check(!isset($s['careers'][$id]),'party identity already admitted');
            foreach($s['careers'] as $career)self::check($career['character']!==$id&&($career['identity']['name']??null)!==$person['name'],'duplicate documented person');
            $s['careers'][$id]=['account'=>null,'character'=>$id,'admitted_on'=>$e['day'],'mode'=>'opening','first_series'=>null,'controller'=>'ai','person_reference'=>$person['person_reference'],'identity'=>$person];
        }
    }
    private static function admitUsPresidentialRoster(array &$s,array $e):void{
        $p=$e['payload'];self::fields($p,['people']);
        self::check($s['country']==='US'&&$s['mode']==='career'&&$e['actor']==='career-ai-clerk'&&$e['day']===CareerScoreContract::START
            &&self::json($p['people'])===self::json(UsPresidentialElection::extraCareers())
            &&$e['evidence_sha']===self::digest(['kind'=>'us-presidential-roster-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'US documentary roster evidence');
        foreach($p['people'] as $id=>$person){
            self::id($id);self::check(!isset($s['careers'][$id]),'US identity already admitted');
            foreach($s['careers'] as $c)self::check($c['character']!==$id&&($c['identity']['name']??null)!==$person['name'],'duplicate US identity');
            $s['careers'][$id]=['account'=>null,'character'=>$id,'admitted_on'=>$e['day'],'mode'=>'opening','first_series'=>null,'controller'=>'ai','person_reference'=>$person['person_reference'],'identity'=>$person];
        }
    }
    /** A human may take the existing documented character, never create a
     * duplicate. The trusted store verifies the approved programme edition. */
    private static function claimRealCareer(array &$s,array $e):void{
        $p=$e['payload'];self::fields($p,['career','account','edition','programme_sha']);
        self::id($p['career']);self::id($p['account']);self::id($p['edition']);
        $old=$s['careers'][$p['career']]??null;
        self::check($e['actor']==='career-admission'&&$old!==null&&($old['controller']??null)==='ai'&&$old['account']===null&&isset($old['person_reference'])&&
            ($p['edition']===$old['person_reference']||str_starts_with($p['edition'],$old['person_reference'].'-v'))&&preg_match('/^[a-f0-9]{64}$/D',$p['programme_sha'])===1&&
            $e['evidence_sha']===self::digest(['kind'=>'approved-real-career-claim-v1','world'=>$s['world'],'day'=>$e['day'],'payload'=>$p]),'real career claim evidence');
        foreach($s['careers'] as $other)self::check($other['account']!==$p['account'],'account already has career');
        $s['careers'][$p['career']]['account']=$p['account'];
        $s['careers'][$p['career']]['controller']='human';
        $s['careers'][$p['career']]['claimed_on']=$e['day'];
        $s['careers'][$p['career']]['programme_edition']=$p['edition'];
        $s['careers'][$p['career']]['programme_sha']=$p['programme_sha'];
    }
    /** Reuse the WP112 fictional vacancy timing, only for an already
     * certified interim whose mandate expires on the modeled handover day.
     * No assumption is made about the cause or legal certification of vacancy. */
    private static function vacancyCalendar(array $interim):?array{
        if(!$interim['interim'])return null;
        $start=new \DateTimeImmutable($interim['start']);
        if($interim['expires']!==$start->modify('+36 days')->format('Y-m-d'))return null;
        return ['first'=>$start->modify('+21 days')->format('Y-m-d'),'second'=>$start->modify('+35 days')->format('Y-m-d'),'candidacy_lock'=>$interim['start']];
    }
    /** Deterministic fictional election fixture, not calibrated opinion or real voter data.
     * At least two admitted eligible careers are required; no fabricated human accounts. */
    public static function automaticBallot(array $s,string $day):?array{
        self::check($s['country']==='FR'&&$s['mode']==='career','French career ballot only');
        $mid=$s['active']['president']??null;$old=$mid===null?null:$s['mandates'][$mid];
        if($old===null){
            if($day!==CareerScoreContract::START)return null;
            $dates=['first'=>$day,'second'=>$day,'candidacy_lock'=>$day];
        }else{
            if($old['expires']!==$day)return null;
            $dates=$old['interim']?self::vacancyCalendar($old):FrenchElectionCalendar::presidentialPoll($day);
            if($dates===null)return null;
        }
        $occupied=[];foreach($s['active'] as $office=>$id)if($office!=='president')$occupied[$s['mandates'][$id]['career']]=true;
        $eligible=[];$outgoing=null;
        $realRoster=false;foreach($s['careers'] as $c)if(isset($c['person_reference'])){$realRoster=true;break;}
        if($old!==null&&$old['interim']){
            foreach($s['mandates'] as $m)if($m['office']==='president'&&!$m['interim']&&($outgoing===null||$m['generation']>$outgoing['generation']))$outgoing=$m;
        }
        foreach($s['careers'] as $id=>$c){
            if($realRoster&&($c['controller']??null)==='ai'&&!isset($c['person_reference']))continue;
            // Conservative vacancy fixture: the interrupted incumbent is not
            // a candidate until the reason-specific eligibility adapter exists.
            if($outgoing!==null&&$id===$outgoing['career'])continue;
            if($c['admitted_on']>$dates['candidacy_lock']||(!isset($s['fr_v1'])&&isset($occupied[$id])))continue;
            if($old!==null&&$id===$old['career']&&$s['constitution_rules']['term_limit']!==null&&$old['terms']>=$s['constitution_rules']['term_limit'])continue;
            $weight=1000+hexdec(substr(hash('sha256','wp119-synthetic-ballot-v1|'.$s['world'].'|'.$day.'|'.$id),0,4));
            if(($s['cabinet_autonomy']??null)===self::CABINET_V6){
                require_once __DIR__.'/CareerCampaignActivity.php';
                $weight=CareerCampaignActivity::adjust($s,$id,$dates['first'],$weight);
            }
            $eligible[$id]=$weight;
        }
        self::check(count($eligible)>=2&&count($eligible)<=self::ballotCapacity($s),'automatic ballot exceeds edition capacity');
        ksort($eligible,SORT_STRING);$total=array_sum($eligible);$votes=[];
        foreach($eligible as $id=>$weight)$votes[$id]=intdiv(900000*$weight,$total);
        $rank=array_keys($votes);usort($rank,fn($a,$b)=>$votes[$b]<=>$votes[$a]?:strcmp($a,$b));
        // Do not arbitrarily decide exact ties: require independent adjudication.
        $valid=array_sum($votes);$first=['votes'=>$votes,'blank_invalid'=>10000];$second=null;
        if($votes[$rank[0]]*2<=$valid){
            self::check(!isset($rank[2])||$votes[$rank[1]]!==$votes[$rank[2]],'qualification tie');
            [$a,$b]=$rank;$n=intdiv(900000*$eligible[$a],$eligible[$a]+$eligible[$b]);
            self::check($n!==450000,'runoff tie');
            $second=['votes'=>[$a=>$n,$b=>900000-$n],'blank_invalid'=>10000];
        }
        return ['ballot'=>['registered'=>1000000,'first'=>$first,'second'=>$second],'first_round_day'=>$dates['first'],'second_round_day'=>$dates['second']];
    }
    /** Recompute the national fictional ballot using the existing two-round count.
     * Only a server-side simulation evidence service can sign this operation.
     * It is not a prediction, nor a population-calibrated vote generator. */
    public static function ballotTransition(array $s,array $e):array{
        $p=$e['payload'];$day=$e['day'];self::fields($p,['ballot','first_round_day','second_round_day']);
        self::check($e['actor']==='career-election-clerk'&&$e['evidence_sha']===self::digest(['kind'=>'fictional-presidential-ballot-v1','world'=>$s['world'],'day'=>$day,'payload'=>$p]),'ballot evidence binding');
        self::day($p['first_round_day']);self::day($p['second_round_day']);
        $current=$s['active']['president']??null;$old=$current===null?null:$s['mandates'][$current];
        if($day===CareerScoreContract::START){
            self::check($old===null&&$p['first_round_day']===$day&&$p['second_round_day']===$day,'opening scenario ballot convention');
        }else{
            self::check($old!==null&&$old['expires']===$day,'election requires term expiry');
            $dates=$old['interim']?self::vacancyCalendar($old):FrenchElectionCalendar::presidentialPoll($day);
            self::check($dates!==null&&$p['first_round_day']===$dates['first']&&$p['second_round_day']===$dates['second'],'ballot dates differ from calendar');
            if($old['interim'])self::check(self::json($p)===self::json(self::automaticBallot($s,$day)),'vacancy ballot differs from certified fixture');
        }
        foreach(array_keys($p['ballot']['first']['votes']) as $id)self::check(isset($s['careers'][$id])&&$s['careers'][$id]['admitted_on']<=$p['first_round_day'],'candidate not admitted');
        $count=PresidentialMandate::countElection($p['ballot'],false,self::ballotCapacity($s));$winner=$count['first']['winner']??$count['second']['winner']??null;
        self::check(is_string($winner)&&isset($s['careers'][$winner]),'unresolved ballot');
        $reason=$old===null?'election':(!$old['interim']&&$old['career']===$winner?'renewal':'succession');
        $date=new \DateTimeImmutable($day);$year=(int)$date->format('Y')+$s['constitution_rules']['next_term_years'];$month=(int)$date->format('m');
        $first=$date->setDate($year,$month,1);$expires=$first->setDate($year,$month,min((int)$date->format('d'),(int)$first->format('t')))->format('Y-m-d');
        $close=$old===null?[]:['president'];
        if(isset($s['fr_v1'])&&$reason!=='renewal'){
            $winnerPM=false;
            foreach($s['active'] as $office=>$mid)if($office!=='president'&&$s['mandates'][$mid]['career']===$winner){$close[]=$office;if($office==='prime-minister')$winnerPM=true;}
            if($winnerPM)foreach(array_keys($s['active']) as $office)if(str_starts_with($office,'minister-'))$close[]=$office;
            $close=array_values(array_unique($close));
        }
        return ['reason'=>$reason,'close'=>$close,'grants'=>[['office'=>'president','career'=>$winner,'expires'=>$expires,'interim'=>false]]];
    }
    /** Vacancy-only cabinet continuity. Selection is a deterministic scenario
     * convention among documented, unencumbered AI careers; not evidence of
     * ideological affinity, actual willingness or a forecast of appointments.
     * Never choose a human-held career for an unsolicited nomination. */
    public const CABINET_V2='wp119-cabinet-mixed-v2';
    public const CABINET_V3='wp128-cabinet-inactivity-v3';
    public const CABINET_V4='wp127-assembly-career-v4';
    public const CABINET_V5='wp127-bicameral-career-v5';
    public const CABINET_V6='wp128-campaign-reputation-v6';
    public static function automaticCabinet(array $s,string $day):?array{
        if(in_array($s['cabinet_autonomy']??null,[self::CABINET_V2,self::CABINET_V3,self::CABINET_V4,self::CABINET_V5,self::CABINET_V6],true))return self::mixedCabinet($s,$day);
        if($s['country']!=='FR'||$s['mode']!=='career'||($s['last_automatic_cabinet_day']??null)===$day)return null;
        $pres=$s['active']['president']??null;
        if($pres===null)return null;
        $p=$s['mandates'][$pres];$pc=$s['careers'][$p['career']];
        if($p['interim']||$p['expires']<=$day||$p['start']>$day||!in_array('president.request_appointment',$p['powers'],true)||$pc['account']!==null||!isset($pc['person_reference'])||($pc['controller']??null)!=='ai')return null;
        $occupied=[];foreach($s['active'] as $mid)$occupied[$s['mandates'][$mid]['career']]=true;
        $candidates=[];
        foreach($s['careers'] as $id=>$career)if($career['account']===null&&isset($career['person_reference'])&&($career['controller']??null)==='ai'&&!isset($occupied[$id])&&$career['admitted_on']<=$day)$candidates[]=$id;
        sort($candidates,SORT_STRING);
        $pm=$s['active']['prime-minister']??null;
        if($pm===null){
            if($candidates===[])return null;
            return ['kind'=>'appoint_pm','mandate'=>$pres,'generation'=>$p['generation'],'target'=>$candidates[0],'portfolio'=>null,'proposal'=>null];
        }
        $m=$s['mandates'][$pm];$mc=$s['careers'][$m['career']];
        // Respect a human PM's exclusive right to propose ministers. Pending
        // proposals by a human are never automatically accepted here.
        if($m['expires']<=$day||$m['start']>$day||$mc['account']!==null||!isset($mc['person_reference'])||($mc['controller']??null)!=='ai'||!in_array('government.propose_ministers',$m['powers'],true))return null;
        foreach($s['appointment_proposals']??[] as $id=>$proposal){
            if($proposal['status']!=='pending'||$proposal['pm_mandate']!==$pm||!($proposal['automatic']??false))continue;
            if(isset($s['active']['minister-'.$proposal['portfolio']])||!in_array($proposal['target'],$candidates,true))continue;
            return ['kind'=>'confirm_minister','mandate'=>$pres,'generation'=>$p['generation'],'target'=>null,'portfolio'=>null,'proposal'=>$id];
        }
        if($candidates===[])return null;
        foreach(self::MINISTRIES as $portfolio){
            if(isset($s['active']['minister-'.$portfolio]))continue;
            $pending=false;
            foreach($s['appointment_proposals']??[] as $proposal)if($proposal['status']==='pending'&&$proposal['pm_mandate']===$pm&&$proposal['portfolio']===$portfolio){$pending=true;break;}
            if(!$pending)return ['kind'=>'propose_minister','mandate'=>$pm,'generation'=>$m['generation'],'target'=>$candidates[0],'portfolio'=>$portfolio,'proposal'=>null];
        }
        return null;
    }
    /** Mixed cabinet continuity: each AI exercises only its own office.
     * A human PM's explicit proposal can be confirmed by an AI president;
     * an AI PM can propose to a human president without confirming for them.
     * Vacancy-only, no unsolicited human appointments or reshuffles. */
    private static function mixedCabinet(array $s,string $day):?array{
        if($s['country']!=='FR'||$s['mode']!=='career'||($s['last_automatic_cabinet_day']??null)===$day)return null;
        $pres=$s['active']['president']??null;
        if($pres===null)return null;
        $p=$s['mandates'][$pres];
        $valid=static fn(array $m,string $ability):bool=>!$m['interim']&&$m['end']===null&&$m['start']<=$day&&$day<$m['expires']&&in_array($ability,$m['powers'],true);
        $ai=static fn(array $c):bool=>$c['account']===null&&isset($c['person_reference'])&&($c['controller']??null)==='ai';
        if(!$valid($p,'president.request_appointment'))return null;
        $fallback=in_array($s['cabinet_autonomy']??null,[self::CABINET_V3,self::CABINET_V4,self::CABINET_V5,self::CABINET_V6],true);
        $mayAct=static fn(string $id):bool=>$ai($s['careers'][$id])||
            ($fallback&&$s['careers'][$id]['account']!==null&&($s['last_human_cabinet_day'][$id]??null)!==$day);
        $presAI=$mayAct($p['career']);
        $occupied=[];foreach($s['active'] as $mid)$occupied[$s['mandates'][$mid]['career']]=true;
        $candidates=[];foreach($s['careers'] as $id=>$c)if($ai($c)&&!isset($occupied[$id])&&$c['admitted_on']<=$day)$candidates[]=$id;
        sort($candidates,SORT_STRING);
        $pm=$s['active']['prime-minister']??null;
        if($pm===null){if(isset($s['fr_v1'])){require_once __DIR__.'/FrenchCareerProcedures.php';if(!FrenchCareerProcedures::automaticAppointmentAllowed($s,$day))return null;}
            return $presAI&&$candidates!==[]?['kind'=>'appoint_pm','mandate'=>$pres,'generation'=>$p['generation'],'target'=>$candidates[0],'portfolio'=>null,'proposal'=>null]:null;}
        $m=$s['mandates'][$pm];
        if(!$valid($m,'government.propose_ministers'))return null;
        $pending=[];$reserved=[];
        foreach($s['appointment_proposals']??[] as $id=>$proposal){
            if($proposal['status']!=='pending'||$proposal['pm_mandate']!==$pm||isset($s['active']['minister-'.$proposal['portfolio']]))continue;
            if(!in_array($proposal['target'],$candidates,true))continue;
            if($presAI)return ['kind'=>'confirm_minister','mandate'=>$pres,'generation'=>$p['generation'],'target'=>null,'portfolio'=>null,'proposal'=>$id];
            $pending[$proposal['portfolio']]=true;$reserved[$proposal['target']]=true;
        }
        if(!$mayAct($m['career']))return null;
        $free=array_values(array_filter($candidates,fn($id)=>!isset($reserved[$id])));
        if($free===[])return null;
        foreach(self::MINISTRIES as $portfolio)
            if(!isset($s['active']['minister-'.$portfolio])&&!isset($pending[$portfolio]))
                return ['kind'=>'propose_minister','mandate'=>$pm,'generation'=>$m['generation'],'target'=>$free[0],'portfolio'=>$portfolio,'proposal'=>null];
        return null;
    }
    /** Institution-only cabinet decisions; the account and generation are derived from a verified session. */
    public static function cabinetTransition(array &$s,array $e):?array{
        $p=$e['payload'];self::fields($p,['kind','mandate','generation','target','portfolio','proposal']);
        $automatic=$e['operation']==='automatic_cabinet';
        $proofKind=$automatic?'automatic-cabinet-v1':'session-cabinet-act-v1';
        self::check(is_int($p['generation'])&&is_string($p['mandate'])&&is_string($p['kind'])&&$e['evidence_sha']===self::digest(['kind'=>$proofKind,'world'=>$s['world'],'day'=>$e['day'],'actor'=>$e['actor'],'payload'=>$p]),'cabinet evidence binding');
        if($automatic)self::check($e['actor']==='career-ai-clerk'&&self::json($p)===self::json(self::automaticCabinet($s,$e['day'])),'autonomous cabinet plan mismatch');
        $day=$e['day'];$kind=$p['kind'];$account=$e['actor'];$mandate=$p['mandate'];$generation=$p['generation'];
        $ability=match($kind){'appoint_pm'=>'president.request_appointment','propose_minister'=>'government.propose_ministers','confirm_minister'=>'president.request_appointment','resign_pm'=>'government.present_resignation',default=>throw new \DomainException('Unknown cabinet act')};
        if($automatic){
            $m=$s['mandates'][$mandate]??null;
            self::check($m!==null&&$m['generation']===$generation&&$m['end']===null&&($s['active'][$m['office']]??null)===$mandate&&$m['start']<=$day&&$day<$m['expires']&&in_array($ability,$m['powers'],true),'autonomous cabinet authority denied');
            $s['last_automatic_cabinet_day']=$day;
        }else{
            self::check(self::allows($s,$account,$mandate,$generation,$ability,$day),'cabinet authority denied');
            if(in_array($s['cabinet_autonomy']??null,[self::CABINET_V3,self::CABINET_V4,self::CABINET_V5,self::CABINET_V6],true))
                $s['last_human_cabinet_day'][$s['mandates'][$mandate]['career']]=$day;
        }
        $end=(new \DateTimeImmutable(CareerScoreContract::START))->modify('+'.CareerScoreContract::HORIZON.' days')->format('Y-m-d');
        if($kind==='appoint_pm'){
            self::check(is_string($p['target'])&&isset($s['careers'][$p['target']])&&$p['portfolio']===null&&$p['proposal']===null&&!isset($s['active']['prime-minister']),'PM appointment requires vacant office');
            return ['reason'=>'appointment','close'=>[],'grants'=>[['office'=>'prime-minister','career'=>$p['target'],'expires'=>$end,'interim'=>false]]];
        }
        if($kind==='resign_pm'){
            self::check($p['target']===null&&$p['portfolio']===null&&$p['proposal']===null,'resignation shape');
            $close=array_values(array_filter(array_keys($s['active']),fn($o)=>$o==='prime-minister'||str_starts_with($o,'minister-')));
            return ['reason'=>'resignation','close'=>$close,'grants'=>[]];
        }
        if($kind==='propose_minister'){
            self::check(is_string($p['target'])&&isset($s['careers'][$p['target']])&&is_string($p['portfolio'])&&in_array($p['portfolio'],self::MINISTRIES,true)&&$p['proposal']===null,'minister proposal shape');
            $id='proposal-'.hash('sha256',self::json([$s['world'],$e['actor'],$e['command']]));
            self::check(!isset($s['appointment_proposals'][$id]),'duplicate appointment proposal');
            $s['appointment_proposals'][$id]=['id'=>$id,'target'=>$p['target'],'portfolio'=>$p['portfolio'],'pm_mandate'=>$mandate,'day'=>$day,'status'=>'pending',...($automatic?['automatic'=>true]:[])];return null;
        }
        self::check($p['target']===null&&$p['portfolio']===null&&is_string($p['proposal']),'confirmation shape');
        $proposal=$s['appointment_proposals'][$p['proposal']]??null;
        self::check($proposal!==null&&$proposal['status']==='pending'&&($s['active']['prime-minister']??null)===$proposal['pm_mandate']&&$day<$s['mandates'][$proposal['pm_mandate']]['expires'],'stale or missing PM proposal');
        $office='minister-'.$proposal['portfolio'];$s['appointment_proposals'][$p['proposal']]['status']='confirmed';
        return ['reason'=>'reshuffle','close'=>isset($s['active'][$office])?[$office]:[],'grants'=>[['office'=>$office,'career'=>$proposal['target'],'expires'=>$end,'interim'=>false]]];
    }
    /** Country-specific government authority derives from the existing comparative
     * accountability journal, not the French appointment model or a role string. */
    public static function foreignGovernment(array &$s,array $e):void{
        $p=$e['payload'];self::fields($p,['government_json','expires']);
        self::check($s['country']!=='FR'&&$e['actor']==='career-comparative-clerk'&&is_string($p['government_json'])&&strlen($p['government_json'])<=1000000,'foreign government scope');
        $gov=ComparativeGovernment::restore(json_decode($p['government_json'],true,64,JSON_THROW_ON_ERROR))->snapshot();
        $day=$e['day'];$last=$gov['history'][array_key_last($gov['history'])]??null;
        $opening=$e['operation']==='foreign_opening';
        self::check($gov['world_id']===$s['world']&&$gov['country']===$s['country']&&$gov['day']===$day,'government source scope');
        if($opening){
            require_once __DIR__.'/CareerForeignWorld.php';
            $expected=CareerForeignWorld::opening($s)->snapshot()['accountability'];
            self::check($day===CareerScoreContract::START&&$s['active']===[]&&$s['foreign_evidence']===[]&&$last===null&&$gov===$expected&&$p['expires']===CareerForeignWorld::boundary($s['country']),'opening scenario evidence mismatch');
            $id='opening-scenario-v1';
        }else{
            self::check($last!==null,'government evidence required');
            $proof=$last['evidence'];$id=$proof['evidence_id'];
            self::check(substr($proof['at']??$proof['day'],0,10)===$day&&!isset($s['foreign_evidence'][$id]),'stale or reused foreign evidence');
        }
        self::check($e['evidence_sha']===self::digest(['kind'=>$opening?'comparative-opening-scenario-v1':'comparative-government-replay-v1','world'=>$s['world'],'country'=>$s['country'],'payload'=>$p]),'foreign evidence binding');
        $office=str_replace('_','-',InstitutionalRulebook::forCountry($s['country'])['head_of_government']);
        $previous=$s['active'][$office]??null;
        if($gov['status']==='in_office'){
            self::check(($opening||in_array($last['action'],['accountability_resolve','certified_electoral_formation','us_presidential_inauguration','accountability_us_succession'],true))&&isset($s['careers'][$gov['incumbent']])&&is_string($p['expires']),'certified foreign successor required');
            $usElection=($last['action']??null)==='us_presidential_inauguration';
            $usSuccession=($last['action']??null)==='accountability_us_succession';
            // The final ordinary US term may legally end after the season.
            // Event dates remain bounded by the season; only this certified
            // expiry may extend beyond it.
            if(!$usElection&&!$usSuccession)self::day($p['expires']);
            self::check($p['expires']>$day,'foreign expiry');
            if($s['country']==='US')self::check($p['expires']<=(new \DateTimeImmutable($day))->modify('+4 years')->format('Y-m-d'),'US maximum modeled term');
            if($usElection)self::check($s['country']==='US'&&$p['expires']===(new \DateTimeImmutable($day))->modify('+4 years')->format('Y-m-d'),'US elected term boundary');
            if($usSuccession)self::check($s['country']==='US'&&$p['expires']===UsPresidentialElection::termEnd($gov),'US successor inherits fixed term boundary');
            if($previous!==null){
                $same=$s['mandates'][$previous]['career']===$gov['incumbent'];
                self::check(!$same||($usElection&&$s['mandates'][$previous]['expires']===$day),'same incumbent does not create new mandate');
                self::close($s,$office,$day,$same?'renewal':'succession');
            }
            $generation=($s['generations'][$office]??0)+1;$s['generations'][$office]=$generation;
            $mandate='mandate-'.hash('sha256',self::json([$s['world'],$s['country'],$office,$generation,$e['command']]));
            $s['mandates'][$mandate]=['id'=>$mandate,'office'=>$office,'career'=>$gov['incumbent'],'generation'=>$generation,'start'=>$day,'expires'=>$p['expires'],'end'=>null,'end_reason'=>null,'interim'=>false,'constitution_revision'=>$s['constitution_revision'],'powers'=>['foreign.government.represent'],'series'=>null,'terms'=>$usElection?$last['evidence']['prior_elected_terms'][$gov['incumbent']]+1:0];
            $s['active'][$office]=$mandate;$s['government']='in_office';
        }else{
            self::check(in_array($gov['status'],['caretaker','election_pending','removed_successor_pending'],true)&&$p['expires']===null&&$previous!==null&&$s['mandates'][$previous]['career']===$gov['incumbent'],'foreign closure proof');
            self::close($s,$office,$day,'constitutional_transition');$s['government']=$gov['status'];
        }
        $s['foreign_evidence'][$id]=$e['evidence_sha'];
    }
    /** Applies only institution-certified commands, never raw player inputs. */
    public static function apply(array $s,array $e):array{
        self::fields($e,['world','country','day','world_revision','command','actor','operation','payload','evidence_sha']);
        self::id($e['command']);self::id($e['actor']);self::day($e['day']);
        self::check($e['world']===$s['world']&&$e['country']===$s['country']&&$e['day']>=$s['day']&&is_int($e['world_revision'])&&$e['world_revision']>=0&&preg_match('/^[a-f0-9]{64}$/D',$e['evidence_sha'])===1,'event scope');
        $p=$e['payload'];$day=$e['day'];$op=$e['operation'];
        if($s['country']!=='FR')self::check(in_array($op,['admit','admit_real_ai_roster','admit_party_ai_roster','admit_us_presidential_roster','foreign_opening','foreign_government','research_observe','research_transition'],true),'French powers unavailable outside France');
        if($s['mode']==='career'&&$op==='presidential_ballot'){$p=self::ballotTransition($s,$e);$op='transition';}
        if($s['mode']==='career'&&in_array($op,['cabinet_act','automatic_cabinet'],true)){$p=self::cabinetTransition($s,$e);$op=$p===null?'cabinet_proposal_recorded':'transition';}
        if($s['mode']==='research'){
            self::check(in_array($op,['research_observe','research_transition'],true),'research cannot grant mandates');
            if($op==='research_transition')ResearchInstitutionTransition::apply($s,$e);
            else{
            self::fields($p,['regime_label','assembly_status','legality']);
            self::check(in_array($p['regime_label'],['republic','monarchy','other','contested'],true)&&in_array($p['assembly_status'],['active','disrupted','suspended','restored'],true)&&in_array($p['legality'],['disputed','unverified','recognized'],true),'research categories');
            $s['research_observation']=['day'=>$day,...$p,'runtime_authority'=>false,'rankable'=>false];
            }
        }elseif(in_array($op,['participation_enable','participation_tick'],true)){
            CareerParticipation::apply($s,$e);
        }elseif($op==='admit_real_ai_roster'){
            self::admitRealAutonomousRoster($s,$e);
        }elseif($op==='admit_fr_supplement_roster'){
            self::admitFrenchSupplement($s,$e);
        }elseif($op==='pin_cabinet_autonomy'){
            self::fields($p,['version']);
            self::check($s['country']==='FR'&&$s['mode']==='career'&&$day===CareerScoreContract::START&&$e['world_revision']===0
                &&$s['active']===[]&&$s['mandates']===[]&&!isset($s['cabinet_autonomy'])&&in_array($p['version'],[self::CABINET_V2,self::CABINET_V3,self::CABINET_V4,self::CABINET_V5,self::CABINET_V6],true)
                &&$e['actor']==='career-ai-clerk'&&$e['evidence_sha']===self::digest(['kind'=>'cabinet-autonomy-pin-v1','world'=>$s['world'],'day'=>$day,'payload'=>$p]),'cabinet autonomy opening pin');
            $s['cabinet_autonomy']=$p['version'];
        }elseif($op==='fr_v1_enable'){
            require_once __DIR__.'/FrenchCareerProcedures.php';FrenchCareerProcedures::enable($s,$e);
        }elseif($op==='fr_procedure'){
            require_once __DIR__.'/FrenchCareerProcedures.php';$out=FrenchCareerProcedures::apply($s,$e);
            $outgoing=[];foreach($out['close'] as $office){$outgoing[$office]=$s['active'][$office];self::close($s,$office,$day,$out['reason']);}
            if(in_array($out['reason'],['censure','resignation'],true)){
                $s['government']='vacant';FrenchCareerProcedures::beginCaretaker($s,$outgoing,$day,$out['reason']);
            }
        }elseif($op==='campaign_activity'){
            require_once __DIR__.'/CareerCampaignActivity.php';
            CareerCampaignActivity::apply($s,$e);
        }elseif($op==='assembly_candidacy'){
            require_once __DIR__.'/CareerAssemblyElection.php';
            CareerAssemblyElection::declare($s,$e);
        }elseif($op==='assembly_election'){
            require_once __DIR__.'/CareerAssemblyElection.php';
            self::fields($p,['eligible','result']);
            self::check($e['actor']==='career-assembly-clerk'
                &&$e['evidence_sha']===CareerAssemblyElection::digest($e)
                &&self::json($p['result'])===self::json(CareerAssemblyElection::plan($s,$day,$p['eligible']))
                &&$p['result']!==null,'assembly election proof');
            foreach($p['result']['close'] as $o)self::close($s,$o,$day,'election');
            if(isset($s['fr_v1'])){require_once __DIR__.'/FrenchCareerProcedures.php';FrenchCareerProcedures::election($s,$day);}
            foreach($p['result']['grants'] as $g)self::grant($s,$g,$day,'election',null,$e['command']);
            $s['assembly_elections'][$day]=$p['result'];
        }elseif($op==='senate_candidacy'){
            require_once __DIR__.'/CareerSenateElection.php';
            CareerSenateElection::declare($s,$e);
        }elseif($op==='senate_election'){
            require_once __DIR__.'/CareerSenateElection.php';
            self::fields($p,['eligible','result']);
            self::check($e['actor']==='career-senate-clerk'&&$e['evidence_sha']===CareerSenateElection::digest($e)
                &&$p['result']!==null&&self::json($p['result'])===self::json(CareerSenateElection::plan($s,$day,$p['eligible'])),'senate election proof');
            foreach($p['result']['close'] as $o)self::close($s,$o,$day,'election');
            foreach($p['result']['grants'] as $g)self::grant($s,$g,$day,'election',null,$e['command']);
            $s['senate_elections'][$day]=$p['result'];
        }elseif($op==='parliament_resignation'){
            self::fields($p,['mandate','generation']);
            $m=$s['mandates'][$p['mandate']]??null;
            self::check($s['country']==='FR'&&$s['mode']==='career'&&in_array($s['cabinet_autonomy']??null,[self::CABINET_V5,self::CABINET_V6],true)
                &&is_string($p['mandate'])&&is_int($p['generation'])&&$m!==null
                &&in_array(self::office($m['office'])['kind'],['deputy','senator'],true)
                &&self::allows($s,$e['actor'],$p['mandate'],$p['generation'],str_starts_with($m['office'],'deputy-')?'assembly.vote':'senate.vote',$day)
                &&$e['evidence_sha']===self::digest(['kind'=>'parliament-resignation-v1','world'=>$s['world'],'day'=>$day,'actor'=>$e['actor'],'payload'=>$p]),'parliament resignation denied');
            self::close($s,$m['office'],$day,'resignation');
        }elseif($op==='ordinary_vote'){
            self::fields($p,['bill','chamber','text_sha','mandate','generation','choice']);
            self::check($s['country']==='FR'&&$s['mode']==='career'&&in_array($s['cabinet_autonomy']??null,[self::CABINET_V3,self::CABINET_V4,self::CABINET_V5,self::CABINET_V6],true)
                &&is_string($p['bill'])&&preg_match('/^cl-[a-f0-9]{48}$/D',$p['bill'])===1&&is_string($p['text_sha'])&&preg_match('/^[a-f0-9]{64}$/D',$p['text_sha'])===1
                &&in_array($p['chamber'],['assembly','senate'],true)&&is_string($p['mandate'])&&is_int($p['generation'])
                &&in_array($p['choice'],['yes','no','abstain'],true)
                &&$e['evidence_sha']===self::digest(['kind'=>'career-ordinary-vote-v1','world'=>$s['world'],'day'=>$day,'actor'=>$e['actor'],'payload'=>$p]),'ordinary vote shape');
            if(isset($s['fr_v1'])){require_once __DIR__.'/FrenchCareerProcedures.php';self::check(!FrenchCareerProcedures::blocksBill($s,$p['bill']),'Responsibility proceeding owns the bill');}
            $ability=$p['chamber']==='assembly'?'assembly.vote':'senate.vote';
            self::check($s['assembly']==='active'&&self::allows($s,$e['actor'],$p['mandate'],$p['generation'],$ability,$day),'ordinary vote authority denied');
            self::check(!isset($s['ordinary_votes'][$p['bill']][$p['mandate']]),'ordinary vote already recorded');
            $s['ordinary_votes'][$p['bill']][$p['mandate']]=['day'=>$day,...$p];
        }elseif($op==='pin_fr_programmes'){
            self::pinFrenchProgrammes($s,$e);
        }elseif($op==='admit_party_ai_roster'){
            self::admitPartyAutonomousRoster($s,$e);
        }elseif($op==='admit_us_presidential_roster'){
            self::admitUsPresidentialRoster($s,$e);
        }elseif($op==='claim_real_career'){
            self::claimRealCareer($s,$e);
        }elseif($op==='admit_ai_roster'){
            self::admitAutonomousRoster($s,$e);
        }elseif($op==='admit'){
            self::fields($p,['career','account','character','mode',...(array_key_exists('fictional_profile',$p)?['fictional_profile']:[])]);foreach(['career','account','character'] as $k)self::id($p[$k]);
            if(array_key_exists('fictional_profile',$p)){
                require_once __DIR__.'/CareerProgrammeAutonomy.php';
                self::check(is_array($p['fictional_profile'])&&self::json($p['fictional_profile'])===self::json(CareerProgrammeAutonomy::normalizeFictional($p['fictional_profile'],$s['country'])),'fictional profile not canonical');
            }
            self::check(!isset($s['careers'][$p['career']])&&in_array($p['mode'],['opening','late_takeover'],true)&&($p['mode']==='opening')===($day===CareerScoreContract::START),'admission mode');
            foreach($s['careers'] as $c)self::check($c['account']!==$p['account']&&$c['character']!==$p['character'],'duplicate career');
            $s['careers'][$p['career']]=['account'=>$p['account'],'character'=>$p['character'],'admitted_on'=>$day,'mode'=>$p['mode'],'first_series'=>null,...(isset($p['fictional_profile'])?['fictional_profile'=>$p['fictional_profile']]:[])];
        }elseif(in_array($op,['foreign_opening','foreign_government'],true)){
            self::foreignGovernment($s,$e);
        }elseif($op==='cabinet_proposal_recorded'){
            self::check(in_array($e['operation'],['cabinet_act','automatic_cabinet'],true),'invalid proposal event');
        }elseif($op==='transition'){
            self::fields($p,['reason','close','grants']);
            self::check(in_array($p['reason'],['election','renewal','succession','appointment','reshuffle','resignation','censure','expiry'],true)&&array_is_list($p['close'])&&array_is_list($p['grants'])&&count($p['close'])<=1000&&count($p['grants'])<=1000&&count($p['close'])+count($p['grants'])>0,'transition shape');
            self::check(count(array_unique($p['close']))===count($p['close']),'duplicate closure');
            $previous=[];$outgoing=[];foreach($p['close'] as $office){self::office($office);$outgoing[$office]=$s['active'][$office]??null;$previous[$office]=self::close($s,$office,$day,$p['reason']);}
            if(isset($previous['prime-minister']))foreach($s['active'] as $office=>$mid)self::check(self::office($office)['kind']!=='minister','cabinet closure incomplete');
            $grants=$p['grants'];usort($grants,fn($a,$b)=>(($a['office']==='prime-minister'?0:1)<=>($b['office']==='prime-minister'?0:1))?:strcmp($a['office'],$b['office']));
            if(in_array($p['reason'],['resignation','censure','expiry'],true))self::check($grants===[],'closure only');
            foreach($grants as $g){
                $kind=self::office($g['office'])['kind'];
                if(in_array($kind,['pm','minister'],true))self::check(in_array($p['reason'],['appointment','reshuffle'],true),'cabinet appointment evidence required');
                if(in_array($kind,['deputy','senator'],true))self::check(in_array($p['reason'],['election','renewal','succession'],true),'legislative election evidence required');
                self::grant($s,$g,$day,$p['reason'],$previous[$g['office']]??null,$e['command']);
            }
            if($p['reason']==='censure')self::check(isset($previous['prime-minister'])&&count(array_filter(array_keys($previous),fn($o)=>!in_array(self::office($o)['kind'],['pm','minister'],true)))===0,'censure scope');
            if($p['reason']==='renewal')self::check(count($previous)===1&&isset($previous['president'])&&count($grants)===1&&$grants[0]['office']==='president','renewal scope');
            $s['government']=isset($s['active']['prime-minister'])?'in_office':'vacant';
            if(isset($s['fr_v1'])){
                require_once __DIR__.'/FrenchCareerProcedures.php';
                if(isset($s['active']['prime-minister']))FrenchCareerProcedures::endCaretaker($s);
                elseif(isset($outgoing['prime-minister']))FrenchCareerProcedures::beginCaretaker($s,array_filter($outgoing,fn($id,$office)=>$office==='prime-minister'||str_starts_with($office,'minister-'),ARRAY_FILTER_USE_BOTH),$day,$p['reason']);
                elseif(isset($s['fr_v1']['caretaker']))$s['government']='caretaker';
            }
        }elseif($op==='dissolve_assembly'){
            self::fields($p,['presidential_mandate']);$mid=$s['active']['president']??null;
            self::check($s['assembly']==='active'&&$mid!==null&&$mid===$p['presidential_mandate']&&!$s['mandates'][$mid]['interim']&&$day<$s['mandates'][$mid]['expires'],'only incumbent president, not interim');
            if(isset($s['last_dissolution_election']))self::check($day>=(new \DateTimeImmutable($s['last_dissolution_election']))->modify('+1 year')->format('Y-m-d'),'dissolution interval');
            foreach(array_keys($s['active']) as $office)if(self::office($office)['kind']==='deputy')self::close($s,$office,$day,'dissolution');
            $s['assembly']='dissolved';$s['assembly_changed_on']=$day;$s['last_dissolution']=$day;
        }elseif($op==='restore_assembly'){
            self::fields($p,[]);self::check($s['assembly']==='dissolved','assembly not dissolved');
            $elapsed=CareerScoreContract::elapsed($s['assembly_changed_on'],$day);self::check($elapsed>=20&&$elapsed<=40,'constitutional election window');$s['assembly']='active';$s['assembly_changed_on']=$day;$s['last_dissolution_election']=$day;
        }elseif($op==='constitution_revision'){
            self::fields($p,['previous_sha','revision_state_json','procedure']);
            self::check($p['procedure']==='article89'&&$p['previous_sha']===$s['constitution_sha']&&is_string($p['revision_state_json'])&&strlen($p['revision_state_json'])<=1000000,'revision evidence');
            // Preserve the original serialization for the existing strict revision replay.
            $revision=ConstitutionalRevision::restore(json_decode($p['revision_state_json'],true,64,JSON_THROW_ON_ERROR))->snapshot();
            self::check($revision['world_id']===$s['world']&&$revision['day']===$day&&$revision['constitution_version']+1>$s['constitution_revision'],'effective revision scope');
            $clauses=$revision['effective_clauses'];
            foreach($s['constitution_rules']['effective_clauses'] as $key=>$old)self::check(isset($clauses[$key])&&self::digest($clauses[$key])===self::digest($old),'effective clause cannot disappear or change silently');
            // Only these two prospective rules are composed. Any other clause
            // needs a separate reviewed mapping instead of guessed consequences.
            foreach(array_keys($clauses) as $key)self::check(in_array((string)$key,['6','6-duration'],true),'unmapped constitutional clause');
            $limit=ConstitutionalRevision::termLimitProof($revision,$s['world'],$day);
            $duration=ConstitutionalRevision::termLengthProof($revision,$s['world'],$day);
            $s['constitution_rules']=['term_limit'=>$limit===null?2:null,'next_term_years'=>$duration===null?5:7,'effective_clauses'=>$clauses];
            $s['constitution_revision']=$revision['constitution_version']+1;
            $s['constitution_sha']=self::digest(['source'=>self::SOURCE,'revision'=>$s['constitution_revision'],'rules'=>$s['constitution_rules']]);
        }else throw new \DomainException('Unsupported career event');
        // No unresolved expired grant may survive a committed transition day.
        foreach($s['active'] as $mid)self::check($s['mandates'][$mid]['expires']>$day,'expired office requires certified closure');
        $s['day']=$day;$s['sequence']++;$s['last_event_sha']=self::digest(['previous'=>$s['last_event_sha'],'event'=>$e]);return $s;
    }
    public static function allows(array $s,string $account,string $mandate,int $generation,string $ability,string $day):bool{
        $m=$s['mandates'][$mandate]??null;if($s['mode']!=='career'||$m===null)return false;
        return $day>=$s['day']&&$day>=$m['start']&&$day<$m['expires']&&$m['end']===null&&($s['active'][$m['office']]??null)===$mandate&&$m['generation']===$generation&&$s['careers'][$m['career']]['account']===$account&&in_array($ability,$m['powers'],true);
    }
}
/** Signature verifies the trusted adapter's attestation, not the underlying law.
 * The secret is process-side, never passed to HTTP callers or persisted. */
final class CareerInstitutionEvidence
{
    public function __construct(private readonly string $secret){CareerInstitutionLedger::check(strlen($secret)>=32,'weak evidence key');}
    public function sign(array $event):string{return hash_hmac('sha256',CareerInstitutionLedger::json($event),$this->secret);}
    public function verify(array $event,string $signature):void{
        CareerInstitutionLedger::check(hash_equals(hash_hmac('sha256',CareerInstitutionLedger::json($event),$this->secret),$signature),'unverified institutional evidence');
    }
}
