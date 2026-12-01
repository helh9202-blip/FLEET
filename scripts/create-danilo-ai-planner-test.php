<?php
// User-authorized single local practice delivery. Calls the normal request/review/assignment handlers.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/trip_funding.php';
require_once ROOT_PATH.'/includes/route_planner_state.php';
if(!in_array(strtolower((string)getenv('APP_ENV')),['development','testing'],true))throw new RuntimeException('Local development/testing only.');
$step=$argv[1]??'status';
if(!in_array($step,['preflight','create','review','assign','status'],true))throw new RuntimeException('Invalid step.');
$p=db();$file=ROOT_PATH.'/storage/private/danilo-ai-planner-test-20261017.json';
$label='LOCAL PRACTICE ONLY - Danilo AI Planner workflow test 2026-10-17. No actual cargo movement, payment, fuel purchase, or live Logistics 1 transaction.';
$state=is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
function danilo_test_actor(PDO $p,string $role):array{
 $q=$p->prepare("SELECT u.id,u.name,r.code role_code,r.name role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? AND u.status='Active' ORDER BY u.id LIMIT 1");$q->execute([$role]);return $q->fetch()?:throw new RuntimeException('Existing active account required: '.$role);
}
function danilo_test_reservation(PDO $p,string $label):?array{
 $q=$p->prepare('SELECT * FROM reservations WHERE notes=? ORDER BY created_at DESC LIMIT 1');$q->execute([$label]);return $q->fetch()?:null;
}
$requester=danilo_test_actor($p,'customer');$dispatcher=danilo_test_actor($p,'dispatcher');
$q=$p->query("SELECT * FROM drivers WHERE id='DRV-101' AND name='Danilo Santos'");$driver=$q->fetch();
if(!$driver)throw new RuntimeException('Expected Danilo Santos record not found.');
$pickup=new DateTimeImmutable('+90 minutes',new DateTimeZone(company_timezone()));
$input=['request_purpose'=>'Cargo Transport','cargo_type'=>'LOCAL TEST - packaged goods for AI Planner practice','cargo_weight_kg'=>'100','cargo_volume_m3'=>'1','cargo_quantity'=>5,
 'origin'=>'Manila City Hall, Manila, Metro Manila, Philippines','destination'=>'Makati City Hall, Makati, Metro Manila, Philippines',
 'departure_date'=>$pickup->format('Y-m-d'),'departure_time'=>$pickup->format('H:i'),'contact_person'=>'Local Workflow Test Contact','contact_phone'=>'LOCAL TEST ONLY - DO NOT CALL','special_handling'=>$label,'notes'=>$label];
