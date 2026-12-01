<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require ROOT_PATH.'/includes/route_weather.php';
$checks=0;
function weather_check(bool $condition,string $message): void { global $checks; if(!$condition) throw new RuntimeException($message); $checks++; }
foreach([null,[],true,'wrong',91,-91,INF,NAN] as $value) {
    try { route_weather_coordinate($value,-90,90); throw new LogicException('Invalid coordinates accepted'); }
    catch(DomainException $e) { $checks++; }
}
weather_check(route_weather_coordinate('14.5995',-90,90)===14.5995,'Valid location accepted');
$fixture=['temperature'=>['degrees'=>29,'unit'=>'CELSIUS'],'weatherCondition'=>['description'=>['text'=>'Light rain']],'currentTime'=>'2026-11-06T02:00:00Z'];
$data=route_weather_normalize($fixture);
weather_check($data['temperature_c']===29.0 && $data['description']==='Light rain','Provider values retained');
weather_check($data['kind']==='current' && $data['observed_at']===$fixture['currentTime'],'Current conditions and observation time explicit');
$fahrenheit=$fixture;$fahrenheit['temperature']=['degrees'=>86,'unit'=>'FAHRENHEIT'];
weather_check(route_weather_normalize($fahrenheit)['temperature_c']===30.0,'Temperature normalized to Celsius');
foreach([[],array_replace($fixture,['temperature'=>[]]),array_replace($fixture,['currentTime'=>'invalid'])] as $invalid) {
    try { route_weather_normalize($invalid); throw new LogicException('Incomplete weather accepted'); }
    catch(RuntimeException $e) { $checks++; }
}
if(in_array('--live',$argv,true)) {
    try { echo json_encode(['live_weather'=>route_weather_fetch(14.5995,120.9842)],JSON_UNESCAPED_UNICODE).PHP_EOL; }
    catch(RuntimeException $e) { echo 'Live weather: '.$e->getMessage().PHP_EOL; exit(2); }
}
echo "$checks weather validation checks passed. No trip or route records changed.\n";
