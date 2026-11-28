<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
/** Fictional EU restrictive-measure route with 2027 Council population pin.
 * Ordinary CFSP unanimity and QMV arithmetic; no claim of real member positions. */
final class EuCareerTrade
{
    public const VERSION='fr-eu-restrictive-measures-v1';
    public const MEMBERS=['at','be','bg','hr','cy','cz','dk','ee','fi','fr','de','gr','hu','ie','it','lv','lt','lu','mt','nl','pl','pt','ro','sk','si','es','se'];
    public const POPULATION_2027=['at'=>9197500,'be'=>11955308,'bg'=>6423207,'hr'=>3876002,'cy'=>997361,'cz'=>10931023,'dk'=>6016030,'ee'=>1360745,'fi'=>5632881,'fr'=>69112309,'de'=>83415684,'gr'=>10366586,'hu'=>9488428,'ie'=>5511056,'it'=>59762989,'lv'=>1845096,'lt'=>2887592,'lu'=>689189,'mt'=>588254,'nl'=>18277969,'pl'=>37289701,'pt'=>11424031,'ro'=>19041322,'sk'=>5441257,'si'=>2135107,'es'=>49596376,'se'=>10586000];
    public const POPULATION_TOTAL=453849003;
    public const POPULATION_THRESHOLD=295001852;
    public const POPULATION_SOURCE='https://eur-lex.europa.eu/eli/dec/2026/2607/oj';
    public static function qualifiedMajority(array $votes):array{
        if(count($votes)!==27||array_diff_key(self::POPULATION_2027,$votes)!==[]||array_diff_key($votes,self::POPULATION_2027)!==[])throw new \DomainException('27 Council ballots required');
        $yes=0;$population=0;foreach($votes as $m=>$v){
            if(!in_array($v,['yes','no','abstain'],true))throw new \DomainException('Unknown Council ballot');
            if($v==='yes'){$yes++;$population+=self::POPULATION_2027[$m];}
        }
        return ['yes_members'=>$yes,'non_yes_members'=>27-$yes,'yes_population'=>$population,
            'population_total'=>self::POPULATION_TOTAL,'population_threshold'=>self::POPULATION_THRESHOLD,
            'qualified_majority'=>$yes>=15&&($population>=self::POPULATION_THRESHOLD||27-$yes<4)];
    }
    public const SOURCES=['https://eur-lex.europa.eu/eli/treaty/tfeu_2012/art_215/oj/fra','https://eur-lex.europa.eu/eli/treaty/tfeu_2012/oj?locale=fr'];
    public static function due(array $p):string{return (new \DateTimeImmutable($p['created_on']))->modify('+7 days')->format('Y-m-d');}
    private static function draw(string $seed):int{return (int)(hexdec(substr(hash('sha256',$seed),0,8))%10000);}
    public static function decision(string $world,array $p,string $day):array{
        if($p['from']!=='state_fr'||!str_starts_with($p['id'],'daily-bridge-')||$day!==self::due($p)||$day>=$p['effective_on'])
            throw new \DomainException('Invalid EU review scope or day');
        $base=$world.'|'.$p['id'].'|'.self::VERSION;$cfsp=[];$regulation=[];
        $internal=in_array(substr($p['to'],6),self::MEMBERS,true);
        $joint=false;$approved=false;$qmv=null;
        if($internal)$status='internal_market_route_unavailable';
        else{
            foreach(self::MEMBERS as $m)$cfsp[$m]=($m==='fr'||self::draw($base.'|cfsp|'.$m)<9700)?'yes':'no';
            $unanimous=!in_array('no',$cfsp,true);
            $joint=$unanimous&&self::draw($base.'|joint')<9500;
            if($joint){
                foreach(self::MEMBERS as $m)$regulation[$m]=self::draw($base.'|regulation|'.$m)<7800?'yes':'no';
                $qmv=self::qualifiedMajority($regulation);
            }
            $approved=$joint&&$qmv['qualified_majority'];
            $status=$approved?'approved':(!$unanimous?'cfsp_not_unanimous':(!$joint?'joint_proposal_absent':'qualified_majority_not_reached'));
        }
        return ['version'=>self::VERSION,'policy_id'=>$p['id'],'day'=>$day,'target'=>$p['to'],'status'=>$status,'cfsp_votes'=>$cfsp,
            'joint_proposal'=>$joint,'regulation_votes'=>$regulation,'qualified_majority'=>$qmv,'population_vintage'=>'2027-01-01','population_source'=>self::POPULATION_SOURCE,'parliament_informed'=>$approved,'published'=>$approved,
            'approved'=>$approved,'classification'=>'fictional_eu_procedure_2027_population_pin','source_urls'=>self::SOURCES];
    }
}
