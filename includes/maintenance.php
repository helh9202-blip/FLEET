<?php
require_once __DIR__.'/driver_vehicle_assignment.php';
const MAINTENANCE_ISSUE_TYPES=['Engine / Mechanical','Brakes / Steering','Tires / Wheels','Electrical','Body / Safety Equipment','Other'];
function maintenance_open_order(PDO $pdo,string $vehicleId):?array {
 $q=$pdo->prepare("SELECT id,vehicle_id,status,service_type FROM maintenance_orders WHERE vehicle_id=? AND status IN ('Scheduled','In Repair') ORDER BY CASE WHEN status='In Repair' THEN 0 ELSE 1 END,created_at,id LIMIT 1");$q->execute([$vehicleId]);return $q->fetch()?:null;
}
function maintenance_creation_block_reason(PDO $pdo,array $vehicle):string {
 $open=maintenance_open_order($pdo,$vehicle['id']);
 if($open)return 'Maintenance is already open: '.$open['id'].' ('.$open['status'].'). Continue the existing work order before creating another report.';
 return $vehicle['status']==='Maintenance'?'This vehicle is already marked under maintenance. Ask Fleet Maintenance to review its current status.':'';
}
/** Run after locking the vehicle so concurrent reporters cannot create two orders. */
function maintenance_assert_new_order(PDO $pdo,array $vehicle,bool $completion=false):void {
 if(!$pdo->inTransaction())throw new RuntimeException('Work order creation requires a transaction.');
 $open=maintenance_open_order($pdo,$vehicle['id']);
 if($open)throw new RuntimeException('Maintenance is already open: '.$open['id'].' ('.$open['status'].'). Continue the existing work order.');
 if(!$completion && $vehicle['status']==='Maintenance')throw new RuntimeException('This vehicle is already under maintenance. Review its existing maintenance status first.');
}
function maintenance_money($value,bool $optional=false): ?string {
 $cost=is_scalar($value)?trim((string)$value):'';
 if($cost===''&&$optional)return null;
 if(!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$cost))throw new RuntimeException('Cost must be a recorded non-negative amount with up to two decimal places. Leave an unknown quotation blank.');
 return $cost;
}
function maintenance_audit(PDO $pdo,string $action,string $id,$before,$after):void {
 $pdo->prepare("INSERT INTO audit_logs(action,user_id,entity_type,entity_id,details,old_values,new_values) VALUES (?,?,'maintenance_orders',?,?,?::jsonb,?::jsonb)")->execute([$action,current_user()['id']??null,$id,json_encode(['module'=>'Maintenance']),json_encode($before),json_encode($after)]);
}

function maintenance_validate(array $input): array {
 $data=[];
 foreach(['vehicle_id','service_type','priority','scheduled_date','status','notes'] as $key)$data[$key]=trim((string)($input[$key]??''));
 if($data['vehicle_id']==='' || $data['service_type']==='' || strlen($data['service_type'])>200)throw new RuntimeException('Select a vehicle and enter a service type of up to 200 characters.');
 if(!in_array($data['priority'],['Low','Medium','Critical'],true))throw new RuntimeException('Invalid maintenance priority.');
 if(!in_array($data['status'],['Scheduled','In Repair','Completed'],true))throw new RuntimeException('Invalid maintenance status.');
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$data['scheduled_date']);
 if(!$date || $date->format('Y-m-d')!==$data['scheduled_date'])throw new RuntimeException('Enter a valid scheduled date.');
 $data['estimated_cost']=maintenance_money($input['estimated_cost']??'',true);
 return $data;
}

/** Caller owns the transaction; locking the vehicle serializes repair and cost updates. */
function maintenance_vehicle(PDO $pdo,string $id): array {
 $q=$pdo->prepare('SELECT * FROM vehicles WHERE id=? FOR UPDATE');$q->execute([$id]);$vehicle=$q->fetch();
 if(!$vehicle || $vehicle['status']==='Retired' || filter_var($vehicle['is_archived']??false,FILTER_VALIDATE_BOOLEAN))throw new RuntimeException('Select an existing, non-retired vehicle.');
 return $vehicle;
}

