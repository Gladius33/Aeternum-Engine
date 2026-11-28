<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/CampaignScore.php';

/** Uncalibrated country-specific competition, never mixed with FR or career scores.
 * Claim-time baseline; up to 365 own-control daily purchasing-power samples.
 * Missing/out-of-range observations permanently exclude the affected period. */
final class ForeignUniverseScore
{
    public const VERSION='wp131-foreign-executive-score-v1';
    private static function q(\PDO $db,string $sql,array $p=[]):\PDOStatement{$q=$db->prepare($sql);$q->execute($p);return $q;}
    private static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);}
    private static function digest(array $a):string{return hash('sha256',self::json($a));}
    private static function index(mixed $v):bool{return is_int($v)&&$v>=1&&$v<=1000000000000;}
    private static function days(string $a,string $b):int{return (int)(new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->format('%r%a');}
    public static function points(int $days,int $opening,array $samples):?array{
        if(!self::index($opening)||$days<0||$days>7305||!array_is_list($samples)||count($samples)!==min(365,$days))return null;
        foreach($samples as $v)if(!self::index($v))return null;
        $mean=$samples===[]?$opening:intdiv(array_sum($samples),count($samples));
        $gain=intdiv($mean*10000,$opening)-10000;
        if($gain>1000000||$gain< -10000)return null;
        return ['mean_index'=>$mean,'gain_bps'=>$gain,...CampaignScore::points($days,$gain)];
    }
    public static function claim(\PDO $db,string $world,string $country,int $generation,string $day,array $r):void{
        if(!$db->inTransaction())throw new \LogicException('Foreign score claim transaction required');
        if($country==='FR'||$r['config']['version']!==NationalFiscalWorldStore::VERSION)return;
        $index=$r['state']['households'][$country]['purchasing_power_index']??null;
        if(!self::index($index))return;
        $cohort=self::digest(['version'=>self::VERSION,'country'=>$country,'fiscal_config_sha'=>$r['config_sha'],
            'institutional_budget_model'=>$country==='DE'?($r['institutional_budget_model']??null):null]);
        self::q($db,'INSERT INTO wp_foreign_period_scores(world_id,country_code,generation,cohort_sha,opening_index,opening_source_sha,latest_source_sha,through_day,samples_json,samples_sha) VALUES(?,?,?,?,?,?,?,?,?,?)',
            [$world,$country,$generation,$cohort,$index,$r['state_sha'],$r['state_sha'],$day,'[]',self::digest([])]);
    }
    private static function samples(array $r):array{
        $a=json_decode($r['samples_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($a)||!hash_equals($r['samples_sha'],self::digest($a)))throw new \DomainException('Foreign score samples integrity');
        return $a;
    }
    public static function publish(\PDO $db,string $world,string $previous,string $day,array $households,string $source):void{
        if(!$db->inTransaction()||self::days($previous,$day)!==1)throw new \LogicException('Foreign score common tick required');
        $rows=self::q($db,'SELECT s.*,p.joined_on FROM wp_foreign_period_scores s JOIN wp_universe_control_periods p USING(world_id,country_code,generation)
            JOIN wp_universe_slots a USING(world_id,country_code,generation) WHERE s.world_id=? AND p.left_on IS NULL AND a.account_id=p.account_id AND s.eligible=1 ORDER BY s.country_code FOR UPDATE',[$world])->fetchAll(\PDO::FETCH_ASSOC);
        foreach($rows as $r){
            $cc=$r['country_code'];$days=self::days($r['joined_on'],$day);
            if($r['through_day']!==$previous||(int)$r['elapsed_control_days']!==$days-1)throw new \DomainException('Foreign score tick discontinuity');
            $samples=self::samples($r);$prior=self::points($days-1,(int)$r['opening_index'],$samples);
            if($prior===null||$prior['score']!==(int)$r['score']||$prior['gain_bps']!==(int)$r['gain_bps'])throw new \DomainException('Foreign score prior arithmetic');
            $index=$households[$cc]['purchasing_power_index']??null;
            if(self::index($index)){$samples[]=$index;$samples=array_slice($samples,-365);}
            $p=self::index($index)?self::points($days,(int)$r['opening_index'],$samples):null;
            if($p===null){
                self::q($db,'UPDATE wp_foreign_period_scores SET eligible=0 WHERE world_id=? AND country_code=? AND generation=?',[$world,$cc,$r['generation']]);continue;
            }
            self::q($db,'UPDATE wp_foreign_period_scores SET through_day=?,latest_source_sha=?,samples_json=?,samples_sha=?,elapsed_control_days=?,gain_bps=?,score=? WHERE world_id=? AND country_code=? AND generation=?',
                [$day,$source,self::json($samples),self::digest($samples),$days,$p['gain_bps'],$p['score'],$world,$cc,$r['generation']]);
        }
    }
    public static function cohorts(\PDO $db,?int $no):array{
        $where=$no===null?'':' AND u.universe_no=?';
        $rows=self::q($db,'SELECT s.country_code,s.cohort_sha,COUNT(DISTINCT p.account_id) players FROM wp_foreign_period_scores s
            JOIN wp_universe_control_periods p USING(world_id,country_code,generation) JOIN wp_universes u USING(world_id)
            JOIN wp_accounts a ON a.account_id=p.account_id WHERE a.enabled=1 AND s.eligible=1'.$where.' GROUP BY s.country_code,s.cohort_sha ORDER BY s.country_code,s.cohort_sha LIMIT 200',
            $no===null?[]:[$no])->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(fn($r)=>['country'=>$r['country_code'],'cohort_sha'=>$r['cohort_sha'],'players'=>(int)$r['players']],$rows);
    }
    public static function assertPeriod(array $r):array{
        $end=$r['left_on']??$r['committed_day'];$days=self::days($r['joined_on'],$end);
        $p=self::points($days,(int)$r['opening_index'],self::samples($r));
        if($r['country_code']==='FR'||(int)$r['eligible']!==1||$end>$r['committed_day']||$r['through_day']!==$end
            ||$p===null||$days!==(int)$r['elapsed_control_days']||$p['score']!==(int)$r['score']||$p['gain_bps']!==(int)$r['gain_bps'])
            throw new \DomainException('Foreign score published arithmetic');
        return $p;
    }
    public static function rankings(\PDO $db,AlphaSession $s,?int $no,string $cohort,int $page=1):array{
        if(!$s->active())throw new AlphaHttpError(401,'authentication_required');
        if(!preg_match('/^[a-f0-9]{64}$/D',$cohort)||$page<1||$page>100000)throw new AlphaHttpError(422,'invalid_score_query');
        $where=$no===null?'':' AND u.universe_no=?';$offset=($page-1)*50;
        $rows=self::q($db,'WITH candidates AS (
          SELECT s.*,p.account_id,p.joined_on,p.left_on,u.universe_no,c.committed_day FROM wp_foreign_period_scores s
          JOIN wp_universe_control_periods p USING(world_id,country_code,generation) JOIN wp_universes u USING(world_id)
          JOIN wp_world_clock c USING(world_id) JOIN wp_accounts a ON a.account_id=p.account_id
          WHERE a.enabled=1 AND s.eligible=1 AND s.cohort_sha=?'.$where.'),
          choices AS (SELECT candidates.*,ROW_NUMBER() OVER(PARTITION BY account_id ORDER BY score DESC,elapsed_control_days DESC,gain_bps DESC,universe_no,generation) AS selection_no FROM candidates),
          ranked AS (SELECT choices.*,RANK() OVER(ORDER BY score DESC,elapsed_control_days DESC,gain_bps DESC) AS rank_no FROM choices WHERE selection_no=1)
          SELECT * FROM ranked ORDER BY rank_no,account_id LIMIT 50 OFFSET '.$offset,$no===null?[$cohort]:[$cohort,$no])->fetchAll(\PDO::FETCH_ASSOC);
        $out=[];foreach($rows as $r){
            $end=$r['left_on']??$r['committed_day'];$days=self::days($r['joined_on'],$end);
            $p=self::assertPeriod($r);
            $out[]=['rank'=>(int)$r['rank_no'],'player'=>'joueur-'.substr(hash('sha256','wp102-universe/'.$r['account_id']),0,20),
                'is_you'=>$r['account_id']===$s->id,'country'=>$r['country_code'],'universe_no'=>(int)$r['universe_no'],
                'joined_on'=>$r['joined_on'],'through_day'=>$end,'left_on'=>$r['left_on'],'control_days'=>$days,
                'opening_index'=>(int)$r['opening_index'],'rolling_index'=>$p['mean_index'],'gain_bps'=>$p['gain_bps'],'score'=>$p['score']];
        }
        return ['version'=>self::VERSION,'scope'=>$no===null?'global':'universe','universe_no'=>$no,'cohort_sha'=>$cohort,'page'=>$page,
            'rows'=>$out,'official_ranking_eligible'=>false,'classification'=>'uncalibrated_country_specific_household_proxy','all_country_scores_available'=>false];
    }
}
