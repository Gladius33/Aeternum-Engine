<?php
declare(strict_types=1);
require_once __DIR__.'/../games/world-politics/src/CareerScorePublication.php';
use Aeternum\WorldPolitics\CareerScorePublication as P;
function ck120rank(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$row=fn($a,$u,$s,$score,$gain,$t)=>['account'=>$a,'universe'=>$u,'series'=>$s,'score'=>$score,'gain'=>$gain,'tenure'=>$t];
$rows=[$row('a',2,'a2',2000,100,365),$row('b',1,'b1',2100,100,365),$row('a',1,'a1',2100,100,365),$row('c',2,'c1',2100,50,730),$row('d',2,'d1',1000,0,365)];
$r=P::rank($rows);
ck120rank(array_column($r,'account')===['a','b','c','d'],'dedup and stable ties');
ck120rank(array_column($r,'rank')===[1,1,3,4],'competition rank');
ck120rank($r[0]['series']==='a1'&&$r===P::rank(array_reverse($rows)),'best series deterministic');
echo "PASS WP120 ranking ties, per-account dedup, stable ordering\n";


require_once __DIR__.'/../games/world-politics/src/GlobalCompetition.php';
$g=\Aeternum\WorldPolitics\GlobalCompetition::class;
$c=\Aeternum\WorldPolitics\CareerScoreContract::class;
$mk=static function($id,$mode,$country,$tenure,$credit,$gain,$series='s')use($c){
    return ['account'=>$id,'mode'=>$mode,'country'=>$country,'universe_no'=>1,'series'=>$series,
        'control_days'=>$tenure,'credit_days'=>$credit,'gain_bps'=>$gain,'score'=>$c::points($tenure,$credit,$gain)['score']];
};
$all=[$mk('a','career','FR',365,365,500),$mk('b','executive','DE',730,0,500),
    $mk('a','executive','US',365,0,0,'other'),$mk('c','executive','GB',364,0,999999),$mk('d','executive','JP',365,0,0)];
$ranked=$g::rank($all);
ck120rank(array_column($ranked,'account')===['a','b','d']&&array_column($ranked,'rank')===[1,1,3],'unified credit equality, best period and actual tenure floor');
ck120rank($ranked===$g::rank(array_reverse($all))&&$ranked[0]['career_credit_points']===999,'unified deterministic credit and tie ordering');
$bad=$all[0];$bad['score']++;
try{$g::rank([$bad]);throw new RuntimeException('tampered score accepted');}catch(DomainException $expected){}
$bad=$mk('x','executive','DE',365,365,0);
try{$g::rank([$bad]);throw new RuntimeException('executive career credit accepted');}catch(DomainException $expected){}
$foreign=\Aeternum\WorldPolitics\ForeignUniverseScore::class;
$samples=array_fill(0,365,1000000000);
$rolling=array_slice([...$samples,1365000000],-365);
ck120rank($foreign::points(366,1000000000,$rolling)['gain_bps']===10,'foreign rolling window drops oldest day');
echo "PASS WP131 federated ranking, pre-presidency parity, minimum actual tenure and rolling window\n";
