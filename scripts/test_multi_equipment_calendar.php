<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/rental_inventory.php';
require dirname(__DIR__).'/server/booking_schedule.php';
require dirname(__DIR__).'/server/booking_calendar_rules.php';
$r=['id'=>'group','equipment'=>'Bruzdownica','asset_id'=>'w','start_date'=>'2030-01-17','end_date'=>'2030-01-18','time'=>'08:30',
    'additional_items'=>[['line_id'=>'extra','equipment'=>'Wiertnica','asset_id'=>'d']]];
$assets=[['id'=>'w','equipment'=>'Bruzdownica'],['id'=>'d','equipment'=>'Wiertnica']];
$schedule=['weekly'=>array_fill(1,7,'07:00-18:00'),'dates'=>[]];
$cat=['products'=>[['name'=>'Wiertnica']]];
$in=['equipment'=>'Wiertnica','month'=>'2030-01','rental_days'=>'1'];
$now=new DateTimeImmutable('2030-01-01',new DateTimeZone('Europe/Warsaw'));
$cal=rm_calendar_month($in,$schedule,$cat,[$r],$assets,$now);
$days=array_column($cal['days'],null,'date');
if($days['2030-01-17']['status']!=='busy'||!in_array('10:00',$days['2030-01-18']['slots'],true)||in_array('09:45',$days['2030-01-18']['slots'],true))throw new RuntimeException('Additional item calendar and 90-minute buffer');
$before=$r;$op=$r;$op['additional_items'][0]['start_date']='2099-01-01';
if(rm_prepare_additional_items($r,$op,null,$assets,'admin')!==''||isset($r['additional_items'][0]['start_date']))throw new RuntimeException('Nested field allowlist');
if(rm_rental_items($r)[1]['start_date']!==$before['start_date'])throw new RuntimeException('Parent dates inherited');
echo "Multi-equipment calendar, buffer and field isolation passed\n";

$wallChaser = ['id'=>'6ab6cfbd73d86','name'=>'Bruzdownica','price_pln_per_day'=>70,'deposit_pln'=>300];
$giraffe = ['id'=>'69384693e2cb9','name'=>'Żyrafa Stanley','price_pln_per_day'=>60,'deposit_pln'=>200];
$bundle = ['id'=>'69385df56774a','name'=>'Zestaw żyrafa z odkurzaczem','price_pln_per_day'=>80,'deposit_pln'=>300];
$catalogue = ['products'=>[$wallChaser,$giraffe,$bundle,$cat['products'][0]]];
$vacuum = ['id'=>'v','equipment'=>'Odkurzacz przemysłowy','asset_kind'=>'vacuum'];
$giraffeAsset = ['id'=>'g','equipment'=>'Żyrafa Stanley','asset_kind'=>'giraffe'];
$copies = [...$assets,$vacuum,$giraffeAsset];
$busy = $before;
$busy['equipment'] = 'Wiertnica';
$busy['asset_id'] = 'd';
$busy['additional_items'] = [['line_id'=>'extra','equipment'=>'Odkurzacz przemysłowy','asset_id'=>'v']];
$solo = ['equipment'=>'Bruzdownica','month'=>'2030-01','rental_days'=>'1'];
$kit = $solo + ['booking_options'=>'{"odkurzacz":1,"tarcze-stalco":2}'];
$daysFor = fn($input,$rows,$inventory=null) => array_column(rm_calendar_month($input,$schedule,$catalogue,$rows,$inventory??$copies,$now)['days'],null,'date');
if ($daysFor($solo,[$busy])['2030-01-17']['status'] !== 'available'
    || $daysFor($kit,[$busy])['2030-01-17']['status'] !== 'busy'
    || $daysFor($kit,[])['2030-01-17']['status'] !== 'available') {
    throw new RuntimeException('Bruzdownica kit must share the physical vacuum pool');
}
$slots = $daysFor($kit,[$busy])['2030-01-18']['slots'];
if (!in_array('10:00',$slots,true) || in_array('09:45',$slots,true)) throw new RuntimeException('Vacuum return buffer');
if ($daysFor($kit,[],[$assets[0],$vacuum + ['in_service'=>true]])['2030-01-17']['status'] !== 'busy') {
    throw new RuntimeException('Vacuum in service cannot make the kit available');
}
$request = $kit + ['start_date'=>'2030-01-17','time'=>'08:30','customer_message'=>'Proszę o kontakt.'];
$saved = rm_booking_apply_request_options($request,$catalogue,[],$copies);
if ($saved['equipment'] !== 'Bruzdownica'
    || !str_contains($saved['customer_message'],'Odkurzacz przemysłowy w zestawie')
    || !str_contains($saved['customer_message'],'× 2 (25 zł/szt.)')
    || !str_contains($saved['customer_message'],'100 zł/doba')
    || !str_contains($saved['customer_message'],'Proszę o kontakt.')) {
    throw new RuntimeException('Selected options must be forwarded to the existing inbox note');
}
foreach ([
    [$request,[$busy]],
    [array_replace($request,['booking_options'=>'{"t-racer":1}']),[]],
    [array_replace($request,['booking_options'=>'{"odkurzacz":2}']),[]],
    [array_replace($request,['booking_options'=>'{"tarcze-stalco":100}']),[]],
    [array_replace($request,['booking_options'=>'{"odkurzacz":"1"}']),[]],
    [array_replace($request,['booking_options'=>['odkurzacz'=>1]]),[]],
] as [$invalid,$rows]) {
    try {rm_booking_apply_request_options($invalid,$catalogue,$rows,$copies);}
    catch (InvalidArgumentException $expected) {continue;}
    throw new RuntimeException('Invalid or newly unavailable option accepted');
}
$legacy = $solo + ['start_date'=>'2030-01-17','time'=>'08:30'];
if (rm_booking_apply_request_options($legacy,$catalogue,[],$copies) !== $legacy) throw new RuntimeException('Legacy form changed');
$withBundle = rm_booking_apply_request_options(array_replace($request,[
    'equipment'=>$giraffe['name'],'booking_options'=>'{"odkurzacz":1}'
]),$catalogue,[],$copies);
if ($withBundle['equipment'] !== $bundle['name']
    || !str_contains($withBundle['customer_message'],'80 zł/doba')
    || isset(rm_booking_public_product($cat['products'][0] + ['price_pln_per_day'=>60,'deposit_pln'=>200],$catalogue)['options'])
    || isset(rm_booking_public_product($giraffe,$catalogue)['options'][0]['bundle'])) {
    throw new RuntimeException('Use existing giraffe kit and expose only public fields');
}
echo "Booking options, kit availability, repricing, legacy requests and inbox summary passed\n";
