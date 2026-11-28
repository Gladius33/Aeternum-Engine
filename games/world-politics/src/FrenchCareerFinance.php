<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/FinanceBudget.php';
require_once __DIR__.'/CareerLegislativeAutonomy.php';

/** Signed career adapter for the existing limited finance-law catalogue.
 * Uses actual career mandates; the fictional chamber tally remains explicit.
 * An unsuccessful or overdue bill never creates a domestic appropriation. */
final class FrenchCareerFinance
{
    public const VERSION='fr-career-finance-v1';
    private static function check(bool $ok,string $why):void{CareerInstitutionLedger::check($ok,$why);}
    private static function date(string $d,int $n):string{return FrenchCareerProcedures::shift($d,$n);}
    private static function read(array $s):array{return json_decode($s['fr_v1']['finance_json'],true,64,JSON_THROW_ON_ERROR);}
    private static function write(array &$s,array $v):void{$s['fr_v1']['finance_json']=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);}
    public static function initial():string{return json_encode(['version'=>self::VERSION,'law'=>FinanceBudget::initial(2028,true,true),'flow'=>null],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);}
    private static function cabinet(array $s,string $day):array{
        $get=static function(string $office)use($s,$day):?string{
            $id=$s['active'][$office]??null;$m=$s['mandates'][$id??'']??null;
            return $m!==null&&!$m['interim']&&$m['start']<=$day&&$m['expires']>$day&&$m['end']===null?$id:null;
        };
        $pm=$get('prime-minister');
        return ['prime_minister'=>$pm,'president'=>$get('president'),'ministers'=>['economy'=>$get('minister-economy')],'status'=>$pm===null?'vacant':'in_office'];
    }
    public static function options(array $s,string $day):array{
        $v=self::read($s);$law=$v['law'];$out=[];
        if($v['flow']!==null)return [];
        $y=(int)substr($day,0,4);
        foreach([false,true] as $corrective){
            $year=$corrective?$y:$y+1;
            if($year<($corrective?2027:2028)||$year>FinanceBudget::LAST_YEAR)continue;
            $cutoff=sprintf($corrective?'%04d-10-01':'%04d-01-01',$year);
            if($cutoff>=FrenchCareerProcedures::end()||self::date($day,50)>=$cutoff||($corrective&&!FinanceBudget::eligibleCorrective($law,$year)))continue;
            $cat=$corrective?FinanceBudget::correctiveCatalog($year):FinanceBudget::catalog($year);
            $existing=false;foreach($law['bills'] as $b)if(isset($cat[$b['policy_id']])&&$b['status']!=='rejected')$existing=true;
            if($existing)continue;
            foreach($cat as $id=>$c){
                $days=$corrective?92:(int)(new \DateTimeImmutable($year.'-12-31'))->format('z')+1;
                $out[]=['id'=>$id,'year'=>$year,'effective_on'=>$cutoff,'duration_days'=>$days,'daily_revenue_delta_minor'=>$c['revenue_delta'],'daily_expense_delta_minor'=>$c['expense_delta']];
            }
        }
        return $out;
    }
    public static function option(array $s,string $day,string $id):array{
        foreach(self::options($s,$day) as $p)if($p['id']===$id)return $p;
        throw new \DomainException('Finance policy unavailable');
    }
    public static function due(array $s,string $day):bool{
        if(!isset($s['fr_v1']['finance_json']))return false;
        $v=self::read($s);return $v['flow']!==null&&$day>=$v['flow']['next_on'];
    }
    private static function evidence(array &$v,array $s,string $day,string $kind,array $data):array{
        $id='cf-'.substr(hash('sha256',$s['world'].'|'.$kind.'|'.CareerInstitutionLedger::json($data).'|'.$day),0,40);
        [$v['law'],$r]=FinanceBudget::apply($v['law'],self::cabinet($s,$day),['day'=>$day,'kind'=>$kind,'evidence_id'=>$id,'data'=>$data]);
        return $r['budget'];
    }
    public static function file(array &$s,array $e):void{
        $p=$e['payload'];$day=$e['day'];$cab=self::cabinet($s,$day);
        self::check($p['kind']==='file_budget'&&is_string($p['value'])&&$cab['prime_minister']===$p['mandate']&&$cab['ministers']['economy']!==null&&$cab['president']!==null
            &&CareerInstitutionLedger::allows($s,$e['actor'],$p['mandate'],$p['generation'],'government.coordinate',$day),'Finance initiative authority denied');
        $o=self::option($s,$day,$p['value']);$v=self::read($s);
        $b=self::evidence($v,$s,$day,'finance_file',['policy_id'=>$o['id'],'prime_minister'=>$cab['prime_minister'],'finance_minister'=>$cab['ministers']['economy'],'government_project_certified'=>true]);
        $v['flow']=['id'=>$b['id'],'stage'=>'assembly','next_on'=>self::date($day,20),'effective_on'=>$o['effective_on'],'votes'=>[]];
        self::write($s,$v);
    }
    public static function vote(array &$s,array $e):void{
        $p=$e['payload'];$day=$e['day'];$v=self::read($s);$flow=$v['flow'];$stage=$flow['stage']??null;
        self::check($flow!==null&&in_array($stage,['assembly','senate','final'],true)&&in_array($p['value'],['yes','no','abstain'],true)&&$s['assembly']==='active'
            &&$day<=$flow['next_on']&&CareerInstitutionLedger::allows($s,$e['actor'],$p['mandate'],$p['generation'],$stage==='senate'?'senate.vote':'assembly.vote',$day)
            &&!isset($flow['votes'][$stage][$p['mandate']]),'Finance vote unavailable');
        $v['flow']['votes'][$stage][$p['mandate']]=$p['value'];self::write($s,$v);
    }
    private static function ballot(array $s,array $flow,string $day,string $ch):array{
        $prefix=$ch==='assembly'?'deputy-':'senator-';$choices=[];
        foreach($s['active'] as $o=>$mid)if(str_starts_with($o,$prefix)&&$s['mandates'][$mid]['expires']>$day&&isset($flow['votes'][$flow['stage']][$mid]))
            $choices[(int)substr($o,strlen($prefix))]=$flow['votes'][$flow['stage']][$mid];
        return CareerLegislativeAutonomy::ballot($s['world'],$flow['id'].'-'.$flow['stage'],$ch,$choices);
    }
    public static function advance(array &$s,string $day):void{
        self::check(self::due($s,$day),'No due finance stage');$v=self::read($s);$f=&$v['flow'];$b=$v['law']['bills'][$f['id']];$cab=self::cabinet($s,$day);
        $terminal=false;
        // A dissolved Assembly or missing government/president cannot
        // fabricate certifications. Retain the inherited baseline instead.
        if($day>=$f['effective_on']||$day>$b['parliament_deadline']||$s['assembly']!=='active'||$cab['prime_minister']===null||$cab['president']===null){
            $v['law']['bills'][$b['id']]['status']='rejected';$v['law']['bills'][$b['id']]['career_failure']='authority_or_deadline';$terminal=true;
        }else{
            $data=['bill_id'=>$b['id'],'text_sha'=>$b['text_sha']];
            switch($f['stage']){
                case 'assembly':
                    self::evidence($v,$s,$day,'finance_assembly',$data+self::ballot($s,$f,$day,'assembly'));$f['stage']='transfer';$delay=1;break;
                case 'transfer':
                    self::evidence($v,$s,$day,'finance_transfer',['bill_id'=>$b['id'],'prime_minister'=>$cab['prime_minister'],'transmission_certified'=>true]);$f['stage']='senate';$delay=15;break;
                case 'senate':
                    self::evidence($v,$s,$day,'finance_senate',$data+self::ballot($s,$f,$day,'senate'));$f['stage']='final';$delay=7;break;
                case 'final':
                    $identical=$b['assembly_vote']['passed']&&$b['senate_vote']['passed'];
                    $result=self::evidence($v,$s,$day,'finance_final',$data+['route'=>$identical?'identical':'assembly_last_word','navette_certified'=>true]+($identical?['yes'=>0,'no'=>0,'abstain'=>0,'blank_invalid'=>0]:self::ballot($s,$f,$day,'assembly')));
                    $terminal=$result['status']==='rejected';$f['stage']='review';$delay=2;break;
                case 'review':
                    self::evidence($v,$s,$day,'finance_review',$data+['constitutional'=>true,'decision_certified'=>true]);$f['stage']='publish';$delay=1;break;
                case 'publish':
                    self::evidence($v,$s,$day,'finance_publish',$data+['president'=>$cab['president'],'promulgation_certified'=>true,'publication_certified'=>true]);$terminal=true;$delay=0;break;
                default:throw new \DomainException('Unknown finance stage');
            }
            if(!$terminal)$f['next_on']=self::date($day,$delay);
        }
        if($terminal)$v['flow']=null;
        self::write($s,$v);
    }
    public static function view(array $s,string $day):array{
        $v=self::read($s);
        return ['version'=>self::VERSION,'classification'=>'limited_fictional_appropriation_deltas','flow'=>$v['flow'],'options'=>self::options($s,$day),'bills'=>array_values($v['law']['bills']),
            'baseline_if_no_law'=>true,'full_tax_schedule'=>false,'constitutional_review_model'=>'reviewed_catalogue_fixture'];
    }
    public static function law(array $s):array{return self::read($s)['law'];}
}
