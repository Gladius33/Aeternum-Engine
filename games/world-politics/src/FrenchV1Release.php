<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/CampaignCandidate.php';

/** Product scope, not proof of release qualification. Default public mode
 * is the French career pool only. The existing alpha is explicit opt-in. */
final class FrenchV1Release
{
    public const VERSION='fr-v1';
    public static function active():bool{return getenv('WP_RELEASE_PROFILE')!=='international-alpha';}
    public static function candidateAllowed(string $id):bool{
        return (array_column(CampaignCandidate::candidateDirectory2027(),null,'reference_id')[$id]['programme_complete']??false)===true;
    }
    public static function options(array $r):array{
        if(!self::active())return $r;
        foreach(['provisional_programme_choices','campaign_2027_choices'] as $k)
            foreach($r[$k]??[] as $i=>$p){
                $ok=self::candidateAllowed($p['reference_id']??$p['id']);
                $r[$k][$i]['playable']=$ok;
                if(!$ok){$r[$k][$i]['availability_code']='programme_incomplete';$r[$k][$i]['availability_label_fr']='Programme encore non disponible';}
            }
        require_once __DIR__.'/FrenchProgrammeReview.php';$r['programme_source_review']=FrenchProgrammeReview::report();
        $r['explicit_v1_source_editions_allowed']=false;$r['release_profile']=self::VERSION;
        return $r;
    }
    public static function guard(\PDO $db,string $method,string $path):void{
        if(!self::active())return;
        if($path==='/api/v1/me'||str_starts_with($path,'/api/v1/me/')||$path==='/api/v1/session'
            ||$path==='/api/v1/candidate-options'||$path==='/api/v1/national-renewal-calendar'
            ||preg_match('~^/api/v1/global-competition(?:/[1-9][0-9]{0,2}/[a-f0-9]{64})?$~D',$path)
            ||preg_match('~^/api/v1/career-worlds/(?:capabilities|join|public(?:/[1-9][0-9]{0,5})?|rankings/(?:global|[1-9][0-9]{0,8})/(?:cohorts|[a-f0-9]{64}(?:/[1-9][0-9]{0,2}/[a-f0-9]{64})?))$~D',$path))return;
        if(preg_match('~^/api/v1/career-worlds/(world-[a-f0-9]{32})/(career|characters|economy|cabinet|policy-proposals|institutions|bills|ordinary-votes|assembly-candidacy|senate-candidacy|parliament-resignation|campaign-activity|diplomacy|constitutional-actions|discretionary-aid)$~D',$path,$m)){
            $q=$db->prepare('SELECT 1 FROM wp_career_public_worlds WHERE world_id=?');$q->execute([$m[1]]);
            if($q->fetchColumn()!==false)return;
        }
        throw new AlphaHttpError(404,'not_available_in_french_v1');
    }
}
