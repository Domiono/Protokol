<?php
declare(strict_types=1);
require __DIR__.'/../server/offer_content.php';
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
function rejects(callable $call){try{$call();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid content accepted');}
$p=['id'=>'6abd5dfc9d518','name'=>'Szlifierka do betonu i posadzek 250mm','price'=>130];
$before=rm_offer_for_editor($p);
check(str_contains($before['offer_content']['price_note'],'Dodatki do rezerwacji'),'Price summary points to structured options');
check(count($before['offer_content']['questions'])===5,'Existing FAQs imported');
check(str_contains($before['offer_content']['booking_text'],'16:00 do 16:00'),'Rental period retained');
$input=$before;
$input['offer_content']['title']='Zmieniony nagłówek <script>x</script>';
$input['offer_content']['intro']="Pierwsza linia\nDruga linia";
$input['offer_content']['questions']=[['question'=>'Własne pytanie?','answer'=>'Własna odpowiedź & szczegóły']];
$input['offer_content']['related']=[['url'=>'/sprzet-budowlany/','label'=>'Własny link']];
$after=array_replace($p,rm_save_offer_content($p,$input));
$html=rentmor_offer_details($after);
check(str_contains($html,'Własne pytanie?')&&!str_contains($html,'Ile kosztuje zużycie tarczy'),'Default FAQ replaced, no duplicate');
check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'Text escaped');
check(str_contains($html,'Druga linia'),'Multiline intro');
check(str_contains($html,'href="/sprzet-budowlany/"'),'Edited related link');
check(str_contains(rentmor_offer_details($after,false),'Własny link'),'Explicitly edited related links remain visible');
check(!str_contains(rentmor_offer_details($p,false),'Sprzęt przydatny do tego zadania'),'Automatic related renderer respected for defaults');
check(rm_offer_content($after)===rm_offer_for_editor($after)['offer_content'],'Web and app use same values');
check(rm_save_offer_content($after,[])===['offer_content'=>$after['offer_content']],'Old clients retain edited fields');
check(rm_save_offer_content($p,[])===[],'Old client does not materialize defaults');
rejects(fn()=>rm_save_offer_content($after,$input));
rejects(fn()=>rm_save_offer_content($p,['offer_content'=>[]]));
$empty=$before;foreach(rm_offer_fields() as $key=>$label)$empty['offer_content'][$key]='';$empty['offer_content']['questions']=[];$empty['offer_content']['related']=[];
$cleared=array_replace($p,rm_save_offer_content($p,$empty));
check(!str_contains(rentmor_offer_details($cleared),'MSW-FG-250'),'Intentional empty values retained');
$bad=$before['offer_content'];$bad['guide']='javascript:alert(1)';rejects(fn()=>rm_validate_offer_content($bad));
$bad['guide']='//outside.test/';rejects(fn()=>rm_validate_offer_content($bad));
$bad=$before['offer_content'];$bad['questions']=[['question'=>'Niepełne?','answer'=>'']];rejects(fn()=>rm_validate_offer_content($bad));
$bad=$before['offer_content'];$bad['intro']=str_repeat('a',16001);rejects(fn()=>rm_validate_offer_content($bad));
check(rm_offer_revision($p)!==rm_offer_revision(array_replace($p,['price'=>140])),'Concurrent price change protects derived price summary');
$new=rm_offer_for_editor([]);$new['offer_content']['intro']='Nowa oferta';check(isset(rm_save_offer_content([],$new)['offer_content']),'New offer works');
$source=file_get_contents(__DIR__.'/../server/protocol_sync.php');
check(strpos($source,"if ($"."role !== 'admin')",strpos($source,"if ($"."action === 'product_save'"))<strpos($source,'rm_save_offer_content($old,$op)'),'Admin check before save');
$contentValidation = strpos($source,'rm_save_offer_content($old,$op)');
$optionValidation = strpos($source,'rm_save_booking_options($old,$op)');
$photoWrite = strpos($source,'file_put_contents($destination,$binary,LOCK_EX)');
check($contentValidation !== false && $optionValidation !== false && $photoWrite !== false
    && $contentValidation < $photoWrite && $optionValidation < $photoWrite,'Validation before photo writes');
check(str_contains($source,"array_replace($"."old,$"."item,$"."offerContent,$"."bookingOptions)"),'Unknown product properties preserved');
echo "PASS: full offer defaults, CRUD, shared values, concurrency, legacy clients, escaping, links, limits, new offers and integration\n";

$chaser = ['id'=>'6ab6cfbd73d86', 'name'=>'Bruzdownica Stalco', 'price'=>70, 'deposit'=>200];
$fields = rm_booking_option_editor($chaser);
check($fields['booking_options'][0]['amount'] === 100, 'Existing rate prefilled');
$fields['booking_options'][0]['amount'] = '115,50';
$updated = array_replace($chaser, rm_save_booking_options($chaser, $fields));
$public = rm_booking_public_product($updated + ['price_pln_per_day'=>70,'deposit_pln'=>200], ['products'=>[]]);
check($public['options'][0]['set_rate'] === 115.5, 'Booking price from saved catalogue');
check(str_contains(rentmor_offer_details($updated), '115,5 zł/doba za zestaw'), 'Offer uses edited price');
check(!str_contains(rentmor_offer_details($updated), '100 zł'), 'Old set rate gone in structured display');
check(rm_save_booking_options($updated, []) === [], 'Old clients keep existing add-ons');
rejects(fn()=>rm_save_booking_options($updated, $fields));
$cleared = array_replace($updated, rm_save_booking_options($updated, ['booking_options_revision'=>rm_booking_option_revision($updated)]));
check(rm_booking_option_config($cleared) === [], 'Remove all options without resurrecting default prices');
$newOptions = ['booking_options_revision'=>rm_booking_option_revision([]),
    'booking_options'=>[['label'=>'Worek <test>', 'mode'=>'unit', 'amount'=>'6.50']]];
$created = rm_save_booking_options([], $newOptions);
check($created['booking_options'][0]['amount'] === 6.5 && $created['booking_options'][0]['id'] !== '',
    'New offer creates its own option and ID');
check(str_contains(rentmor_offer_details($created), 'Worek &lt;test&gt;'), 'Option label escaped');
$bad = $newOptions;
$bad['booking_options'][0]['amount'] = '6.501';
rejects(fn()=>rm_save_booking_options([], $bad));
$bad['booking_options'][0]['mode'] = 'linked';
rejects(fn()=>rm_save_booking_options([], $bad));
$double = $fields;
$double['booking_options'][] = ['label'=>'Drugi zestaw', 'mode'=>'bundle', 'amount'=>'125'];
rejects(fn()=>rm_save_booking_options($chaser, $double));
$description = "Dwie tarcze do pracy\r\n\r\nZestaw: Bruzdownica z odkurzaczem 100 zł za dobę. \n\r\nMożliwość dokupienia tarcz diamentowych firmy Stalco - 25 zł za tarczę.\nOpis zastosowania";
$clean = rm_booking_remove_legacy_price_text($chaser, $description);
check(!str_contains($clean, '100 zł') && !str_contains($clean, '25 zł') && str_contains($clean, 'Opis zastosowania'),
    'Remove recognised legacy amounts without removing description');
check(rm_booking_remove_legacy_price_text(['id'=>'other'], $description) === $description,
    'Leave custom descriptions alone');
$washer = "Cena 160 zł / doba\r\n\r\n&gt; Z zestawem do mycia kostki - przystawka T-racer 30cm. \r\n\r\n- Cena 210 zł / doba";
$cleanWasher = rm_booking_remove_legacy_price_text(['id'=>'6939555d972d7'], $washer);
check(str_contains($cleanWasher, '160 zł') && !str_contains($cleanWasher, '210 zł') && str_contains($cleanWasher, 'T-racer 30cm'),
    'Only remove the legacy T-Racer price after the accessory heading and blank line');
$linkedProduct = ['id'=>'69384693e2cb9'];
$linked = rm_save_booking_options($linkedProduct, rm_booking_option_editor($linkedProduct));
$warehouse = ['products'=>[['id'=>'69385df56774a','name'=>'Zestaw żyrafa z odkurzaczem','price_pln_per_day'=>105,'deposit_pln'=>300]]];
check(rm_booking_options($linkedProduct + $linked, $warehouse)[0]['set_rate'] === 105, 'Linked kit reads live price from kit offer');
echo "PASS: options pricing, legacy defaults, new offers, validation, clearing, linked kits and public display\n";
