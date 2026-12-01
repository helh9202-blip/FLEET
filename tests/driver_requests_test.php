<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require ROOT_PATH.'/includes/driver_requests.php';
$pdo=db();$pdo->beginTransaction();
$actorId=(int)$pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
$pdo->exec('CREATE TEMP TABLE users(id INTEGER PRIMARY KEY)');$pdo->exec('INSERT INTO users VALUES ('.$actorId.')');
// Shadow the new tables so tests never create staffing requests in the live list.
$schema=file_get_contents(ROOT_PATH.'/database/migrations/2026_11_05_driver_requests.sql');
$schema=str_replace(['BEGIN;','COMMIT;','CREATE TABLE IF NOT EXISTS'],['','','CREATE TEMP TABLE'],$schema);$pdo->exec($schema);
$actor=['id'=>$actorId,'role_code'=>'fleet_admin'];$checks=0;
function dr_check(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function dr_reject(callable $fn,string $label):void {try{$fn();}catch(RuntimeException $e){dr_check(true,$label);return;}throw new RuntimeException('Accepted invalid action: '.$label);}
$valid=['driver_count'=>1,'needed_by'=>date('Y-m-d',strtotime('+7 days')),'assignment_type'=>'Regular assignment','priority'=>'Normal','vehicle_type'=>'Light Truck','experience'=>'2 years or more','reason'=>'Additional cargo driver','license_requirements'=>'Professional license suitable for vehicle','documents'=>[driver_request_documents()[0]],'intent'=>'draft'];
dr_reject(fn()=>driver_request_save($pdo,$valid,['id'=>$actor['id'],'role_code'=>'driver']),'Driver cannot request staffing');
dr_reject(fn()=>driver_request_validate(array_replace($valid,['driver_count'=>0]),true),'Reject zero drivers');
dr_reject(fn()=>driver_request_validate(array_replace($valid,['needed_by'=>'2026-02-30']),true),'Reject invalid date');
dr_reject(fn()=>driver_request_validate(array_replace($valid,['needed_by'=>'2000-01-01']),true),'Reject past date');
dr_reject(fn()=>driver_request_validate(array_replace($valid,['documents'=>['Unrecognized']]),true),'Reject unknown document');
dr_reject(fn()=>driver_request_validate(array_replace($valid,['documents'=>[]]),true),'Require document requirements');
$id=driver_request_save($pdo,['intent'=>'draft'],$actor);$row=$pdo->query('SELECT * FROM driver_requests WHERE id='.$id)->fetch();
dr_check($row['status']==='Draft'&&$row['submitted_at']===null,'Partial draft is allowed');
$edit=$valid+['id'=>$id,'revision'=>1];driver_request_save($pdo,$edit,$actor);
dr_reject(fn()=>driver_request_save($pdo,$edit,$actor),'Stale version cannot overwrite');
$edit['revision']=2;$edit['intent']='submit';driver_request_save($pdo,$edit,$actor);
$row=$pdo->query('SELECT * FROM driver_requests WHERE id='.$id)->fetch();
dr_check($row['status']==='Pending HR Submission'&&$row['submitted_at']!==null&&$row['handoff_at']===null,'Prepared does not mean sent');
$edit['revision']=3;dr_reject(fn()=>driver_request_save($pdo,$edit,$actor),'Pending requirements locked');
$handoff=['id'=>$id,'revision'=>3,'intent'=>'handoff'];
dr_reject(fn()=>driver_request_save($pdo,$handoff,$actor),'Handoff requires details');
$handoff['handoff_reference']='Printed copy delivered to HR 1';driver_request_save($pdo,$handoff,$actor);
$row=$pdo->query('SELECT * FROM driver_requests WHERE id='.$id)->fetch();
dr_check($row['status']==='Manually Submitted'&&$row['handoff_by']==$actor['id']&&$row['handoff_at']!==null,'Manual handoff records actor and time');
$handoff['revision']=4;dr_reject(fn()=>driver_request_save($pdo,$handoff,$actor),'Cannot submit handoff twice');
dr_check((int)$pdo->query('SELECT COUNT(*) FROM driver_request_events WHERE request_id='.$id)->fetchColumn()===4,'Successful transitions each recorded once');
dr_check(preg_match('/^DRQ-\d{4}-\d{3,}$/',driver_request_reference($row))===1,'Readable request reference');
$dispatcher=$actor;$dispatcher['role_code']='dispatcher';dr_check(driver_request_save($pdo,$valid,$dispatcher)>$id,'Dispatcher can create a draft');
$drInput=$valid+['id'=>$id,'revision'=>4];ob_start();require ROOT_PATH.'/includes/driver-request-form.php';$form=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$form);$xp=new DOMXPath($doc);
dr_check($xp->query('//input[@name="documents[]" and @checked]')->length===1,'Saved document choices remain selected');
dr_check($xp->query('//input[@name="revision" and @value="4"]')->length===1,'Form carries revision for concurrent edits');
dr_check($xp->query('//input[@name="csrf"]')->length===1,'Form includes session protection');
dr_check(str_contains($form,'Prepare for HR 1')&&!str_contains($form,'Submit to HR 1'),'Offline action accurately describes preparation');
$pdo->rollBack();echo "$checks driver request checks passed using temporary tables.\n";
