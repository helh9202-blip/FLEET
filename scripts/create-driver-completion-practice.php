<?php
// User-authorized driver completion practice. No completion, evaluation, or defect report is created here.
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/maintenance.php';
require_once ROOT_PATH.'/includes/trip_schedule.php';
require_once ROOT_PATH.'/includes/fuel_operations.php';
require_once ROOT_PATH.'/includes/trip_performance.php';
require_once ROOT_PATH.'/tests/support/document_pdf.php';
if (getenv('APP_ENV') !== 'development') throw new RuntimeException('Development only.');
$p=db(); $step=$argv[1]??'status';
if(!in_array($step,['preflight','create','review','assign','funding','fuel','dispatch','start','return','status'],true))throw new RuntimeException('This scenario deliberately stops before driver completion.');
$stateFile=ROOT_PATH.'/storage/private/driver-completion-practice-20261104.json';
$s=is_file($stateFile)?json_decode(file_get_contents($stateFile),true,512,JSON_THROW_ON_ERROR):[];
$label='DEVELOPMENT SIMULATION ONLY - DRIVER-COMPLETION-PRACTICE-20261104. User-requested driver completion and vehicle defect reporting practice; no physical delivery, fuel purchase or actual inspection.';
function practice_actor(string $role): array { $q=db()->prepare("SELECT u.id,u.name,r.code role_code,r.name role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? AND u.status='Active' ORDER BY u.id LIMIT 1");$q->execute([$role]);return $q->fetch()?:throw new RuntimeException('Missing role '.$role); }
function practice_use(array $a): void {global $current_user,$current_permissions;$current_user=$a;$q=db()->prepare('SELECT p.code FROM permissions p JOIN role_permissions rp ON rp.permission_id=p.id JOIN roles r ON r.id=rp.role_id WHERE r.code=?');$q->execute([$a['role_code']]);$current_permissions=$q->fetchAll(PDO::FETCH_COLUMN);audit_set_actor(db(),$a);}
function practice_save(): void {global $s,$stateFile;file_put_contents($stateFile,json_encode($s,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));}
function practice_tx(callable $f): mixed {$p=db();$p->beginTransaction();try{$r=$f();$p->commit();return $r;}catch(Throwable $e){$p->rollBack();throw $e;}}
function practice_trip(): array {global $s;$q=db()->prepare('SELECT * FROM trips WHERE reservation_id=?');$q->execute([$s['reservation_id']??'']);return $q->fetch()?:[];}
$dispatcher=practice_actor('dispatcher');$admin=practice_actor('fleet_admin');practice_use($dispatcher);
if($step==='preflight') {
 $candidate=['id'=>'DRIVER-COMPLETION-PREFLIGHT','request_kind'=>'Cargo','cargo_type'=>'Packaged office supplies','cargo_weight_kg'=>400,'cargo_volume_m3'=>2,'passenger_count'=>0,'required_capacity'=>0,'vehicle_requested'=>null,'departure_schedule_instance_id'=>null,'return_date'=>null,'return_time'=>null];
 $options=assignment_options($p,$candidate,date('Y-m-d H:i:s',time()+600));$choice=null;
 foreach($options['vehicles'] as $v)if($v['id']==='VEH-016')$choice=$v;
 if(!$choice||!$choice['eligible']||($choice['driver']['id']??'')!=='DRV-101')throw new RuntimeException('Assignment preflight rejected: '.implode('; ',$choice['reasons']??['Unavailable']));
 echo json_encode(['eligible'=>$choice,'open_repairs'=>$p->query("SELECT id,status FROM maintenance_orders WHERE vehicle_id='VEH-016' AND status<>'Completed'")->fetchAll()],JSON_PRETTY_PRINT).PHP_EOL;exit;
} elseif($step==='create') {
 if(!empty($s['reservation_id']))throw new RuntimeException('Already created; resume existing practice.');
 $q=$p->prepare('SELECT id FROM reservations WHERE notes=?');$q->execute([$label]);if($q->fetchColumn())throw new RuntimeException('Existing practice request found.');
 $pickup=new DateTimeImmutable('+10 minutes');$delivery=$pickup->modify('+1 hour');
 $s['reservation_id']=practice_tx(function()use($p,$label,$pickup){$a=practice_actor('customer');practice_use($a);return logistics_create_mock_request($p,['request_purpose'=>'Cargo Transport','cargo_type'=>'DEVELOPMENT SIMULATION - 20 cartons office supplies','cargo_weight_kg'=>'400','cargo_volume_m3'=>'2','cargo_quantity'=>20,'origin'=>'Manila City Hall, Manila, Metro Manila, Philippines','destination'=>'Makati City Hall, Makati, Metro Manila, Philippines','departure_date'=>$pickup->format('Y-m-d'),'departure_time'=>$pickup->format('H:i'),'contact_person'=>'Practice Warehouse Officer','contact_phone'=>'SIMULATION - DO NOT CALL','special_handling'=>'Keep dry and upright; secure straps; reconcile cartons 01-20. '.$label,'notes'=>$label],$a);});
 $s['pickup']=$pickup->format('Y-m-d\TH:i');$s['delivery']=$delivery->format('Y-m-d\TH:i');$s['label']=$label;practice_save();
} elseif($step==='review') {
 practice_tx(function()use($p,$s,$label,$dispatcher){logistics_review_request($p,$s['reservation_id'],'approve',$label,$dispatcher);trip_schedule_reschedule($p,$s['reservation_id'],['pickup'=>$s['pickup'],'delivery'=>$s['delivery'],'reason'=>$label.' Record the complete pickup/delivery commitment.'],$dispatcher);});
} elseif(in_array($step,['assign','dispatch','start','return'],true)) {
 $trip=practice_trip();$res=$s['reservation_id'];$token=bin2hex(random_bytes(32));$_SERVER['REQUEST_METHOD']='POST';
 if(in_array($step,['assign','dispatch'],true)){$_SESSION['assignment_csrf']=$token;$_POST=['csrf'=>$token,'reservation_id'=>$res,'vehicle_id'=>'VEH-016','driver_id'=>'DRV-101','dispatch_action'=>$step,'departure'=>$s['pickup'],'notes'=>$label];$handler='dispatch.php';}
 else {
  if($step==='return')practice_use(practice_actor('driver'));
  $_SESSION['dispatch_board_csrf']=$token;
  $_POST=['csrf'=>$token,'source'=>$step==='start'?'dispatch_board':'driver_portal','reservation_id'=>$res,'status'=>$step==='start'?'In Transit':'Returning to Depot','return'=>BASE_URL.'/modules/driver-portal/driver-trips.php'];$handler='trip-status.php';
 }
 $expected=['assign'=>'Assigned','dispatch'=>'Dispatched','start'=>'In Transit','return'=>'Returning to Depot'][$step];
 register_shutdown_function(function()use($step,$expected){global $s;$t=practice_trip();if(($t['status']??'')!==$expected){fwrite(STDERR,'Workflow failed at '.$step.'; expected '.$expected.', got '.($t['status']??'no trip').PHP_EOL);exit(1);}$s['trip_id']=$t['id'];$s['steps'][$step]=date(DATE_ATOM);practice_save();echo json_encode(['step'=>$step,'trip'=>$t['id'],'status'=>$t['status']]).PHP_EOL;});
 require ROOT_PATH.'/actions/'.$handler;exit;
} elseif($step==='funding') {
 $t=practice_trip();if($t['status']!=='Assigned')throw new RuntimeException('Assignment required.');
 $t=funding_prepare_automatic_distance($p,funding_trip($p,$t['id']));
 $estimate=funding_estimate($p,$t);
 if($estimate['issues'])throw new RuntimeException(implode(' ',$estimate['issues']));
 $f=funding_request($p,$t['id'])?:funding_create($p,$t['id'],'company_card','2000','1500');
 for($i=0;$i<14;$i++){funding_mock_response($p,(int)$f['id']);$f=funding_request($p,$t['id']);if($f['status']==='Funding Confirmed')break;usleep(500000);}
 if($f['status']!=='Funding Confirmed')throw new RuntimeException('Mock approval still pending.');$s['funding_id']=$f['id'];practice_save();
} elseif($step==='fuel') {
 $t=practice_trip();if(!empty($s['fuel_id']))throw new RuntimeException('Fuel already prepared.');$price=fuel_current_price($p,funding_trip($p,$t['id'])['fuel_type']);if(!$price)throw new RuntimeException('Fuel reference missing.');$price=(float)$price['price_per_liter'];$odo=(int)$p->query("SELECT odometer FROM vehicles WHERE id='VEH-016'")->fetchColumn();
 $name=bin2hex(random_bytes(24)).'.pdf';$path=ROOT_PATH.'/storage/private/fuel-receipts/'.$name;
 file_put_contents($path,toursphere_test_document_pdf(['DEVELOPMENT SIMULATION - NOT A VALID SALES RECEIPT','Scenario DRIVER-COMPLETION-PRACTICE-20261104','Trip '.$t['id'].' / DEV-2101','No real payment or fuel purchase.','Receipt DRIVER-REPORT-20261104','10.0 liters at PHP '.$price.' per liter','Total PHP '.number_format(10*$price,2),'Odometer '.$odo.' km - simulated reading','Fictional Practice Station']));
 $file=['filename'=>$name,'name'=>'SIMULATION-FUEL-RECEIPT.pdf','mime'=>'application/pdf','size'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
 $s['fuel_id']=practice_tx(function()use($p,$t,$label,$dispatcher,$admin,$price,$odo,$file){$auth=fuel_ops_authorize($p,$t['id'],['assessment'=>$label.' Practice refill 10 L; measured consumption handled separately.','instructions'=>$label,'estimated_liters'=>10,'maximum_amount'=>1500,'assessment_result'=>'Authorized'],$dispatcher);$id=fuel_ops_submission($p,$auth,['liters'=>10,'price_per_liter'=>$price,'total_cost'=>10*$price,'odometer'=>$odo,'station'=>'SIMULATION Practice Station','receipt_no'=>'DRIVER-REPORT-20261104','fuel_type'=>funding_trip($p,$t['id'])['fuel_type'],'transaction_date'=>date('Y-m-d\TH:i')],$dispatcher,$file);fuel_ops_review($p,$id,'confirm',$label,1,$dispatcher);audit_set_actor($p,$admin);fuel_ops_review($p,$id,'verify',$label.' Synthetic receipt inspected for practice.',2,$admin);return $id;});practice_save();
} elseif($step!=='status')throw new RuntimeException('Invalid step.');
$t=practice_trip();
$result=['step'=>$step,'state'=>$s,'trip'=>$t];
if($t){
 $result['funding']=funding_request($p,$t['id']);
 $q=$p->prepare('SELECT status,reason FROM reservation_events WHERE reservation_id=? ORDER BY id');$q->execute([$t['reservation_id']]);$result['events']=$q->fetchAll();
 $q=$p->prepare('SELECT id,status,actual_cost FROM maintenance_orders WHERE source_trip_id=?');$q->execute([$t['id']]);$result['maintenance']=$q->fetchAll();
}
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
