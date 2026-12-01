<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/bootstrap.php';
db()->exec(file_get_contents(ROOT_PATH.'/database/migrations/2026_11_05_driver_requests.sql'));
echo "Driver requests tables are ready. No HR connection or driver assignments were changed.\n";
