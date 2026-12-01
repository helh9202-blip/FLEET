<?php
$drInput=$drInput??[];
$drValue=static fn($key,$default='')=>e((string)($drInput[$key]??$default));
$drCsrf=$_SESSION['driver_request_csrf']??=bin2hex(random_bytes(32));
?>
<div class="modal fade driver-request-modal" id="request-driver-modal" tabindex="-1" aria-labelledby="request-driver-title" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><div><h2 class="modal-title fs-4" id="request-driver-title"><?= !empty($drInput['id'])?'Edit Driver Request':'Request Driver' ?></h2><p class="text-muted-custom mb-0 small">Prepare staffing requirements for HR 1.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <form method="post" action="<?= BASE_URL ?>/actions/driver-request.php" class="dr-form">
   <input type="hidden" name="csrf" value="<?= e($drCsrf) ?>"><input type="hidden" name="id" value="<?= $drValue('id','0') ?>"><input type="hidden" name="revision" value="<?= $drValue('revision','0') ?>">
   <div class="modal-body">
    <div class="dr-notice">Recipient: <strong>HR 1</strong> · Manual submission</div>
    <section><h3>Request Details</h3><div class="dr-fields">
     <label>Number of drivers <input class="form-control" type="number" name="driver_count" min="1" max="100" value="<?= $drValue('driver_count','1') ?>"></label>
     <label>Needed by <input class="form-control" type="date" name="needed_by" value="<?= $drValue('needed_by') ?>"></label>
     <?php foreach(['assignment_type'=>['Assignment type',['Regular assignment','Temporary assignment','Replacement']],'priority'=>['Priority',['Normal','Urgent']]] as $key=>[$label,$choices]): ?><label><?= e($label) ?><select class="form-select" name="<?= e($key) ?>"><?php foreach($choices as $i=>$choice): ?><option <?= ($drInput[$key]??$choices[0])===$choice?'selected':'' ?>><?= e($choice) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
     <label class="dr-wide">Reason for request <textarea class="form-control" name="reason" rows="2" maxlength="2000" placeholder="Explain why the driver is needed."><?= $drValue('reason') ?></textarea></label>
    </div></section>
    <section><h3>Driver Qualifications</h3><div class="dr-fields">
     <?php foreach(['vehicle_type'=>['Vehicle type',['Light Truck','Heavy Truck','Van','Bus','Other']],'experience'=>['Experience',['Any qualified experience','1 year or more','2 years or more','3 years or more','5 years or more']]] as $key=>[$label,$choices]): ?><label><?= e($label) ?><select class="form-select" name="<?= e($key) ?>"><?php foreach($choices as $choice): ?><option <?= ($drInput[$key]??$choices[0])===$choice?'selected':'' ?>><?= e($choice) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
     <label class="dr-wide">License requirements <input class="form-control" name="license_requirements" maxlength="500" value="<?= $drValue('license_requirements','Valid professional license suitable for the assigned vehicle') ?>"></label>
     <label class="dr-wide">Preferred skills <input class="form-control" name="preferred_skills" maxlength="1000" value="<?= $drValue('preferred_skills') ?>" placeholder="e.g. Cargo handling, city routes, defensive driving"></label>
    </div></section>
    <section><h3>Required Documents</h3><p class="small text-muted-custom">Select the documents HR 1 should provide with the endorsed driver.</p><div class="dr-document-options">
     <?php foreach(driver_request_documents() as $i=>$document): ?><label><input type="checkbox" name="documents[]" value="<?= e($document) ?>" <?= in_array($document,(array)($drInput['documents']??[]),true)?'checked':'' ?>> <?= e($document) ?></label><?php endforeach; ?>
    </div><label class="dr-other">Other document requirements <textarea class="form-control" name="other_documents" rows="2" maxlength="1000" placeholder="Specify additional documents, if any."><?= $drValue('other_documents') ?></textarea></label></section>
    <div class="dr-notice small">Save the request, then print or save it as PDF to send to HR 1 manually. There is no electronic HR connection yet.</div>
   </div>
   <div class="modal-footer"><span class="small text-muted-custom me-auto">Not sent to HR 1</span><button class="tc-btn tc-btn-secondary" name="intent" value="draft">Save Draft</button><button class="tc-btn tc-btn-primary" name="intent" value="submit">Prepare for HR 1</button></div>
  </form>
 </div></div>
</div>
<?php if(!empty($drOpen)): ?><script>document.addEventListener('DOMContentLoaded',()=>new bootstrap.Modal(document.getElementById('request-driver-modal')).show());</script><?php endif; ?>
