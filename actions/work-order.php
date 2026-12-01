<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once ROOT_PATH . '/includes/maintenance.php';
require_login();
require_permission('vehicles.manage');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect_to(BASE_URL . '/dashboard.php');
$return = BASE_URL . '/modules/fleet-vehicle-management/maintenance.php';
try {
 if(!hash_equals((string)($_SESSION['maintenance_csrf']??''),(string)($_POST['csrf_token']??'')) || empty($_SESSION['maintenance_csrf']))throw new RuntimeException('Session expired. Refresh the page and try again.');
 $pdo=db();$pdo->beginTransaction();
 if(($_POST['action']??'')==='create'){
  $id=maintenance_create($pdo,$_POST);
  $message='Work order '.$id.' created.';
 }elseif(($_POST['action']??'')==='update_status'){
  $id=trim((string)($_POST['work_order_id']??''));
  maintenance_transition($pdo,$id,(string)($_POST['status']??''),(int)($_POST['revision']??0));
  $message='Work order '.$id.' updated.';
 }elseif(($_POST['action']??'')==='save_details'){
  $id=trim((string)($_POST['work_order_id']??''));maintenance_update_details($pdo,$id,$_POST);$message='Service details and costs recorded for '.$id.'.';
  if(!empty($_POST['next_status'])){
   if(!in_array($_POST['next_status'],['In Repair','Completed'],true))throw new RuntimeException('Invalid repair stage.');
   maintenance_transition($pdo,$id,$_POST['next_status'],(int)$_POST['revision']+1);
   $message='Service details saved; '.$id.' is now '.$_POST['next_status'].'.';
  }
 }else throw new RuntimeException('Unknown work order action.');
 $pdo->commit();redirect_with_toast($return.'?order='.rawurlencode($id),$message,'success');
}catch(Exception $ex){
 if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
 redirect_with_toast($return.(!empty($id)?'?order='.rawurlencode($id):''),'Could not save work order: '.$ex->getMessage(),'danger');
}
