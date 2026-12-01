<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/driver_requests.php';
require_login();require_permission('drivers.view');
if(!driver_requests_allowed($current_user)){http_response_code(403);exit('Forbidden');}
$return=BASE_URL.'/modules/driver-trip-performance/driver-requests.php';
if($_SERVER['REQUEST_METHOD']!=='POST')redirect_to($return);
try{
    if(!is_string($_POST['csrf']??null)||empty($_SESSION['driver_request_csrf'])||!hash_equals($_SESSION['driver_request_csrf'],$_POST['csrf']))throw new RuntimeException('Session expired. Refresh and try again.');
    $pdo=db();$pdo->beginTransaction();$id=driver_request_save($pdo,$_POST,$current_user);$pdo->commit();
    redirect_with_toast($return.'?id='.$id,($_POST['intent']??'')==='handoff'?'Manual submission recorded.':'Request saved. No electronic transmission to HR 1.','success');
}catch(Throwable $ex){
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    $message=$ex instanceof PDOException?'Could not save the request. Try again.':$ex->getMessage();
    if(($_POST['intent']??'')==='handoff')redirect_with_toast($return.'?id='.(int)($_POST['id']??0),$message,'danger');
    $_SESSION['driver_request_input']=array_filter($_POST,static fn($value)=>is_scalar($value));
    $_SESSION['driver_request_input']['documents']=array_values(array_filter(is_array($_POST['documents']??null)?$_POST['documents']:[],static fn($value)=>is_string($value)));
    redirect_with_toast($return.'?edit=1',$message,'danger');
}
