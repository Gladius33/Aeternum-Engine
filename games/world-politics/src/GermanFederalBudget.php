<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/GermanBudgetCompletion.php';

/** Restricted German federal supplementary budget route. Certified fictional
 * evidence only; no claim of real-world legal validity or general-government
 * fiscal effects. Mediation, objections and constitutional review are not inferred. */
final class GermanFederalBudget
{
    public const VERSION='wp130-de-federal-supplementary-budget-v1';
    public const COMPLETE='wp130-de-federal-supplementary-budget-v2';
    private const MAX=10000000000000;
    private array $s;
    public static function reference():array{
        return ['version'=>self::VERSION,'scope'=>'federal_budget_only',
            'sources'=>['https://www.gesetze-im-internet.de/gg/art_110.html',
                'https://www.gesetze-im-internet.de/btgo_2025/__95.html',
                'https://www.gesetze-im-internet.de/gg/art_77.html',
                'https://www.gesetze-im-internet.de/gg/art_78.html',
                'https://www.gesetze-im-internet.de/gg/art_82.html',
                'https://www.gesetze-im-internet.de/gg/art_115.html'],
            'route'=>'government_supplementary_bill_no_mediation_request',
            'comment_window_days'=>21,'mediation_request_window_days'=>21,
            'day_convention'=>'conservative_full_windows; no early opinion acceleration',
            'unimplemented'=>['mediation','objection_override','consent_laws','debt_brake_quantitative_review','federal_to_general_government_bridge'],
            'financial_effect'=>false];
    }
    private static function fields(array $a,array $keys):void{
        $actual=array_keys($a);sort($actual);sort($keys);
        if($actual!==$keys)throw new \InvalidArgumentException('German budget unexpected fields');
    }
    private static function id(mixed $id):void{
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D',$id))throw new \InvalidArgumentException('German budget identifier');
    }
    private static function date(string $d):\DateTimeImmutable{
        $v=\DateTimeImmutable::createFromFormat('!Y-m-d',$d,new \DateTimeZone('UTC'));
        if($v===false||$v->format('Y-m-d')!==$d)throw new \InvalidArgumentException('German budget date');
        return $v;
    }
    private static function plus(string $d,int $n):string{return self::date($d)->modify('+'.$n.' days')->format('Y-m-d');}
    public function __construct(string $world,string $day,int $seats,string $edition=self::VERSION){
        self::id($world);self::date($day);
        if($seats<1||$seats>5000)throw new \InvalidArgumentException('German budget chamber size');
        if(!in_array($edition,[self::VERSION,self::COMPLETE],true))throw new \DomainException('German budget edition');
        $this->s=['version'=>$edition,'world_id'=>$world,'country'=>'DE','start_day'=>$day,'day'=>$day,
            'bundestag_seats'=>$seats,'bills'=>[],'history'=>[]];
    }
    public function snapshot():array{return $this->s;}
    public function advance(string $day):void{
        self::date($day);if($day<$this->s['day'])throw new \DomainException('German budget clock regression');
        $this->s['day']=$day;
    }
    private function unused(string $id):void{
        self::id($id);
        if(count($this->s['history'])>=500||in_array($id,array_column($this->s['history'],'id'),true))
            throw new \DomainException('German budget duplicate or history limit');
    }
    public function draft(string $role,string $id,array $p):array{
        if($role!=='federal_government')throw new \DomainException('Federal government required');
        $this->unused($id);
        self::fields($p,['fiscal_year','receipts_delta_cents','expense_delta_cents','financing_delta_cents']);
        if(!is_int($p['fiscal_year'])||$p['fiscal_year']!==(int)substr($this->s['day'],0,4))
            throw new \DomainException('Supplementary budget must concern current fiscal year');
        if($this->s['version']===self::COMPLETE&&$p['fiscal_year']!==2027)throw new \DomainException('No pinned federal budget for this year');
        foreach(['receipts_delta_cents','expense_delta_cents','financing_delta_cents'] as $k)
            if(!is_int($p[$k])||$p[$k]<-self::MAX||$p[$k]>self::MAX)throw new \InvalidArgumentException('Federal budget amount range');
        if($p['receipts_delta_cents']+$p['financing_delta_cents']!==$p['expense_delta_cents'])
            throw new \DomainException('Unbalanced federal budget amendment');
        foreach($this->s['bills'] as $b)
            if($b['fiscal_year']===$p['fiscal_year']&&in_array($b['status'],['filed','bundestag_passed','mediation_clear','mediation_required','mediation_concluded','objection_pending'],true))
                throw new \DomainException('An unresolved federal budget bill already exists');
        $bill=['id'=>$id]+$p+['filed_on'=>$this->s['day'],'comment_until'=>self::plus($this->s['day'],21),
            'status'=>'filed','bundestag_vote'=>null,'passed_on'=>null,'mediation_until'=>null,
            'mediation_outcome'=>null,'promulgated_on'=>null,'publication_ref'=>null,'effective_on'=>null,'financial_effect'=>false];
        $this->s['bills'][$id]=$bill;
        $this->s['history'][]=['id'=>$id,'day'=>$this->s['day'],'kind'=>'draft','role'=>$role,'payload'=>$p];
        return $bill;
    }
    public function certify(string $role,array $e):array{
        if($role!=='legislation_clerk')throw new \DomainException('Independent legislative evidence required');
        $kind=$e['kind']??null;
        $extra=match($kind){
            'bundestag_vote'=>['yes','no','abstain','absent'],
            'bundesrat_no_mediation','bundesrat_mediation_requested'=>[],
            'promulgation'=>['publication_ref','fiscal_constraints_reviewed'],
            'bundesrat_mediation_ballot','bundesrat_objection_ballot'=>['land_votes'],
            'mediation_closed_no_amendment','scenario_fiscal_review_failed'=>[],
            'bundestag_override'=>['yes','no','abstain','absent'],
            default=>throw new \InvalidArgumentException('Unsupported German budget evidence')
        };
        self::fields($e,array_merge(['evidence_id','world_id','country','bill_id','day','kind'],$extra));
        $this->unused($e['evidence_id']);self::id($e['bill_id']);
        if($e['world_id']!==$this->s['world_id']||$e['country']!=='DE'||$e['day']!==$this->s['day'])
            throw new \DomainException('German budget evidence scope');
        $b=$this->s['bills'][$e['bill_id']]??throw new \DomainException('Unknown federal budget bill');
        if($b['fiscal_year']!==(int)substr($this->s['day'],0,4))throw new \DomainException('Fiscal year elapsed');
        $day=$this->s['day'];
        $newKinds=['bundesrat_mediation_ballot','bundesrat_objection_ballot','mediation_closed_no_amendment','bundestag_override','scenario_fiscal_review_failed'];
        if(in_array($kind,$newKinds,true)&&$this->s['version']!==self::COMPLETE)throw new \DomainException('Unpinned budget evidence');
        if($kind==='bundesrat_mediation_ballot'){
            if($b['status']!=='bundestag_passed'||$day>$b['mediation_until']||GermanBudgetCompletion::countLand($e['land_votes'])<35)
                throw new \DomainException('Invalid mediation majority or timing');
            $b['status']='mediation_required';$b['mediation_outcome']='requested';$b['mediation_requested_on']=$day;$b['mediation_land_votes']=$e['land_votes'];
        }elseif($kind==='mediation_closed_no_amendment'){
            if($b['status']!=='mediation_required'||!isset($b['mediation_requested_on'])||$day<self::plus($b['mediation_requested_on'],7))
                throw new \DomainException('Mediation not completed');
            $b['status']='mediation_concluded';$b['mediation_outcome']='no_amendment';$b['objection_until']=self::plus($day,14);
        }elseif($kind==='bundesrat_objection_ballot'){
            if($b['status']!=='mediation_concluded'||$day<=$b['objection_until'])throw new \DomainException('Objection interval not complete');
            $n=GermanBudgetCompletion::countLand($e['land_votes']);$b['objection_land_votes']=$e['land_votes'];$b['objection_votes']=$n;
            $b['status']=$n>=35?'objection_pending':'mediation_clear';
        }elseif($kind==='bundestag_override'){
            if($b['status']!=='objection_pending')throw new \DomainException('No objection to override');
            $v=[];foreach($extra as $k){if(!is_int($e[$k])||$e[$k]<0||$e[$k]>$this->s['bundestag_seats'])throw new \InvalidArgumentException('Override vote');$v[$k]=$e[$k];}
            if(array_sum($v)!==$this->s['bundestag_seats'])throw new \DomainException('Override seats');
            $pass=$v['yes']>intdiv($this->s['bundestag_seats'],2)&&($b['objection_votes']<46||$v['yes']*3>=2*($v['yes']+$v['no']));
            $b['override_vote']=$v;$b['status']=$pass?'mediation_clear':'rejected';
        }elseif($kind==='scenario_fiscal_review_failed'){
            if($b['status']!=='mediation_clear'||GermanBudgetCompletion::fiscalReview($b,$this->s['bills'],self::plus($day,1)))
                throw new \DomainException('Invalid fiscal review failure');
            $b['status']='fiscal_review_blocked';
        }elseif($kind==='bundestag_vote'){
            if($b['status']!=='filed'||$day<$b['comment_until'])throw new \DomainException('Bundesrat comment window not completed');
            $v=[];foreach($extra as $k){if(!is_int($e[$k])||$e[$k]<0||$e[$k]>$this->s['bundestag_seats'])throw new \InvalidArgumentException('German budget ballot count');$v[$k]=$e[$k];}
            if(array_sum($v)!==$this->s['bundestag_seats']||$v['yes']+$v['no']===0)throw new \DomainException('Invalid Bundestag ballot total');
            // Conservative pilot: require more than half of the chamber present.
            if($v['yes']+$v['no']+$v['abstain']<=intdiv($this->s['bundestag_seats'],2))throw new \DomainException('Pilot quorum missing');
            $b['bundestag_vote']=$v;
            $b['status']=$v['yes']>$v['no']?'bundestag_passed':'rejected';
            if($b['status']==='bundestag_passed'){$b['passed_on']=$day;$b['mediation_until']=self::plus($day,21);}
        }elseif($kind==='bundesrat_mediation_requested'){
            if($b['status']!=='bundestag_passed'||$day>$b['mediation_until'])throw new \DomainException('Mediation request outside route');
            $b['status']='mediation_required';$b['mediation_outcome']='requested_unimplemented';
        }elseif($kind==='bundesrat_no_mediation'){
            if($b['status']!=='bundestag_passed'||$day<=$b['mediation_until'])throw new \DomainException('Mediation window not elapsed');
            $b['status']='mediation_clear';$b['mediation_outcome']='certified_no_request';
        }else{
            if($b['status']!=='mediation_clear'||$e['fiscal_constraints_reviewed']!==true)
                throw new \DomainException('No completed route or independent fiscal review');
            if($this->s['version']===self::COMPLETE&&!GermanBudgetCompletion::fiscalReview($b,$this->s['bills'],self::plus($day,1)))
                throw new \DomainException('Restricted fiscal review failed');
            self::id($e['publication_ref']);
            $b['status']='promulgated';$b['promulgated_on']=$day;$b['publication_ref']=$e['publication_ref'];
            // Scenario convention: next game day; no implicit booking.
            $b['effective_on']=self::plus($day,1);
            if(substr($b['effective_on'],0,4)!==(string)$b['fiscal_year'])throw new \DomainException('Effective date outside fiscal year');
        }
        $this->s['bills'][$b['id']]=$b;
        $this->s['history'][]=['id'=>$e['evidence_id'],'day'=>$day,'kind'=>'evidence','role'=>$role,'payload'=>$e];
        return $b;
    }
    public static function restore(array $s):self{
        if(!in_array($s['version']??null,[self::VERSION,self::COMPLETE],true)||!is_array($s['history']??null)||!array_is_list($s['history']))
            throw new \DomainException('Invalid German federal budget snapshot');
        $x=new self($s['world_id'],$s['start_day'],$s['bundestag_seats'],$s['version']);
        foreach($s['history'] as $h){
            self::fields($h,['id','day','kind','role','payload']);$x->advance($h['day']);
            if($h['kind']==='draft')$x->draft($h['role'],$h['id'],$h['payload']);
            elseif($h['kind']==='evidence'&&$h['id']===($h['payload']['evidence_id']??null))$x->certify($h['role'],$h['payload']);
            else throw new \DomainException('German budget history event');
        }
        $x->advance($s['day']);
        if($x->snapshot()!==$s)throw new \DomainException('German budget replay mismatch');
        return $x;
    }
}
