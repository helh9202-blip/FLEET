<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
$pdo=db();$definition=$pdo->query("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid='public.reservations'::regclass AND conname='reservations_cargo_details_valid'")->fetchColumn();
if(strpos($definition,'request_purpose IS NOT NULL')===false){$pdo->beginTransaction();$pdo->exec('ALTER TABLE reservations DROP CONSTRAINT reservations_cargo_details_valid');$definition=str_replace("(request_purpose)::text = ANY", "request_purpose IS NOT NULL AND (request_purpose)::text = ANY",$definition);if(strpos($definition,'request_purpose IS NOT NULL')===false)throw new RuntimeException('Constraint not updated');$pdo->exec('ALTER TABLE reservations ADD CONSTRAINT reservations_cargo_details_valid '.$definition);$pdo->commit();echo "Required cargo purpose constraint verified.\n";}
