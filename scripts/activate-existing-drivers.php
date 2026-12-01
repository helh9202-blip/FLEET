<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/includes/bootstrap.php';
$pdo = db();
$pdo->beginTransaction();
try {
    $before = $pdo->query('SELECT id,status,license_verification_status,authorized_dl_codes FROM drivers ORDER BY id')->fetchAll();
    $backup = ROOT_PATH . '/storage/private/driver-status-' . date('Ymd-His') . '.json';
    if (file_put_contents($backup, json_encode($before, JSON_PRETTY_PRINT)) === false) throw new RuntimeException('Status backup failed.');
    // Active describes availability. Assignment and dispatch still require verified qualifications.
    $pdo->exec("CREATE OR REPLACE FUNCTION toursphere_driver_license_status_guard() RETURNS trigger LANGUAGE plpgsql AS \$\$
    BEGIN
      IF NEW.status IN ('Assigned','On Trip') AND NOT COALESCE(NEW.license_type='Professional' AND NEW.license_verification_status='Verified' AND NEW.authorized_dl_codes ? 'C' AND NEW.license_expiration >= CURRENT_DATE AND NEW.license_document_filename IS NOT NULL AND NEW.license_verified_by IS NOT NULL AND NEW.license_verified_at IS NOT NULL,false) THEN NEW.status:='Inactive'; END IF;
      RETURN NEW;
    END \$\$");
    $pdo->exec("UPDATE drivers SET status='Active'");
    $after = $pdo->query('SELECT id,status,license_verification_status,authorized_dl_codes FROM drivers ORDER BY id')->fetchAll();
    foreach ($after as $i => $driver) {
        if ($driver['status'] !== 'Active' || $driver['license_verification_status'] !== $before[$i]['license_verification_status'] || $driver['authorized_dl_codes'] !== $before[$i]['authorized_dl_codes']) throw new RuntimeException('Driver update verification failed.');
    }
    $pdo->commit();
    echo count($after) . " drivers Active; qualifications unchanged. Backup: " . $backup . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
