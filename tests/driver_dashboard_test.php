<?php
if(PHP_SAPI!=='cli')exit;
$dashboardMode=$argv[1]??'';$argv[1]='driver';ob_start();require __DIR__.'/trip_performance_records_test.php';ob_end_clean();$checks=0;
require_once ROOT_PATH.'/includes/maintenance.php';
$current_permissions=['driver.portal'];
$pdo->exec("UPDATE vehicles SET assigned_driver_id='D-CARGO',status='Assigned' WHERE id='V-CARGO'");
$pdo->beginTransaction();$maintenanceId=maintenance_report_issue($pdo,'V-CARGO',null,'Tires / Wheels','Medium','Isolated dashboard fixture.',$current_user);$pdo->commit();
$pdo->exec("UPDATE trips SET driver_id='D-CARGO',vehicle_id='V-CARGO',status='Assigned',scheduled_departure=CURRENT_DATE-1 WHERE id='T-OTHER'");
$pdo->exec("UPDATE reservations SET assigned_driver_id='D-CARGO',assigned_vehicle_id='V-CARGO',status='Assigned',departure_date=CURRENT_DATE-1,departure_time='09:00' WHERE id=(SELECT reservation_id FROM trips WHERE id='T-OTHER')");
if($dashboardMode==='photo-other'){
 $_GET=['vehicle'=>'NOT-ASSIGNED'];register_shutdown_function(function(){records_check(http_response_code()===403,'Driver cannot retrieve another vehicle photo');echo "Driver photo ownership check passed.\n";});require ROOT_PATH.'/actions/vehicle-photo.php';exit;
}
if($dashboardMode==='photo-own'){
 $_GET=['vehicle'=>'V-CARGO'];ob_start();require ROOT_PATH.'/actions/vehicle-photo.php';$photo=ob_get_clean();records_check(http_response_code()!==403&&str_contains($photo,'<svg'),'Driver can view the assigned vehicle photo or its placeholder');echo "Assigned vehicle photo check passed.\n";exit;
}
ob_start();require ROOT_PATH.'/modules/driver-portal/driver-dashboard.php';$html=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML($html);$xp=new DOMXPath($doc);
$summary=$xp->query('//section[@aria-labelledby="dd-performance-title"]')->item(0);
records_check($summary&&str_contains($summary->textContent,'80.00 / 100'),'Dashboard average matches the approved personal analytics result');
records_check($xp->query('//*[@id="driver-dash-performance-score"]')->item(0)->textContent==='80.00 / 100','Score retains exact numeric precision');
records_check(!str_contains($html,'My Requester Rating')&&!str_contains($html,'No customer rating'),'Old requester rating is replaced');
records_check(!str_contains($summary->textContent,'Safety')&&!str_contains($summary->textContent,'Latest Final Score')&&$xp->query('//*[local-name()="svg"]')->length===0,'Dashboard summary contains no detailed evaluation chart or breakdown');
records_check(str_contains($html,$maintenanceId)&&str_contains($html,'Vehicle maintenance pending'),'Existing maintenance order is visible');
records_check(str_contains($html,'Past schedule')&&!str_contains($html,'Upcoming Trips'),'Overdue assignment is labeled accurately');
records_check(!str_contains($html,'Navigate Assigned Trip')&&!str_contains($html,'Submit Issue Report'),'Dashboard cannot offer navigation or duplicate reporting while vehicle is under maintenance');
records_check(str_contains($html,'View Performance')&&str_contains($html,'View Route'),'Personal analytics and route details remain accessible');
$pdo->exec("UPDATE trip_performance_evaluations SET status='Finalized',overall_score=40,finalized_by=1,finalized_at=CURRENT_TIMESTAMP WHERE trip_id='T-SUBMITTED'");
$body_class='';ob_start();require ROOT_PATH.'/modules/driver-portal/driver-dashboard.php';$multiple=ob_get_clean();
records_check(str_contains($multiple,'id="driver-dash-performance-score">60.00 / 100'),'Multiple finalized evaluations produce the correct average');
$pdo->exec("UPDATE trip_performance_evaluations SET status='Submitted',finalized_by=NULL,finalized_at=NULL");
$body_class='';ob_start();require ROOT_PATH.'/modules/driver-portal/driver-dashboard.php';$empty=ob_get_clean();
records_check(str_contains($empty,'id="driver-dash-performance-score">Not evaluated'),'No finalized score remains Not evaluated instead of a fake zero');
echo "$checks dashboard summary, readiness and presentation checks passed using temporary tables.\n";
