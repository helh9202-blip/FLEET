<?php
// Explicitly authorized local development test. Reuses services and the real assignment handler.
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/logistics_requests.php';
require_once ROOT_PATH.'/includes/trip_schedule.php';
if(!in_array(strtolower((string)getenv('APP_ENV')),['development','testing'],true))throw new RuntimeException('Development/testing environment required.');
if(($argv[1]??'')!=='create-one')throw new RuntimeException('Use create-one for the authorized single visible test.');
$statePath=ROOT_PATH.'/storage/private/visible-fuel-verification-test.json';
$pdo=db();
if(is_file($statePath)){
 $state=json_decode(file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR);
 $q=$pdo->prepare('SELECT id,status FROM trips WHERE reservation_id=?');$q->execute([$state['reservation_id']]);$existing=$q->fetch();
 if($existing){echo json_encode(['existing_test'=>$existing,'reservation_id'=>$state['reservation_id']],JSON_PRETTY_PRINT).PHP_EOL;exit;}
 throw new RuntimeException('Test state already exists. Inspect it before creating anything else.');
}
function visible_test_actor(PDO $pdo,string $role):array{
 $q=$pdo->prepare('SELECT u.id,u.name,r.code AS role_code,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? ORDER BY u.id LIMIT 1');$q->execute([$role]);$actor=$q->fetch();if(!$actor)throw new RuntimeException('Required existing role account missing: '.$role);return $actor;
}
$backupDir=ROOT_PATH.'/storage/private/visible-fuel-verification-test';if(!is_dir($backupDir))mkdir($backupDir,0700,true);
$backup=$backupDir.'/before-'.date('Ymd-His').'.dump';$env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
foreach([['C:/Program Files/PostgreSQL/18/bin/pg_dump.exe','--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME,'--format=custom','--file='.$backup],['C:/Program Files/PostgreSQL/18/bin/pg_restore.exe','--list',$backup]] as $args){$proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($proc))throw new RuntimeException('Backup could not start.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('Backup failed: '.$error);}
if(!filesize($backup)||!str_contains($out,'TABLE public trips'))throw new RuntimeException('Backup validation failed.');
$requester=visible_test_actor($pdo,'customer');$dispatcher=visible_test_actor($pdo,'dispatcher');
$pickup=new DateTimeImmutable('+1 hour',new DateTimeZone(company_timezone()));$delivery=$pickup->modify('+2 hours');
$label='DEVELOPMENT FUEL VERIFICATION TEST - synthetic trip and receipt; no physical delivery or fuel purchase. User-requested Admin verification practice.';
$input=['request_purpose'=>'Cargo Transport','cargo_type'=>'DEVELOPMENT TEST - fuel verification practice','cargo_weight_kg'=>'100','cargo_volume_m3'=>'1','cargo_quantity'=>5,'origin'=>'DEVELOPMENT TEST - Manila pickup warehouse','destination'=>'DEVELOPMENT TEST - Makati delivery warehouse','departure_date'=>$pickup->format('Y-m-d'),'departure_time'=>$pickup->format('H:i'),'contact_person'=>'Development Test Contact','contact_phone'=>'TEST CONTACT - NOT FOR DELIVERY','special_handling'=>$label,'notes'=>$label];
$candidate=$input+['id'=>'VISIBLE-TEST-PREFLIGHT','request_kind'=>'Cargo','passenger_count'=>0,'required_capacity'=>0,'vehicle_requested'=>null,'departure_schedule_instance_id'=>null,'return_date'=>$delivery->format('Y-m-d'),'return_time'=>$delivery->format('H:i')];
$options=assignment_options($pdo,$candidate,$pickup->format('Y-m-d H:i:s'));$choice=null;
foreach($options['vehicles'] as $vehicle)if($vehicle['id']==='VEH-016')$choice=$vehicle;
if(!$choice||!$choice['eligible'])throw new RuntimeException('No eligible existing cargo vehicle: '.implode('; ',$choice['reasons']??[]));
$driverId=$choice['driver']['id']??'DRV-101';$eligible=false;foreach($choice['drivers'] as $driver)if($driver['id']===$driverId)$eligible=true;
if(!$choice['driver']&&!$eligible)throw new RuntimeException('Existing test driver is unavailable.');
$pdo->beginTransaction();
try{
 $pdo->exec("SELECT pg_advisory_xact_lock(hashtext('visible-development-fuel-verification-test'))");
 $q=$pdo->prepare("SELECT id FROM reservations WHERE cargo_type=? AND notes=? LIMIT 1");$q->execute([$input['cargo_type'],$label]);if($q->fetchColumn())throw new RuntimeException('A matching development request already exists.');
 audit_set_actor($pdo,$requester);$reservationId=logistics_create_mock_request($pdo,$input,$requester);
 audit_set_actor($pdo,$dispatcher);logistics_review_request($pdo,$reservationId,'approve','Development workflow test only',$dispatcher);
 trip_schedule_reschedule($pdo,$reservationId,['pickup'=>$pickup->format('Y-m-d\TH:i'),'delivery'=>$delivery->format('Y-m-d\TH:i'),'reason'=>'Set the authorized development test pickup/delivery window; no real transport.'],$dispatcher);
 $pdo->commit();
}catch(Throwable $e){$pdo->rollBack();throw $e;}
$state=['reservation_id'=>$reservationId,'vehicle_id'=>'VEH-016','driver_id'=>$driverId,'label'=>$label,'created_at'=>date(DATE_ATOM)];
if(file_put_contents($statePath,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save test state.');
// Supply the existing Dispatcher context only to this CLI action test; no auth settings/sessions are created.
$current_user=$dispatcher;$current_permissions=['dispatch.manage','dispatch.view'];audit_set_actor($pdo,$dispatcher);
$_SERVER['REQUEST_METHOD']='POST';$_SESSION['assignment_csrf']=bin2hex(random_bytes(32));
$_POST=['csrf'=>$_SESSION['assignment_csrf'],'reservation_id'=>$reservationId,'vehicle_id'=>'VEH-016','driver_id'=>$driverId,'dispatch_action'=>'assign','departure'=>$pickup->format('Y-m-d\TH:i'),'notes'=>$label];
register_shutdown_function(function()use($pdo,$reservationId,$statePath,$state){
 $q=$pdo->prepare('SELECT id,reservation_id,status,vehicle_id,driver_id FROM trips WHERE reservation_id=?');$q->execute([$reservationId]);$trip=$q->fetch();
 if(!$trip){fwrite(STDERR,'Assignment did not produce a trip. Existing request retained for inspection. '.($_SESSION['toast']['message']??'').PHP_EOL);return;}
 $state['trip_id']=$trip['id'];file_put_contents($statePath,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 echo json_encode(['trip'=>$trip,'readiness'=>funding_readiness($pdo,funding_trip($pdo,$trip['id'])),'estimate_issues'=>funding_estimate($pdo,funding_trip($pdo,$trip['id']))['issues'],'state_file'=>$statePath],JSON_PRETTY_PRINT).PHP_EOL;
});
require ROOT_PATH.'/actions/dispatch.php';
