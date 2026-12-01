<?php
require_once ROOT_PATH.'/includes/fuel_operations.php';
$_SESSION['fuel_csrf']??=bin2hex(random_bytes(32));
$fuelActor=current_user();$fuelDriver=has_role('driver');$fuelDispatcher=has_role('dispatcher');$fuelAdmin=has_role('fleet_admin');
$scope=$fuelDriver?' AND d.user_id=?':'';
$fuelOperationsUnified=true;
$fuelTrips=$fuelUnifiedData['trips'];$fuelAuths=$fuelUnifiedData['authorizations'];$fuelTripDetails=$fuelUnifiedData['trip_details'];
$fuelOptions=($fuelDriver||$fuelDispatcher||$fuelAdmin)?fuel_ops_submission_options($pdo,$fuelActor):[];
foreach($fuelOptions as &$fuelOption){
 if(!$fuelOption['transaction_id']){
  $fuelOption['odometer']=$fuelOption['current_odometer'];
  $fuelOption['price_per_liter']=fuel_current_price($pdo,$fuelOption['fuel_type'])['price_per_liter']??'';
  $fuelOption['transaction_date']=$fuelOption['late_receipt_at']?:date('Y-m-d H:i:s');
 }
}unset($fuelOption);
function fuel_ops_form(string $action):void{ ?>
 <form method="post" action="<?= BASE_URL ?>/actions/fuel.php"><input type="hidden" name="csrf" value="<?= e($_SESSION['fuel_csrf']) ?>"><input type="hidden" name="action" value="<?= e($action) ?>">
<?php }
?>
<?php if($fuelOperationsUnified): ?>
<?php
$q=$pdo->prepare("SELECT s.*,d.name driver_name FROM fuel_shortage_reports s JOIN drivers d ON d.id=s.driver_id WHERE true".$scope." ORDER BY s.id DESC LIMIT 30");$q->execute($fuelDriver?[$fuelActor['id']]:[]);$shortages=$q->fetchAll();
if($fuelDriver||$shortages): ?>
<div class="tc-card p-3 mb-3"><h4 class="fs-6 fw-bold">Fuel Shortage Reports</h4>
<?php if($fuelDriver): ?><details><summary class="small text-primary">Report an unexpected shortage</summary><?php fuel_ops_form('shortage'); ?><div class="row g-2 mt-1"><label class="col-md-4">Ongoing trip<select class="tc-form-select" name="trip_id" required><?php foreach($fuelTrips as $ft)if(in_array($ft['status'],['Dispatched','In Transit','Returning to Depot'],true)): ?><option><?= e($ft['id']) ?></option><?php endif; ?></select></label><label class="col-md-8">Report details<input class="tc-form-control" name="description" required maxlength="2000"></label></div><button class="tc-btn tc-btn-primary tc-btn-sm mt-2">Submit Report</button></form></details><?php endif; ?>
<?php foreach($shortages as $s): ?><div class="border-top mt-2 pt-2 small"><strong><?= e($s['trip_id'].' · '.$s['status']) ?></strong> · <?= e($s['driver_name']) ?><div class="fuel-ops-clamp"><?= e($s['description']) ?></div><?php if($s['status']==='Open'&&$fuelDispatcher): fuel_ops_form('resolve_shortage'); ?><input type="hidden" name="report_id" value="<?= (int)$s['id'] ?>"><div class="d-flex gap-2 mt-1"><input class="tc-form-control" name="reason" placeholder="Resolution / instructions" required maxlength="2000"><button class="tc-btn tc-btn-secondary tc-btn-sm">Resolve</button></div></form><?php elseif($s['resolution']): ?><div><?= e($s['resolution']) ?></div><?php endif; ?></div><?php endforeach; ?>
</div><?php endif; ?>
<?php endif; ?>
<?php if($fuelOperationsUnified&&$fuelDispatcher): ?>
<div id="modal-fuel-assessment" class="tc-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="fuel-assessment-title"><div class="tc-modal tc-modal-lg"><div class="tc-card-header d-flex justify-content-between"><h4 id="fuel-assessment-title" class="fs-6 mb-0">Fuel Assessment &amp; Authorization</h4><button type="button" class="btn-close" aria-label="Close" onclick="App.closeModal('modal-fuel-assessment')"></button></div><div class="tc-card-body">
<?php fuel_ops_form('authorize'); ?>
<div class="row g-2"><label class="col-md-6">Cargo trip<select class="tc-form-select" name="trip_id" id="fuel-assessment-trip" required><option value="">Choose cargo trip</option><?php foreach($fuelTrips as $ft)if(($ft['request_kind']??'')==='Cargo'&&!in_array($ft['status'],['Cancelled','Incomplete'],true)): ?><?php $plannedTrip=$fuelTripDetails[$ft['id']];$plannedFunding=funding_request($pdo,$ft['id']);$planning=$plannedFunding&&in_array($plannedFunding['status'],['Pending Finance Approval','Funding Confirmed'],true)&&funding_matches($plannedFunding,$plannedTrip)?$plannedFunding+['issues'=>[],'efficiency_source'=>'Saved funding estimate reference']:funding_estimate($pdo,$plannedTrip); ?><option value="<?= e($ft['id']) ?>" data-trip-status="<?= e($ft['status']) ?>" data-estimate="<?= e(json_encode($planning)) ?>"><?= e($ft['id'].' · '.$ft['plate_number'].' · '.$ft['status']) ?></option><?php endif; ?></select></label>
<label class="col-md-6">Assessment result<select class="tc-form-select" name="assessment_result"><option value="Authorized">Refueling needed — authorize</option><option value="Not Required">No refueling needed — evidence required</option><option value="Assessment Needed">Insufficient information — assess first</option></select></label>
<label class="col-12">Receipt timing<select class="tc-form-select" name="late_receipt" id="fuel-receipt-timing"><option value="0">Authorize before refueling</option><option value="1">Approve an existing late receipt</option></select></label>
<div class="col-12" id="fuel-late-receipt-fields" hidden><div class="row g-2"><label class="col-md-6">Actual receipt date/time<input class="tc-form-control" type="datetime-local" name="late_receipt_at" disabled></label><label class="col-12">Reason for late receipt approval<textarea class="tc-form-control" name="late_receipt_reason" rows="2" maxlength="2000" disabled></textarea></label></div><p class="small text-muted-custom mt-2 mb-0">Approve the actual receipt date and explain why authorization was not recorded before refueling. The trip stays completed; the Driver must still upload the receipt for review.</p></div>
<label class="col-md-6">Estimated quantity (L)<input type="number" class="tc-form-control" name="estimated_liters" min="0.001" step="0.001"></label><label class="col-md-6">Maximum authorized amount<input type="number" class="tc-form-control" name="maximum_amount" min="0.01" step="0.01"></label>
<label class="col-12">Assessment evidence / reasoning<textarea class="tc-form-control" name="assessment" rows="2" maxlength="2000" required></textarea></label><label class="col-12">Driver instructions<textarea class="tc-form-control" name="instructions" rows="2" maxlength="2000" required></textarea></label></div>
<p id="fuel-assessment-estimate" class="small text-muted-custom mt-2"></p><p class="small text-muted-custom mt-2">Use saved route distance and reliable vehicle efficiency. Quantity is an estimate; no tank levels are tracked. Refueling requires approved allocation from Trip Funding.</p><button class="tc-btn tc-btn-primary tc-btn-sm">Save Assessment</button></form></div></div></div>
<?php endif; ?>
<?php if($fuelDriver||$fuelDispatcher||$fuelAdmin): ?>
<div id="modal-log-fuel" class="tc-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="fuel-submit-title"><div class="tc-modal tc-modal-lg"><div class="tc-card-header d-flex justify-content-between"><h4 class="fs-6 mb-0" id="fuel-submit-title">Submit Fuel Receipt</h4><button type="button" class="btn-close" aria-label="Close" onclick="App.closeModal('modal-log-fuel')"></button></div><div class="tc-card-body">
<form method="post" action="<?= BASE_URL ?>/actions/fuel.php" enctype="multipart/form-data" id="fuel-submission-form"><input type="hidden" name="action" value="submit"><input type="hidden" name="csrf" value="<?= e($_SESSION['fuel_csrf']) ?>"><input type="hidden" name="revision" value="0">
<?php if(!$fuelOptions): ?><p class="small" role="status">No refueling authorization is available. Approved Trip Funding alone does not authorize a refill. Ask your Dispatcher to open Fuel Assessment &amp; Authorization for your trip. For an earlier receipt, Dispatcher must select <strong>Approve an existing late receipt</strong> and record its actual date and the approval reason.</p><?php endif; ?>
<div class="row g-2"><label class="col-12">Authorization<select class="tc-form-select" name="authorization_id" id="fuel-authorization-select" required><option value="">Choose authorization</option><?php foreach($fuelOptions as $a): ?><option value="<?= (int)$a['id'] ?>" data-fuel-authorization="<?= e(json_encode($a)) ?>"><?= e('#'.$a['id'].' · '.$a['trip_id'].' · '.$a['plate_number'].' · '.$a['status'].' · Max '.money($a['maximum_amount'])) ?></option><?php endforeach; ?></select></label>
<label class="col-md-6">Refueling date/time<input type="datetime-local" name="transaction_date" class="tc-form-control" required></label><label class="col-md-6">Fuel type<input name="fuel_type" class="tc-form-control" readonly required></label>
<p class="col-12 small text-muted-custom mb-0" id="fuel-submit-authorization-note" role="status"></p>
<?php foreach(['liters'=>['Actual quantity (L)','0.001'],'price_per_liter'=>['Unit price','0.0001'],'total_cost'=>['Receipt total','0.01'],'odometer'=>['Odometer (km)','1']] as $key=>[$label,$step]): ?><label class="col-6"><?= e($label) ?><input type="number" name="<?= e($key) ?>" step="<?= e($step) ?>" min="<?= $key==='odometer'?'0':e($step) ?>" class="tc-form-control" required></label><?php endforeach; ?>
<label class="col-md-6">Station / location<input name="station" class="tc-form-control" maxlength="200" required></label><label class="col-md-6">Receipt number<input name="receipt_no" class="tc-form-control" maxlength="40" required></label><label class="col-12">Receipt photo or PDF<input type="file" name="receipt" class="tc-form-control" accept=".jpg,.jpeg,.png,.pdf" required><span class="small text-muted-custom">Up to 5 MB. For corrections, the existing receipt can be retained.</span></label></div>
<button class="tc-btn tc-btn-primary tc-btn-sm mt-3" <?= !$fuelOptions?'disabled':'' ?>>Submit for Dispatcher Review</button></form></div></div></div>
<?php endif; ?>
<script src="<?= BASE_URL ?>/js/fuel-operations.js?v=<?= filemtime(ROOT_PATH.'/js/fuel-operations.js') ?>" defer></script>
