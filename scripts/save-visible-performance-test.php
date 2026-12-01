<?php
// One explicitly requested persistent development fixture, never a production operation.
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/trip_performance.php';
require_once ROOT_PATH.'/includes/dispatch_board.php';
if(!in_array(strtolower((string)getenv('APP_ENV')),['development','testing'],true)||($argv[1]??'')!=='save-authorized-test')throw new RuntimeException('Explicit development test command required.');
$pdo=db();$tripId='TRP-021';$resId='RES-2026-031';
$q=$pdo->prepare('SELECT t.*,r.cargo_type,r.notes AS request_notes,r.return_date,r.return_time FROM trips t JOIN reservations r ON r.id=t.reservation_id WHERE t.id=? AND r.id=?');$q->execute([$tripId,$resId]);$original=$q->fetch();
if(!$original||!str_contains($original['cargo_type'],'DEVELOPMENT TEST')||!str_contains($original['request_notes'],'no physical cargo'))throw new RuntimeException('Only the explicitly labeled original development trip may be used.');
$q=$pdo->prepare('SELECT status,overall_score FROM trip_performance_evaluations WHERE trip_id=?');$q->execute([$tripId]);
if($existing=$q->fetch()){echo json_encode(['existing'=>$existing,'trip'=>$tripId]).PHP_EOL;exit;}
if($original['status']!=='Assigned')throw new RuntimeException('Unexpected trip state; no changes made.');
function visible_performance_actor(PDO $pdo,string $role):array {
 $q=$pdo->prepare("SELECT u.id,u.name,r.code AS role_code FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? AND u.status='Active' ORDER BY u.id LIMIT 1");$q->execute([$role]);$row=$q->fetch();if(!$row)throw new RuntimeException('Existing active role account missing: '.$role);return $row;
}
$dispatcher=visible_performance_actor($pdo,'dispatcher');$admin=visible_performance_actor($pdo,'fleet_admin');
$dir=ROOT_PATH.'/storage/private/visible-performance-test';
foreach(['development-pod.png','development-support.png'] as $file)if(!is_file($dir.'/'.$file))throw new RuntimeException('Labeled simulation evidence is missing.');
$env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
function visible_performance_command(array $args,array $env):string {
 $p=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($p))throw new RuntimeException('Backup failed to start.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Backup failed: '.$error);return $out;
}
$backup=$dir.'/before-visible-evaluation-'.date('Ymd-His').'.dump';
visible_performance_command(['C:/Program Files/PostgreSQL/18/bin/pg_dump.exe','--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME,'--format=custom','--file='.$backup],$env);
$list=visible_performance_command(['C:/Program Files/PostgreSQL/18/bin/pg_restore.exe','--list',$backup],$env);
if(!filesize($backup)||!str_contains($list,'TABLE public trips'))throw new RuntimeException('Backup could not be verified.');
$label='DEVELOPMENT SIMULATION ONLY - no physical delivery, inspection, GPS reading, fuel purchase or actual driver assessment. User requested a persistent visible evaluation test.';
$paths=[];$pdo->beginTransaction();
try {
 $pdo->exec("SELECT pg_advisory_xact_lock(hashtext('visible-performance-TRP-021'))");
 $q=$pdo->prepare('SELECT status FROM trips WHERE id=? FOR UPDATE');$q->execute([$tripId]);if($q->fetchColumn()!=='Assigned')throw new RuntimeException('Test trip changed.');
 $q=$pdo->prepare('SELECT id FROM trip_performance_evaluations WHERE trip_id=?');$q->execute([$tripId]);if($q->fetchColumn())throw new RuntimeException('Evaluation already exists.');
 audit_set_actor($pdo,$dispatcher);
 $arrival=$original['return_date'].' '.$original['return_time'];if(!$original['return_date']||!$original['return_time'])throw new RuntimeException('Test delivery schedule missing.');
 // Seed the simulated completed state explicitly; do not pretend to dispatch or drive.
 $pdo->prepare("UPDATE reservations SET status='Completed' WHERE id=?")->execute([$resId]);
 $pdo->prepare("UPDATE trips SET status='Completed',current_step='Development Simulated Delivery',progress_pct=100,actual_arrival=?,distance_km=9,completion_notes=? WHERE id=?")->execute([$arrival,$label,$tripId]);
 $pdo->prepare("INSERT INTO trip_timeline(trip_id,title,event_time,completed,sort_order) SELECT ?,'Arrived',?,1,COALESCE(MAX(sort_order),0)+1 FROM trip_timeline WHERE trip_id=?")->execute([$tripId,$arrival,$tripId]);
 performance_audit($pdo,'Development Simulation Seeded',$tripId,$dispatcher,$original,['label'=>$label,'simulated_arrival'=>$arrival,'simulated_distance_km'=>9]);
 dispatch_board_verify_delivery($pdo,$resId,$label.' Simulated delivery fixture reviewed; not a genuine delivery verification.',$dispatcher);
 $fuelId='DEV-PERF-TRP021';
 $pdo->prepare("INSERT INTO fuel_transactions(id,vehicle_id,driver_id,trip_id,transaction_date,fuel_type,liters,price_per_liter,total_cost,station,receipt_no,efficiency) VALUES (?,?,?,?,?,'Diesel',1,0,0,?,?,?)")->execute([$fuelId,$original['vehicle_id'],$original['driver_id'],$tripId,$arrival,'DEVELOPMENT SIMULATION - NO PURCHASE','DEVELOPMENT TEST ONLY','TEST 9 km/L']);
 performance_audit($pdo,'Development Fuel Fixture Added',$fuelId,$dispatcher,null,['label'=>$label,'liters'=>1,'amount'=>0]);
 $trip=performance_trip($pdo,$tripId,$dispatcher);$sources=performance_sources($pdo,$trip);$ids=[];
 foreach($sources as $key=>$source){$eid=performance_add_evidence($pdo,$tripId,['source'=>$key,'description'=>$label.' Simulated '.$source['kind'].' fixture.'],$dispatcher);performance_verify_evidence($pdo,$tripId,$eid,'Reviewed as synthetic development fixture only. '.$label,$dispatcher);$ids[$source['kind']]=$eid;}
 foreach(['POD'=>['development-pod.png',['completion','documentation']],'Supporting Document'=>['development-support.png',['safety','fuel','conduct']]] as $kind=>[$name,$criteria]){
  $filename=bin2hex(random_bytes(24)).'.png';$path=ROOT_PATH.'/storage/private/trip-evidence/'.$filename;
  if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);if(!copy($dir.'/'.$name,$path))throw new RuntimeException('Cannot store test evidence.');$paths[]=$path;
  $file=['filename'=>$filename,'name'=>$name,'mime'=>'image/png','size'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
  $eid=performance_add_evidence($pdo,$tripId,['source'=>'upload','kind'=>$kind,'criteria'=>$criteria,'description'=>$label],$dispatcher,$file);
  performance_verify_evidence($pdo,$tripId,$eid,'Document inspected: prominently labeled synthetic test, no genuine receipt, signature or inspection claimed.',$dispatcher);$ids[$kind]=$eid;
 }
 $input=['operation'=>'submit','delay_cause'=>'None','delay_notes'=>$label,'scores'=>[]];
 foreach(PERFORMANCE_CRITERIA as $key=>$criterion)$input['scores'][$key]=['score'=>80,'evidence_ids'=>match($key){'on_time'=>[$ids['Arrival']],'completion'=>[$ids['Delivery Verification'],$ids['POD']],'fuel'=>[$ids['Fuel'],$ids['Supporting Document']],'documentation'=>[$ids['POD']],default=>[$ids['Supporting Document']]},'notes'=>'DEVELOPMENT TEST: '.$criterion.' = 80/100, intentionally chosen to demonstrate weighted scoring and saved evidence links. Synthetic fixture only; not the driver\'s real performance.'];
 $evaluationId=performance_evaluate($pdo,$tripId,$input,$dispatcher);
 $q=$pdo->prepare('SELECT revision FROM trip_performance_evaluations WHERE id=?');$q->execute([$evaluationId]);$input['revision']=$q->fetchColumn();$input['operation']='finalize';$input['change_reason']=$label.' Admin reviewed test scoring and evidence links only.';
 audit_set_actor($pdo,$admin);performance_evaluate($pdo,$tripId,$input,$admin);
 // Release only this fixture's resources when no other open reservation uses them.
 $pdo->prepare("UPDATE vehicles SET status='Available' WHERE id=? AND status='Assigned' AND NOT EXISTS (SELECT 1 FROM reservations WHERE assigned_vehicle_id=? AND status IN ('Assigned','Confirmed','Dispatched','In Transit','Ready for Dispatch'))")->execute([$original['vehicle_id'],$original['vehicle_id']]);
 $pdo->prepare("UPDATE drivers SET status='Active' WHERE id=? AND status='Assigned' AND NOT EXISTS (SELECT 1 FROM reservations WHERE assigned_driver_id=? AND status IN ('Assigned','Confirmed','Dispatched','In Transit','Ready for Dispatch'))")->execute([$original['driver_id'],$original['driver_id']]);
 $pdo->commit();
 echo json_encode(['trip'=>$tripId,'evaluation_id'=>$evaluationId,'status'=>'Finalized','score'=>80,'simulation'=>true,'backup'=>$backup,'evidence_ids'=>$ids],JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){$pdo->rollBack();foreach($paths as $path)if(is_file($path))unlink($path);throw $e;}