$r=danilo_test_reservation($p,$label);
if($step==='preflight'||$step==='create'){
 $candidate=$input+['id'=>'DANILO-AI-TEST-PREFLIGHT','request_kind'=>'Cargo','passenger_count'=>0,'required_capacity'=>0,'vehicle_requested'=>null,'departure_schedule_instance_id'=>null,'return_date'=>null,'return_time'=>null];
 if($r)$candidate=$r;
 $departure=$candidate['departure_date'].' '.$candidate['departure_time'];
 $options=assignment_options($p,$candidate,$departure);$choice=null;
 foreach($options['vehicles'] as $v)if($v['id']==='VEH-016')$choice=$v;
 if(!$choice || !$choice['eligible'] || ($choice['driver']['id']??'')!==$driver['id'])throw new RuntimeException('Normal assignment preflight rejected: '.implode('; ',$choice['reasons']??['Vehicle unavailable']));
 if($step==='preflight'){echo json_encode(['environment'=>getenv('APP_ENV'),'pickup'=>$departure,'vehicle'=>$choice,'driver_development_eligible'=>driver_license_development_eligible($driver,substr($departure,0,10)),'existing_reservation'=>$r['id']??null],JSON_PRETTY_PRINT).PHP_EOL;exit;}
}
if($step==='status'){
 if(!$r)throw new RuntimeException('No practice request has been created.');
 $q=$p->prepare('SELECT * FROM trips WHERE reservation_id=?');$q->execute([$r['id']]);$t=$q->fetch();
 $q=$p->prepare('SELECT status,reason FROM reservation_events WHERE reservation_id=? ORDER BY id');$q->execute([$r['id']]);$events=$q->fetchAll();
 $result=['reservation_id'=>$r['id'],'request_source'=>$r['source_system'],'integration_mode'=>$r['integration_mode'],'status'=>$r['status'],'origin'=>$r['origin'],'destination'=>$r['destination'],'pickup'=>$r['departure_date'].' '.$r['departure_time'],'events'=>$events];
 if($t){$state['trip_id']=$t['id'];$result+=['trip_id'=>$t['id'],'trip_status'=>$t['status'],'driver_id'=>$t['driver_id'],'vehicle_id'=>$t['vehicle_id'],'navigation_active'=>$t['navigation_active'],'saved_route'=>route_planner_load($p,'trip:'.$t['id'].':outbound'),'funding'=>funding_request($p,$t['id']),'estimate_issues'=>funding_estimate($p,funding_trip($p,$t['id']))['issues']];}
 file_put_contents($file,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;exit;
}
if($step==='create' && $r)throw new RuntimeException('Practice request already exists: '.$r['id'].'. Resume review/assignment; do not duplicate it.');
if($step!=='create' && !$r)throw new RuntimeException('Create the Logistics 1 mock request first.');
if($step==='review' && $r['status']!=='Pending Approval')throw new RuntimeException('Request is no longer awaiting review.');
if($step==='assign' && $r['status']!=='Approved')throw new RuntimeException('Request must be approved before assignment.');
$current_user=$step==='create'?$requester:$dispatcher;
$q=$p->prepare('SELECT perm.code FROM permissions perm JOIN role_permissions rp ON rp.permission_id=perm.id JOIN roles ro ON ro.id=rp.role_id WHERE ro.code=?');$q->execute([$current_user['role_code']]);$current_permissions=$q->fetchAll(PDO::FETCH_COLUMN);
audit_set_actor($p,$current_user);$_SERVER['REQUEST_METHOD']='POST';$csrf=bin2hex(random_bytes(32));
if($step==='create'){$_SESSION['customer_reservation_csrf']=$csrf;$_POST=$input+['action'=>'create','csrf'=>$csrf];$handler='reservation.php';}
elseif($step==='review'){$_SESSION['reservation_review_csrf']=$csrf;$_POST=['reservation_id'=>$r['id'],'decision'=>'approve','reason'=>'User-authorized local practice delivery for Danilo; no real cargo.','csrf'=>$csrf];$handler='reservation-review.php';}
else{$_SESSION['assignment_csrf']=$csrf;$_POST=['csrf'=>$csrf,'reservation_id'=>$r['id'],'vehicle_id'=>'VEH-016','driver_id'=>$driver['id'],'dispatch_action'=>'assign','departure'=>$r['departure_date'].'T'.$r['departure_time'],'notes'=>$label];$handler='dispatch.php';}
register_shutdown_function(function()use($p,$label,$file,$state,$step){
 $r=danilo_test_reservation($p,$label);$expected=['create'=>'Pending Approval','review'=>'Approved','assign'=>'Assigned'][$step];
 if(!$r||$r['status']!==$expected){fwrite(STDERR,'Step failed; inspect existing records before retrying. '.($_SESSION['toast']['message']??'').PHP_EOL);exit(1);}
 $state+=['reservation_id'=>$r['id'],'label'=>$label,'driver_id'=>'DRV-101','vehicle_id'=>'VEH-016'];$state['completed_steps'][]=$step;
 file_put_contents($file,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(['step'=>$step,'reservation_id'=>$r['id'],'status'=>$r['status']],JSON_PRETTY_PRINT).PHP_EOL;
});
require ROOT_PATH.'/actions/'.$handler;
