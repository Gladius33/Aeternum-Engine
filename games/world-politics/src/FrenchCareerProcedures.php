<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/CareerInstitutionLedger.php';
require_once __DIR__.'/ConstitutionalRevision.php';
require_once __DIR__.'/ParliamentaryLifecycle.php';
require_once __DIR__.'/CareerLegislativeAutonomy.php';
require_once __DIR__.'/FrenchCareerFinance.php';

/** Pinned French career procedures. Ballots and consultative officers are
 * deterministic game fixtures, not real-world predictions or opinion polls. */
final class FrenchCareerProcedures
{
    public const VERSION='fr-career-procedures-v1';
    public const CONTINUITY_VERSION='fr-career-procedures-v2';
    public const FINANCE_VERSION='fr-career-procedures-v3';
    public const TEMPLATES=['remove-presidential-term-limit','presidential-seven-year-referendum'];
    private static function check(bool $ok,string $why):void{CareerInstitutionLedger::check($ok,$why);}
    public static function shift(string $day,int $n):string{return (new \DateTimeImmutable($day))->modify(($n>=0?'+':'').$n.' days')->format('Y-m-d');}
    public static function end():string{return self::shift(CareerScoreContract::START,CareerScoreContract::HORIZON);}
    public static function digest(array $e):string{return CareerInstitutionLedger::digest(['kind'=>self::VERSION,'world'=>$e['world'],'day'=>$e['day'],'actor'=>$e['actor'],'operation'=>$e['operation'],'payload'=>$e['payload']]);}
    private static function encode(array $s):string{return json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    public static function enable(array &$s,array $e):void{
        CareerInstitutionLedger::fields($e['payload'],['version']);
        self::check($s['country']==='FR'&&$s['mode']==='career'&&!isset($s['fr_v1'])&&$s['active']===[]&&$e['day']===CareerScoreContract::START
            &&$e['actor']==='career-constitutional-clerk'&&in_array($e['payload']['version'],[self::VERSION,self::CONTINUITY_VERSION,self::FINANCE_VERSION],true)&&$e['evidence_sha']===self::digest($e),'French procedure pin');
        $s['fr_v1']=['version'=>$e['payload']['version'],'next_assembly'=>'2029-06-10','early_election'=>null,'last_early_election'=>'2024-07-07',
            'dissolution'=>null,'pending_motion'=>null,'motions'=>[],'engaged_sessions'=>[],'finance_json'=>FrenchCareerFinance::initial($e['payload']['version']===self::FINANCE_VERSION),
            'revision_json'=>self::encode((new ConstitutionalRevision($s['world'],$e['day']))->snapshot()),'revision'=>null];
    }
    public static function continuityEnabled(array $s):bool{return in_array($s['fr_v1']['version']??null,[self::CONTINUITY_VERSION,self::FINANCE_VERSION],true);}
    /** Outgoing cabinet is retained as a documentary caretaker record, not as
     * an active mandate or authority to introduce new policies. */
    public static function beginCaretaker(array &$s,array $outgoing,string $day,string $reason):void{
        if(!self::continuityEnabled($s)||!isset($outgoing['prime-minister']))return;
        $s['fr_v1']['caretaker']=['started_on'=>$day,'reason'=>$reason,'outgoing_offices'=>$outgoing,
            'routine_continuity_only'=>true,'new_policy_authority'=>false,'automatic_consultation_until'=>self::shift($day,3)];
        $s['government']='caretaker';
    }
    public static function endCaretaker(array &$s):void{
        if(self::continuityEnabled($s)&&isset($s['active']['prime-minister']))unset($s['fr_v1']['caretaker']);
    }
    public static function automaticAppointmentAllowed(array $s,string $day):bool{
        return !self::continuityEnabled($s)||$day>=($s['fr_v1']['caretaker']['automatic_consultation_until']??$day);
    }
    public static function supportView(array $s,string $day):?array{
        if(!self::continuityEnabled($s))return null;
        $pm=$s['active']['prime-minister']??null;$entries=[];$counts=['support'=>0,'oppose'=>0,'withdraw'=>0];
        foreach($s['active'] as $office=>$mid){
            if(!str_starts_with($office,'deputy-')||$s['mandates'][$mid]['expires']<=$day)continue;
            $e=$s['fr_v1']['support'][$mid]??null;
            if($e===null||$pm===null||$e['pm']!==$pm)continue;
            $counts[$e['position']]++;$entries[$mid]=$e['position'];
        }
        return ['pm_mandate'=>$pm,'positions'=>$entries,'counts'=>$counts,'binding_vote'=>false,'unrepresented_seats_inferred'=>false];
    }
    private const AGREEMENT_PRIORITIES=['budget','public-services','employment','institutional-reform'];
    private static function coalitionView(array $s,string $day):?array{
        if(($s['fr_v1']['version']??null)!==self::FINANCE_VERSION)return null;
        $pm=$s['active']['prime-minister']??null;$targets=[];$offers=[];
        foreach($s['active'] as $o=>$mid){
            if(!str_starts_with($o,'deputy-')||$s['mandates'][$mid]['expires']<=$day)continue;
            $targets[]=['office'=>$o,'mandate'=>$mid];
            $offer=$s['fr_v1']['coalition_offers'][$o]??null;
            if($offer===null||$offer['pm']!==$pm||$offer['deputy']!==$mid)continue;
            if($offer['status']==='pending'&&$day>$offer['expires_on'])$offer['status']='expired';
            $offers[]=$offer;
        }
        return ['pm_mandate'=>$pm,'targets'=>$targets,'offers'=>$offers,'priorities'=>self::AGREEMENT_PRIORITIES,
            'binding_vote'=>false,'enacts_policy'=>false,'party_whip_modelled'=>false];
    }
    private static function president(array $s,string $day):?array{
        $m=$s['mandates'][$s['active']['president']??'']??null;
        return $m!==null&&!$m['interim']&&$m['end']===null&&$m['start']<=$day&&$day<$m['expires']?$m:null;
    }
    private static function pending(array $v):?array{return $v['pending_motion']===null?null:$v['motions'][$v['pending_motion']];}
    private static function revisionActive(array $v):bool{return $v['revision']!==null&&!in_array($v['revision']['stage'],['rejected','effective','withdrawn'],true);}
    private static function revision(array $v,string $day):ConstitutionalRevision{
        $r=ConstitutionalRevision::restore(json_decode($v['revision_json'],true,64,JSON_THROW_ON_ERROR));$r->advance($day);return $r;
    }
    public static function blocksBill(array $s,string $bill):bool{return isset($s['fr_v1'])&&(self::pending($s['fr_v1'])['bill_id']??null)===$bill;}
    public static function election(array &$s,string $day):void{
        if(!isset($s['fr_v1']))return;
        $v=&$s['fr_v1'];
        if($v['early_election']===$day&&$s['assembly']==='dissolved'){
            $s['assembly']='active';$s['assembly_changed_on']=$day;$s['last_dissolution_election']=$day;$v['last_early_election']=$day;$v['early_election']=null;
        }
        $v['next_assembly']=(new \DateTimeImmutable($day))->modify('+5 years')->format('Y-m-d');
    }
    public static function due(array $s,string $day):?string{
        if(!isset($s['fr_v1'])||$day>=self::end())return null;
        $v=$s['fr_v1'];$d=$v['dissolution'];$pres=self::president($s,$day);
        if($d!==null&&in_array($d['status'],['requested','consulted'],true)){
            if($day>self::shift($d['requested_on'],30)||$pres===null||$s['active']['president']!==$d['mandate'])return 'expire_dissolution';
            if($d['status']==='requested'&&$day>=self::shift($d['requested_on'],1)&&isset($s['active']['prime-minister']))return 'consult_dissolution';
        }
        $m=self::pending($v);
        if($m!==null&&(($s['active']['prime-minister']??null)!==$m['pm']||$pres===null||$day>=$m['resolve_on']))return 'resolve_motion';
        $confidence=$v['confidence']??null;
        if(($confidence['status']??null)==='pending'&&(($s['active']['prime-minister']??null)!==$confidence['pm']||$s['assembly']!=='active'||$pres===null||$day>=$confidence['resolve_on']))return 'resolve_confidence';
        if(self::revisionActive($v)&&$s['assembly']==='active'&&$pres!==null){
            $r=$v['revision'];$stage=$r['stage'];
            if($stage==='await_president'&&($s['active']['prime-minister']??null)!==$r['sponsor'])return 'withdraw_revision';
            if($day>=$r['next_on']&&(!in_array($stage,['await_president','await_referendum'],true)||$s['careers'][$pres['career']]['account']===null))return 'revision_step';
        }
        if(FrenchCareerFinance::due($s,$day))return 'finance_step';
        if(FrenchCareerFinance::due($s,$day,true))return 'social_finance_step';
        return null;
    }
    private static function revisionEvidence(array $s,ConstitutionalRevision $r,string $id,string $day,string $kind,array $data):array{
        return $r->certify(['world_id'=>$s['world'],'country'=>'FR','day'=>$day,'evidence_id'=>'cr-'.substr(hash('sha256',$id.'|'.$kind.'|'.self::encode($data)),0,48),
            'revision_id'=>$id,'kind'=>$kind,'procedure_certified'=>true,'data'=>$data])['procedure'];
    }
    private static function revisionStep(array &$s,string $day):void{
        $v=&$s['fr_v1'];$m=&$v['revision'];$r=self::revision($v,$day);$id=$m['id'];$p=$r->snapshot()['procedures'][$id];$stage=$m['stage'];
        switch($stage){
            case 'await_president':
                self::check(($s['active']['prime-minister']??null)===$m['sponsor'],'PM proposal no longer current');
                self::revisionEvidence($s,$r,$id,$day,'file',['initiative'=>'government_project','sponsor'=>'president','prime_minister_proposal'=>true,'republican_form_preserved'=>true]);
                $m['stage']='assembly';$m['next_on']=self::shift($day,30);break;
            case 'assembly':
            case 'senate':
                $choices=[];$prefix=$stage==='assembly'?'deputy-':'senator-';
                foreach($s['active'] as $o=>$mid)if(str_starts_with($o,$prefix)&&isset($m['votes'][$mid])&&$day<$s['mandates'][$mid]['expires'])$choices[(int)substr($o,strlen($prefix))]=$m['votes'][$mid];
                $p=self::revisionEvidence($s,$r,$id,$day,'chamber_vote',['chamber'=>$stage,'text_sha'=>$p['text_sha'],...CareerLegislativeAutonomy::ballot($s['world'],$id,$stage,$choices)]);
                $m['stage']=$p['status']==='rejected'?'rejected':($stage==='assembly'?'senate':'await_referendum');$m['next_on']=self::shift($day,$stage==='assembly'?30:1);break;
            case 'await_referendum':
                self::revisionEvidence($s,$r,$id,$day,'route',['route'=>'referendum','presidential_decision'=>true]);$m['stage']='referendum';$m['next_on']=self::shift($day,60);break;
            case 'congress':
                $a=[];$sen=[];
                foreach($s['active'] as $o=>$mid){
                    if(!isset($m['congress_votes'][$mid])||$s['mandates'][$mid]['expires']<=$day)continue;
                    if(str_starts_with($o,'deputy-'))$a[(int)substr($o,7)]=$m['congress_votes'][$mid];
                    if(str_starts_with($o,'senator-'))$sen[(int)substr($o,8)]=$m['congress_votes'][$mid];
                }
                $av=CareerLegislativeAutonomy::ballot($s['world'],$id.'-congress','assembly',$a);
                $sv=CareerLegislativeAutonomy::ballot($s['world'],$id.'-congress','senate',$sen);
                $votes=[];foreach($av as $k=>$n)$votes[$k]=$n+$sv[$k];
                $p=self::revisionEvidence($s,$r,$id,$day,'ratify',['route'=>'congress','text_sha'=>$p['text_sha'],...$votes]);
                $m['stage']=$p['status'];$m['next_on']=self::shift($day,1);break;
            case 'referendum':
                $yes=32000+hexdec(substr(hash('sha256',$s['world'].'|'.$p['text_sha'].'|'.$p['base_version']),0,8))%16001;
                $p=self::revisionEvidence($s,$r,$id,$day,'ratify',['route'=>'referendum','text_sha'=>$p['text_sha'],'yes'=>$yes,'no'=>80000-$yes,'abstain'=>0,'blank_invalid'=>1000]);
                $m['stage']=$p['status'];$m['next_on']=self::shift($day,1);break;
            case 'adopted':
                self::revisionEvidence($s,$r,$id,$day,'promulgate',['text_sha'=>$p['text_sha'],'published_on'=>$day]);
                $rs=$r->snapshot();$limit=ConstitutionalRevision::termLimitProof($rs,$s['world'],$day);$duration=ConstitutionalRevision::termLengthProof($rs,$s['world'],$day);
                $s['constitution_rules']=['term_limit'=>$limit===null?2:null,'next_term_years'=>$duration===null?5:7,'effective_clauses'=>$rs['effective_clauses']];
                $s['constitution_revision']=$rs['constitution_version']+1;
                $s['constitution_sha']=CareerInstitutionLedger::digest(['source'=>CareerInstitutionLedger::SOURCE,'revision'=>$s['constitution_revision'],'rules'=>$s['constitution_rules']]);
                $m['stage']='effective';$m['next_on']=$day;break;
            default:throw new \DomainException('Revision stage unavailable');
        }
        $v['revision_json']=self::encode($r->snapshot());
    }
    private static function congressAllowed(array $v,string $day):bool{
        if(($v['revision']['stage']??null)!=='await_referendum')return false;
        $p=self::revision($v,$day)->snapshot()['procedures'][$v['revision']['id']];
        return $p['initiative']==='government_project'&&$p['template']==='remove-presidential-term-limit';
    }
    private static function session(string $day):array{return ParliamentaryLifecycle::ordinarySession($day)??throw new \DomainException('Ordinary parliamentary session required');}
    private static function signatories(array $s,array $m,int $seat,string $session):array{
        $occupied=[];foreach($s['active'] as $o=>$mid)if(str_starts_with($o,'deputy-'))$occupied[(int)substr($o,7)]=true;
        $used=[];if($m['bill_id']===null)foreach($s['fr_v1']['motions'] as $old)if($old['bill_id']===null&&$old['session']===$session)
            foreach($old['signatories'] as $n)$used[$n]=($used[$n]??0)+1;
        self::check(($used[$seat]??0)<3,'Ordinary session signature quota');
        $pool=[];for($i=1;$i<=577;$i++)if(!isset($occupied[$i])&&($used[$i]??0)<3)$pool[$i]=hash('sha256',$s['world'].'|'.$m['id'].'|'.$i);
        asort($pool,SORT_STRING);$out=[$seat,...array_slice(array_keys($pool),0,57)];sort($out,SORT_NUMERIC);self::check(count($out)===58,'Insufficient simulated signatures');return $out;
    }
    public static function tally(array $s,array $m,string $day):int{
        if($m['filed_on']===null)return 0;
        $human=[];foreach($s['active'] as $o=>$mid)if(str_starts_with($o,'deputy-')&&isset($m['votes'][$mid])&&$s['mandates'][$mid]['expires']>$day)$human[(int)substr($o,7)]=$m['votes'][$mid];
        $threshold=3500+hexdec(substr(hash('sha256',$s['world'].'|'.$m['pm'].'|'.$m['filed_on']),0,4))%3001;$yes=0;
        for($i=1;$i<=577;$i++)$yes+=(int)(isset($human[$i])?$human[$i]==='yes':hexdec(substr(hash('sha256',$s['world'].'|'.$m['pm'].'|'.$m['filed_on'].'|'.$i),0,8))%10000<$threshold);
        return $yes;
    }
    public static function apply(array &$s,array $e):array{
        self::check(isset($s['fr_v1'])&&$e['evidence_sha']===self::digest($e),'Unpinned French procedure');
        $v=&$s['fr_v1'];$p=$e['payload'];$day=$e['day'];$kind=$p['kind']??null;$close=[];$reason=null;
        if($e['actor']==='career-constitutional-clerk'){
            CareerInstitutionLedger::fields($p,['kind']);self::check($kind===self::due($s,$day),'Invalid due constitutional step');
            switch($kind){
                case 'expire_dissolution':$v['dissolution']['status']='expired';break;
                case 'consult_dissolution':$v['dissolution']['status']='consulted';$v['dissolution']['consultations']=['prime_minister'=>$day,'assembly_speaker'=>$day,'senate_speaker'=>$day];break;
                case 'withdraw_revision':$v['revision']['stage']='withdrawn';break;
                case 'revision_step':self::revisionStep($s,$day);break;
                case 'finance_step':FrenchCareerFinance::advance($s,$day);break;
                case 'social_finance_step':FrenchCareerFinance::advance($s,$day,true);break;
                case 'resolve_confidence':
                    $c=&$v['confidence'];$c['resolved_on']=$day;
                    if(($s['active']['prime-minister']??null)!==$c['pm']||$s['assembly']!=='active'||self::president($s,$day)===null){$c['status']='moot';break;}
                    $choices=[];foreach($s['active'] as $o=>$mid)if(str_starts_with($o,'deputy-')&&isset($c['votes'][$mid])&&$s['mandates'][$mid]['expires']>$day)$choices[(int)substr($o,7)]=$c['votes'][$mid];
                    $ballot=CareerLegislativeAutonomy::ballot($s['world'],$c['id'],'assembly',$choices);
                    $c['result']=$ballot;$c['status']=$ballot['yes']>$ballot['no']?'approved':'rejected';
                    if($c['status']==='rejected'){$reason='censure';foreach(array_keys($s['active']) as $o)if($o==='prime-minister'||str_starts_with($o,'minister-'))$close[]=$o;}
                    break;
                case 'resolve_motion':
                    $id=$v['pending_motion'];$m=&$v['motions'][$id];$m['resolved_on']=$day;$m['votes_for']=null;
                    if(($s['active']['prime-minister']??null)!==$m['pm']||self::president($s,$day)===null)$m['status']='moot';
                    else{
                        $m['votes_for']=self::tally($s,$m,$day);$m['status']=$m['filed_on']===null?'no_motion':($m['votes_for']>=289?'adopted':'rejected');
                        if($m['status']==='adopted'){$reason='censure';foreach(array_keys($s['active']) as $o)if($o==='prime-minister'||str_starts_with($o,'minister-'))$close[]=$o;}
                    }
                    $v['pending_motion']=null;break;
                default:throw new \DomainException('Unknown due constitutional step');
            }
            return ['close'=>$close,'reason'=>$reason];
        }
        CareerInstitutionLedger::fields($p,['kind','mandate','generation','value',...($kind==='engage_49_3'?['bill_source']:[])]);
        self::check(is_string($kind)&&is_string($p['mandate'])&&is_int($p['generation'])&&($p['value']===null||is_string($p['value'])),'Invalid constitutional command');
        $mid=$p['mandate'];$gen=$p['generation'];$value=$p['value'];$actor=$e['actor'];
        $has=fn(string $ability)=>CareerInstitutionLedger::allows($s,$actor,$mid,$gen,$ability,$day);
        $pres=$has('president.request_dissolution');$pm=$has('government.coordinate');$deputy=$has('assembly.vote');$senator=$has('senate.vote');
        self::check(self::president($s,$day)!==null&&$day<self::end(),'No ordinary constitutional authority during presidency vacancy or season end');
        $pending=self::pending($v);$confidencePending=($v['confidence']['status']??null)==='pending';
        if($confidencePending)self::check(!in_array($kind,['request_dissolution','confirm_dissolution','engage_49_3','file_censure'],true),'Confidence proceeding pending');
        switch($kind){
            case 'offer_coalition':
                self::check(($v['version']??null)===self::FINANCE_VERSION&&$pm&&$s['assembly']==='active'&&is_string($value),'Coalition offer unavailable');
                $parts=explode('|',$value);
                self::check(count($parts)===2&&preg_match('/^deputy-[1-9][0-9]{0,2}$/D',$parts[0])===1&&in_array($parts[1],self::AGREEMENT_PRIORITIES,true),'Invalid coalition offer');
                [$office,$priority]=$parts;$target=$s['active'][$office]??null;
                self::check($target!==null&&$s['mandates'][$target]['expires']>$day,'Active deputy required');
                $old=$v['coalition_offers'][$office]??null;
                self::check($old===null||$old['pm']!==$mid||$old['deputy']!==$target||!in_array($old['status'],['pending','accepted'],true)||($old['status']==='pending'&&$day>$old['expires_on']),'Existing coalition offer');
                $v['coalition_offers'][$office]=['id'=>'agreement-'.substr(hash('sha256',$s['world'].'|'.$e['command']),0,40),'office'=>$office,'pm'=>$mid,'deputy'=>$target,
                    'priority'=>$priority,'created_on'=>$day,'expires_on'=>self::shift($day,14),'status'=>'pending','decided_on'=>null];break;
            case 'accept_coalition':
            case 'decline_coalition':
            case 'withdraw_coalition':
                self::check(($v['version']??null)===self::FINANCE_VERSION&&($pm||$deputy)&&is_string($value),'Coalition decision unavailable');
                $found=null;foreach($v['coalition_offers']??[] as $o=>$offer)if($offer['id']===$value){$found=$o;break;}
                self::check($found!==null,'Unknown coalition offer');
                $offer=&$v['coalition_offers'][$found];
                self::check($offer['pm']===($s['active']['prime-minister']??null)&&$offer['deputy']===($s['active'][$found]??null),'Stale coalition mandate');
                if($kind==='withdraw_coalition'){
                    self::check(($mid===$offer['pm']||$mid===$offer['deputy'])&&in_array($offer['status'],['pending','accepted'],true),'Coalition withdrawal unavailable');
                    $offer['status']='withdrawn';
                }else{
                    self::check($deputy&&$mid===$offer['deputy']&&$offer['status']==='pending'&&$day<=$offer['expires_on'],'Only addressed deputy may decide timely offer');
                    $offer['status']=$kind==='accept_coalition'?'accepted':'declined';
                    if($kind==='accept_coalition')$v['support'][$mid]=['pm'=>$offer['pm'],'position'=>'support','day'=>$day];
                }
                $offer['decided_on']=$day;break;
            case 'declare_support':
                self::check(self::continuityEnabled($s)&&$deputy&&$s['assembly']==='active'&&isset($s['active']['prime-minister'])&&in_array($value,['support','oppose','withdraw'],true),'Parliamentary support declaration unavailable');
                $pmId=$s['active']['prime-minister'];$previous=$v['support'][$mid]??null;
                self::check($previous===null||$previous['pm']!==$pmId||$previous['position']!==$value,'Unchanged parliamentary support');
                $v['support'][$mid]=['pm'=>$pmId,'position'=>$value,'day'=>$day];
                $office=$s['mandates'][$mid]['office'];$offer=$v['coalition_offers'][$office]??null;
                if($value!=='support'&&$offer!==null&&$offer['status']==='accepted'&&$offer['deputy']===$mid&&$offer['pm']===$pmId){
                    $v['coalition_offers'][$office]['status']='withdrawn';$v['coalition_offers'][$office]['decided_on']=$day;
                }
                break;
            case 'request_confidence':
                self::check($value===null&&$has('government.request_confidence')&&$s['assembly']==='active'&&$pending===null&&!$confidencePending&&
                    !in_array($v['dissolution']['status']??null,['requested','consulted'],true)&&self::shift($day,3)<self::end()&&
                    count(array_filter(array_keys($s['active']),fn($o)=>str_starts_with($o,'minister-')))>0,'Confidence request unavailable');
                self::session($day);
                self::check(($v['confidence']['requested_on']??null)!==$day,'Confidence already requested today');
                $v['confidence']=['id'=>'confidence-'.substr(hash('sha256',$s['world'].'|'.$e['command']),0,40),'pm'=>$mid,'requested_on'=>$day,'resolve_on'=>self::shift($day,3),'status'=>'pending','votes'=>[],'result'=>null];
                break;
            case 'vote_confidence':
                self::check($deputy&&$confidencePending&&$s['assembly']==='active'&&$day<$v['confidence']['resolve_on']&&in_array($value,['yes','no','abstain'],true)&&!isset($v['confidence']['votes'][$mid]),'Confidence vote unavailable');
                $v['confidence']['votes'][$mid]=$value;break;
            case 'present_resignation':
                self::check($value===null&&$has('government.present_resignation')&&$pending===null&&!$confidencePending,'Government resignation unavailable');
                $reason='resignation';foreach(array_keys($s['active']) as $o)if($o==='prime-minister'||str_starts_with($o,'minister-'))$close[]=$o;
                break;
            case 'choose_congress':
                self::check($value===null&&$has('president.request_revision')&&$s['assembly']==='active'&&self::congressAllowed($v,$day),'Congress unavailable for this initiative or text');
                $r=self::revision($v,$day);$id=$v['revision']['id'];
                self::revisionEvidence($s,$r,$id,$day,'route',['route'=>'congress','presidential_decision'=>true]);
                $v['revision']['stage']='congress';$v['revision']['next_on']=self::shift($day,30);$v['revision']['congress_votes']=[];
                $v['revision_json']=self::encode($r->snapshot());break;
            case 'vote_congress':
                $r=$v['revision'];
                self::check(($deputy||$senator)&&$s['assembly']==='active'&&($r['stage']??null)==='congress'&&$day<$r['next_on']&&in_array($value,['yes','no','abstain'],true)&&!isset($r['congress_votes'][$mid]),'Congress vote unavailable');
                $v['revision']['congress_votes'][$mid]=$value;break;
            case 'file_budget':case 'file_social_budget':FrenchCareerFinance::file($s,$e);break;
            case 'vote_budget':case 'vote_social_budget':FrenchCareerFinance::vote($s,$e);break;
            case 'request_dissolution':
                self::check($value===null&&$pres&&$s['assembly']==='active'&&$pending===null&&isset($s['active']['prime-minister'])
                    &&!in_array($v['dissolution']['status']??null,['requested','consulted'],true)&&$day>=(new \DateTimeImmutable($v['last_early_election']))->modify('+1 year')->format('Y-m-d')
                    &&self::shift($day,30)<self::end(),'Dissolution request unavailable');
                $v['dissolution']=['mandate'=>$mid,'requested_on'=>$day,'status'=>'requested','consultations'=>[],'decided_on'=>null];break;
            case 'confirm_dissolution':
                $d=$v['dissolution'];
                self::check($value===null&&$pres&&$s['assembly']==='active'&&$pending===null&&$d!==null&&$d['mandate']===$mid&&$d['status']==='consulted'
                    &&count($d['consultations'])===3&&$day<=self::shift($d['requested_on'],30)&&self::shift($day,28)<self::end(),'Consultation or dissolution authority missing');
                $v['dissolution']['status']='confirmed';$v['dissolution']['decided_on']=$day;$v['early_election']=self::shift($day,28);
                $v['next_assembly']=$v['early_election'];$s['assembly']='dissolved';$s['assembly_changed_on']=$day;$s['last_dissolution']=$day;
                $reason='dissolution';foreach(array_keys($s['active']) as $o)if(str_starts_with($o,'deputy-'))$close[]=$o;break;
            case 'cancel_dissolution':
                self::check($value===null&&$pres&&($v['dissolution']['mandate']??null)===$mid&&in_array($v['dissolution']['status'],['requested','consulted'],true),'No cancellable dissolution');
                $v['dissolution']['status']='cancelled';break;
            case 'engage_49_3':
                $session=self::session($day);$b=$p['bill_source'];
                self::check($pm&&$s['assembly']==='active'&&$pending===null&&!isset($v['engaged_sessions'][$session['id']])
                    &&is_array($b)&&$value===$b['id']&&$b['status']==='navette'&&$b['next_chamber']==='assembly'&&$b['readings']['assembly']===0
                    &&$b['current']==='standard'&&$day>=self::shift($b['filed_on'],42)
                    &&count(array_filter(array_keys($s['active']),fn($o)=>str_starts_with($o,'minister-')))>0,'Ordinary 49.3 engagement unavailable');
                $id='motion-'.substr(hash('sha256',$s['world'].'|'.$mid.'|'.$day.'|'.$value),0,40);$v['engaged_sessions'][$session['id']]=$id;
                $v['motions'][$id]=['id'=>$id,'pm'=>$mid,'bill_id'=>$value,'text_sha'=>$b['texts']['standard'],'engaged_on'=>$day,
                    'council_deliberation'=>'simulated_incumbent_cabinet','filed_on'=>null,'file_deadline'=>self::shift($day,1),'resolve_on'=>self::shift($day,2),
                    'session'=>$session['id'],'signatories'=>[],'votes'=>[],'status'=>'await_motion'];$v['pending_motion']=$id;break;
            case 'file_censure':
                $session=self::session($day);self::check($value===null&&$deputy&&$s['assembly']==='active'&&isset($s['active']['prime-minister']),'Censure filing authority');
                if($pending===null){
                    $id='motion-'.substr(hash('sha256',$s['world'].'|'.$s['active']['prime-minister'].'|'.$day),0,40);self::check(!isset($v['motions'][$id]),'Motion already filed');
                    $v['motions'][$id]=['id'=>$id,'pm'=>$s['active']['prime-minister'],'bill_id'=>null,'text_sha'=>null,'engaged_on'=>null,'filed_on'=>null,
                        'file_deadline'=>null,'resolve_on'=>null,'session'=>$session['id'],'signatories'=>[],'votes'=>[],'status'=>'await_motion'];$v['pending_motion']=$id;
                }else{$id=$pending['id'];self::check($pending['status']==='await_motion'&&$pending['bill_id']!==null&&$day<=$pending['file_deadline'],'Motion filing deadline');}
                $m=&$v['motions'][$id];$m['signatories']=self::signatories($s,$m,(int)substr($s['mandates'][$mid]['office'],7),$session['id']);
                $m['filed_on']=$day;$m['resolve_on']=self::shift($day,2);$m['status']='filed';break;
            case 'vote_censure':
                self::check($deputy&&$s['assembly']==='active'&&$pending!==null&&$pending['status']==='filed'&&$day<=$pending['resolve_on']
                    &&in_array($value,['yes','no','abstain'],true)&&!isset($pending['votes'][$mid]),'Censure vote unavailable');
                $v['motions'][$pending['id']]['votes'][$mid]=$value;break;
            case 'request_revision':
                self::check(($pm||$deputy||$senator)&&$s['assembly']==='active'&&!self::revisionActive($v)&&in_array($value,self::TEMPLATES,true),'Revision initiative unavailable');
                $r=self::revision($v,$day);$id='rev-'.substr(hash('sha256',$s['world'].'|'.$e['command']),0,40);$r->draft($id,$value);
                $v['revision']=['id'=>$id,'template'=>$value,'sponsor'=>$mid,'stage'=>$pm?'await_president':'assembly','next_on'=>self::shift($day,$pm?7:30),'votes'=>[]];
                if(!$pm)self::revisionEvidence($s,$r,$id,$day,'file',['initiative'=>'parliamentary_proposal','sponsor'=>'member-of-parliament','prime_minister_proposal'=>false,'republican_form_preserved'=>true]);
                $v['revision_json']=self::encode($r->snapshot());break;
            case 'approve_revision':
            case 'choose_referendum':
                self::check($value===null&&$has('president.request_revision')&&$s['assembly']==='active'&&($v['revision']['stage']??null)===($kind==='approve_revision'?'await_president':'await_referendum'),'Presidential revision step unavailable');
                self::revisionStep($s,$day);break;
            case 'vote_revision':
                $r=$v['revision'];self::check($r!==null&&$s['assembly']==='active'&&(($deputy&&$r['stage']==='assembly')||($senator&&$r['stage']==='senate'))
                    &&in_array($value,['yes','no','abstain'],true)&&!isset($r['votes'][$mid]),'Revision vote unavailable');$v['revision']['votes'][$mid]=$value;break;
            default:throw new \DomainException('Unsupported French procedure');
        }
        return ['close'=>$close,'reason'=>$reason];
    }
    public static function view(array $s,string $day):?array{
        if(!isset($s['fr_v1']))return null;
        $v=$s['fr_v1'];$r=self::revision($v,$day)->snapshot();
        return ['version'=>$v['version'],'classification'=>'fictional_day_level_procedures','dissolution'=>$v['dissolution'],'next_assembly'=>$v['next_assembly'],
            'early_election'=>$v['early_election'],'last_early_election'=>$v['last_early_election'],'pending_motion'=>self::pending($v),
            'recent_motions'=>array_slice(array_values($v['motions']),-10),'engaged_sessions'=>$v['engaged_sessions'],'session'=>ParliamentaryLifecycle::ordinarySession($day),
            'caretaker'=>$v['caretaker']??null,'parliamentary_support'=>self::supportView($s,$day),'coalition'=>self::coalitionView($s,$day),'confidence'=>$v['confidence']??null,'congress_available'=>self::congressAllowed($v,$day),'revision'=>$v['revision'],'revision_procedures'=>array_values($r['procedures']),'revision_templates'=>self::TEMPLATES,'rules'=>$s['constitution_rules'],'finance'=>FrenchCareerFinance::view($s,$day)];
    }
}
