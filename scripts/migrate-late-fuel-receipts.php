<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
db()->exec(file_get_contents(ROOT_PATH.'/database/migrations/2026_11_07_late_fuel_receipts.sql'));
echo "Late fuel receipt approval fields ready. No trip statuses or fuel expenses changed.\n";
