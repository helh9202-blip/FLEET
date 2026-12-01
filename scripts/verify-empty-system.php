<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require ROOT_PATH.'/includes/reports.php';
require_once ROOT_PATH.'/includes/report_queries.php';
$p=db();$p->beginTransaction();$p->exec('SET TRANSACTION READ ONLY');
$out=[];
foreach(array_keys(reports_catalog()) as $type){$d=reports_definition($p,$type,['start'=>'2000-01-01','end'=>'2100-01-01']);$counts=[];foreach($d['sections'] as $name=>$s){$q=$p->prepare($s['sql']);$q->execute($s['params']??[]);$counts[$name]=count($q->fetchAll());}$out[$type]=['metrics'=>$d['metrics'],'rows'=>$counts];}
$out['dashboard']=$p->query("SELECT (SELECT count(*) FROM reservations) reservations,(SELECT count(*) FROM trips) trips,(SELECT COALESCE(sum(total_cost),0) FROM fuel_transactions) fuel_cost,(SELECT count(*) FROM maintenance_orders) maintenance,(SELECT count(*) FROM vehicles WHERE status='Available' AND NOT is_archived) available_vehicles,(SELECT count(*) FROM vehicles WHERE assigned_driver_id IS NOT NULL) vehicle_assignments,(SELECT count(*) FROM notifications) notifications,(SELECT count(*) FROM audit_logs) audit_logs")->fetch();
$p->rollBack();
file_put_contents(ROOT_PATH.'/storage/private/system-cleanup/20261012-144609/report-verification.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode($out,JSON_PRETTY_PRINT);
