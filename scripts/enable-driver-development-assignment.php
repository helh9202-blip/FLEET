<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/includes/bootstrap.php';
if (!in_array(strtolower((string)($_ENV['APP_ENV'] ?? 'production')), ['development','testing'], true)) throw new RuntimeException('Development environment required.');
$pdo=db();
$path=ROOT_PATH.'/storage/private/driver-development-verification-'.date('Ymd-His').'.json';
if(file_put_contents($path,json_encode($pdo->query('SELECT * FROM drivers ORDER BY id')->fetchAll(),JSON_PRETTY_PRINT))===false)throw new RuntimeException('Backup failed.');
$pdo->exec(file_get_contents(ROOT_PATH.'/database/migrations/2026_10_12_driver_development_assignment.sql'));
$pdo->beginTransaction();
try {
 $count=$pdo->exec("UPDATE drivers SET license_development_assignment_enabled=true,license_development_verified_at=COALESCE(license_development_verified_at,CURRENT_TIMESTAMP) WHERE license_development_verified=true");
 $pdo->commit();echo $count." development verification records saved; actual DL codes and verification unchanged.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
