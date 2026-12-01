<?php
define('TOURSPHERE_JSON_REQUEST',true);
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/route_weather.php';
require_login();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if(!can('ai.view') || (!has_role(['fleet_admin','driver']) && !can('dispatch.view'))) {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'You do not have permission to view route conditions.']); exit;
}
try {
    if($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); header('Allow: GET'); throw new DomainException('Method not allowed.'); }
    $latitude=route_weather_coordinate($_GET['lat']??null,-90,90);
    $longitude=route_weather_coordinate($_GET['lng']??null,-180,180);
    $cacheKey=sprintf('%.3f,%.3f',$latitude,$longitude);
    $cache=$_SESSION['route_weather_cache'][$cacheKey]??null;
    if($cache && $cache['expires']>time()) { echo json_encode(['ok'=>true,'weather'=>$cache['data']]); exit; }
    $requests=array_values(array_filter($_SESSION['route_weather_requests']??[],static fn($time)=>$time>time()-60));
    if(count($requests)>=20) { http_response_code(429); throw new DomainException('Weather refresh limit reached. Please retry shortly.'); }
    $requests[]=time(); $_SESSION['route_weather_requests']=$requests;
    // Release the session while the provider responds; routing/apply requests stay independent.
    session_write_close();
    $data=route_weather_fetch($latitude,$longitude);
    session_start();
    $cache=array_filter($_SESSION['route_weather_cache']??[],static fn($entry)=>$entry['expires']>time());
    $cache[$cacheKey]=['expires'=>time()+300,'data'=>$data];
    $_SESSION['route_weather_cache']=array_slice($cache,-20,null,true);
    session_write_close();
    echo json_encode(['ok'=>true,'weather'=>$data],JSON_INVALID_UTF8_SUBSTITUTE);
} catch(DomainException $e) {
    if(http_response_code()<400) http_response_code(422);
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
} catch(Throwable $e) {
    http_response_code(503);
    $message=$e instanceof RuntimeException?$e->getMessage():'Weather service is temporarily unavailable.';
    echo json_encode(['ok'=>false,'error'=>$message]);
}
