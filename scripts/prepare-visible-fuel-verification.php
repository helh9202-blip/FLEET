<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/fuel_operations.php';
require_once ROOT_PATH.'/tests/support/document_pdf.php';
if(!in_array(strtolower((string)getenv('APP_ENV')),['development','testing'],true)||($argv[1]??'')!=='prepare-one')throw new RuntimeException('Explicit development test command required.');
$statePath=ROOT_PATH.'/storage/private/visible-fuel-verification-test.json';$state=json_decode(file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR);$pdo=db();$tripId=$state['trip_id'];
$q=$pdo->prepare('SELECT t.id,r.notes FROM trips t JOIN reservations r ON r.id=t.reservation_id WHERE t.id=?');$q->execute([$tripId]);$check=$q->fetch();
if(!$check||!str_contains($check['notes'],'DEVELOPMENT FUEL VERIFICATION TEST'))throw new RuntimeException('Dedicated labeled development trip required.');
$q=$pdo->prepare("SELECT id,verification_status FROM fuel_transactions WHERE trip_id=? AND receipt_no='DEV-FUEL-ADMIN-001'");$q->execute([$tripId]);if($existing=$q->fetch()){echo json_encode(['existing'=>$existing,'trip'=>$tripId]).PHP_EOL;exit;}
function sample_fuel_actor(PDO $pdo,string $role):array{$q=$pdo->prepare("SELECT u.id,u.name,r.code role_code FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? AND u.status='Active' ORDER BY u.id LIMIT 1");$q->execute([$role]);return $q->fetch()?:throw new RuntimeException('Role account missing.');}
$dispatcher=sample_fuel_actor($pdo,'dispatcher');$current_user=$dispatcher;$current_permissions=['fuel.view','dispatch.view','dispatch.manage'];
$label='DEVELOPMENT TEST - synthetic fuel purchase and receipt for Admin verification practice. No actual purchase, delivery or live Finance approval.';
audit_set_actor($pdo,$dispatcher);$pdo->beginTransaction();
try{$pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(?))')->execute(['fuel-budget:'.$tripId]);$pdo->prepare('UPDATE reservations SET route_distance_km=9 WHERE id=?')->execute([$state['reservation_id']]);$pdo->prepare('UPDATE trips SET distance_km=9 WHERE id=?')->execute([$tripId]);fuel_ops_audit($pdo,'Development Fuel Test Prepared',$tripId,$dispatcher,null,['label'=>$label,'synthetic_planning_distance_km'=>9]);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}
$reference=['value'=>9,'source'=>'DEVELOPMENT TEST assumption 9 km/L, not measured history or a real vehicle qualification.'];
$estimate=funding_estimate($pdo,funding_trip($pdo,$tripId),$reference);if($estimate['issues'])throw new RuntimeException(implode(' ',$estimate['issues']));
$amount=max(2000,ceil((float)$estimate['estimated_total_cost']+500));$fund=funding_create($pdo,$tripId,'company_card',(string)$amount,'1500',$reference);
// Let the existing mock adapter reach its actual deadline; never backdate approval.
for($i=0;$i<12;$i++){funding_mock_response($pdo,(int)$fund['id']);$fund=funding_request($pdo,$tripId);if($fund['status']==='Funding Confirmed')break;usleep(500000);}
if($fund['status']!=='Funding Confirmed')throw new RuntimeException('Mock funding still pending. Retry safely.');
$price=(float)$estimate['reference_price'];$liters=10.0;$total=round($liters*$price,2);if($total>1200)throw new RuntimeException('Test receipt exceeds the planned cap.');
$audit=['assessment'=>$label.' Simulated 10 L refill. Distance/efficiency are explicitly test assumptions.','instructions'=>$label.' Leave transaction Pending Verification for the user.','assessment_result'=>'Authorized','estimated_liters'=>$liters,'maximum_amount'=>1200];
$pdo->beginTransaction();try{audit_set_actor($pdo,$dispatcher);$q=$pdo->prepare("SELECT id FROM fuel_authorizations WHERE trip_id=? AND status='Authorized'");$q->execute([$tripId]);$auth=$q->fetchColumn()?:fuel_ops_authorize($pdo,$tripId,$audit,$dispatcher);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}
$dir=ROOT_PATH.'/storage/private/fuel-receipts';if(!is_dir($dir))mkdir($dir,0700,true);$name=bin2hex(random_bytes(24)).'.pdf';$path=$dir.'/'.$name;
$trip=funding_trip($pdo,$tripId);$q=$pdo->prepare('SELECT odometer FROM vehicles WHERE id=?');$q->execute([$trip['vehicle_id']]);$odometer=max(10,(int)$q->fetchColumn());
$receipt=toursphere_test_document_pdf(['DEVELOPMENT TEST - NOT A VALID SALES RECEIPT','Synthetic fuel purchase for Admin verification practice','No actual fuel purchase or payment occurred.','Receipt: DEV-FUEL-ADMIN-001','Trip: '.$tripId,'Vehicle: '.$trip['plate_number'],'Fuel: '.$trip['fuel_type'],'Quantity: 10 L','Unit price: PHP '.number_format($price,2),'Total: PHP '.number_format($total,2),'Station: DEVELOPMENT TEST FUEL STATION','Odometer: '.$odometer.' km (test reading)','This document must never be represented as genuine.']);
file_put_contents($path,$receipt);$file=['filename'=>$name,'name'=>'DEVELOPMENT-TEST-FUEL-RECEIPT.pdf','mime'=>'application/pdf','size'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
$pdo->beginTransaction();try{audit_set_actor($pdo,$dispatcher);$id=fuel_ops_submission($pdo,(int)$auth,['liters'=>10,'price_per_liter'=>$price,'total_cost'=>$total,'odometer'=>$odometer,'station'=>'DEVELOPMENT TEST FUEL STATION - NO PURCHASE','receipt_no'=>'DEV-FUEL-ADMIN-001','fuel_type'=>$trip['fuel_type'],'transaction_date'=>date('Y-m-d\TH:i')],$dispatcher,$file);fuel_ops_review($pdo,$id,'confirm',$label.' Dispatcher test confirmation only; genuine purchase not claimed.',1,$dispatcher);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();if(is_file($path))unlink($path);throw $e;}
$state+=['fuel_transaction_id'=>$id,'authorization_id'=>(int)$auth,'funding_request_id'=>$fund['id'],'receipt_filename'=>$name];file_put_contents($statePath,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['transaction'=>$id,'trip'=>$tripId,'status'=>'Pending Verification','liters'=>10,'unit_price'=>$price,'total'=>$total,'approved_fuel_allocation'=>1500,'authorization_cap'=>1200,'receipt'=>'DEVELOPMENT-TEST-FUEL-RECEIPT.pdf','note'=>'Persistent labeled development test; Admin final decision left to the user.'],JSON_PRETTY_PRINT).PHP_EOL;
