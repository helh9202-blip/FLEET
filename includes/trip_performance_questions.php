<?php
/** Versioned answer definitions shared by rendering and server-side scoring. */
const PERFORMANCE_UPLOAD_LIMIT = 5;
const PERFORMANCE_QUESTIONS = [
 'on_time'=>['question'=>'Was the cargo delivered within the agreed delivery time?','options'=>[
  '4'=>'On time or early','3'=>'Minor driver-caused delay (up to 15 minutes)','2'=>'Moderate driver-caused delay (over 15 to 60 minutes)','1'=>'Major driver-caused delay (over 60 minutes)','0'=>'Delivery commitment not met due to driver fault',
  'external'=>'External delay; no driver penalty','review'=>'External delay or unclear cause; needs review']],
 'completion'=>['question'=>'Was all cargo received complete and in good condition?','options'=>[
  '4'=>'Complete; all cargo in good condition','3'=>'Complete; minor cargo damage','2'=>'Partial; some items missing or damaged','1'=>'Major shortage or damage','0'=>'Cargo not delivered']],
 'safety'=>['question'=>'Did the driver follow the required safety procedures?','options'=>[
  '4'=>'All required procedures followed','3'=>'Minor lapse; corrected promptly','2'=>'Several procedures missed','1'=>'Major unsafe practice documented','0'=>'Critical safety violation documented']],
 'fuel'=>['question'=>'How did actual fuel consumption compare with the approved target?','options'=>[
  '4'=>'Within the approved target','3'=>'Up to 10% above target','2'=>'Over 10% to 20% above target','1'=>'Over 20% to 30% above target','0'=>'Over 30% above target']],
 'documentation'=>['question'=>'Were the required trip documents complete and accurate?','options'=>[
  '4'=>'Complete and accurate on submission','3'=>'Minor error; corrected before closing','2'=>'Several corrections required','1'=>'Major documents missing','0'=>'No required documents submitted']],
 'conduct'=>['question'=>'How professionally did the driver communicate and interact?','options'=>[
  '4'=>'Professional; clear and timely updates','3'=>'Minor communication lapse','2'=>'Repeated missed or unclear updates','1'=>'Documented unprofessional behavior','0'=>'Serious misconduct documented']],
];
function performance_answer_score(string $key,string $answer): ?float {
 if(!isset(PERFORMANCE_QUESTIONS[$key]))throw new RuntimeException('Unknown performance question.');
 if($answer===''||$answer==='not_evaluated'||($key==='on_time'&&$answer==='review'))return null;
 if(!array_key_exists($answer,PERFORMANCE_QUESTIONS[$key]['options']))throw new RuntimeException('Choose a valid answer for '.PERFORMANCE_CRITERIA[$key].'.');
 return $answer==='external'?100.0:(float)$answer*25;
}
function performance_question_input(array $trip,string $key,array $row,string $cause): array {
 if(!is_scalar($row['answer']??''))throw new RuntimeException('Choose one valid performance answer.');
 $answer=(string)$row['answer'];$score=performance_answer_score($key,$answer);$row['score']=$score===null?'':$score;
 if($score===null)return $row;
 if($key==='on_time'){
  $timing=performance_timing($trip);$variance=$timing['variance_minutes'];
  if($answer==='external'&&$cause!=='External')throw new RuntimeException('External delay needs External responsibility and verified supporting documentation.');
  if(in_array($answer,['3','2','1','0'],true)&&$cause!=='Driver')throw new RuntimeException('A driver-caused delay answer requires reviewed Driver responsibility.');
  // A warehouse assessment can establish timing when a delivery timestamp is unavailable.
  $row['delivery_outcome']=$answer==='4'?'on_time':'late';
  if($variance!==null){
   if($answer==='4'&&$variance>0)throw new RuntimeException('The recorded delivery is late. Resolve the arrival record before selecting On time or early.');
   if($answer!=='4'&&$variance<=0)throw new RuntimeException('The recorded delivery is on time. Resolve the arrival record before selecting a delay.');
   if(in_array($answer,['3','2','1'],true)){
    $expected=$variance<=15?'3':($variance<=60?'2':'1');
    if($answer!==$expected)throw new RuntimeException('Choose the delay band matching the verified delivery variance.');
   }
   // Existing recorded Arrival evidence is sufficient for an on-time timestamp.
   if($answer==='4')unset($row['delivery_outcome']);
  }
 }
 if($key==='fuel'){
  $target=$row['target_liters']??null;$actual=$row['actual_liters']??null;
  foreach([$target,$actual] as $value)if(!is_scalar($value)||!is_numeric($value)||!is_finite((float)$value)||(float)$value<=0||(float)$value>100000)throw new RuntimeException('Fuel Efficiency requires a documented positive target and actual consumption in liters.');
  $ratio=(float)$actual/(float)$target;
  $expected=$ratio<=1.00000001?'4':($ratio<=1.10000001?'3':($ratio<=1.20000001?'2':($ratio<=1.30000001?'1':'0')));
  if($answer!==$expected)throw new RuntimeException('Fuel answer does not match the documented actual consumption and target.');
  $row['target_liters']=(float)$target;$row['actual_liters']=(float)$actual;
 }
 return $row;
}
