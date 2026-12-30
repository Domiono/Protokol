<?php
declare(strict_types=1);
require __DIR__.'/copy.php';
function ensure(bool $condition): void { if (!$condition) throw new RuntimeException('Fixture failed'); }
$p=['id'=>COPY_ID,'name'=>'Szlifierka 250mm','price'=>150,'deposit'=>800,'booking_options'=>[['id'=>'odkurzacz','amount'=>40],['id'=>'tarcza-subit','amount'=>150]],
    'desc'=>"Pozostałe szczegóły.\r\nMożliwość wynajecia z odkurzaczem + 40 zł doba.\r\n".COPY_WEAR."\r\nTarcza do powłok plastycznych, subitu, lepiku, kleju elastycznego - 150 zł doba",
    'offer_content'=>['price_note'=>'Koszt wynajmu: sama szlifierka 150 zł/doba; z odkurzaczem 190 zł/doba (odkurzacz +40 zł/doba). Zużycie tarczy do betonu dodatkowo: 50 zł za każde rozpoczęte 0,5 mm. Kaucja jest podana poniżej.',
        'questions'=>[['question'=>'Czy szlifierka do betonu może pracować na mokro i na sucho?','answer'=>'Zachowaj to zdanie. '.COPY_VACUUM_OLD],
        ['question'=>'Ile kosztuje zużycie tarczy do betonu?','answer'=>'Zużycie rozliczane jest osobno: '.COPY_WEAR_OLD.' Potwierdź pomiar.'],
        ['question'=>'Inne pytanie','answer'=>'Bez zmian.']]]];
$other=['id'=>'innasprzet','desc'=>'Bez zmian','price'=>40,'extra'=>(object)[]];
$raw=json_encode([$p,$other], JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
$next=change_grinder_copy($raw);
[$new,$same]=json_decode($next,true,512,JSON_THROW_ON_ERROR);
ensure($new['price']===150 && $new['deposit']===800 && $new['booking_options']===$p['booking_options']);
ensure($same['desc']==='Bez zmian' && str_contains($next,'"extra": {}'));
ensure(str_contains($new['desc'],COPY_WEAR) && str_contains($new['desc'],'Pozostałe szczegóły.') && !str_contains($new['desc'],'150 zł'));
ensure($new['offer_content']['price_note']===COPY_NOTE);
ensure(str_contains($new['offer_content']['questions'][0]['answer'],COPY_VACUUM_NEW) && !str_contains($new['offer_content']['questions'][0]['answer'],'40 zł'));
ensure($new['offer_content']['questions'][2]===$p['offer_content']['questions'][2]);
ensure(change_grinder_copy($next)===$next);
$ambiguous=[$p,array_replace($other,['desc'=>$p['desc']])];
try { change_grinder_copy(json_encode($ambiguous,JSON_THROW_ON_ERROR)); }
catch(RuntimeException $e){ echo "COPY_ONLY_TESTS_PASSED\n"; exit(0); }
throw new RuntimeException('Ambiguous old text was not refused');
