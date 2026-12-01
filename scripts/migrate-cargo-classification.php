<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
if(!db()->query("SELECT COUNT(*) FROM pg_constraint WHERE conrelid='reservations'::regclass AND conname='reservations_cargo_category_valid'")->fetchColumn())db()->exec(file_get_contents(ROOT_PATH.'/database/migrations/2026_11_05_cargo_classification.sql'));
echo "Cargo category and quantity unit are ready. Existing cargo descriptions were preserved.\n";
