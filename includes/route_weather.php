<?php
/** Current conditions only; this service never changes routes, scores or trip state. */
function route_weather_coordinate(mixed $raw,float $min,float $max): float
{
    if(!is_scalar($raw) || !is_numeric($raw)) throw new DomainException('Invalid weather location.');
    $value=(float)$raw;
    if(!is_finite($value) || $value<$min || $value>$max) throw new DomainException('Invalid weather location.');
    return $value;
}
function route_weather_normalize(array $data): array
{
    $temperature=$data['temperature']['degrees']??null;
    $description=$data['weatherCondition']['description']['text']??null;
    if(!is_numeric($temperature) || !is_string($description) || $description==='') throw new RuntimeException('Weather data is unavailable.');
    $unit=$data['temperature']['unit']??'CELSIUS';
    if($unit==='FAHRENHEIT') $temperature=((float)$temperature-32)*5/9;
    elseif($unit!=='CELSIUS') throw new RuntimeException('Weather data is unavailable.');
    $time=$data['currentTime']??null;
    if(!is_string($time) || strtotime($time)===false) throw new RuntimeException('Weather observation time is unavailable.');
    return ['temperature_c'=>round((float)$temperature,1),'description'=>mb_substr($description,0,160),'observed_at'=>$time,'source'=>'Google Weather','kind'=>'current'];
}
function route_weather_fetch(float $latitude,float $longitude): array
{
    // Weather uses its own private server credential, never the fare or browser key.
    $key=trim((string)($_ENV['GOOGLE_WEATHER_API_KEY']??(getenv('GOOGLE_WEATHER_API_KEY')?:'')));
    if($key==='' || str_contains($key,'PASTE_') || str_contains($key,'YOUR_') || $key==='ILAGAY_DITO_ANG_BAGONG_KEY') throw new RuntimeException('Weather service is not configured.');
    $url='https://weather.googleapis.com/v1/currentConditions:lookup?'.http_build_query(['location.latitude'=>$latitude,'location.longitude'=>$longitude,'unitsSystem'=>'METRIC','languageCode'=>'en'],'','&',PHP_QUERY_RFC3986);
    $curl=curl_init($url);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Accept: application/json','X-Goog-Api-Key: '.$key]]);
    $raw=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE); curl_close($curl);
    // Provider errors may contain key/project details; return a fixed message instead.
    if($raw===false || $status<200 || $status>=300) throw new RuntimeException($status===403?'Weather access unavailable. Check Weather API and key restrictions.':'Weather service is temporarily unavailable.');
    $data=json_decode($raw,true);
    if(!is_array($data)) throw new RuntimeException('Weather data is unavailable.');
    return route_weather_normalize($data);
}