function maintenance_apply_state(PDO $pdo,array $vehicle,array $order,bool $charge): void {
 if($order['status']==='In Repair' && ($vehicle['status']==='On Trip' || vehicle_has_active_trip($pdo,$vehicle['id'])))throw new RuntimeException('A vehicle on an active trip cannot start repair. Schedule the work order until the vehicle returns.');
 if($charge){
  $q=$pdo->prepare('SELECT id FROM vehicle_cost_ledger WHERE vehicle_id=? ORDER BY id FOR UPDATE');$q->execute([$vehicle['id']]);$ledger=$q->fetchColumn();
  if($ledger===false){
   $pdo->prepare('INSERT INTO vehicle_cost_ledger(vehicle_id,plate_number,model,maintenance_cost,total_cost) VALUES (?,?,?,?,?)')->execute([$vehicle['id'],$vehicle['plate_number'],$vehicle['model'],$order['actual_cost'],$order['actual_cost']]);
  }else{
   $pdo->prepare('UPDATE vehicle_cost_ledger SET maintenance_cost=COALESCE(maintenance_cost,0)+?,total_cost=COALESCE(total_cost,0)+? WHERE id=?')->execute([$order['actual_cost'],$order['actual_cost'],$ledger]);
  }
  $next=(new DateTimeImmutable('today'))->modify('+'.max(1,(int)fleet_setting('maintenance.interval_days','90')).' days')->format('Y-m-d');
  $pdo->prepare('UPDATE vehicles SET last_maintenance=?,next_maintenance=? WHERE id=?')->execute([date('Y-m-d'),$next,$vehicle['id']]);
 }
 $q=$pdo->prepare("SELECT service_type FROM maintenance_orders WHERE vehicle_id=? AND (status='In Repair' OR (status='Scheduled' AND (notes LIKE 'Driver issue report:%' OR source_trip_id IS NOT NULL))) ORDER BY CASE WHEN status='In Repair' THEN 0 ELSE 1 END,scheduled_date,id LIMIT 1");$q->execute([$vehicle['id']]);$repair=$q->fetchColumn();
 if($repair!==false){
  // An issue reported on a trip must not overwrite the current trip status.
  if(!vehicle_has_active_trip($pdo,$vehicle['id']))$pdo->prepare("UPDATE vehicles SET status='Maintenance',maintenance_status=? WHERE id=?")->execute([$repair.' (Service pending)',$vehicle['id']]);
 }else{
  if($charge)$pdo->prepare("UPDATE vehicles SET maintenance_status='Healthy' WHERE id=?")->execute([$vehicle['id']]);
  // Future routine PMS alone does not take an available vehicle out of service.
  if($charge || $order['status']==='In Repair')refresh_vehicle_operational_status($pdo,$vehicle['id']);
 }
}

function maintenance_create(PDO $pdo,array $input): string {
 $data=maintenance_validate($input);$vehicle=maintenance_vehicle($pdo,$data['vehicle_id']);
 maintenance_assert_new_order($pdo,$vehicle);
 if($data['status']!=='Scheduled')throw new RuntimeException('Create a Scheduled work order, then record inspection and repair details before completion.');
 $pdo->exec("SELECT pg_advisory_xact_lock(hashtext('maintenance-work-order-id'))");
 $id=next_sequential_id($pdo,'maintenance_orders','id','WO-'.date('Y').'-');
 $pdo->prepare('INSERT INTO maintenance_orders(id,vehicle_id,service_type,priority,scheduled_date,status,estimated_cost,notes) VALUES (?,?,?,?,?,?,?,?)')->execute([$id,$data['vehicle_id'],$data['service_type'],$data['priority'],$data['scheduled_date'],$data['status'],$data['estimated_cost'],$data['notes']]);
 maintenance_apply_state($pdo,$vehicle,$data,$data['status']==='Completed');
 maintenance_audit($pdo,'Maintenance Work Order Created',$id,null,$data);
 return $id;
}

