<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;

/** Opt-in fictional economic preferences; never actual national legal powers. */
final class ForeignBudgetProgramme
{
    public const VERSION='wp128-foreign-budget-programme-v1';
    public const PROFILES=[
        'manual'=>['receipts_change_bps'=>0,'primary_spending_change_bps'=>0],
        'consolidation'=>['receipts_change_bps'=>500,'primary_spending_change_bps'=>-500],
        'public_services'=>['receipts_change_bps'=>500,'primary_spending_change_bps'=>500],
        'lower_receipts'=>['receipts_change_bps'=>-500,'primary_spending_change_bps'=>-500],
        'investment'=>['receipts_change_bps'=>0,'primary_spending_change_bps'=>500],
    ];
    private static function q(\PDO $db,string $sql,array $args):\PDOStatement{
        if(!$db->inTransaction())throw new \LogicException('Foreign programme requires fenced transaction');
        $q=$db->prepare($sql);$q->execute($args);return $q;
    }
    public static function validate(array $body):void{
        $keys=array_keys($body);sort($keys);
        if($keys!==['opening_sha','programme']||!is_string($body['programme'])||!isset(self::PROFILES[$body['programme']])
            ||!is_string($body['opening_sha'])||!preg_match('/^[a-f0-9]{64}$/D',$body['opening_sha']))
            throw new \InvalidArgumentException('Invalid fictional budget programme');
    }
    public static function choose(\PDO $db,string $world,string $country,int $generation,string $day,string $sha,array $body):array{
        self::validate($body);
        if($country==='FR'||!in_array($country,UniverseLobby::DIPLOMATIC_COUNTRIES,true)||!hash_equals($sha,$body['opening_sha']))
            throw new \DomainException('Foreign programme scope or stale fiscal checkpoint');
        self::q($db,'INSERT INTO wp_foreign_budget_programmes(world_id,country_code,programme,selected_on,generation) VALUES(?,?,?,?,?)
            ON DUPLICATE KEY UPDATE programme=VALUES(programme),selected_on=VALUES(selected_on),generation=VALUES(generation)',
            [$world,$country,$body['programme'],$day,$generation]);
        return self::describe($body['programme'],$day,$generation);
    }
    public static function describe(string $programme,?string $selected=null,?int $generation=null):array{
        if(!isset(self::PROFILES[$programme]))throw new \DomainException('Unknown foreign budget programme');
        return ['version'=>self::VERSION,'programme'=>$programme,'selected_on'=>$selected,'selected_generation'=>$generation,
            'parameters'=>self::PROFILES[$programme],'legal_effect'=>false,'classification'=>'fictional_standing_scenario_not_real_manifesto'];
    }
    public static function read(\PDO $db,string $world,string $country):array{
        $r=self::q($db,'SELECT programme,selected_on,generation FROM wp_foreign_budget_programmes WHERE world_id=? AND country_code=?',[$world,$country])->fetch(\PDO::FETCH_ASSOC);
        return $r===false?self::describe('manual'):self::describe($r['programme'],$r['selected_on'],(int)$r['generation']);
    }
    public static function active(\PDO $db,string $world,string $day):array{
        $rows=self::q($db,'SELECT p.*,s.closed_on FROM wp_foreign_budget_programmes p JOIN wp_universe_slots s USING(world_id,country_code)
            WHERE p.world_id=? AND p.selected_on<? ORDER BY p.country_code FOR UPDATE',[$world,$day])->fetchAll(\PDO::FETCH_ASSOC);
        $out=[];foreach($rows as $r){
            if($r['country_code']==='FR'||!in_array($r['country_code'],UniverseLobby::DIPLOMATIC_COUNTRIES,true))throw new \DomainException('Foreign programme country');
            if($r['closed_on']!==null||$r['programme']==='manual')continue;
            $out[$r['country_code']]=self::describe($r['programme'],$r['selected_on'],(int)$r['generation']);
        }
        return $out;
    }
    public static function reset(\PDO $db,string $world,string $country):void{
        self::q($db,'DELETE FROM wp_foreign_budget_programmes WHERE world_id=? AND country_code=?',[$world,$country]);
    }
    public static function effective(?array $explicit,?array $standing):?array{
        return $explicit??($standing===null?null:$standing['parameters']);
    }
}
