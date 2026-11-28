<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;

/** Synthetic seat-level votes. Historical composition is not a 2027 prediction.
 * No modeled Bundesrat decision, fiscal-rule certificate or promulgation. */
final class GermanBudgetBallot
{
    public const VERSION='wp130-de-budget-ballot-v1';
    public const HISTORICAL=['cdu'=>164,'csu'=>44,'spd'=>120,'afd'=>152,'greens'=>85,'linke'=>64,'ssw'=>1];
    public static function reference():array{
        return ['version'=>self::VERSION,'classification'=>'fictional_seat_vote_not_real_ballot',
            'historical_election'=>'2025-02-23','historical_seats'=>self::HISTORICAL,
            'source'=>'https://www.bundeswahlleiterin.de/en/bundestagswahlen/2025/ergebnisse/bund-99.html',
            'coalition_source'=>'https://www.bundestag.de/dokumente/textarchiv/2025/kw19-de-kanzlerwahl-1062470',
            'opening_coalition'=>['cdu','csu','spd'],'opening_assumption'=>'historical_composition_carried_to_scenario_opening_until_first_simulated_poll_or_change_of_incumbent',
            'support_yes_bps'=>9500,'opposition_yes_bps'=>500,'support_abstain_bps'=>300,'opposition_abstain_bps'=>1500,'calibrated'=>false];
    }
    public static function scale(array $weights,int $seats):array{
        $total=array_sum($weights);if($total<1||$seats<1||$seats>5000)throw new \DomainException('Invalid seat normalization');
        ksort($weights,SORT_STRING);$out=[];$rem=[];
        foreach($weights as $p=>$n){
            if(!is_int($n)||$n<0||$n>5000)throw new \DomainException('Invalid party weight');
            $out[$p]=intdiv($n*$seats,$total);$rem[$p]=($n*$seats)%$total;
        }
        $parties=array_keys($weights);usort($parties,fn($a,$b)=>($rem[$b]<=>$rem[$a])?:strcmp($a,$b));
        $left=$seats-array_sum($out);for($i=0;$i<$left;$i++)$out[$parties[$i]]++;
        return $out;
    }
    public static function electorate(array $s):?array{
        $g=$s['accountability']??null;$e=$s['electoral']??null;
        if($s['country_code']!=='DE'||$s['legislature']!=='sitting'||($g['status']??null)!=='in_office'||$e===null)return null;
        $n=$g['seats']['bundestag'];
        if($e['status']==='results'&&($e['government']['candidate']??null)===$g['incumbent']){
            $weights=$e['result']['seats'];$support=$e['government']['parties'];
            if(array_sum($weights)!==$n||array_diff($support,array_keys($weights))!==[])return null;
            return ['kind'=>'certified_simulated_election','seats'=>$weights,'support'=>$support,'source_day'=>$e['config']['poll_day']];
        }
        if($e['status']==='scheduled'&&($s['foreign_recurring']['archive']??[])===[]
            &&$g['incumbent']===$g['initial_incumbent']&&$g['history']===[])
            return ['kind'=>'historical_opening_scenario','seats'=>self::scale(self::HISTORICAL,$n),
                'support'=>['cdu','csu','spd'],'source_day'=>'2025-02-23'];
        return null;
    }
    public static function votes(string $world,string $bill,array $electorate):array{
        $seats=$electorate['seats'];ksort($seats,SORT_STRING);$v=['yes'=>0,'no'=>0,'abstain'=>0,'absent'=>0];
        foreach($seats as $party=>$n){
            $support=in_array($party,$electorate['support'],true);
            $yes=$support?9500:500;$abstain=$support?300:1500;
            for($i=0;$i<$n;$i++){
                $draw=hexdec(substr(hash('sha256',self::VERSION.'|'.$world.'|'.$bill.'|'.$electorate['source_day'].'|'.$party.'|'.$i),0,8))%10000;
                $v[$draw<$yes?'yes':($draw<$yes+$abstain?'abstain':'no')]++;
            }
        }
        return $v;
    }
    public static function due(array $s):array{
        $electorate=self::electorate($s);if($electorate===null)return [];
        $out=[];foreach($s['german_federal_budget']['bills'] as $b){
            if($b['status']!=='filed'||$b['comment_until']>$s['day']||$b['fiscal_year']!==(int)substr($s['day'],0,4))continue;
            $v=self::votes($s['world_id'],$b['id'],$electorate);
            if($v['yes']+$v['no']===0)continue;
            $id='de-vote-'.substr(hash('sha256',$s['world_id'].'|'.$b['id']),0,32);
            $out[]=['evidence_id'=>$id,'world_id'=>$s['world_id'],'country'=>'DE','bill_id'=>$b['id'],'day'=>$s['day'],'kind'=>'bundestag_vote']+$v;
        }
        return $out;
    }
}
