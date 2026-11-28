<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/ForeignUniverseScore.php';
require_once __DIR__.'/UniverseScore.php';

/** One explicitly provisional league over the managed executive pool.
 * Both models use tenure + relative purchasing-power gain, but their economic
 * difficulty is not calibrated across countries. Never merge career scores. */
final class ExecutiveCombinedRanking
{
    public const VERSION='wp131-combined-executive-v1';
    private const LIMIT=10000;
    private static function rows(\PDO $db,string $table,?int $no,bool $foreign):array{
        $sql='SELECT s.*,p.account_id,p.joined_on,p.left_on,u.universe_no,c.committed_day FROM '.$table.'
            s JOIN wp_universe_control_periods p USING(world_id,country_code,generation)
            JOIN wp_universes u USING(world_id) JOIN wp_world_clock c USING(world_id)
            JOIN wp_accounts a ON a.account_id=p.account_id
            WHERE a.enabled=1'.($foreign?' AND s.eligible=1':'').($no===null?'':' AND u.universe_no=?').
            ' ORDER BY s.world_id,s.country_code,s.generation LIMIT '.(self::LIMIT+1);
        $q=$db->prepare($sql);$q->execute($no===null?[]:[$no]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)>self::LIMIT)throw new \DomainException('Combined ranking capacity exceeded');
        $out=[];
        foreach($rows as $r){
            if($foreign)ForeignUniverseScore::assertPeriod($r);else UniverseScore::assertPeriod($r);
            $out[]=['account'=>$r['account_id'],'country'=>$r['country_code'],'universe_no'=>(int)$r['universe_no'],
                'generation'=>(int)$r['generation'],'score'=>(int)$r['score'],'gain_bps'=>(int)$r['gain_bps'],
                'control_days'=>(int)$r['elapsed_control_days'],'through_day'=>$r['through_day'],'left_on'=>$r['left_on'],
                'cohort_sha'=>$r['cohort_sha'],'model'=>$foreign?'foreign_household_proxy':'french_household_proxy'];
        }
        return $out;
    }
    public static function verifiedRows(\PDO $db,?int $no):array{
        return [...self::rows($db,'wp_universe_period_scores',$no,false),...self::rows($db,'wp_foreign_period_scores',$no,true)];
    }
    public static function rank(array $rows):array{
        $cmp=static fn($a,$b)=>$b['score']<=>$a['score']?:$b['control_days']<=>$a['control_days']?:$b['gain_bps']<=>$a['gain_bps'];
        usort($rows,fn($a,$b)=>$cmp($a,$b)?:strcmp($a['account'],$b['account'])?:$a['universe_no']<=>$b['universe_no']?:strcmp($a['country'],$b['country'])?:$a['generation']<=>$b['generation']);
        $out=[];$seen=[];$prev=null;$rank=0;
        foreach($rows as $r){
            if(isset($seen[$r['account']]))continue;$seen[$r['account']]=true;
            if($prev===null||$cmp($prev,$r)!==0)$rank=count($out)+1;
            $out[]=['rank'=>$rank]+$r;$prev=$r;
        }
        return $out;
    }
    public static function read(\PDO $db,AlphaSession $s,?int $no,int $page=1):array{
        if(!$s->active())throw new AlphaHttpError(401,'authentication_required');
        if($page<1||$page>400)throw new AlphaHttpError(422,'invalid_page');
        if($db->inTransaction())throw new \LogicException('Independent ranking snapshot required');
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
        try{
            if($no!==null){$q=$db->prepare('SELECT 1 FROM wp_universes WHERE universe_no=?');$q->execute([$no]);if($q->fetchColumn()===false)throw new AlphaHttpError(404,'not_found');}
            $rows=self::rank(self::verifiedRows($db,$no));
            $out=[];foreach(array_slice($rows,($page-1)*50,50) as $r){
                $account=$r['account'];unset($r['account'],$r['generation']);
                $out[]=$r+['player'=>'joueur-'.substr(hash('sha256','wp102-universe/'.$account),0,20),'is_you'=>$account===$s->id];
            }
            $db->commit();
            return ['version'=>self::VERSION,'scope'=>$no===null?'global':'universe','universe_no'=>$no,'page'=>$page,'total'=>count($rows),
                'rows'=>$out,'official_ranking_eligible'=>false,'comparability'=>'uncalibrated_cross_country_raw_points',
                'career_included'=>false,'missing_scores_excluded'=>true,'basis'=>'best_single_executive_period'];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
