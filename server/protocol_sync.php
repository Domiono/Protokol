<?php
// RentMor protocol sync API. Upload beside protocol.php.
declare(strict_types=1);
require_once __DIR__ . '/private_rental_files.php';
require_once __DIR__ . '/offer_content.php';
if (rm_rental_maintenance()) { header('Retry-After: 30'); http_response_code(503); exit('{"ok":false,"error":"Trwa konserwacja magazynu danych."}'); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function rm_json_response(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function rm_read_json_file(string $path, array $fallback): array {
    if (!file_exists($path)) return $fallback;
    if (!is_file($path)) rm_json_response(503, ['ok'=>false,'error'=>'Dane są chwilowo niedostępne. Zapis wstrzymany.']);
    $raw = @file_get_contents($path);
    $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    // Never turn a malformed database into []: a later save would erase records.
    if (!is_array($data)) rm_json_response(503, ['ok'=>false,'error'=>'Dane są uszkodzone lub nieczytelne. Zapis wstrzymany.']);
    return $data;
}
function rm_write_json_atomic(string $path, array $data): bool {
    $json = json_encode(array_values($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)) { @unlink($tmp); return false; }
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}
function rm_device_role(string $file): string {
    $token = (string)($_COOKIE['rm_protocol_device'] ?? '');
    if ($token === '') return '';
    $data = rm_read_json_file($file, ['devices'=>[]]);
    foreach (($data['devices'] ?? []) as $device) {
        if (!empty($device['active']) && !empty($device['token_hash']) &&
            hash_equals((string)$device['token_hash'], hash('sha256', $token))) {
            // Unknown/missing roles must never acquire administrator privileges.
            $role = $device['role'] ?? '';
            return in_array($role, ['admin', 'assistant'], true) ? $role : '';
        }
    }
    return '';
}
function rm_text(array $input, string $key, int $max = 4000): string {
    $value = trim((string)($input[$key] ?? ''));
    return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}

function rm_phone_key(string $value): string {
    $value = trim($value);
    if ($value === '' || !preg_match('/^[+0-9() .\\-]+$/', $value)) return '';
    $digits = preg_replace('/\\D+/', '', $value);
    if (strlen($digits) === 11 && str_starts_with($digits, '48')) $digits = substr($digits, 2);
    if (strlen($digits) === 9) return $digits;
    if (strlen($digits) >= 10 && strlen($digits) <= 15) return '+' . $digits;
    return '';
}

function rm_expire_protocol_photos(string $file): void {
    if (!is_file($file)) return;
    $lock = fopen($file . '.lock', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) { if ($lock) fclose($lock); return; }
    $protocols = rm_read_json_file($file, []);
    $changed = false;
    $cutoff = time() - (90 * 86400);
    foreach ($protocols as &$protocol) {
        if (!is_array($protocol) || empty($protocol['photos_base64']) || !is_array($protocol['photos_base64'])) continue;
        $uploadedAt = strtotime((string)($protocol['photos_uploaded_at'] ?? $protocol['created_at'] ?? ''));
        if ($uploadedAt !== false && $uploadedAt <= $cutoff) {
            unset($protocol['photos_base64'], $protocol['photo_base64']);
            $protocol['photos_expired'] = true;
            $protocol['photos_deleted_at'] = date('Y-m-d H:i:s');
            $changed = true;
        }
    }
    unset($protocol);
    if ($changed) rm_write_json_atomic($file, $protocols);
    flock($lock, LOCK_UN);
    fclose($lock);
}

require_once __DIR__ . '/rental_inventory.php';

$role = rm_device_role(__DIR__ . '/protocol_devices.json');
if ($role === '') { require_once __DIR__.'/admin_auth.php'; rm_security_log('api_unauthorized'); rm_json_response(401, ['ok'=>false, 'error'=>'Urządzenie nieaktywne. Połącz się z internetem i aktywuj je ponownie.']); }

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
// Native Android already sends this header. Cross-site HTML forms cannot set it.
if ($method === 'POST' && ($_SERVER['HTTP_X_RENTMOR_SYNC'] ?? '') !== '1') {
    rm_json_response(403, ['ok'=>false, 'error'=>'Brak nagłówka uwierzytelnienia aplikacji.']);
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if (($_GET['view'] ?? '') === 'search_console') {
    rm_json_response(410, ['ok'=>false, 'error'=>'Integracja Search Console została wycofana. Zaktualizuj aplikację.']);
}
if (($_GET['view'] ?? '') === 'ai_knowledge') {
    require_once __DIR__.'/ai_app_knowledge.php';
    rm_ai_app_knowledge_handle($role,$method);
}
if (($_GET['view'] ?? '') === 'notebook') {
    require_once __DIR__ . '/notebook_sync.php';
    rm_notebook_handle($role,$method);
}
// Token registration never returns Firebase credentials or other devices' tokens.
if (($_GET['view'] ?? '') === 'push_token') {
    if ($method !== 'POST') rm_json_response(405,['ok'=>false,'error'=>'Niedozwolona metoda.']);
    if (($_SERVER['HTTP_X_RENTMOR_SYNC'] ?? '') !== '1') rm_json_response(403,['ok'=>false,'error'=>'Brak nagłówka uwierzytelnienia aplikacji.']);
    $rawPush=file_get_contents('php://input');
    if(!is_string($rawPush)||strlen($rawPush)>6000)rm_json_response(400,['ok'=>false,'error'=>'Nieprawidłowe dane push.']);
    $input=json_decode($rawPush,true);
    if(!is_array($input))rm_json_response(400,['ok'=>false,'error'=>'Nieprawidłowe dane push.']);
    $token=$input['token']??'';
    if(!is_string($token)||($token!==''&&!preg_match('/^[A-Za-z0-9:._-]{40,4096}$/D',$token)))
        rm_json_response(400,['ok'=>false,'error'=>'Nieprawidłowy token.']);
    require_once __DIR__.'/push_bridge.php';
    // Non-admin devices may unregister a previously assigned token,
    // but only active admin devices may register new tokens.
    $enabled=($input['enabled'] ?? false) === true;
    $authorized=$role==='admin' && $enabled;
    $ok=rm_push_register(rm_push_device_hash(),$token,$authorized);
    if(!$ok)rm_json_response(503,['ok'=>false,'error'=>'Magazyn tokenów jest niedostępny.']);
    rm_json_response(200,['ok'=>true,'push_enabled'=>$authorized]);
}

// Safe read-only diagnostics: only this authenticated administrator device's state.
if (($_GET['view'] ?? '') === 'push_status') {
    if ($method !== 'GET') rm_json_response(405,['ok'=>false,'error'=>'Niedozwolona metoda.']);
    if ($role !== 'admin') rm_json_response(403,['ok'=>false,'error'=>'Dostęp tylko dla administratora.']);
    require_once __DIR__.'/push_bridge.php';
    $keyPath=rm_push_private_dir().'/fcm-service-account.json';
    $keyExists=is_file($keyPath);
    $keyReadable=$keyExists && is_readable($keyPath);
    $account=rm_push_read_json($keyPath);
    $registered=false;
    foreach (rm_push_read_json(rm_push_registry_file()) as $entry) {
        if (!is_array($entry) || !isset($entry['device_hash'])) continue;
        if (hash_equals((string)$entry['device_hash'],rm_push_device_hash()) &&
            !empty($entry['token']) && (int)($entry['updated'] ?? 0)>time()-90*86400) {
            $registered=true;break;
        }
    }
    $folder=rm_push_private_dir();
    $storageReady=is_dir($folder) ? is_writable($folder) : is_writable(dirname($folder));
    rm_json_response(200,[
        'ok'=>true,
        'server_configured'=>isset($account['client_email'],$account['private_key'],$account['project_id']),
        'key_exists'=>$keyExists, 'key_readable'=>$keyReadable,
        'registered'=>$registered, 'storage_writable'=>$storageReady
    ]);
}

// Mortii decisions use the same activated admin device and native write header.
if(($_GET['view']??'')==='mortii'){
    if($role!=='admin')rm_json_response(403,['ok'=>false,'error'=>'Tylko administrator.']);
    if($method!=='POST')rm_json_response(405,['ok'=>false,'error'=>'Wymagany POST.']);
    if(($_SERVER['HTTP_X_RENTMOR_SYNC']??'')!=='1')rm_json_response(403,['ok'=>false,'error'=>'Brak nagłówka aplikacji.']);
    require_once __DIR__.'/ai_chat_service.php';require_once __DIR__.'/mortii_service.php';
    $locks=[];
    try{
        $raw=(string)file_get_contents('php://input',false,null,0,6001);if(strlen($raw)>6000)throw new InvalidArgumentException('Za dużo danych.');
        $op=json_decode($raw,true);if(!is_array($op))throw new InvalidArgumentException('Nieprawidłowe dane.');
        foreach(['id','action','total','catalogue_revision'] as $k)if(!is_string($op[$k]??null))throw new InvalidArgumentException('Uzupełnij decyzję.');
        $dir=rm_ai_chat_dir(dirname(__DIR__).'/rentmor-private',$_SERVER['DOCUMENT_ROOT']??__DIR__);
        $locks[]=rm_booking_lock($dir.'/handover.lock');$locks[]=rm_booking_lock($dir.'/mortii-requests.lock');
        $path=rm_rental_file('reservations.json');$locks[]=rm_booking_lock($path.'.lock');$al=rm_lock_assets();if(!$al)throw new RuntimeException('Baza zajęta.');$locks[]=$al;
        $pickupAddress=rm_mortii_pickup_address($dir);
        $r=rm_mortii_decide($dir,$op['id'],$op['action'],$op['total'],'',$op['catalogue_revision'],rm_booking_schedule_read($dir),rm_ai_catalogue(__DIR__.'/data.json'),rm_booking_list($path),rm_read_assets(),$path);
        rm_json_response(200,['ok'=>true,'status'=>$r['status'],'phone'=>$r['phone'],'sms_body'=>$r['status']==='accepted'?rm_mortii_sms($r,rm_mortii_pickup_address($dir)):'']);
    }catch(Throwable $e){rm_json_response(409,['ok'=>false,'error'=>$e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'Nie udało się potwierdzić. Odśwież.']);}
    finally{foreach(array_reverse($locks) as $lock){flock($lock,LOCK_UN);fclose($lock);}}
}

// A small authenticated inbox response for Android background checks.
// Never send customer contact details to assistant devices.
if (($_GET['view'] ?? '') === 'messages') {
    if ($method !== 'GET') rm_json_response(405, ['ok'=>false,'error'=>'Niedozwolona metoda.']);
    if ($role !== 'admin') rm_json_response(403, ['ok'=>false,'error'=>'Wiadomości są dostępne tylko dla administratora.']);
    require_once __DIR__ . '/privacy_retention.php';
    if (!rm_privacy_prune_messages(__DIR__ . '/messages.json')) rm_json_response(503, ['ok'=>false, 'error'=>'Wiadomości chwilowo niedostępne.']);
    $rawMessages = rm_read_json_file(__DIR__ . '/messages.json', []);
    $messages = [];
    foreach ($rawMessages as $entry) {
        if (!is_array($entry)) continue;
        $entry = array_intersect_key($entry, array_flip(['id','date','client','contact','product','message']));
        // Older entries without IDs must remain stable across polls.
        $id = trim((string)($entry['id'] ?? ''));
        if ($id === '') $id = hash('sha256',json_encode($entry,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $messages[] = [
            'id'=>substr($id,0,128),
            'date'=>substr((string)($entry['date'] ?? ''),0,80),
            'client'=>substr((string)($entry['client'] ?? ''),0,200),
            'contact'=>substr((string)($entry['contact'] ?? ''),0,160),
            'product'=>substr((string)($entry['product'] ?? ''),0,200),
            'message'=>substr((string)($entry['message'] ?? ''),0,8000)
        ];
    }
    require_once __DIR__.'/ai_chat_service.php';require_once __DIR__.'/mortii_service.php';
    try{$mortiiDir=rm_ai_chat_dir(dirname(__DIR__).'/rentmor-private',$_SERVER['DOCUMENT_ROOT']??__DIR__);$mortiiLock=rm_booking_lock($mortiiDir.'/mortii-requests.lock');
        try{$messages=array_merge($messages,rm_mortii_messages($mortiiDir,rm_ai_catalogue(__DIR__.'/data.json')));}finally{flock($mortiiLock,LOCK_UN);fclose($mortiiLock);}
    }catch(Throwable $e){rm_json_response(503,['ok'=>false,'error'=>'Zgłoszenia rezerwacji chwilowo niedostępne.']);}
    rm_json_response(200, ['ok'=>true, 'role'=>'admin', 'messages'=>$messages]);
}
rm_expire_protocol_photos(rm_rental_file('protocols.json'));
if ($method === 'GET') {
    $protocols = rm_read_json_file(rm_rental_file('protocols.json'), []);
    $reservations = rm_read_json_file(rm_rental_file('reservations.json'), []);
    $profiles = rm_read_json_file(rm_rental_file('customers.json'), []);
    $customers = [];
    foreach ($profiles as $profile) {
        $key = rm_phone_key((string)($profile['phone'] ?? ''));
        if ($key !== '') $customers[$key] = $profile + ['phone_key'=>$key,'reservations'=>[],'protocols'=>[]];
    }
    foreach ($reservations as $reservation) {
        $phone = (string)($reservation['phone'] ?? '');
        if ($phone === '') continue;
        $key = rm_phone_key($phone); if ($key === '') continue;
        if (!isset($customers[$key])) $customers[$key] = ['id'=>$key,'phone'=>$phone,'phone_key'=>$key,'name'=>'','notes'=>'','reservations'=>[],'protocols'=>[]];
        if (($customers[$key]['name'] ?? '') === '' && trim((string)($reservation['customer_name'] ?? '')) !== '') $customers[$key]['name'] = trim((string)$reservation['customer_name']);
        $customers[$key]['reservations'][] = $reservation;
    }
    foreach ($protocols as $protocol) {
        $phone = (string)($protocol['phone'] ?? '');
        if ($phone === '') continue;
        $key = rm_phone_key($phone); if ($key === '') continue;
        if (!isset($customers[$key])) $customers[$key] = ['id'=>$key,'phone'=>$phone,'phone_key'=>$key,'name'=>'','notes'=>'','reservations'=>[],'protocols'=>[]];
        if (($customers[$key]['name'] ?? '') === '' && trim((string)($protocol['client'] ?? '')) !== '') $customers[$key]['name'] = trim((string)$protocol['client']);
        $customers[$key]['protocols'][] = $protocol;
    }
    foreach ($customers as &$customer) {
        if (($customer['name'] ?? '') === '') foreach (($customer['protocols'] ?? []) as $protocol) {
            if (trim((string)($protocol['client'] ?? '')) !== '') { $customer['name'] = trim((string)$protocol['client']); break; }
        }
    }
    unset($customer);
    // Do not expose settlement income/loss through nested customer history to non-admin devices.
    if ($role !== 'admin') {
        foreach ($customers as &$customer) {
            foreach ($customer['reservations'] as &$reservation) {
                $reservation=rm_hide_rental_finance($reservation);
            }
            unset($reservation);
        }
        unset($customer);
    }
    $inventory = rm_read_json_file(__DIR__ . '/data.json', []);
    $siteStats = rm_read_json_file(__DIR__ . '/stats.json', []);
    if ($role === 'admin') {
        $siteStats['offer_content_template']=rm_offer_for_editor([]);
        require_once __DIR__ . '/phone_events.php';
        $siteStats['phone_events'] = rm_phone_events_read();
    }
    // Count recent public-site heartbeats. A session expires 95 seconds after its last ping.
    $onlineSessions = rm_read_json_file(__DIR__ . '/online_sessions.json', []);
    $onlineCount = 0;
    $onlineCutoff = time() - 95;
    foreach ($onlineSessions as $lastSeen) {
        if (is_numeric($lastSeen) && (int)$lastSeen >= $onlineCutoff && (int)$lastSeen <= time() + 60) $onlineCount++;
    }
    $siteStats['online_visitors'] = $onlineCount;
    $siteStats['online_window_seconds'] = 95;
    $equipment = [];
    foreach ($inventory as $product) {
        $name = trim((string)($product['name'] ?? ''));
        if ($name !== '') $equipment[$name] = true;
    }
    foreach (rm_read_equipment_names() as $name) $equipment[$name]=true;
    rm_json_response(200, [
        'ok'=>true, 'role'=>$role, 'server_time'=>date(DATE_ATOM), 'multi_equipment_reservations'=>true,
        'booking_options_editor'=>$role === 'admin',
        'assets'=>array_map(function($a)use($role){if($role!=='admin')foreach(($a['repairs']??[]) as $i=>$r)unset($a['repairs'][$i]['cost']);return $a;},rm_read_assets()),
        'protocols'=>array_values($protocols), 'customers'=>array_values($customers), 'expenses'=>($role === 'admin' ? array_values(rm_read_json_file(rm_rental_file('costs.json'), [])) : []), 'reservations'=>array_values(array_map(function($r) use ($role) { if ($role !== 'admin') { $r=rm_hide_rental_finance($r); } return $r; }, rm_read_json_file(rm_rental_file('reservations.json'), []))), 'equipment'=>array_keys($equipment), 'site_stats'=>($role === 'admin' ? $siteStats : []), 'site_products'=>($role === 'admin' ? array_values(array_map('rm_offer_for_editor',$inventory)) : [])
    ]);
}
if ($method !== 'POST') rm_json_response(405, ['ok'=>false, 'error'=>'Niedozwolona metoda.']);

$raw = file_get_contents('php://input');
$body = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($body)) rm_json_response(400, ['ok'=>false, 'error'=>'Nieprawidłowy JSON.']);
$operations = $body['operations'] ?? [];
if (!is_array($operations) || count($operations) > 100) rm_json_response(400, ['ok'=>false, 'error'=>'Nieprawidłowa lista operacji.']);

$protocolFile = rm_rental_file('protocols.json');
// Photo-expiration maintenance uses protocols.json.lock; all protocol writes
// must use the same stable sidecar instead of a data inode.
$fp = @fopen($protocolFile . '.lock', 'c+');
if (!$fp || !@flock($fp, LOCK_EX)) {
    if ($fp) fclose($fp);
    rm_json_response(503, ['ok'=>false, 'error'=>'Baza protokołów jest chwilowo zajęta.']);
}
// A malformed existing protocols.json must never be replaced with an empty list.
$protocols = rm_read_json_file($protocolFile, []);
if (!array_is_list($protocols)) rm_json_response(503, ['ok'=>false,'error'=>'Nieprawidłowa lista protokołów. Zapis wstrzymany.']);
$results = [];

foreach ($operations as $op) {
    if (!is_array($op)) { $results[]=['ok'=>false,'error'=>'Nieprawidłowa operacja']; continue; }
    $opId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['op_id'] ?? ''));
    $action = (string)($op['action'] ?? '');
    if ($opId === '' || strlen($opId) > 80) { $results[]=['ok'=>false,'error'=>'Brak poprawnego identyfikatora operacji']; continue; }



    if ($action === 'asset_delete') {
        if($role!=='admin'){$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Tylko administrator może usuwać egzemplarze.'];continue;}
        $id=(string)($op['id']??'');
        if(!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$id)){
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieprawidłowy identyfikator egzemplarza.'];continue;
        }
        // Serialize with reservation writes, so no existing booking can lose its physical copy.
        $reservationFile=rm_rental_file('reservations.json');
        $reservationLock=fopen($reservationFile.'.lock','c+');
        if(!$reservationLock||!flock($reservationLock,LOCK_EX)){
            if($reservationLock)fclose($reservationLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista rezerwacji jest chwilowo zajęta.'];continue;
        }
        $reservations=rm_read_json_file($reservationFile,[]);
        $referenced=false;
        foreach($reservations as $r){
            if(!is_array($r))continue;
            if(rm_rental_uses($r,$id)){$referenced=true;break;}
        }
        if(!$referenced)foreach($protocols as $p){
            if(!is_array($p))continue;
            if(rm_rental_uses($p,$id)){$referenced=true;break;}
        }
        $assetLock=rm_lock_assets();
        if (!$assetLock) {
            flock($reservationLock, LOCK_UN); fclose($reservationLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista egzemplarzy jest chwilowo zajęta.'];continue;
        }
        $assets=rm_read_assets();$repairs=false;$found=false;
        foreach($assets as $a){
            if((string)($a['id']??'')!==$id)continue;
            $found=true;$repairs=!empty($a['repairs']);break;
        }
        if($referenced||$repairs){
            flock($assetLock,LOCK_UN);fclose($assetLock);
            flock($reservationLock,LOCK_UN);fclose($reservationLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Egzemplarz ma historię rezerwacji, protokołów lub serwisu. Wyłącz go z wynajmu zamiast usuwać.'];continue;
        }
        $kept=array_values(array_filter($assets,fn($a)=>(string)($a['id']??'')!==$id));
        $ok=!$found||rm_write_assets($kept);
        flock($assetLock,LOCK_UN);fclose($assetLock);
        flock($reservationLock,LOCK_UN);fclose($reservationLock);
        $results[]=['op_id'=>$opId,'ok'=>$ok,'error'=>$ok?'':'Nie udało się usunąć egzemplarza.'];
        continue;
    }

    if ($action === 'asset_save') {
        if($role!=='admin'){$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Tylko administrator może zmieniać egzemplarze.'];continue;}
        $id=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($op['id']??''));$label=rm_text($op,'label',100);$equipment=rm_text($op,'equipment',200);
        if($id===''||$label===''||$equipment===''){$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Uzupełnij egzemplarz.'];continue;}
        $assetLock=rm_lock_assets();
        if (!$assetLock) {$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista egzemplarzy jest chwilowo zajęta.'];continue;}
        $assets=rm_read_assets();$invalid=false;$index=null;
        foreach($assets as $i=>$a){if(($a['id']??'')===$id){$index=$i;if(($a['equipment']??'')!==$equipment)$invalid=true;}elseif(($a['label']??'')===$label)$invalid=true;}
        $next=rm_text($op,'next_service',10);$date=$next===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$next);
        if($invalid||($next!==''&&(!$date||$date->format('Y-m-d')!==$next))){
            flock($assetLock,LOCK_UN);fclose($assetLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nazwa egzemplarza jest zajęta, zmieniono model lub data przeglądu jest błędna.'];continue;
        }
        $asset=['id'=>$id,'label'=>$label,'equipment'=>$equipment,'in_service'=>!empty($op['in_service']),'next_service'=>$next,'service_every'=>max(0,min(10000,(int)($op['service_every']??0))),'service_at_count'=>max(0,(int)($op['service_at_count']??0)),'asset_kind'=>(in_array(($op['asset_kind']??''),['standard','giraffe','vacuum'],true)?$op['asset_kind']:(($index!==null&&isset($assets[$index]['asset_kind']))?$assets[$index]['asset_kind']:rm_equipment_kind($equipment)))];
        // Merge immutable repair entries by ID so another device cannot erase service history.
        $repairs=[];foreach(($index===null?[]:($assets[$index]['repairs']??[])) as $r)$repairs[$r['id']]=$r;
        foreach(($op['repairs']??[]) as $r){if(!is_array($r))continue;$rid=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($r['id']??''));$cost=filter_var($r['cost']??null,FILTER_VALIDATE_FLOAT);if($rid===''||$cost===false||!is_finite($cost)||$cost<0||$cost>10000000)continue;if(!isset($repairs[$rid]))$repairs[$rid]=['id'=>$rid,'date'=>rm_text($r,'date',10),'note'=>rm_text($r,'note',1000),'cost'=>round($cost,2)];}
        $asset['repairs']=array_values($repairs);if($index===null)$assets[]=$asset;else $assets[$index]=$asset;
        $ok=rm_write_assets($assets);
        flock($assetLock,LOCK_UN);fclose($assetLock);
        $results[]=['op_id'=>$opId,'ok'=>$ok,'error'=>$ok?'':'Nie udało się zapisać egzemplarza.'];continue;
    }
    if ($action === 'expense_save' || $action === 'expense_delete') {
        if ($role !== 'admin') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Koszty są dostępne tylko dla administratora.']; continue; }
        $costFile=rm_rental_file('costs.json'); $costLock=fopen($costFile.'.lock','c+');
        if (!$costLock || !flock($costLock,LOCK_EX)) { if($costLock)fclose($costLock); $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista kosztów jest chwilowo zajęta.']; continue; }
        $costs=rm_read_json_file($costFile,[]); $id=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($op['id']??''));
        if($id===''){flock($costLock,LOCK_UN);fclose($costLock);$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Brak identyfikatora kosztu.'];continue;}
        if($action==='expense_save'){
            $date=rm_text($op,'date',10);$name=rm_text($op,'name',160);$month=rm_text($op,'month',7);
            $amount=filter_var($op['amount']??null,FILTER_VALIDATE_FLOAT);$type=(($op['type']??'')==='investment')?'investment':'expense';
            if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date)||!preg_match('/^\\d{4}-\\d{2}$/',$month)||substr($date,0,7)!==$month||$name===''||$amount===false||$amount<=0||$amount>100000000){flock($costLock,LOCK_UN);fclose($costLock);$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieprawidłowe dane kosztu.'];continue;}
            $rawType=(string)($op['type']??'');$type=($rawType==='investment')?'investment':'expense';
            $item=['id'=>$id,'date'=>$date,'month'=>$month,'name'=>$name,'amount'=>round((float)$amount,2),'type'=>$type,'equipment_name'=>rm_text($op,'equipment_name',160),'note'=>rm_text($op,'note',1000)];
            $found=false;foreach($costs as &$saved){if((string)($saved['id']??'')===$id){$saved=$item;$found=true;break;}}unset($saved);if(!$found)$costs[]=$item;
        } else {$costs=array_values(array_filter($costs,fn($saved)=>(string)($saved['id']??'')!==$id));}
        $json=json_encode(array_values($costs),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$tmp=$costFile.'.'.bin2hex(random_bytes(6)).'.tmp';
        $ok=$json!==false&&file_put_contents($tmp,$json,LOCK_EX)!==false&&rename($tmp,$costFile);if(!$ok&&is_file($tmp))@unlink($tmp);
        flock($costLock,LOCK_UN);fclose($costLock);$results[]=$ok?['op_id'=>$opId,'ok'=>true,'id'=>$id]:['op_id'=>$opId,'ok'=>false,'error'=>'Nie udało się zapisać kosztów.'];continue;
    }

    if ($action === 'customer_save') {
        if ($role !== 'admin') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Edycja kart klientów jest dostępna tylko dla administratora.']; continue; }
        $phone = rm_text($op, 'phone', 50); $key = rm_phone_key($phone);
        if ($key === '') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Podaj prawidłowy numer telefonu.']; continue; }
        $customerFile=rm_rental_file('customers.json'); $customerLock=fopen($customerFile.'.lock','c+');
        if (!$customerLock || !flock($customerLock,LOCK_EX)) { if($customerLock)fclose($customerLock); $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Baza klientów jest chwilowo zajęta.']; continue; }
        $customers=rm_read_json_file($customerFile,[]); $found=false;
        $item=['id'=>$key,'phone'=>$phone,'phone_key'=>$key,'name'=>rm_text($op,'name',200),'notes'=>rm_text($op,'notes',4000)];
        foreach($customers as &$saved) { if(rm_phone_key((string)($saved['phone']??''))===$key) { $item['phone']=$saved['phone']??$phone; $saved=array_merge($saved,$item); $found=true; break; } } unset($saved);
        if(!$found)$customers[]=$item;
        $ok=rm_write_json_atomic($customerFile,$customers);
        flock($customerLock,LOCK_UN); fclose($customerLock);
        $results[]=$ok?['op_id'=>$opId,'ok'=>true,'id'=>$key]:['op_id'=>$opId,'ok'=>false,'error'=>'Nie udało się zapisać karty klienta.'];
        continue;
    }

    if ($action === 'product_save' || $action === 'product_delete') {
        if ($role !== 'admin') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Zarządzanie ofertą jest dostępne tylko dla administratora.']; continue; }
        $file = __DIR__ . '/data.json';
        $lock = fopen($file . '.lock', 'c+');
        if (!$lock || !flock($lock, LOCK_EX)) { if ($lock) fclose($lock); $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Baza sprzętu jest chwilowo zajęta.']; continue; }
        $items = rm_read_json_file($file, []);
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['product_id'] ?? $op['id'] ?? ''));
        $createOpHash = '';
        // File lists belong to this operation, not the entire sync batch.
        $removedImages=[];
        $newPhotoFiles=[];
        if ($action === 'product_save' && $id === '' && empty($op['product_id'])) {
            // The UUID is stable in Android's offline queue. Keep only its hash
            // alongside the offer so create + deduplication marker commit atomically.
            $createOpHash = hash('sha256', 'rentmor-product-create:'.$opId);
            $replayedId = null;
            foreach ($items as $savedProduct) {
                if (is_array($savedProduct) &&
                    hash_equals($createOpHash, (string)($savedProduct['create_sync_hash'] ?? ''))) {
                    $replayedId = (string)($savedProduct['id'] ?? '');
                    break;
                }
            }
            if ($replayedId !== null) {
                flock($lock, LOCK_UN); fclose($lock);
                $results[] = $replayedId !== ''
                    ? ['op_id'=>$opId, 'ok'=>true, 'id'=>$replayedId, 'duplicate'=>true]
                    : ['op_id'=>$opId, 'ok'=>false, 'error'=>'Uszkodzony wpis oferty. Zapis wstrzymany.'];
                continue;
            }
        }
        if ($action === 'product_delete') {
            if ($id !== '') {
                foreach ($items as $product) {
                    if ((string)($product['id']??'') === $id && is_array($product['images']??null)) {
                        foreach ($product['images'] as $photo) $removedImages[]=$photo;
                    }
                }
            }
            $before=count($items);
            $items=array_values(array_filter($items,fn($p)=>(string)($p['id']??'')!==$id));
            $ok=$id!=='' && count($items)<$before;
        } else {
            $name=rm_text($op,'name',160); $desc=rm_text($op,'desc',4000);
            $category=rm_text($op,'category',40);
            if(!in_array($category,['budowlane','ogrodnicze','czyszczace'],true)) $category='budowlane';
            $price=filter_var(str_replace(',','.',(string)($op['price']??'')),FILTER_VALIDATE_FLOAT);
            $deposit=filter_var(str_replace(',','.',(string)($op['deposit']??'0')),FILTER_VALIDATE_FLOAT);
            if($name==='' || $price===false || $price<0 || $deposit===false || $deposit<0) {
                flock($lock,LOCK_UN); fclose($lock); $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Podaj nazwę oraz prawidłową cenę i kaucję.']; continue;
            }
            $found=-1; foreach($items as $idx=>$p) if((string)($p['id']??'')===$id && $id!=='') {$found=$idx;break;}
            if($id==='') $id=bin2hex(random_bytes(10));
            $old=$found>=0?$items[$found]:[];
            if ($found<0 && !empty($op['product_id'])) {
                flock($lock,LOCK_UN); fclose($lock); $results[]=['op_id'=>$opId,'ok'=>false,'permanent'=>true,'error'=>'Oferta została usunięta. Odśwież listę.']; continue;
            }
            try {
                $offerContent=rm_save_offer_content($old,$op);
                $bookingOptions=rm_save_booking_options($old,$op);
            }
            catch (InvalidArgumentException $e) {
                flock($lock,LOCK_UN); fclose($lock); $results[]=['op_id'=>$opId,'ok'=>false,'permanent'=>true,'error'=>$e->getMessage()]; continue;
            }
            $oldImages=is_array($old['images']??null)?array_values($old['images']):[];
            $images=$oldImages;
            // Optional for backwards compatibility with older installed APKs.
            // Never allow the app to inject arbitrary server filenames.
            if(array_key_exists('keep_images',$op)){
                $keep=$op['keep_images'];
                if(!is_array($keep) || !array_is_list($keep) || count($keep)>6 ||
                   count(array_filter($keep,fn($v)=>!is_string($v)))>0 ||
                   count(array_unique($keep))!==count($keep) ||
                   count(array_diff($keep,$oldImages))>0){
                    flock($lock,LOCK_UN);fclose($lock);
                    $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieprawidłowa lista zdjęć do zachowania.'];
                    continue;
                }
                $images=array_values($keep);
                $removedImages=array_values(array_diff($oldImages,$images));
            }
            $photoData=$op['photos_base64']??[];
            $photoError='';
            // Invalid input needs a corrected draft, while storage failures can be retried.
            $photoPermanent=true;
            $available=max(0,6-count($images));
            if(!is_array($photoData) || !array_is_list($photoData) || count($photoData)>$available){
                $photoError='Nieprawidłowa lista zdjęć. Oferta może zawierać maksymalnie 6 zdjęć.';
            } else foreach($photoData as $encoded){
                if(!is_string($encoded) || strlen($encoded)>4000000){
                    $photoError='Zdjęcie jest nieprawidłowe lub zbyt duże (limit 2,8 MB).'; break;
                }
                $binary=base64_decode($encoded,true);
                if($binary===false || strlen($binary)>2800000){
                    $photoError='Nie udało się odczytać zdjęcia lub przekroczono limit 2,8 MB.'; break;
                }
                $info=@getimagesizefromstring($binary);
                if(!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)
                   || ($info[0]??0)<1 || ($info[1]??0)<1 ||
                   $info[0]>8000 || $info[1]>8000 || $info[0]*$info[1]>24000000){
                    $photoError='Nieprawidłowy obraz. Dozwolone formaty: JPG, PNG i WebP.'; break;
                }
                $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$info['mime']];
                $dir=__DIR__.'/uploads';
                if(!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)){
                    $photoPermanent=false;
                    $photoError='Nie udało się przygotować katalogu zdjęć.'; break;
                }
                $filename='sprzet_'.bin2hex(random_bytes(12)).'.'.$ext;
                $destination=$dir.'/'.$filename;
                if(@file_put_contents($destination,$binary,LOCK_EX)!==strlen($binary)){
                    @unlink($destination);
                    $photoPermanent=false;
                    $photoError='Nie udało się zapisać zdjęcia. Oferta nie została zmieniona.'; break;
                }
                $images[]=$filename;
                $newPhotoFiles[]=$destination;
            }
            if($photoError!==''){
                // An invalid later photo must not leave earlier uploads or catalogue edits.
                foreach($newPhotoFiles as $created) @unlink($created);
                flock($lock,LOCK_UN); fclose($lock);
                $results[]=['op_id'=>$opId,'ok'=>false,'permanent'=>$photoPermanent,'error'=>$photoError];
                continue;
            }
            $item=['id'=>$id,'name'=>htmlspecialchars($name,ENT_QUOTES,'UTF-8'),'category'=>$category,
                'desc'=>htmlspecialchars(rm_booking_remove_legacy_price_text($old,$desc),ENT_QUOTES,'UTF-8'),'seo_title'=>rm_text($op,'seo_title',180),
                'seo_description'=>rm_text($op,'seo_description',320),'price'=>round((float)$price,2),
                'deposit'=>round((float)$deposit,2),'olx'=>rm_text($op,'olx',500),'images'=>$images,
                'date'=>date('Y-m-d H:i'),'phone_clicks'=>(int)($old['phone_clicks']??0)];
            $item=array_replace($old,$item,$offerContent,$bookingOptions);
            if ($found < 0 && $createOpHash !== '') $item['create_sync_hash'] = $createOpHash;
            if($found>=0) $items[$found]=$item; else array_unshift($items,$item);
            $ok=true;
        }
        $ok=$ok && rm_write_json_atomic($file,$items);
        // Never strand images if the catalogue write fails.
        if (!$ok) foreach($newPhotoFiles as $created) @unlink($created);
        if ($ok && !empty($removedImages)) {
            // Remove a file only once no other product refers to it.
            $stillUsed=[];
            foreach($items as $product)foreach(($product['images']??[]) as $photo)if(is_string($photo))$stillUsed[$photo]=true;
            foreach($removedImages as $removed)if(is_string($removed)&&!isset($stillUsed[$removed])&&
                preg_match('/^[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp|gif)$/iD',$removed)&&basename($removed)===$removed)
                @unlink(__DIR__.'/uploads/'.$removed);
        }
        flock($lock,LOCK_UN); fclose($lock);
        $results[]=$ok?['op_id'=>$opId,'ok'=>true,'id'=>$id]:['op_id'=>$opId,'ok'=>false,'error'=>'Nie udało się zapisać oferty sprzętu.'];
        continue;
    }

    if ($action === 'equipment_add') {
        if ($role !== 'admin') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Dodawanie sprzętu jest dostępne tylko dla administratora.']; continue; }
        $name = rm_text($op, 'name', 120);
        if ($name === '') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Podaj nazwę sprzętu.']; continue; }
        // The app uses this name for planning reservations, but it is NOT
        // a complete product and must not be saved into public data.json.
        $file=rm_equipment_names_path();
        $lock=@fopen($file.'.lock','c+');
        if (!$lock || !@flock($lock,LOCK_EX)) {
            if($lock)fclose($lock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista sprzętu jest chwilowo zajęta.'];continue;
        }
        $inventory=rm_read_json_file(__DIR__.'/data.json',[]);
        $names=rm_read_equipment_names();
        $compare=fn($text)=>rm_inventory_normalize(trim((string)$text));
        $exists=false;
        foreach ($inventory as $product) if($compare($product['name']??'')===$compare($name)) {$exists=true;break;}
        if (!$exists) foreach ($names as $other) if($compare($other)===$compare($name)) {$exists=true;break;}
        $ok=$exists || rm_write_equipment_names(array_merge($names,[$name]));
        flock($lock,LOCK_UN);fclose($lock);
        $results[]=$ok?['op_id'=>$opId,'ok'=>true,'name'=>$name,'exists'=>$exists]:['op_id'=>$opId,'ok'=>false,'error'=>'Nie udało się zapisać wewnętrznej listy sprzętu.'];
        continue;
    }

    if ($action === 'reservation_save' || $action === 'reservation_delete' || $action === 'reservation_settle') {
        if ($action === 'reservation_settle' && $role !== 'admin') {
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Rozliczanie najmu jest dostępne tylko dla administratora.'];
            continue;
        }
        $reservationFile = rm_rental_file('reservations.json');
        $reservationLock = fopen($reservationFile . '.lock', 'c+');
        if (!$reservationLock || !flock($reservationLock, LOCK_EX)) {
            if ($reservationLock) fclose($reservationLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista rezerwacji jest chwilowo zajęta.']; continue;
        }
        $reservations = rm_read_json_file($reservationFile, []);
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['id'] ?? ''));
        if ($id === '') {
            flock($reservationLock, LOCK_UN); fclose($reservationLock);
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Brak identyfikatora rezerwacji.']; continue;
        }
        if ($action === 'reservation_save') {
            $month = rm_text($op, 'month', 7);
            $text = rm_text($op, 'text', 500);
            if (!preg_match('/^\d{4}-\d{2}$/', $month) || $text === '') {
                flock($reservationLock, LOCK_UN); fclose($reservationLock);
                $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieprawidłowa rezerwacja.']; continue;
            }
            $item=['id'=>$id,'month'=>$month,'text'=>$text,'done'=>!empty($op['done'])];
            foreach (['equipment','day','start_date','end_date','end_day','end_month','time','phone','client','customer_name','asset_id','asset_label','vacuum_asset_id','vacuum_asset_label','actual_return'] as $field) {
                if (array_key_exists($field,$op)) $item[$field] = rm_text($op,$field,($field==='text'?500:200));
            }
            $existing=null;foreach($reservations as $saved)if(($saved['id']??'')===$id)$existing=$saved;
            if($existing!==null&&!empty($existing['additional_items'])&&($existing['items_last_op_id']??'')===$opId){
                flock($reservationLock,LOCK_UN);fclose($reservationLock);$results[]=['op_id'=>$opId,'ok'=>true,'id'=>$id,'duplicate'=>true];continue;
            }
            // A settled record drives finance reports; assistants cannot reattribute it.
            if ($role !== 'admin' && $existing !== null && !empty($existing['settled'])) {
                flock($reservationLock, LOCK_UN); fclose($reservationLock);
                $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Zmiana rozliczonego najmu jest dostępna tylko dla administratora.']; continue;
            }
            // Preserve new metadata when an older APK edits a reservation.
            foreach(['asset_id','asset_label','vacuum_asset_id','vacuum_asset_label','needs_vacuum','actual_return','returned','daily_rate','paid','deposit','return_time','rental_days','email','quoted_total','quoted_deposit','quoted_daily_rate','source'] as $key){if($existing!==null&&array_key_exists($key,$existing)&&!array_key_exists($key,$op))$item[$key]=$existing[$key];}
            if(array_key_exists('returned',$op))$item['returned']=!empty($op['returned']);
            $bad=false;
            foreach(['daily_rate','paid','deposit'] as $key){
                if($role!=='admin'){if($existing!==null&&array_key_exists($key,$existing))$item[$key]=$existing[$key];continue;}
                if(array_key_exists($key,$op)){$value=filter_var($op[$key],FILTER_VALIDATE_FLOAT);if($value===false||!is_finite($value)||$value<0||$value>10000000){$bad=true;break;}$item[$key]=round($value,2);}
            }
            if(array_key_exists('needs_vacuum',$op))$item['needs_vacuum']=!empty($op['needs_vacuum']);
            if(!array_key_exists('needs_vacuum',$item))$item['needs_vacuum']=rm_needs_vacuum($item);
            $assets=rm_read_assets();
            $copyError='';
            if ($existing!==null) {
                if (!empty($existing['done']) && (string)($existing['equipment']??'')!==(string)($item['equipment']??'')) {
                    $copyError='Nie można zmienić rodzaju sprzętu w wydanym najmie.';
                } else {
                    $selection=array_intersect_key($op,array_flip(['asset_id','vacuum_asset_id']));
                    $copyError=rm_select_reservation_copies($item,$existing,$selection,$assets);
                }
            }
            $autoError='';
            if(!$bad&&empty($op['additional_items'])&&$existing===null&&!empty($op['auto_assign'])&&empty($item['done'])&&empty($item['returned'])){
                // Always re-evaluate on the server; another phone may have booked the locally selected copy.
                $chosen=rm_auto_pick_asset($item,$reservations,$assets);
                $autoError=$chosen['error'];
                $item['asset_id']=$chosen['asset']['id']??'';
                $item['asset_label']=$chosen['asset']['label']??'';
                $item['vacuum_asset_id']=$chosen['vacuum']['id']??'';
                $item['vacuum_asset_label']=$chosen['vacuum']['label']??'';
            }
            $itemsError=rm_prepare_additional_items($item,$op,$existing,$assets,$role);
            if($itemsError===''&&!empty($item['additional_items'])){
                $itemsError=rm_assign_rental_items($item,$reservations,$assets,$existing===null&&!empty($op['auto_assign']));
            }
            if($itemsError!=='')$copyError=$itemsError;
            $conflict=$bad?'Nieprawidłowa kwota.':($copyError!==''?$copyError:($autoError!==''?$autoError:rm_rental_conflict($item,$reservations,$assets)));
            if($conflict!==''){flock($reservationLock,LOCK_UN);fclose($reservationLock);$results[]=['op_id'=>$opId,'ok'=>false,'error'=>$conflict];continue;}
            if(isset($item['items_revision']))$item['items_last_op_id']=$opId;
            $found=false;
            foreach ($reservations as &$saved) { if (($saved['id'] ?? '') === $id) {
                foreach (['settled','income','loss','loss_note','settled_at','settlement'] as $field) if (array_key_exists($field,$saved)) $item[$field]=$saved[$field];
                $saved=$item; $found=true; break;
            } }
            unset($saved);
            if (!$found) $reservations[]=$item;
        } elseif ($action === 'reservation_settle') {
            $income = filter_var($op['income'] ?? null, FILTER_VALIDATE_FLOAT);
            $loss = filter_var($op['loss'] ?? null, FILTER_VALIDATE_FLOAT);
            $found = false;
            if ($income === false || $loss === false || $income < 0 || $loss < 0 || !is_finite($income) || !is_finite($loss) || $income>10000000 || $loss>10000000) {
                flock($reservationLock, LOCK_UN); fclose($reservationLock);
                $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieprawidłowe kwoty rozliczenia.']; continue;
            }
            // New APKs submit an all-or-nothing category breakdown. Older versions
            // still submit settlements without these keys and remain supported.
            $addonKeys=['add_powder','add_paper','add_disc','add_other'];
            $details=(isset($op['settlement'])&&is_array($op['settlement']))?$op['settlement']:null;
            if($details!==null){
                $provided=0;foreach($addonKeys as $key)if(array_key_exists($key,$details))$provided++;
                $customPresent=array_key_exists('add_custom',$details);
                if($provided>0||$customPresent){
                    $valid=$provided===count($addonKeys);
                    $gross=0;
                    foreach($addonKeys as $key){
                        if(!$valid)break;
                        $raw=$details[$key]??null;
                        $v=is_scalar($raw)?filter_var(str_replace(',','.',(string)$raw),FILTER_VALIDATE_FLOAT):false;
                        if($v===false||!is_finite((float)$v)||$v<0||$v>10000000){$valid=false;break;}
                        $details[$key]=round((float)$v,2);$gross+=(int)round($v*100);
                    }
                    if($customPresent){
                        $lines=$details['add_custom'];
                        if(!is_array($lines)||count($lines)>20)$valid=false;
                        $clean=[];
                        if($valid)foreach($lines as $line){
                            if(!is_array($line)||!isset($line['name'])||!is_string($line['name'])||
                                !array_key_exists('amount',$line)){$valid=false;break;}
                            $name=trim(preg_replace('/\\s+/u',' ',$line['name']));
                            if($name===''||preg_match('/^.{1,100}$/us',$name)!==1){$valid=false;break;}
                            $raw=$line['amount'];
                            $amount=is_scalar($raw)?filter_var(str_replace(',','.',(string)$raw),FILTER_VALIDATE_FLOAT):false;
                            if($amount===false||!is_finite((float)$amount)||$amount<=0||$amount>10000000){
                                $valid=false;break;
                            }
                            $cents=(int)round((float)$amount*100);
                            if($cents<1){$valid=false;break;}
                            $gross+=$cents;
                            $clean[]=['name'=>$name,'amount'=>round((float)$amount,2)];
                        }
                        if($valid)$details['add_custom']=$clean;
                    }
                    $extraRaw=$details['extra']??null;
                    $extra=is_scalar($extraRaw)?filter_var(str_replace(',','.',(string)$extraRaw),FILTER_VALIDATE_FLOAT):false;
                    if($extra===false||!is_finite((float)$extra)||$extra<0||$extra>10000000||$gross!==(int)round($extra*100))$valid=false;
                    if(!$valid){
                        flock($reservationLock,LOCK_UN);fclose($reservationLock);
                        $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Sprawdź kwoty dodatków. Suma musi zgadzać się z dopłatami.'];continue;
                    }
                    $op['settlement']=$details;
                }
            }
            foreach ($reservations as &$saved) if ((string)($saved['id'] ?? '') === $id) {
                $saved['settled']=true; $saved['income']=round((float)$income,2); $saved['loss']=round((float)$loss,2);
                if(isset($op['settlement'])&&is_array($op['settlement'])){$saved['settlement']=array_intersect_key($op['settlement'],array_flip(['days','rate','extra','discount','paid','deposit','retained','due','deposit_refund','add_powder','add_paper','add_disc','add_other','add_custom']));$saved['returned']=true;$saved['actual_return']=rm_text($op,'actual_return',10);}
                $saved['loss_note']=rm_text($op,'loss_note',300); $saved['settled_at']=date('Y-m-d H:i:s'); $found=true; break;
            }
            unset($saved);
            if (!$found) {
                flock($reservationLock, LOCK_UN); fclose($reservationLock);
                $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nie znaleziono rezerwacji do rozliczenia.']; continue;
            }
        } else {
            if ($role !== 'admin') {
                flock($reservationLock, LOCK_UN); fclose($reservationLock);
                $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Usuwanie rezerwacji jest dostępne tylko dla administratora.']; continue;
            }
            $reservations=array_values(array_filter($reservations, fn($saved)=>(string)($saved['id'] ?? '') !== $id));
        }
        $json=json_encode(array_values($reservations), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp=$reservationFile.'.'.bin2hex(random_bytes(6)).'.tmp';
        $ok=$json!==false && file_put_contents($tmp,$json,LOCK_EX)!==false && rename($tmp,$reservationFile);
        if (!$ok && is_file($tmp)) @unlink($tmp);
        flock($reservationLock, LOCK_UN); fclose($reservationLock);
        if (!$ok) { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nie udało się zapisać listy rezerwacji.']; continue; }
        $results[]=['op_id'=>$opId,'ok'=>true,'id'=>$id];
        continue;
    }

    // Idempotency: replaying the same create/return is safe.
    $already = false;
    foreach ($protocols as $saved) {
        if (($saved['sync_op_id'] ?? '') === $opId || ($saved['return_sync_op_id'] ?? '') === $opId) { $already = true; break; }
    }
    if ($already) { $results[]=['op_id'=>$opId,'ok'=>true,'duplicate'=>true]; continue; }

    if ($action === 'create') {
        $client = rm_text($op, 'client', 200);
        $equipment = rm_text($op, 'equipment', 200);
        if ($client === '' || $equipment === '') { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Wymagane są dane klienta i sprzętu']; continue; }
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['id'] ?? ''));
        if ($id === '' || strlen($id) > 80) $id = bin2hex(random_bytes(8));
        $exists = false;
        foreach ($protocols as $saved) if (($saved['id'] ?? '') === $id) { $exists = true; break; }
        if ($exists) { $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Identyfikator protokołu już istnieje']; continue; }
        $number = preg_replace('/[^A-Z0-9-]/', '', strtoupper(rm_text($op, 'number', 40)));
        if ($number === '') $number = 'RM-' . date('Ymd') . '-' . strtoupper(substr($id, 0, 4));
        $extraSnapshot=[];
        $reservationId=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($op['reservation_id']??''));
        if($reservationId!==''){
            $file=rm_rental_file('reservations.json');$lock=fopen($file.'.lock','c+');
            if(!$lock||!flock($lock,LOCK_SH)){if($lock)fclose($lock);$results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista rezerwacji jest chwilowo zajęta.'];continue;}
            $linked=null;foreach(rm_read_json_file($file,[]) as $row)if(($row['id']??'')===$reservationId)$linked=$row;
            flock($lock,LOCK_UN);fclose($lock);
            if($linked!==null&&!empty($linked['additional_items'])){
                if((int)($op['items_revision']??-1)!==(int)($linked['items_revision']??0)||!empty($linked['returned'])||!empty($linked['settled'])){
                    $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Lista sprzętów lub stan najmu zmieniły się. Odśwież protokół.'];continue;
                }
                foreach($linked['additional_items'] as $line){unset($line['daily_rate']);$extraSnapshot[]=$line;}
            }
        }
        $protocols[] = [
            'id'=>$id, 'number'=>$number, 'status'=>'wydany', 'created_at'=>date('Y-m-d H:i:s'),
            'asset_id'=>rm_text($op,'asset_id',80),'asset_label'=>rm_text($op,'asset_label',100),
            'client'=>$client, 'phone'=>rm_text($op,'phone',50), 'equipment'=>$equipment, 'reservation_id'=>preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['reservation_id'] ?? '')),
            'rental_date'=>rm_text($op,'rental_date',40), 'condition'=>rm_text($op,'condition',2000),
            'accessories'=>rm_text($op,'accessories',2000), 'notes'=>rm_text($op,'notes',2000),
            'return_date'=>'', 'return_condition'=>'', 'return_notes'=>'', 'sync_op_id'=>$opId
        ];
        if($extraSnapshot)$protocols[count($protocols)-1]['additional_items']=$extraSnapshot;
        if (isset($op['photos_base64']) && is_array($op['photos_base64'])) {
            $photos = array_values(array_filter($op['photos_base64'], fn($photo) => is_string($photo) && $photo !== '' && strlen($photo) <= 2500000));
            if (count($photos) > 0) {
                $protocols[count($protocols)-1]['photos_base64'] = $photos;
                $protocols[count($protocols)-1]['photos_uploaded_at'] = date('Y-m-d H:i:s');
                $protocols[count($protocols)-1]['photos_expired'] = false;
            }
        }
        foreach (['signature_base64'] as $imageField) {
            if (!empty($op[$imageField]) && is_string($op[$imageField]) && strlen($op[$imageField]) <= 1500000)
                $protocols[count($protocols)-1][$imageField] = $op[$imageField];
        }
        $results[]=['op_id'=>$opId,'ok'=>true,'id'=>$id,'number'=>$number];
    } elseif ($action === 'return') {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['id'] ?? ''));
        $found = false; $conflict = false;
        foreach ($protocols as &$item) {
            if (($item['id'] ?? '') !== $id) continue;
            $found = true;
            if (($item['status'] ?? '') === 'zwrócony') { $conflict = true; break; }
            $item['status'] = 'zwrócony';
            $item['return_date'] = rm_text($op,'return_date',40);
            $item['return_condition'] = rm_text($op,'return_condition',2000);
            $item['return_notes'] = rm_text($op,'return_notes',2000);
            if (!empty($op['return_signature_base64']) && is_string($op['return_signature_base64']) && strlen($op['return_signature_base64']) <= 1500000)
                $item['return_signature_base64'] = $op['return_signature_base64'];
            if(isset($op['return_checklist'])&&is_array($op['return_checklist']))$item['return_checklist']=array_slice($op['return_checklist'],0,100);
            if(isset($op['return_photos_base64'])&&is_array($op['return_photos_base64'])){$item['return_photos_base64']=array_slice(array_values(array_filter($op['return_photos_base64'],fn($photo)=>is_string($photo)&&strlen($photo)<=2500000)),0,12);$item['return_photos_uploaded_at']=date('Y-m-d H:i:s');}
            $item['return_sync_op_id'] = $opId;
            break;
        }
        unset($item);
        if (!$found) $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nie znaleziono protokołu na serwerze. Najpierw zsynchronizuj wydanie.'];
        elseif ($conflict) $results[]=['op_id'=>$opId,'ok'=>false,'conflict'=>true,'error'=>'Ten protokół został już zwrócony na innym urządzeniu.'];
        else $results[]=['op_id'=>$opId,'ok'=>true,'id'=>$id];
    } elseif ($action === 'delete') {
        if ($role !== 'admin') {
            $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Usuwanie protokołów jest dostępne tylko dla administratora.'];
            continue;
        }
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($op['id'] ?? ''));
        $before = count($protocols);
        $protocols = array_values(array_filter($protocols, function($saved) use ($id) {
            return (string)($saved['id'] ?? '') !== $id;
        }));
        $results[]=['op_id'=>$opId,'ok'=>true,'id'=>$id,'already_deleted'=>(count($protocols) === $before)];
    } else {
        $results[]=['op_id'=>$opId,'ok'=>false,'error'=>'Nieobsługiwana operacja'];
    }
}
// Operation-specific $file must never replace the protocol database path.
$writeOk = rm_write_json_atomic($protocolFile, $protocols);
flock($fp, LOCK_UN);
fclose($fp);
if (!$writeOk) rm_json_response(500, ['ok'=>false,'error'=>'Nie udało się zapisać danych. Operacje należy ponowić.']);
rm_json_response(200, ['ok'=>true,'role'=>$role,'results'=>$results]);

