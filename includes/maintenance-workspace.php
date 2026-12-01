<?php
$selectedOrder=null;$selectedOrderId=is_string($_GET['order']??null)?$_GET['order']:'';
foreach($orders as $candidate)if($candidate['id']===$selectedOrderId)$selectedOrder=$candidate;
if($selectedOrder): $o=$selectedOrder;$closed=$o['status']==='Completed';$editableOrder=can('vehicles.manage')&&!$closed;
?>
<div id="modal-maintenance-details" class="tc-modal-backdrop show" role="dialog" aria-modal="true" aria-labelledby="maintenance-details-title">
 <div class="tc-modal tc-modal-xl">
  <div class="tc-card-header"><h4 id="maintenance-details-title" class="fs-6 fw-bold mb-0"><?= e($o['id']) ?> · Maintenance Service &amp; Cost Record</h4><button class="btn-close" aria-label="Close maintenance details" onclick="App.closeModal('modal-maintenance-details')"></button></div>
  <div class="tc-card-body">
   <div class="alert alert-info small"><strong><?= e($o['vehicle_id'].' · '.$o['plate_number'].' · '.$o['brand'].' '.$o['model']) ?></strong><div>Status: <?= e($o['status']) ?> · Source trip: <?= e($o['source_trip_id']?:'Not trip-linked') ?></div></div>
   <section class="border rounded p-3 mb-3"><h5 class="fs-6 fw-bold">1. Original Driver / Issue Report</h5><p class="mb-1"><strong>Reported issue:</strong> <?= e($o['reported_issue_type']?:'Legacy inspection request') ?></p><p class="mb-1"><?= nl2br(e($o['reported_issue']?:($o['notes']?:'No original fault description recorded.'))) ?></p><small class="text-muted-custom">Reported by: <?= e($o['reporter_name']?:'Not recorded') ?> · Report date: <?= e($o['reported_at']?:$o['created_at']) ?>. The original report is preserved separately from the repair findings.</small></section>
   <?php $followupMarker=strpos((string)$o['notes'],'Trip condition update [');if($followupMarker!==false): ?><section class="border rounded p-3 mb-3"><h5 class="fs-6 fw-bold">Additional Driver Observations</h5><p class="small mb-0"><?= nl2br(e(substr($o['notes'],$followupMarker))) ?></p></section><?php endif; ?>
   <form id="maintenance-details-form" method="post" action="<?= BASE_URL ?>/actions/work-order.php">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['maintenance_csrf']??'') ?>"><input type="hidden" name="action" value="save_details"><input type="hidden" name="work_order_id" value="<?= e($o['id']) ?>"><input type="hidden" name="revision" value="<?= (int)$o['revision'] ?>">
    <fieldset <?= !$editableOrder?'disabled':'' ?>><legend class="fs-6 fw-bold">2. Mechanic Findings &amp; Quotation</legend>
     <p class="small text-muted-custom">Record the information supplied by the mechanic or service provider. The driver reports symptoms; authorized fleet staff record the confirmed service and cost.</p>
     <div class="row g-3">
      <label class="col-md-6 tc-form-label">Required Inspection / Service Type<input class="tc-form-control" name="service_type" maxlength="200" required value="<?= e($o['service_type']) ?>" placeholder="e.g. Brake inspection and pad replacement"></label>
      <label class="col-md-6 tc-form-label">Mechanic / Service Provider<input class="tc-form-control" name="service_provider" maxlength="200" value="<?= e($o['service_provider']??'') ?>" placeholder="Name of the mechanic, workshop or provider"></label>
      <label class="col-12 tc-form-label">Confirmed Diagnosis / Findings<textarea class="tc-form-control" name="diagnosis" maxlength="2000" rows="2" placeholder="Enter the findings supplied after inspection."><?= e($o['diagnosis']??'') ?></textarea></label>
      <label class="col-md-6 tc-form-label">Quoted / Estimated Cost (<?= e(currency_symbol()) ?>)<input class="tc-form-control" name="estimated_cost" type="number" min="0" max="9999999999.99" step="0.01" value="<?= e($o['estimated_cost']??'') ?>" placeholder="Blank = Pending Quotation"></label>
      <label class="col-md-6 tc-form-label">Quotation Reference<input class="tc-form-control" name="quotation_reference" maxlength="200" value="<?= e($o['quotation_reference']??'') ?>" placeholder="Quotation number / provider reference"></label>
     </div>
     <h5 class="fs-6 fw-bold mt-4">3. Repair Completion &amp; Final Cost</h5>
     <p class="small text-muted-custom">A quotation is not an actual expense. Only completing the repair records the final cost in the vehicle ledger, Cost Analysis and reports. This records cost, not payment.</p>
     <?php if($o['status']==='Scheduled'): ?><div class="small alert alert-warning">Start inspection / repair before recording performed service and final cost.</div><?php endif; ?>
     <fieldset <?= $o['status']==='Scheduled'?'disabled':'' ?>><div class="row g-3">
      <label class="col-12 tc-form-label">Actual Service Performed<textarea class="tc-form-control" name="service_performed" maxlength="2000" rows="2" placeholder="Work performed, parts replaced and inspection result."><?= e($o['service_performed']??'') ?></textarea></label>
      <label class="col-md-6 tc-form-label">Final Repair Cost (<?= e(currency_symbol()) ?>)<input class="tc-form-control" name="actual_cost" type="number" min="0" max="9999999999.99" step="0.01" value="<?= e($o['actual_cost']??'') ?>" placeholder="Enter the final documented cost"></label>
      <label class="col-md-6 tc-form-label">Invoice / Service Reference<input class="tc-form-control" name="invoice_reference" maxlength="200" value="<?= e($o['invoice_reference']??'') ?>" placeholder="Invoice number or no-charge service reference"></label>
     </div></fieldset>
    </fieldset>
    <?php if($editableOrder): ?><div class="d-flex flex-wrap gap-2 mt-3"><button class="tc-btn tc-btn-secondary" type="submit">Save Service Details &amp; Cost</button><?php if($o['status']==='Scheduled'): ?><button class="tc-btn tc-btn-primary" type="submit" name="next_status" value="In Repair">Save &amp; Start Inspection / Repair</button><?php elseif($o['status']==='In Repair'): ?><button class="tc-btn tc-btn-primary" type="submit" name="next_status" value="Completed">Save &amp; Complete Repair</button><?php endif; ?></div><?php endif; ?>
   </form>
   <div class="small text-muted-custom border-top pt-3 mt-3">Recorded by: <?= e($o['recorder_name']?:'Not recorded') ?> · Completed on: <?= e($o['completed_at']?:'Not recorded') ?></div>
   <?php if($closed&&$o['actual_cost']===null): ?><p class="small alert alert-warning mt-2">Legacy completed order: only the previously recorded estimate is available. No final invoice cost has been invented.</p><?php endif; ?>
   <div class="mt-3 d-flex flex-wrap gap-2"><a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/modules/cost-analysis/cost-by-vehicle.php">View Cost by Vehicle</a><a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/reports.php">View Reports</a></div>
  </div>
  <div class="tc-card-footer text-end"><button class="tc-btn tc-btn-secondary" type="button" onclick="App.closeModal('modal-maintenance-details')">Close</button></div>
 </div>
</div>
<?php endif; ?>
