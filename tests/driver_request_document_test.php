<?php
if(PHP_SAPI!=='cli')exit;
define('BASE_URL','/fleet');
require dirname(__DIR__).'/includes/bootstrap.php';
require ROOT_PATH.'/includes/driver_requests.php';
$selected=['id'=>1,'created_at'=>'2026-11-05 09:00:00+08','status'=>'Pending HR Submission','requester_name'=>'Alex Ramirez','requirements'=>json_encode(['driver_count'=>1,'needed_by'=>'2026-11-12','assignment_type'=>'Regular assignment','priority'=>'Normal','reason'=>'Additional driver for scheduled cargo deliveries.','vehicle_type'=>'Light Truck','experience'=>'2 years or more','license_requirements'=>'Valid professional license suitable for the assigned vehicle','preferred_skills'=>'Cargo handling, city routes and defensive driving','documents'=>driver_request_documents(),'other_documents'=>''])];
function document_render(array $selected):string{ob_start();require ROOT_PATH.'/includes/driver-request-document.php';return ob_get_clean();}
$html=document_render($selected);$checks=0;
function document_check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);
document_check($xp->query('//main[@class="request-document"]//section')->length===4,'Four organized document sections');
document_check($xp->query('//*[contains(@class,"document-checkbox") and contains(@class,"is-checked")]')->length===4,'Actual selected document requirements appear checked');
document_check(str_contains($html,'DRQ-2026-001')&&str_contains($html,'November 12, 2026'),'Request reference and needed date preserved');
document_check(str_contains($html,'Alex Ramirez')&&str_contains($html,'Received by — HR 1'),'Actual preparer and blank HR acknowledgment');
document_check(!str_contains($html,'Fleet Administrator'),'Do not invent the preparer role');
document_check(!str_contains($html,'sidebar')&&!str_contains($html,'Request History')&&!str_contains($html,'<form'),'Print document excludes dashboard, activity history and editable controls');
document_check(str_contains($html,'No electronic submission to HR 1.'),'Accurate offline notice');
if(($argv[1]??'')==='preview')file_put_contents(ROOT_PATH.'/output/driver-request-document-check.html',$html);
$selected['status']='Draft';$selected['requester_name']='<script>bad()</script>';$selected['requirements']=json_encode(['documents'=>[driver_request_documents()[0]],'reason'=>str_repeat('Long request description. ',80)]);
$draft=document_render($selected);
document_check(str_contains($draft,'Draft — for preparation only.'),'Draft clearly identified');
document_check(str_contains($draft,'&lt;script&gt;bad()&lt;/script&gt;')&&!str_contains($draft,'<script>bad()'),'Stored request content is escaped');
document_check(substr_count($draft,'document-checkbox is-checked')===1,'Unselected documents do not become requirements');
document_check(str_contains($draft,str_repeat('Long request description. ',80)),'Long text remains complete without truncation');
echo "$checks document layout and content checks passed. No requests were saved.\n";
