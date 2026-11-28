<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/CareerScorePublication.php';
require_once __DIR__.'/ExecutiveCombinedRanking.php';

/** Federated experimental league across both managed executive and career
 * pools. A common points contract and minimum tenure do not calibrate the
 * different economic models; source cohorts remain independently available. */
final class GlobalCompetition
{
    public const VERSION='wp131-global-competition-v1';
    public const MIN_DAYS=CareerScoreContract::MIN_TENURE;
    public static function normalize(array $r):?array{
        if($r['control_days']<self::MIN_DAYS)return null;
        $points=CareerScoreContract::points($r['control_days'],$r['credit_days'],$r['gain_bps']);
        if($r['score']!==$points['score'])throw new \DomainException('Global score arithmetic mismatch');
        if(!in_array($r['mode'],['career','executive'],true)||($r['mode']==='executive'&&$r['credit_days']!==0)
            ||($r['mode']==='career'&&$r['country']!=='FR'))throw new \DomainException('Global score mode mismatch');
        return $r+['credited_days'=>$r['control_days']+$r['credit_days'],
            'tenure_points'=>$points['tenure_points'],'career_credit_points'=>$points['career_credit_points']];
    }
    public static function rank(array $rows):array{
        $qualified=[];
        foreach($rows as $r){$n=self::normalize($r);if($n!==null)$qualified[]=$n;}
        // Equal credited time and income gain give equal ranks, independent
        // of starting directly in office or qualifying via a lawful career.
        $cmp=static fn($a,$b)=>$b['score']<=>$a['score']?:$b['credited_days']<=>$a['credited_days']?:$b['gain_bps']<=>$a['gain_bps'];
        usort($qualified,fn($a,$b)=>$cmp($a,$b)?:strcmp($a['account'],$b['account'])
            ?:strcmp($a['mode'],$b['mode'])?:$a['universe_no']<=>$b['universe_no']?:strcmp($a['series'],$b['series']));
        $out=[];$seen=[];$previous=null;$rank=0;
        foreach($qualified as $r){
            if(isset($seen[$r['account']]))continue;$seen[$r['account']]=true;
            if($previous===null||$cmp($previous,$r)!==0)$rank=count($out)+1;
            $out[]=['rank'=>$rank]+$r;$previous=$r;
        }
        return $out;
    }
    /** Internal read helper also usable by isolated rollback fixtures. */
    public static function collect(\PDO $db,bool $frCareerOnly=false):array{
        if(!$db->inTransaction())throw new \LogicException('Consistent competition snapshot required');
        $rows=[];
        foreach(CareerScorePublication::verifiedRows($db,null,null) as $r){
            $rows[]=['account'=>$r['account'],'country'=>'FR','universe_no'=>$r['universe'],'series'=>$r['series'],
                'mode'=>'career','model'=>'french_career_household_proxy','cohort_sha'=>$r['cohort_sha'],
                'control_days'=>$r['tenure'],'credit_days'=>$r['credit'],'gain_bps'=>$r['gain'],'score'=>$r['score'],
                'through_day'=>$r['through'],'terminal'=>$r['terminal'],'evidence_sha'=>$r['evidence_sha']];
        }
        if(!$frCareerOnly)foreach(ExecutiveCombinedRanking::verifiedRows($db,null) as $r){
            $rows[]=['account'=>$r['account'],'country'=>$r['country'],'universe_no'=>$r['universe_no'],
                'series'=>$r['country'].'-'.$r['generation'],'mode'=>'executive','model'=>$r['model'],'cohort_sha'=>$r['cohort_sha'],
                'control_days'=>$r['control_days'],'credit_days'=>0,'gain_bps'=>$r['gain_bps'],'score'=>$r['score'],
                'through_day'=>$r['through_day'],'terminal'=>$r['left_on']!==null,'evidence_sha'=>null];
        }
        return self::rank($rows);
    }
    public static function read(\PDO $db,AlphaSession $s,int $page=1,?string $snapshot=null):array{
        if(!$s->active())throw new AlphaHttpError(401,'authentication_required');
        if($page<1||$page>500||($page>1&&$snapshot===null)||($snapshot!==null&&!preg_match('/^[a-f0-9]{64}$/D',$snapshot)))
            throw new AlphaHttpError(422,'invalid_score_query');
        if($db->inTransaction())throw new \LogicException('Independent ranking snapshot required');
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
        try{
            require_once __DIR__.'/FrenchV1Release.php';
            $fr=FrenchV1Release::active();$ranked=self::collect($db,$fr);
            $digest=hash('sha256',json_encode(['version'=>self::VERSION,'release_profile'=>$fr?'fr-v1':'international-alpha','rows'=>$ranked],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
            if($snapshot!==null&&!hash_equals($digest,$snapshot))throw new AlphaHttpError(409,'ranking_snapshot_changed');
            $rows=[];foreach(array_slice($ranked,($page-1)*50,50) as $r){
                $account=$r['account'];unset($r['account'],$r['series'],$r['evidence_sha']);
                $rows[]=$r+['player'=>'joueur-'.substr(hash('sha256','wp131-global/'.$account),0,20),'is_you'=>$account===$s->id];
            }
            $db->commit();
            return ['version'=>self::VERSION,'scope'=>'global','page'=>$page,'snapshot'=>$digest,'total'=>count($ranked),'rows'=>$rows,
                'minimum_actual_tenure_days'=>self::MIN_DAYS,'formula'=>'max(0,floor(1000*(T+W)/365.2425)+G_bps)',
                'career_credit_included'=>true,'best_single_period_per_account'=>true,'official_ranking_eligible'=>false,
                'release_profile'=>$fr?'fr-v1':'international-alpha','comparability'=>$fr?'uncalibrated_french_career_cohorts':'uncalibrated_cross_country_and_mode_raw_points','cohort_rankings_retained'=>true];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
