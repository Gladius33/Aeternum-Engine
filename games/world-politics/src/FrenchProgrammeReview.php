<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/ProgrammeSourceInventory.php';
final class FrenchProgrammeReview
{
    public static function report():array{
        $p=json_decode(file_get_contents(__DIR__.'/../data/fr-v1-programme-review-2026-11-28.json'),true,32,JSON_THROW_ON_ERROR);
        $base=ProgrammeSourceInventory::report()['people'];
        if($p['schema']!=='fr-v1-programme-review-2026-11-28-v1'||$p['election_year']!==2027||array_keys($p['rows'])!==array_keys($base)||$p['final_ballot_verified']!==false)
            throw new \DomainException('Invalid programme review inventory');
        foreach($p['rows'] as $id=>$r)if($r['url']!==$base[$id]['url']||!in_array($r['access'],['retrieved','restricted'],true)||$r['complete_implementation_verified']!==false||$r['finding']==='')
            throw new \DomainException('Invalid programme source review');
        return $p+['sha256'=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))];
    }
}
