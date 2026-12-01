<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
$d=ROOT_PATH.'/storage/private/fleet-replacement-20261012';$p=db();
if(($argv[1]??'')==='backup'){
 $vehicles=$p->query('SELECT * FROM vehicles ORDER BY id')->fetchAll();if(count($vehicles)!==15)throw new RuntimeException('Expected 15 old vehicles');
 file_put_contents($d.'/old-vehicles.json',json_encode($vehicles,JSON_PRETTY_PRINT));
 $tables=$p->query("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);$master=[];
 foreach($tables as $t){if(in_array($t,['vehicles','vehicle_documents','vehicle_photos','audit_logs','notifications']))continue;$rows=$p->query('SELECT * FROM "'.$t.'"')->fetchAll();$r=array_map(fn($v)=>json_encode($v),$rows);sort($r);$master[$t]=hash('sha256',implode("\n",$r));}
 file_put_contents($d.'/unrelated-before.json',json_encode($master,JSON_PRETTY_PRINT));
 $env=getenv();$env['PGPASSWORD']=DB_PASS;$env['PGSSLMODE']=DB_SSLMODE;
 $args=['C:/Program Files/PostgreSQL/18/bin/pg_dump.exe','--host='.DB_HOST,'--port='.DB_PORT,'--username='.DB_USER,'--dbname='.DB_NAME,'--format=custom','--file='.$d.'/before-replacement.dump'];
 $proc=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);
 echo 'Replacement backup created. '.filesize($d.'/before-replacement.dump').' bytes. SHA256 '.hash_file('sha256',$d.'/before-replacement.dump')."\n";
}