function maintenance_transition(PDO $pdo,string $id,string $status,?int $revision=null): void {
 // Lock vehicle before order, consistently with creation.
 $q=$pdo->prepare('SELECT vehicle_id FROM maintenance_orders WHERE id=?');$q->execute([$id]);$vehicleId=$q->fetchColumn();
 if(!$vehicleId)throw new RuntimeException('Work order not found.');
 $vehicle=maintenance_vehicle($pdo,$vehicleId);
 $q=$pdo->prepare('SELECT * FROM maintenance_orders WHERE id=? FOR UPDATE');$q->execute([$id]);$order=$q->fetch();
 if(!$order)throw new RuntimeException('Work order not found.');
 if($order['status']===$status)return;
 if($revision!==null&&$revision!==(int)$order['revision'])throw new RuntimeException('This work order changed. Refresh before updating it.');
 $allowed=['Scheduled'=>['In Repair'],'In Repair'=>['Completed'],'Completed'=>[]];
 if(!in_array($status,$allowed[$order['status']]??[],true))throw new RuntimeException('Invalid work order transition. Start repair before completing; completed orders cannot be reopened.');
 if($status==='Completed'){
  foreach(['service_provider','diagnosis','service_performed','invoice_reference'] as $key)if(trim((string)($order[$key]??''))==='')throw new RuntimeException('Record the service provider, diagnosis, service performed, final cost and invoice / service reference before completing repair.');
  maintenance_money($order['actual_cost']??'');
 }
 $pdo->prepare("UPDATE maintenance_orders SET status=?,completed_at=CASE WHEN ?='Completed' THEN clock_timestamp() ELSE completed_at END,recorded_by=?,revision=revision+1 WHERE id=?")->execute([$status,$status,current_user()['id']??null,$id]);
 $before=$order;
 $order['status']=$status;
 maintenance_apply_state($pdo,$vehicle,$order,$status==='Completed');
 maintenance_audit($pdo,'Maintenance '.$status,$id,$before,$order);
}

/** Retains the original driver's statement separately from mechanic-supplied data. */
function maintenance_report_issue(PDO $pdo,string $vehicleId,?string $tripId,string $type,string $priority,string $description,array $actor,bool $completion=false):string {
 if(!$pdo->inTransaction())throw new RuntimeException('Issue reporting requires a transaction.');
 if(!in_array($type,MAINTENANCE_ISSUE_TYPES,true)||!in_array($priority,['Low','Medium','Critical'],true)||trim($description)===''||mb_strlen($description)>2000)throw new RuntimeException('Select the issue type, priority and describe the observed fault (up to 2,000 characters).');
 $vehicle=maintenance_vehicle($pdo,$vehicleId);maintenance_assert_new_order($pdo,$vehicle,$completion);$pdo->exec("SELECT pg_advisory_xact_lock(hashtext('maintenance-work-order-id'))");
 $id=next_sequential_id($pdo,'maintenance_orders','id','WO-'.date('Y').'-');
 $pdo->prepare("INSERT INTO maintenance_orders(id,vehicle_id,service_type,priority,scheduled_date,status,estimated_cost,notes,source_trip_id,reported_issue_type,reported_issue,reported_by,reported_at) VALUES (?,?,?,?,CURRENT_DATE,'Scheduled',NULL,?,?,?,?,?,clock_timestamp())")->execute([$id,$vehicleId,'Inspection - '.$type,$priority,'Driver issue report: '.trim($description),$tripId,$type,trim($description),$actor['id']]);
 maintenance_apply_state($pdo,$vehicle,['status'=>'Scheduled'],false);
 maintenance_audit($pdo,'Vehicle Issue Reported',$id,null,['vehicle_id'=>$vehicleId,'source_trip_id'=>$tripId,'reported_issue_type'=>$type,'reported_issue'=>$description,'reported_by'=>$actor['id'],'estimated_cost'=>null]);return $id;
}

