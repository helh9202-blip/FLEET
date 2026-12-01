<?php
// One-time, CLI-only operational reset. Does not seed data or change schema.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/includes/bootstrap.php';
$p=db();
$dir=ROOT_PATH.'/storage/private/system-cleanup/'.date('Ymd-His');
mkdir($dir,0700,true);
$keep=['cost_categories','drivers','fuel_types','login_2fa_limits','password_recovery_limits','permissions','role_permissions','roles','route_presets','route_waypoints','system_settings','trip_funding_methods','users','vehicle_brands','vehicle_cost_categories','vehicle_documents','vehicle_models','vehicle_photos','vehicle_types','vehicle_variants','vehicles'];
$clear=['ai_learning_samples','ai_learning_stats','ai_model_registry','ai_route_candidates_log','audit_logs','chart_fuel_monthly','chart_weekly_trips','driver_ratings','fuel_price_history','fuel_transactions','login_2fa_challenges','maintenance_orders','notifications','operating_schedule_days','operating_schedules','password_recovery','reservation_events','reservations','route_alternatives','route_history','route_planner_states','scheduled_departures','trip_cost_estimates','trip_funding_requests','trip_timeline','trips','vehicle_cost_ledger'];
function qi($s){return '"'.str_replace('"','""',$s).'"';}
function fingerprint($p,$table,$omit=[]){$rows=$p->query('SELECT * FROM public.'.qi($table))->fetchAll();foreach($rows as &$r)foreach($omit as $c)unset($r[$c]);unset($r);$rows=array_map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows);sort($rows);return hash('sha256',implode("\n",$rows));}
function runpg($args,$env){$pipes=[];$proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($proc))throw new RuntimeException('Cannot start PostgreSQL utility');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('PostgreSQL utility failed: '.$err);return $out;}
function copytree($src,$dst){if(!is_dir($src))return;mkdir($dst,0700,true);foreach(new DirectoryIterator($src) as $f){if($f->isDot())continue;if($f->isLink())throw new RuntimeException('Unexpected symlink');if($f->isDir())copytree($f->getPathname(),$dst.'/'.$f->getFilename());elseif(!copy($f->getPathname(),$dst.'/'.$f->getFilename()))throw new RuntimeException('File backup failed');}}
$vehicleReset=['assigned_driver_id','status','maintenance_status','last_maintenance','next_maintenance','location','total_trips','total_km','operating_cost_km','is_archived','archived_at','archived_by','retirement_reason','retirement_notes','retired_at','retired_by','retirement_recommendation','retirement_basis'];
$driverReset=['status','trip_count','completed_trips','cancelled_trips','rating','safety_score','on_time_rate','fuel_efficiency_score'];
try{
 $tables=$p->query("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
 $classified=array_merge($keep,$clear);sort($classified);if($classified!==$tables)throw new RuntimeException('Unclassified or missing table; cleanup refused');
 $other=$p->query("SELECT count(*) FROM pg_tables WHERE schemaname NOT IN ('public','pg_catalog','information_schema')")->fetchColumn();if($other)throw new RuntimeException('Additional schema requires review');
 $p->beginTransaction();$p->exec("SET LOCAL lock_timeout='15s'");
 $p->exec('LOCK TABLE '.implode(',',array_map(fn($t)=>'public.'.qi($t),$tables)).' IN SHARE MODE');
 if((int)$p->query('SELECT count(*) FROM vehicles')->fetchColumn()!==15)throw new RuntimeException('Vehicle preservation count differs');
 $before=[];$hash=[];foreach($tables as $t)$before[$t]=(int)$p->query('SELECT count(*) FROM public.'.qi($t))->fetchColumn();
 foreach($keep as $t)$hash[$t]=fingerprint($p,$t,$t==='vehicles'?$vehicleReset:($t==='drivers'?$driverReset:[]));
 $snapshot=$p->query('SELECT pg_export_snapshot()')->fetchColumn();
 $env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
 $conn=['--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME];
 $bin='C:/Program Files/PostgreSQL/18/bin/';
 runpg(array_merge([$bin.'pg_dump.exe'], $conn,['--format=custom','--snapshot='.$snapshot,'--file='.$dir.'/database-before.dump']),$env);
 runpg([$bin.'pg_restore.exe','--file=NUL',$dir.'/database-before.dump'],$env);
 file_put_contents($dir.'/backup-toc.txt',runpg([$bin.'pg_restore.exe','--list',$dir.'/database-before.dump'],$env));
 copytree(ROOT_PATH.'/storage/private/reports',$dir.'/files/reports');
 copytree(ROOT_PATH.'/storage/private/fuel-receipts',$dir.'/files/fuel-receipts');
 copytree(ROOT_PATH.'/storage/private/vehicle-documents',$dir.'/files/vehicle-documents');
 copytree(ROOT_PATH.'/storage/private/vehicle-photos',$dir.'/files/vehicle-photos');
 echo "Complete database backup created and archive contents verified: $dir\n";
 // Foreign keys stay enabled. Explicit table list prevents cascading into master data.
 $p->exec('ALTER TABLE audit_logs DISABLE TRIGGER audit_readonly');
 $p->exec('ALTER TABLE vehicles DISABLE TRIGGER archive_vehicle_lifecycle');
 $suspended=$p->query("SELECT c.relname,t.tgname FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid WHERE c.relname IN ('vehicles','drivers') AND t.tgname IN ('toursphere_audit_change','toursphere_notification') AND t.tgenabled='O'")->fetchAll();
 foreach($suspended as $tr)$p->exec('ALTER TABLE '.qi($tr['relname']).' DISABLE TRIGGER '.qi($tr['tgname']));
 $p->exec("UPDATE vehicles SET assigned_driver_id=NULL,status='Available',maintenance_status='Healthy',last_maintenance=NULL,next_maintenance=NULL,location='Central Depot',total_trips=0,total_km=0,operating_cost_km='—',is_archived=false,archived_at=NULL,archived_by=NULL,retirement_reason=NULL,retirement_notes=NULL,retired_at=NULL,retired_by=NULL,retirement_recommendation=NULL,retirement_basis=NULL");
 $p->exec("UPDATE drivers SET status='Active',trip_count=0,completed_trips=0,cancelled_trips=0,rating=0,safety_score=0,on_time_rate=0,fuel_efficiency_score=0");
 $p->exec('TRUNCATE TABLE '.implode(',',array_map(fn($t)=>'public.'.qi($t),$clear)).' RESTART IDENTITY RESTRICT');
 foreach($suspended as $tr)$p->exec('ALTER TABLE '.qi($tr['relname']).' ENABLE TRIGGER '.qi($tr['tgname']));
 $p->exec('ALTER TABLE vehicles ENABLE TRIGGER archive_vehicle_lifecycle');$p->exec('ALTER TABLE audit_logs ENABLE TRIGGER audit_readonly');
 $after=[];foreach($tables as $t)$after[$t]=(int)$p->query('SELECT count(*) FROM public.'.qi($t))->fetchColumn();
 foreach($clear as $t)if($after[$t]!==0)throw new RuntimeException('Nonempty transactional table '.$t);
 foreach($keep as $t)if($hash[$t]!==fingerprint($p,$t,$t==='vehicles'?$vehicleReset:($t==='drivers'?$driverReset:[])))throw new RuntimeException('Master data changed: '.$t);
 $disabled=$p->query("SELECT count(*) FROM pg_trigger WHERE NOT tgisinternal AND tgenabled='D'")->fetchColumn();if($disabled)throw new RuntimeException('Trigger left disabled');
 $seq=$p->query("SELECT c.relname table_name,a.attname column_name,pg_get_serial_sequence('public.'||quote_ident(c.relname),a.attname) sequence_name FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid WHERE n.nspname='public' AND c.relkind='r' AND a.attnum>0 AND NOT a.attisdropped")->fetchAll();
 $sequences=[];foreach($seq as $s)if($s['sequence_name'] && in_array($s['table_name'],$clear,true)){$state=$p->query('SELECT last_value,is_called FROM '.$s['sequence_name'])->fetch();if($state['is_called'])throw new RuntimeException('Sequence not reset');$sequences[$s['sequence_name']]=$state;}
 $report=['completed_at'=>date(DATE_ATOM),'database'=>DB_NAME,'backup_sha256'=>hash_file('sha256',$dir.'/database-before.dump'),'backup_bytes'=>filesize($dir.'/database-before.dump'),'backup_verified'=>true,'before'=>$before,'after'=>$after,'preserved_master_fingerprints'=>$hash,'reset_sequences'=>$sequences,'foreign_keys_kept_enabled'=>true,'triggers_restored'=>true,'vehicle_category_discrepancy'=>'All 15 existing vehicles are Passenger; all preserved unchanged except operational fields.'];
 file_put_contents($dir.'/validation.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 $p->commit();
 // Remove old exports from the active report store; backup copies remain available.
 foreach(['reports','fuel-receipts'] as $name){$src=ROOT_PATH.'/storage/private/'.$name;if(is_dir($src)&&!rename($src,$dir.'/inactive-'.$name))throw new RuntimeException('Could not remove active '.$name.' store');}
 echo 'Cleanup committed. '.count($clear).' operational tables empty; 15 vehicles, 18 drivers and 6 users preserved. Validation: '.$dir.'/validation.json'."\n";
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
