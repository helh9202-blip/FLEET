<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
$p=db();$dir=ROOT_PATH.'/storage/private/fleet-replacement-20261012/permanent-delete-'.date('His');mkdir($dir,0700,true);
$ids=array_map(fn($n)=>sprintf('VEH-%03d',$n),range(1,15));$marks=implode(',',array_fill(0,15,'?'));
function rows_hash($p,$t){$r=$p->query('SELECT * FROM "'.str_replace('"','""',$t).'"')->fetchAll();$r=array_map(fn($v)=>json_encode($v),$r);sort($r);return hash('sha256',implode("\n",$r));}
try{
$p->beginTransaction();$p->exec("SET LOCAL lock_timeout='15s'");
$tables=$p->query("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
$p->exec('LOCK TABLE '.implode(',',array_map(fn($t)=>'"'.$t.'"',$tables)).' IN SHARE ROW EXCLUSIVE MODE');
$q=$p->prepare("SELECT * FROM vehicles WHERE id IN ($marks) ORDER BY id");$q->execute($ids);$old=$q->fetchAll();if(count($old)!==15)throw new RuntimeException('Expected original 15 vehicles');
$q=$p->prepare("SELECT * FROM vehicles WHERE id NOT IN ($marks) ORDER BY id");$q->execute($ids);$retained=$q->fetchAll();
foreach(['fuel_transactions'=>['vehicle_id'],'vehicle_cost_ledger'=>['vehicle_id'],'reservations'=>['assigned_vehicle_id','cancelled_vehicle_id'],'trips'=>['vehicle_id'],'maintenance_orders'=>['vehicle_id'],'scheduled_departures'=>['assigned_vehicle_id'],'trip_cost_estimates'=>['vehicle_id'],'trip_funding_requests'=>['vehicle_id']] as $table=>$cols)foreach($cols as $col){$q=$p->prepare("SELECT count(*) FROM $table WHERE $col IN ($marks)");$q->execute($ids);if($q->fetchColumn())throw new RuntimeException('Related operational data requires review: '.$table);}
$hash=[];foreach($tables as $t)if(!in_array($t,['vehicles','vehicle_documents','vehicle_photos','audit_logs','notifications']))$hash[$t]=rows_hash($p,$t);
$snapshot=$p->query('SELECT pg_export_snapshot()')->fetchColumn();$env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
$args=['C:/Program Files/PostgreSQL/18/bin/pg_dump.exe','--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME,'--format=custom','--snapshot='.$snapshot,'--file='.$dir.'/before-delete.dump'];
$proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);fclose($pipes[0]);stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);
$files=[];$q=$p->prepare("SELECT stored_filename FROM vehicle_documents WHERE vehicle_id IN ($marks)");$q->execute($ids);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $name)$files[]=['folder'=>'vehicle-documents','name'=>$name];
$q=$p->prepare("SELECT actual_filename FROM vehicle_photos WHERE vehicle_id IN ($marks)");$q->execute($ids);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $name)if($name)$files[]=['folder'=>'vehicle-photos','name'=>$name];
foreach($files as $f){if(basename($f['name'])!==$f['name'])throw new RuntimeException('Unsafe file pointer');$src=ROOT_PATH.'/storage/private/'.$f['folder'].'/'.$f['name'];if(is_file($src)){if(!is_dir($dir.'/'.$f['folder']))mkdir($dir.'/'.$f['folder'],0700);if(!copy($src,$dir.'/'.$f['folder'].'/'.$f['name']))throw new RuntimeException('File backup failed');}}
$q=$p->prepare("DELETE FROM vehicles WHERE id IN ($marks)");$q->execute($ids);if($q->rowCount()!==15)throw new RuntimeException('Deletion count mismatch');
$q=$p->prepare("SELECT * FROM vehicles WHERE id NOT IN ($marks) ORDER BY id");$q->execute($ids);if($q->fetchAll()!==$retained)throw new RuntimeException('Replacement vehicle changed');
foreach($hash as $t=>$h)if(rows_hash($p,$t)!==$h)throw new RuntimeException('Unrelated data changed: '.$t);
$p->commit();
$removedFiles=0;foreach($files as $f){$table=$f['folder']==='vehicle-documents'?'vehicle_documents':'vehicle_photos';$col=$table==='vehicle_documents'?'stored_filename':'actual_filename';$q=$p->prepare("SELECT count(*) FROM $table WHERE $col=?");$q->execute([$f['name']]);if(!$q->fetchColumn()){$src=ROOT_PATH.'/storage/private/'.$f['folder'].'/'.$f['name'];if(is_file($src)){if(!unlink($src))throw new RuntimeException('Could not remove vehicle file');$removedFiles++;}}}
$result=['deleted_vehicle_ids'=>$ids,'remaining_vehicles'=>$p->query('SELECT id,plate_number FROM vehicles ORDER BY id')->fetchAll(),'vehicle_files_removed'=>$removedFiles,'unrelated_tables_verified'=>count($hash),'backup_sha256'=>hash_file('sha256',$dir.'/before-delete.dump'),'completed_at'=>date(DATE_ATOM)];file_put_contents($dir.'/validation.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT);
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
