<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/includes/bootstrap.php';
$mapping=['Executive Tour Unit'=>'Cargo Delivery Unit','Charter Group Unit'=>'Cargo Transport Unit','VIP Concierge Fleet'=>'Delivery Operations Unit'];
$pdo=db();$pdo->beginTransaction();
try{
 $rows=$pdo->query("SELECT * FROM drivers WHERE id ~ '^DRV-1(0[1-9]|1[0-8])$' ORDER BY id FOR UPDATE")->fetchAll();
 $changes=[];
 foreach($rows as $row)if(isset($mapping[$row['department']]))$changes[]=['id'=>$row['id'],'before'=>$row['department'],'after'=>$mapping[$row['department']]];
 if($changes){
  $backup=ROOT_PATH.'/storage/private/sample-driver-departments-'.date('Ymd-His').'.json';
  if(file_put_contents($backup,json_encode($changes,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Could not preserve original departments.');
  $update=$pdo->prepare('UPDATE drivers SET department=? WHERE id=? AND department=?');
  foreach($changes as $change)$update->execute([$change['after'],$change['id'],$change['before']]);
 }
 $after=$pdo->query("SELECT * FROM drivers WHERE id ~ '^DRV-1(0[1-9]|1[0-8])$' ORDER BY id")->fetchAll();
 foreach($rows as $i=>$before){$expected=$before;$expected['department']=$mapping[$before['department']]??$before['department'];if($expected!==$after[$i])throw new RuntimeException('Unexpected driver field change.');}
 $pdo->commit();
 echo count($changes)." sample driver department labels updated; all other driver fields preserved.\n";
 echo json_encode($pdo->query('SELECT department,count(*) AS drivers FROM drivers GROUP BY department ORDER BY department')->fetchAll()).PHP_EOL;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
