<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/includes/bootstrap.php';
require ROOT_PATH.'/includes/reports.php';
require ROOT_PATH.'/includes/reports-ui.php';
require ROOT_PATH.'/includes/report_exports.php';
$passed=0;
function redesign_check(bool $condition,string $message): void {
    global $passed;
    if(!$condition) throw new RuntimeException($message);
    $passed++;
}
$range=reports_period(['period'=>'custom','from'=>'2026-11-04','to'=>'2026-11-04']);
redesign_check($range['start']==='2026-11-04' && $range['end']==='2026-11-05','Single day includes the full selected day');
foreach([null,'reservations','trips','fleet','fuel','drivers','route'] as $type) {
    ob_start(); reports_period_form($range,$type); $html=ob_get_clean();
    redesign_check(str_contains($html,'name="from"') && str_contains($html,'name="to"') && str_contains($html,'2026-11-04'),'Date boundaries present in each report');
    if($type) redesign_check(str_contains($html,'name="report" value="'.$type.'"') && !str_contains($html,'name="snapshot"'),'Filtering requests a fresh range for the same report');
}
$columns=[];
foreach(range(1,12) as $i) $columns['field'.$i]=reports_column('Field '.$i);
$section=['columns'=>$columns,'pdf_groups'=>[array_keys($columns)]];
$groups=reports_pdf_groups($section);
redesign_check(!array_diff(array_keys($columns),array_merge(...$groups)),'Every export field retained');
foreach($groups as $fields) redesign_check(count($fields)<=4 && $fields[0]==='field1','Portrait width and record relationship retained');
echo "$passed report filter and portrait layout checks passed.\n";
