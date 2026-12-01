<?php
require_once dirname(__DIR__).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/trip_performance.php';
require_login();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed');}
$return=BASE_URL.'/modules/driver-trip-performance/trip-performance.php';$storedPaths=[];
try{
 if(has_role('driver'))throw new RuntimeException('My Trip Performance is read-only. Only authorized fleet staff can manage evaluations.');
 if(!performance_access($current_user))throw new RuntimeException('Access denied.');
 if(!is_string($_POST['csrf']??null)||empty($_SESSION['trip_performance_csrf'])||!hash_equals($_SESSION['trip_performance_csrf'],$_POST['csrf']))throw new RuntimeException('Session expired. Refresh the page.');
 $pdo=db();$pdo->beginTransaction();$op=(string)($_POST['operation']??'');$tripId=trim((string)($_POST['trip_id']??''));
 if($op==='weights')throw new RuntimeException('Configure evaluation weights in System Settings → Trip Performance Evaluation.');
 {
  performance_trip($pdo,$tripId,$current_user,true);$return.='?trip='.rawurlencode($tripId);
  if($op==='add_evidence'){
   if(($_POST['source']??'')==='upload'){
    $uploads=[];
    if(isset($_FILES['evidence_files'])){
     $batch=$_FILES['evidence_files'];
     if(!is_array($batch['name']??null)||count($batch['name'])>PERFORMANCE_UPLOAD_LIMIT)throw new RuntimeException('Choose up to '.PERFORMANCE_UPLOAD_LIMIT.' files.');
     foreach(array_keys($batch['name']) as $i){
      if(!isset($_POST['uploads'][$i])||!is_array($_POST['uploads'][$i]))throw new RuntimeException('Choose supported criteria and describe each selected file.');
      $entry=[];foreach(['name','type','tmp_name','error','size'] as $field)$entry[$field]=$batch[$field][$i]??null;
      $uploads[]=['file'=>$entry,'input'=>$_POST['uploads'][$i]+['source'=>'upload']];
     }
    }else $uploads[]=['file'=>$_FILES['evidence_file']??null,'input'=>$_POST];
    $active=count(array_filter(performance_evidence($pdo,$tripId),fn($e)=>!empty($e['stored_filename'])));
    if(!$uploads||$active+count($uploads)>PERFORMANCE_UPLOAD_LIMIT)throw new RuntimeException('Up to '.PERFORMANCE_UPLOAD_LIMIT.' files are allowed per trip, including existing uploads.');
    $dir=ROOT_PATH.'/storage/private/trip-evidence';
    if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create private evidence storage.');
    foreach($uploads as $upload){
     $file=fuel_receipt_upload($upload['file']);if(!$file)throw new RuntimeException('Choose a supporting PDF, JPG or PNG.');
     $file['sha256']=hash_file('sha256',$file['tmp_name']);$storedPath=$dir.'/'.$file['filename'];
     if(!move_uploaded_file($file['tmp_name'],$storedPath))throw new RuntimeException('Could not store evidence.');
     $storedPaths[]=$storedPath;
     performance_add_evidence($pdo,$tripId,array_replace($upload['input'],['source'=>'upload']),$current_user,$file);
    }
   }else performance_add_evidence($pdo,$tripId,$_POST,$current_user);
  }elseif($op==='remove_upload')performance_remove_upload($pdo,$tripId,(int)($_POST['evidence_id']??0),$current_user);
  elseif($op==='verify_evidence')performance_verify_evidence($pdo,$tripId,(int)($_POST['evidence_id']??0),(string)($_POST['verification_notes']??''),$current_user);
  elseif(in_array($op,['submit','adjust','finalize'],true)){
   foreach((array)($_POST['scores']??[]) as $row)if(is_array($row)&&array_key_exists('score',$row)&&!array_key_exists('answer',$row))throw new RuntimeException('Choose a question-specific answer. Refresh the evaluation if an old form is still open.');
   $input=$_POST;$input['questionnaire_version']=1;
   performance_evaluate($pdo,$tripId,$input,$current_user);
  }
  elseif(in_array($op,['dispute','resolve'],true))performance_dispute($pdo,$tripId,$_POST,$current_user);
  else throw new RuntimeException('Invalid action.');
 }
 $pdo->commit();
 // Completed evaluation/review actions return to the list; evidence work stays in the modal.
 if(in_array($op,['submit','adjust','finalize','dispute','resolve'],true))$return=BASE_URL.'/modules/driver-trip-performance/trip-performance.php';
 redirect_with_toast($return,'Trip Performance updated.','success');
}catch(Throwable $e){
 if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();foreach($storedPaths as $storedPath)if(is_file($storedPath))unlink($storedPath);
 $message=$e instanceof PDOException?'Could not save. A duplicate dispute or conflicting update may exist; refresh and try again.':$e->getMessage();
 redirect_with_toast($return,$message,'danger');
}
