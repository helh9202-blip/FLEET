<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
$p=db();
if($p->query("SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='maintenance_orders' AND column_name='actual_cost'")->fetchColumn()){echo "Maintenance service/cost migration already applied.\n";exit;}
$dir=ROOT_PATH.'/storage/private/maintenance-service-costs-'.date('Ymd-His');if(!mkdir($dir,0700,true))throw new RuntimeException('Cannot create backup directory.');
$env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
function maintenance_backup_run(array $args,array $env):string {
 $proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($proc))throw new RuntimeException('Cannot start backup.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('Backup failed: '.$error);return $out;
}
maintenance_backup_run(['C:/Program Files/PostgreSQL/18/bin/pg_dump.exe','--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME,'--format=custom','--file='.$dir.'/before.dump'],$env);
$list=maintenance_backup_run(['C:/Program Files/PostgreSQL/18/bin/pg_restore.exe','--list',$dir.'/before.dump'],$env);
if(!filesize($dir.'/before.dump')||!str_contains($list,'TABLE public maintenance_orders'))throw new RuntimeException('Backup validation failed.');
$p->exec(file_get_contents(ROOT_PATH.'/database/migrations/2026_11_04_maintenance_service_costs.sql'));
echo "Maintenance fields added; existing reports, costs and statuses preserved. Verified backup: $dir/before.dump\n";