/** Completion may add symptoms to the existing order, without reopening or charging it. */
function maintenance_trip_condition_report(PDO $pdo,string $vehicleId,string $tripId,string $type,string $priority,string $description,array $actor):string {
 if(!$pdo->inTransaction())throw new RuntimeException('Trip condition reporting requires a transaction.');
 if(!in_array($type,MAINTENANCE_ISSUE_TYPES,true)||!in_array($priority,['Low','Medium','Critical'],true)||trim($description)===''||mb_strlen($description)>2000)throw new RuntimeException('Select the issue type, priority and describe the observed fault (up to 2,000 characters).');
 maintenance_vehicle($pdo,$vehicleId);$open=maintenance_open_order($pdo,$vehicleId);
 if(!$open)return maintenance_report_issue($pdo,$vehicleId,$tripId,$type,$priority,$description,$actor,true);
 $q=$pdo->prepare('SELECT * FROM maintenance_orders WHERE id=? FOR UPDATE');$q->execute([$open['id']]);$before=$q->fetch();
 $rank=['Low'=>1,'Medium'=>2,'Critical'=>3];$highest=$rank[$priority]>$rank[$before['priority']]?$priority:$before['priority'];
 $note='Trip condition update ['.$tripId.'] by '.($actor['name']??'Driver').' on '.date('Y-m-d H:i').': '.$type.' / '.$priority.' — '.trim($description);
 $pdo->prepare("UPDATE maintenance_orders SET notes=COALESCE(notes,'')||E'\n\n'||?,priority=?,revision=revision+1 WHERE id=?")->execute([$note,$highest,$open['id']]);
 maintenance_audit($pdo,'Trip Condition Added to Existing Maintenance',$open['id'],$before,['source_trip_id'=>$tripId,'reported_by'=>$actor['id'],'reported_issue_type'=>$type,'reported_issue'=>$description,'priority'=>$highest,'new_work_order'=>false]);
 return $open['id'];
}

function maintenance_update_details(PDO $pdo,string $id,array $input):void {
 $q=$pdo->prepare('SELECT vehicle_id FROM maintenance_orders WHERE id=?');$q->execute([$id]);$vehicleId=$q->fetchColumn();if(!$vehicleId)throw new RuntimeException('Work order not found.');maintenance_vehicle($pdo,$vehicleId);
 $q=$pdo->prepare('SELECT * FROM maintenance_orders WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
 if($old['status']==='Completed')throw new RuntimeException('Completed service and cost records are closed and cannot be overwritten.');
 if((int)($input['revision']??0)!==(int)$old['revision'])throw new RuntimeException('This work order changed. Refresh before saving.');
 $data=[];foreach(['service_type'=>200,'service_provider'=>200,'quotation_reference'=>200,'invoice_reference'=>200,'diagnosis'=>2000,'service_performed'=>2000] as $key=>$limit){$value=trim((string)($input[$key]??''));if(mb_strlen($value)>$limit)throw new RuntimeException('Service details exceed the allowed length.');$data[$key]=$value;}
 if($data['service_type']==='')throw new RuntimeException('Enter the required inspection / service type.');
 $estimate=maintenance_money($input['estimated_cost']??'',true);$actual=maintenance_money($input['actual_cost']??'',true);
 if($old['status']==='Scheduled'&&($actual!==null||$data['service_performed']!==''||$data['invoice_reference']!==''))throw new RuntimeException('Start inspection / repair before recording completed service or final cost.');
 $pdo->prepare('UPDATE maintenance_orders SET service_type=?,service_provider=?,quotation_reference=?,invoice_reference=?,diagnosis=?,service_performed=?,estimated_cost=?,actual_cost=?,recorded_by=?,revision=revision+1 WHERE id=?')->execute([$data['service_type'],$data['service_provider'],$data['quotation_reference'],$data['invoice_reference'],$data['diagnosis'],$data['service_performed'],$estimate,$actual,current_user()['id']??null,$id]);
 maintenance_audit($pdo,'Maintenance Service Details Recorded',$id,$old,$data+['estimated_cost'=>$estimate,'actual_cost'=>$actual]);
}
