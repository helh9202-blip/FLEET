<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
if(!in_array(strtolower((string)($_ENV['APP_ENV']??'')),['development','testing'],true))throw new RuntimeException('Development-only change refused outside development/testing.');
$p=db();$p->beginTransaction();try{
$p->exec('ALTER TABLE drivers ADD COLUMN IF NOT EXISTS license_development_verified boolean NOT NULL DEFAULT false');
$q=$p->exec("UPDATE drivers SET license_development_verified=true WHERE license_verification_status='Unverified' AND license_development_verified=false");
$p->commit();echo $q." existing driver profiles enabled for development-only display. Real qualifications unchanged.\n";
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
