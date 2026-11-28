<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/InstitutionalRulebook.php';
require_once __DIR__.'/UniverseIdentityReference.php';
require_once __DIR__.'/CareerProgrammeAutonomy.php';
require_once __DIR__.'/UniverseLobby.php';

final class PlayableScope{
    public static function report():array{
        require_once __DIR__.'/FrenchV1Release.php';
        $fr=FrenchV1Release::active();$countries=[];
        foreach(UniverseIdentityReference::catalogue() as $code=>$r){
            $institutional=InstitutionalRulebook::hasRules($code);
            $shared=in_array($code,UniverseLobby::DIPLOMATIC_COUNTRIES,true);
            $countries[]=['code'=>$code,'shared_diplomatic_slot'=>$shared,'shared_national_institution_clock'=>$shared&&$institutional,
                'shared_domestic_policy'=>$code==='FR','documentary_reference'=>true,'isolated_institutions'=>$institutional,
                'public_economic_career'=>$code==='FR','shared_multicountry_career'=>false,
                'v1_human_playable'=>$code==='FR','classification'=>$code==='FR'?'french_public_alpha':($institutional?'isolated_institution_fixture':'documentary_only')];
        }
        return ['version'=>'wp130-playable-scope-v1','countries'=>$countries,
            'fictional_objectives'=>CareerProgrammeAutonomy::fictionalOptions(CareerProgrammeAutonomy::fictionalObjectives()),
            'official_eligible'=>false,'international_career_pool'=>false,'release_profile'=>$fr?FrenchV1Release::VERSION:'international-alpha','human_playable_countries'=>$fr?['FR']:UniverseLobby::DIPLOMATIC_COUNTRIES,'international_executive_slot_pool'=>!$fr,'international_executive_slot_count'=>$fr?0:count(UniverseLobby::DIPLOMATIC_COUNTRIES),'economic_calibration'=>'experimental_uncalibrated',
            'foreign_experimental_score'=>'country_specific_cohorts_new_claims_only','public_release_qualified'=>false];
    }
}
