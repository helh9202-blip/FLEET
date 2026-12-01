<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';require ROOT_PATH.'/includes/maintenance.php';require ROOT_PATH.'/includes/cost_analysis.php';require ROOT_PATH.'/includes/vehicle_costs.php';require ROOT_PATH.'/includes/cost_overview_data.php';require ROOT_PATH.'/includes/cost_trends.php';require ROOT_PATH.'/includes/trip_funding.php';
$p=db();$checks=0;
function maint_check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function maint_reject(callable $f,$label){try{$f();}catch(RuntimeException $e){maint_check(true,$label);return;}throw new RuntimeException($label);}
foreach($p->query("SELECT tablename FROM pg_tables WHERE schemaname='public'")->fetchAll(PDO::FETCH_COLUMN) as $table)$p->exec('CREATE TEMP TABLE "'.$table.'" (LIKE public."'.$table.'" INCLUDING DEFAULTS INCLUDING CONSTRAINTS INCLUDING INDEXES INCLUDING IDENTITY)');
foreach($p->query("SELECT table_name,column_name FROM information_schema.columns WHERE table_schema='public' AND column_default LIKE 'nextval(%'")->fetchAll() as $serial){$seq='maint_test_'.$serial['table_name'].'_'.$serial['column_name'];$p->exec('CREATE TEMP SEQUENCE "'.$seq.'"');$p->exec('ALTER TABLE "'.$serial['table_name'].'" ALTER COLUMN "'.$serial['column_name'].'" SET DEFAULT nextval(\'pg_temp."'.$seq.'"\')');}
$p->exec('INSERT INTO users SELECT * FROM public.users');$p->exec('INSERT INTO system_settings SELECT * FROM public.system_settings');
$current_user=['id'=>1,'name'=>'Isolated Fleet Reviewer','role_code'=>'fleet_admin'];$current_permissions=['vehicles.manage','vehicles.view'];
$p->exec("INSERT INTO drivers(id,name,status) VALUES ('TEST-D','Driver fixture','Active')");
$p->exec("INSERT INTO vehicles(id,plate_number,type,brand,model,year,capacity,service_category,payload_capacity_kg,status,assigned_driver_id) VALUES ('TEST-V','TEST-V','Light Truck','Isuzu','Closed Body',2026,0,'Cargo',2500,'Assigned','TEST-D')");
$previous=(new DateTimeImmutable('first day of last month'))->format('Y-m-d');$today=date('Y-m-d');
$p->prepare("INSERT INTO reservations(id,client_name,customer_id,passenger_count,origin,destination,departure_date,status,request_kind,cargo_type,cargo_weight_kg,cargo_volume_m3,cargo_quantity,request_purpose) VALUES ('TEST-RES','Fixture',1,0,'A','B',?,'Completed','Cargo','Fixture cargo',100,1,1,'Cargo Transport')")->execute([$previous]);
$p->prepare("INSERT INTO trips(id,reservation_id,origin,destination,vehicle_id,driver_id,status,actual_arrival,toll_fee) VALUES ('TEST-TRIP','TEST-RES','A','B','TEST-V','TEST-D','Completed',?,0)")->execute([$previous.' 12:00']);
$ledger=fn()=>(float)$p->query("SELECT COALESCE(SUM(maintenance_cost),0) FROM vehicle_cost_ledger WHERE vehicle_id='TEST-V'")->fetchColumn();
$order=function($id)use($p){$q=$p->prepare('SELECT * FROM maintenance_orders WHERE id=?');$q->execute([$id]);return $q->fetch();};
$p->beginTransaction();try{
 $one=maintenance_report_issue($p,'TEST-V','TEST-TRIP','Brakes / Steering','Critical','Brake squeal observed after delivery.',['id'=>1]);
 maint_check($order($one)['estimated_cost']===null,'Driver report has unknown quotation, not a fake zero');
 maint_check($order($one)['source_trip_id']==='TEST-TRIP'&&$order($one)['reported_issue_type']==='Brakes / Steering','Original fault and source trip retained');
 maint_check($p->query("SELECT status FROM vehicles WHERE id='TEST-V'")->fetchColumn()==='Maintenance','Reported defect blocks vehicle dispatch');
 maint_reject(fn()=>maintenance_report_issue($p,'TEST-V','TEST-TRIP','Electrical','Medium','Second symptom',['id'=>1]),'Duplicate driver report blocked while Scheduled');
 maint_reject(fn()=>maintenance_create($p,['vehicle_id'=>'TEST-V','service_type'=>'Duplicate routine work','priority'=>'Low','scheduled_date'=>$today,'status'=>'Scheduled']),'Staff cannot create a second Scheduled order');
 $p->exec('SAVEPOINT duplicate_order');$duplicateRejected=false;
 try{$p->exec("INSERT INTO maintenance_orders(id,vehicle_id,service_type,priority,scheduled_date,status) VALUES ('DUPLICATE-TEST','TEST-V','Duplicate','Low',CURRENT_DATE,'Scheduled')");}catch(PDOException $e){$duplicateRejected=$e->getCode()==='23505';$p->exec('ROLLBACK TO SAVEPOINT duplicate_order');}
 $p->exec('RELEASE SAVEPOINT duplicate_order');maint_check($duplicateRejected,'Database rejects duplicate open orders even outside service code');
 $details=['revision'=>1,'service_type'=>'Brake inspection and pad replacement','service_provider'=>'Fictional workshop','diagnosis'=>'Fictional worn pads inspection','estimated_cost'=>'1000.00','quotation_reference'=>'TEST-QUOTE'];
 maintenance_update_details($p,$one,$details);
 maint_check($order($one)['reported_issue']==='Brake squeal observed after delivery.','Mechanic findings never overwrite driver statement');
 maint_check($ledger()===0.0,'Quotation does not enter cost ledger');
 maint_reject(fn()=>maintenance_update_details($p,$one,$details),'Stale service details rejected');
 maintenance_transition($p,$one,'In Repair',2);
 maint_reject(fn()=>maintenance_report_issue($p,'TEST-V','TEST-TRIP','Electrical','Medium','Second symptom',['id'=>1]),'Duplicate driver report blocked while In Repair');
 maint_reject(fn()=>maintenance_transition($p,$one,'Completed'),'Missing final service and price block completion');
 $details=array_replace($details,['revision'=>3,'service_performed'=>'Fictional pad replacement and road test','actual_cost'=>'1250.75','invoice_reference'=>'TEST-INVOICE']);
 maintenance_update_details($p,$one,$details);
 maint_check($ledger()===0.0,'Final cost draft is not charged until repair completed');
 maintenance_transition($p,$one,'Completed',4);
 maint_check($ledger()===1250.75,'Ledger uses exact final cost, not 1000 quotation');
 maintenance_transition($p,$one,'Completed',1);maint_check($ledger()===1250.75,'Duplicate completion never double charges');
 maint_check($order($one)['completed_at']!==null,'Expense has real completion date');
 maint_reject(fn()=>maintenance_update_details($p,$one,$details),'Closed invoice and cost cannot be silently changed');
 maint_check($p->query("SELECT status FROM vehicles WHERE id='TEST-V'")->fetchColumn()==='Assigned','Completed repair restores designated vehicle availability');
 $p->exec("UPDATE vehicles SET status='Maintenance' WHERE id='TEST-V'");
 maint_reject(fn()=>maintenance_report_issue($p,'TEST-V','TEST-TRIP','Electrical','Medium','Second symptom',['id'=>1]),'Maintenance flag blocks reporting even without an open work order');
 maint_reject(fn()=>maintenance_create($p,['vehicle_id'=>'TEST-V','service_type'=>'New work','priority'=>'Low','scheduled_date'=>$today,'status'=>'Scheduled']),'Staff cannot bypass an unresolved Maintenance flag');
 $p->exec("UPDATE vehicles SET status='Assigned' WHERE id='TEST-V'");
 // All live financial modules must recognize the same expense exactly once today.
 $start=date('Y-m-01');$end=(new DateTimeImmutable('first day of next month'))->format('Y-m-d');
 maint_check(cost_summary($p,$start,$end)['cost']===1250.75,'Shared reporting source recognizes actual repair cost');
 $vc=vc_live($p);$totals=vc_period($vc['deliveries'],'TEST-V',$start,$today);
 maint_check($totals['maintenance']===125075&&$totals['cost']===125075&&$totals['count']===0,'Cost by Vehicle includes repair without inventing a completed delivery');
 $overview=overview_period(overview_live_rows($p,$start,$today),$start,$today);
 maint_check($overview['maintenance']===125075&&$overview['cost']===125075&&$overview['count']===0,'Cost Overview reconciles with vehicle ledger without fake trips');
 $trends=ct_months(ct_source($p,false),$start,$today);
 maint_check($trends[0]['maintenance']===1250.75&&$trends[0]['cost']===1250.75&&$trends[0]['count']===0,'Cost Trends recognizes final cost on repair completion date');
 maint_check(funding_actual_cost($p,'TEST-TRIP')===1250.75,'Source trip actual-cost comparison includes its repair');
 maint_check(cost_summary($p,$previous,$start)['cost']===0.0,'Repair is not backdated to original trip or schedule');
 // Explicit no-charge repair is distinct from a missing quotation.
 $base=['vehicle_id'=>'TEST-V','service_type'=>'Routine inspection','priority'=>'Medium','scheduled_date'=>$today,'status'=>'Scheduled','estimated_cost'=>'500.00','notes'=>''];
 $two=maintenance_create($p,$base);maintenance_transition($p,$two,'In Repair');
 $free=['revision'=>$order($two)['revision'],'service_type'=>'Warranty inspection','service_provider'=>'Fictional warranty provider','diagnosis'=>'Fictional warranty check','estimated_cost'=>'500.00','service_performed'=>'Fictional warranty service','actual_cost'=>'0','invoice_reference'=>'TEST-NO-CHARGE'];maintenance_update_details($p,$two,$free);maintenance_transition($p,$two,'Completed');
 maint_check($ledger()===1250.75&&$order($two)['actual_cost']==='0.00','Explicit documented no-charge service remains zero without charging quotation');
 $pending=maintenance_create($p,array_replace($base,['estimated_cost'=>'777.00']));
 maint_check(cost_summary($p,$start,$end)['cost']===1250.75,'Pending quotations never leak into actual-cost analytics');
 maint_reject(fn()=>maintenance_transition($p,$pending,'Completed'),'Scheduled work cannot skip repair');
 maint_reject(fn()=>maintenance_create($p,array_replace($base,['status'=>'Completed'])),'Direct completed creation cannot bypass final service evidence');
 foreach(['-1','abc','1.001'] as $bad)maint_reject(fn()=>maintenance_validate(array_replace($base,['estimated_cost'=>$bad])),'Invalid amount rejected');
 maint_check(count(maintenance_cost_events($p,$start,$today))===2,'Exactly one cost event per completed order');
 $mode=$argv[1]??'';
 if(in_array($mode,['driver-report-repeat','create-repeat-admin','create-repeat-dispatcher'],true)){
  $before=$order($pending);$count=(int)$p->query('SELECT count(*) FROM maintenance_orders')->fetchColumn();
  $p->exec("UPDATE drivers SET user_id=1 WHERE id='TEST-D'");$p->commit();$_SERVER['REQUEST_METHOD']='POST';
  if($mode==='driver-report-repeat'){
   $current_user=['id'=>1,'name'=>'Driver fixture','role_code'=>'driver'];$current_permissions=['driver.portal'];$_SESSION['driver_issue_csrf']='repeat-test';
   $_POST=['csrf'=>'repeat-test','vehicle_id'=>'TEST-V','trip_id'=>'','issue_type'=>'Electrical','severity'=>'Medium','description'=>'Duplicate test symptom'];$handler='driver-vehicle-issue.php';
  }else{
   $current_user['role_code']=$mode==='create-repeat-admin'?'fleet_admin':'dispatcher';$_SESSION['maintenance_csrf']='repeat-test';$_POST=$base+['action'=>'create','csrf_token'=>'repeat-test'];$handler='work-order.php';
  }
  register_shutdown_function(function()use($p,$pending,$before,$count,$order,$ledger,$mode){maint_check((int)$p->query('SELECT count(*) FROM maintenance_orders')->fetchColumn()===$count&&$order($pending)===$before&&$ledger()===1250.75,'Duplicate request changes no maintenance or costs');echo "$mode duplicate protection passed using temporary tables.\n";});
  require ROOT_PATH.'/actions/'.$handler;exit;
 }
 if(in_array($mode,['driver-complete','driver-existing-order','driver-missing-fault','driver-csrf'],true)){
  if($mode==='driver-complete')$p->prepare('DELETE FROM maintenance_orders WHERE id=?')->execute([$pending]);
  $p->exec("UPDATE drivers SET user_id=1 WHERE id='TEST-D'");
  $p->exec("UPDATE reservations SET status='In Transit',assigned_vehicle_id='TEST-V',assigned_driver_id='TEST-D' WHERE id='TEST-RES'");
  $p->exec("UPDATE trips SET status='In Transit',current_step='In Transit' WHERE id='TEST-TRIP'");
  $before=(int)$p->query('SELECT count(*) FROM maintenance_orders')->fetchColumn();
  $p->commit();$current_user=['id'=>1,'name'=>'Driver fixture','role_code'=>'driver'];$current_permissions=['driver.portal'];
  $_SESSION['driver_trip_csrf']='driver-trip-test';$_SERVER['REQUEST_METHOD']='POST';
  $_POST=['reservation_id'=>'TEST-RES','status'=>'Completed','csrf'=>$mode==='driver-csrf'?'invalid':'driver-trip-test','vehicle_condition'=>'Defect Reported','final_odometer'=>100,'issue_type'=>'Electrical','issue_description'=>$mode==='driver-missing-fault'?'':'Fictional warning lamp after delivery','completion_notes'=>'Temporary driver completion test','estimated_cost'=>999999,'actual_cost'=>999999];
  register_shutdown_function(function()use($p,$mode,$before,$ledger,$pending,$order){
   $count=(int)$p->query('SELECT count(*) FROM maintenance_orders')->fetchColumn();
   if($mode==='driver-complete'){
    $report=$p->query("SELECT * FROM maintenance_orders ORDER BY created_at DESC,id DESC LIMIT 1")->fetch();
    maint_check($count===$before+1&&$report['source_trip_id']==='TEST-TRIP'&&$report['reported_issue_type']==='Electrical'&&$report['reported_issue']==='Fictional warning lamp after delivery','Completion carries the driver fault and trip into Maintenance');
    maint_check($report['estimated_cost']===null&&$report['actual_cost']===null&&$ledger()===1250.75,'Driver cannot invent or book repair prices');
   }elseif($mode==='driver-existing-order'){
    $report=$order($pending);maint_check($count===$before&&str_contains($report['notes'],'Trip condition update [TEST-TRIP]')&&str_contains($report['notes'],'Fictional warning lamp after delivery'),'Trip completion appends symptoms to the existing order without a duplicate');
    maint_check($report['estimated_cost']==='777.00'&&$report['actual_cost']===null&&$ledger()===1250.75&&$p->query("SELECT status FROM trips WHERE id='TEST-TRIP'")->fetchColumn()==='Completed','Completion preserves existing quotation and completes trip without new repair charges');
   }else maint_check($count===$before&&$p->query("SELECT status FROM trips WHERE id='TEST-TRIP'")->fetchColumn()==='In Transit','Invalid completion leaves both trip and maintenance unchanged');
   echo "Driver $mode to Maintenance integration passed using temporary tables.\n";
  });
  require ROOT_PATH.'/actions/trip-status.php';exit;
 }
 if(in_array($mode,['action-save','action-complete','csrf','unauthorized'],true)){
  maintenance_transition($p,$pending,'In Repair');$open=$order($pending);
  $post=['action'=>'save_details','work_order_id'=>$pending,'revision'=>$open['revision'],'csrf_token'=>'maintenance-test-token','service_type'=>'Isolated service','service_provider'=>'Test workshop','diagnosis'=>'Test finding','service_performed'=>'Test work','actual_cost'=>'250.25','estimated_cost'=>'777','invoice_reference'=>'TEST-REF'];
  if($mode==='action-complete')$post['next_status']='Completed';
  if($mode==='csrf')$post['csrf_token']='invalid';
  if($mode==='unauthorized'){$current_permissions=[];$current_user['role_code']='driver';}
  $p->commit();$_SESSION['maintenance_csrf']='maintenance-test-token';$_SERVER['REQUEST_METHOD']='POST';$_POST=$post;
  register_shutdown_function(function()use($p,$pending,$mode,$ledger,$order,$open){
   $saved=$order($pending);
   if(in_array($mode,['csrf','unauthorized'],true))maint_check($saved===$open&&$ledger()===1250.75,'Invalid request cannot alter records or expense totals');
   elseif($mode==='action-complete')maint_check($saved['status']==='Completed'&&$ledger()===1501.0,'Save-and-complete form books the exact final cost once');
   else maint_check($saved['status']==='In Repair'&&$saved['actual_cost']==='250.25'&&$ledger()===1250.75,'Save form stores final-cost draft without charging it');
   echo "Maintenance $mode handler passed using temporary tables.\n";
  });
  require ROOT_PATH.'/actions/work-order.php';exit;
 }

}finally{if($p->inTransaction())$p->rollBack();}
echo "$checks maintenance workflow and cross-module actual-cost checks passed using isolated temporary tables.\n";
