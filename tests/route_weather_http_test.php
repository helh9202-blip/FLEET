<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/includes/bootstrap.php';
$checks=0; $sessions=[];
function weather_http_check(bool $value,string $message): void {global $checks;if(!$value)throw new RuntimeException($message);$checks++;}
function weather_http_request(string $session,string $query,string $method='GET'): array {
    $curl=curl_init('http://localhost/fleet/actions/route-weather.php?'.$query);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>session_name().'='.$session]);
    $raw=curl_exec($curl);if($raw===false)throw new RuntimeException('Local HTTP test unavailable');
    $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$size=curl_getinfo($curl,CURLINFO_HEADER_SIZE);curl_close($curl);
    return [$status,json_decode(substr($raw,$size),true),substr($raw,0,$size)];
}
try {
    foreach(['fleet_admin','driver','dispatcher','customer'] as $role) {
        $query=db()->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? AND u.status='Active' LIMIT 1");$query->execute([$role]);$id=$query->fetchColumn();
        $session=bin2hex(random_bytes(24));$sessions[]=$session;
        session_id($session);session_start();
        $_SESSION=['user_id'=>(int)$id,'last_valid_activity'=>time(),'route_weather_cache'=>['14.600,121.000'=>['expires'=>time()+300,'data'=>['temperature_c'=>29,'description'=>'Controlled test weather','observed_at'=>'2026-11-06T02:00:00Z','source'=>'Google Weather','kind'=>'current']]]];
        session_write_close();
        [$status,$data,$headers]=weather_http_request($session,'lat=14.6&lng=121');
        weather_http_check($status===($role==='customer'?403:200),'Role authorization '.$role);
        if($role==='customer') continue;
        weather_http_check($data['weather']['temperature_c']===29 && $data['weather']['kind']==='current','Cached current conditions returned '.$role);
        weather_http_check(str_contains($headers,'no-store'),'Weather response private '.$role);
        foreach(['lat[]=14&lng=121','lat=91&lng=121','lat=14&lng=wrong'] as $invalid) {
            [$status]=weather_http_request($session,$invalid);weather_http_check($status===422,'Invalid coordinate rejected '.$role);
        }
        [$status]=weather_http_request($session,'lat=14.6&lng=121','POST');weather_http_check($status===405,'Read-only method '.$role);
    }
} finally {
    foreach($sessions as $session) {session_id($session);session_start();$_SESSION=[];session_destroy();}
}
echo "$checks weather endpoint authorization and response checks passed. No provider calls or trip changes.\n";
