<?php
if(PHP_SAPI!=='cli')exit;
ob_start();require __DIR__.'/trip_performance_test.php';ob_end_clean();$checks=0;

$trip=performance_trip($pdo,'T-PERF',$dispatcher);
$answers=['on_time'=>'external','completion'=>'3','safety'=>'4','fuel'=>'3','documentation'=>'3','conduct'=>'4'];
$questionScores=[];
foreach($answers as $key=>$answer)$questionScores[$key]=['answer'=>$answer,'score'=>100,'notes'=>'Reviewed question-specific answer against the verified fixture.','evidence_ids'=>match($key){'on_time'=>[$arrival,$support],'completion'=>[$delivery,$support],'fuel'=>[$fuel,$support],default=>[$support]}];
$questionScores['fuel']+=['target_liters'=>10,'actual_liters'=>11];
$run=fn($values,$cause='External')=>performance_scores($pdo,$trip,$values,PERFORMANCE_DEFAULT_WEIGHTS,$cause);
$r=$run($questionScores);
perf_check($r['overall']===87.5,'Six weighted answers produce exactly 87.50%, not form completion');
perf_check($r['scores']['completion']['score']===75.0,'Posted 100 cannot override a 3/4 answer');
perf_check($r['scores']['fuel']['target_liters']===10.0&&$r['scores']['fuel']['actual_liters']===11.0,'Documented fuel comparison persisted');
perf_check($r['scores']['completion']['answer_label']==='Complete; minor cargo damage','Saved answer text identifies the actual assessment');
$incomplete=$questionScores;$incomplete['safety']['answer']='not_evaluated';
perf_check($run($incomplete)['overall']===null,'An unanswered weighted question never becomes a complete overall score');
$unverified=$questionScores;$unverified['completion']['evidence_ids']=[];
perf_reject(fn()=>$run($unverified),'An answer without verified evidence is rejected');
$invalid=$questionScores;$invalid['completion']['answer']='99';perf_reject(fn()=>$run($invalid),'Unknown answer rejected');
$invalid=$questionScores;$invalid['fuel']['answer']='4';perf_reject(fn()=>$run($invalid),'Fuel answer must match documented measurement');
foreach([[10,10,'4'],[10,11,'3'],[10,12,'2'],[10,13,'1'],[10,13.01,'0']] as [$target,$actual,$answer]){
 $values=$questionScores;$values['fuel']=array_replace($values['fuel'],['target_liters'=>$target,'actual_liters'=>$actual,'answer'=>$answer]);
 perf_check($run($values)['scores']['fuel']['score']===(float)$answer*25,'Fuel threshold '.$answer.' is calculated accurately');
}
$invalid=$questionScores;$invalid['fuel']['actual_liters']=0;perf_reject(fn()=>$run($invalid),'Missing/zero actual consumption is not invented');
$invalid=$questionScores;$invalid['on_time']['answer']='4';perf_reject(fn()=>$run($invalid),'On-time answer cannot contradict verified late timestamp');
$late=$trip;$late['arrival_event']['event_time']=$day.' 17:10';
perf_check(performance_question_input($late,'on_time',['answer'=>'3'],'Driver')['score']===75.0,'Minor delay band is 75/100');
perf_reject(fn()=>performance_question_input($late,'on_time',['answer'=>'2'],'Driver'),'Incorrect delay severity band rejected');
perf_reject(fn()=>performance_question_input($late,'on_time',['answer'=>'3'],'External'),'External delay cannot be scored as driver-caused');
perf_check(performance_question_input($late,'on_time',['answer'=>'external'],'External')['score']===100.0,'Reviewed external delay does not penalize driver');
$changed=performance_weights(['on_time'=>20,'completion'=>30,'safety'=>20,'fuel'=>15,'documentation'=>10,'conduct'=>5]);
perf_check(performance_scores($pdo,$trip,$questionScores,$changed,'External')['overall']===86.25,'Configured category maximums are used instead of hardcoded percentages');
// Exercise persistence and Manager approval using temporary operational tables only.
$pdo->exec("UPDATE trip_performance_evaluations SET status='Submitted',finalized_by=NULL,finalized_at=NULL WHERE trip_id='T-PERF'");
$legacy=$getEval();$legacyInput=json_decode($legacy['scores'],true);
foreach($legacyInput as &$value){$value['answer']='legacy';$value['score']=1;}unset($value);
$retain=['operation'=>'submit','questionnaire_version'=>1,'revision'=>$legacy['revision'],'scores'=>$legacyInput,'delay_cause'=>'External','delay_notes'=>'Retain reviewed external delay.'];
perf_tx(fn()=>performance_evaluate($pdo,'T-PERF',$retain,$dispatcher));
perf_check((float)$getEval()['overall_score']===(float)$legacy['overall_score'],'Historical manual scores retain exact values and cannot be changed through a forged legacy score');
$forged=$questionScores;$forged['completion']['answer']='legacy';
$pdo->exec("UPDATE trip_performance_evaluations SET scores='{}'::jsonb WHERE trip_id='T-PERF'");
perf_reject(fn()=>performance_evaluate($pdo,'T-PERF',['operation'=>'submit','questionnaire_version'=>1,'revision'=>$getEval()['revision'],'scores'=>$forged],$dispatcher),'A legacy answer cannot be invented for a new questionnaire');
$old=$getEval();$post=['operation'=>'submit','questionnaire_version'=>1,'revision'=>$old['revision'],'scores'=>$questionScores,'delay_cause'=>'External','delay_notes'=>'Reviewed documented external warehouse delay.','remarks'=>'Questionnaire fixture; no real driver rating.'];
perf_tx(fn()=>performance_evaluate($pdo,'T-PERF',$post,$dispatcher));$saved=$getEval();
perf_check((float)$saved['overall_score']===87.5,'Server stores the correctly weighted questionnaire score');
perf_check(json_decode($saved['timing_snapshot'],true)['remarks']===$post['remarks'],'Dispatcher remarks survive save and review');
$post['operation']='finalize';$post['revision']=$saved['revision'];$post['change_reason']='Reviewed all six answers and their evidence.';
perf_tx(fn()=>performance_evaluate($pdo,'T-PERF',$post,$manager));$saved=$getEval();
perf_check($saved['status']==='Finalized'&&(float)$saved['overall_score']===87.5,'Final approval preserves the exact questionnaire score');
echo "$checks questionnaire answer, weighting, evidence, delay, fuel and approval checks passed using temporary tables.\n";
