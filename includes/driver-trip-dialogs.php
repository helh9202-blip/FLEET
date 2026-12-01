<?php foreach($myTrips as $r):
 $modalKey=$r['id'];$status=$r['trip_status'];$closed=in_array($status,['Completed','Cancelled','Rejected','Incomplete'],true);
 $vehicleLabel=trim(($r['plate_number']??'').' · '.($r['brand']??'').' '.($r['model']??''));
?>
<dialog class="dt-dialog" id="details-<?= e($modalKey) ?>" aria-labelledby="details-title-<?= e($modalKey) ?>">
 <header class="dt-dialog-header"><div><h2 id="details-title-<?= e($modalKey) ?>">Trip Details</h2><p><?= e($r['id'].' · '.($r['trip_id']?:'Trip pending')) ?></p></div><button type="button" class="dt-dialog-close" data-close-dialog aria-label="Close trip details">×</button></header>
 <div class="dt-dialog-body">
  <div class="dt-trip-summary"><strong><?= e($vehicleLabel) ?></strong><span><?= e($r['client_name']) ?> · <?= e($status) ?></span></div>
  <dl class="dt-detail-list"><dt>Pickup location</dt><dd><?= e($r['origin']) ?></dd><dt>Delivery location</dt><dd><?= e($r['destination']) ?></dd><dt>Departure</dt><dd><?= e($r['departure_date'].' '.substr($r['departure_time'],0,5)) ?></dd>
   <?php if(($r['request_kind']??'Passenger')==='Cargo'): ?><dt>Cargo</dt><dd><?= e(cargo_display_name($r)) ?> · <?= e(cargo_quantity_display($r)) ?></dd><dt>Weight / Volume</dt><dd><?= e($r['cargo_weight_kg']??'Not recorded') ?> kg · <?= e($r['cargo_volume_m3']??'Not recorded') ?> m³</dd><dt>Handling instructions</dt><dd><?= nl2br(e($r['special_handling']?:'None recorded')) ?></dd><?php endif; ?>
   <?php if($status==='Completed'): ?><dt>Completed on</dt><dd><?= e($r['actual_arrival']?:'Not recorded') ?></dd><dt>Final odometer</dt><dd><?= e($r['final_odometer']??'Not recorded') ?> km</dd><dt>Vehicle condition</dt><dd><?= e($r['vehicle_condition']?:'Not recorded') ?></dd><dt>Toll / parking</dt><dd><?= $r['toll_fee']===null?'Not recorded':money($r['toll_fee']) ?></dd><dt>Completion notes</dt><dd><?= nl2br(e($r['completion_notes']?:'None recorded')) ?></dd><?php endif; ?>
  </dl>
 </div><footer class="dt-dialog-footer"><button type="button" class="tc-btn tc-btn-secondary" data-close-dialog>Close</button></footer>
</dialog>
<?php if($status==='Returning to Depot'): ?>
<dialog class="dt-dialog" id="complete-<?= e($modalKey) ?>" aria-labelledby="complete-title-<?= e($modalKey) ?>">
 <header class="dt-dialog-header"><div><h2 id="complete-title-<?= e($modalKey) ?>">Complete Trip</h2><p><?= e($r['id'].' · '.$r['trip_id']) ?></p></div><button type="button" class="dt-dialog-close" data-close-dialog aria-label="Close trip completion">×</button></header>
 <form method="post" action="<?= BASE_URL ?>/actions/trip-status.php" data-completion-form>
  <input type="hidden" name="reservation_id" value="<?= e($r['id']) ?>"><input type="hidden" name="status" value="Completed"><input type="hidden" name="csrf" value="<?= e($_SESSION['driver_trip_csrf']) ?>"><input type="hidden" name="return" value="<?= e(BASE_URL.'/modules/driver-portal/driver-trips.php') ?>">
  <div class="dt-dialog-body">
   <div class="dt-trip-summary"><strong><?= e($vehicleLabel) ?></strong><span><?= e($r['origin']) ?> to <?= e($r['destination']) ?></span></div>
   <section><h3>Trip details</h3><div class="dt-form-grid">
    <label class="tc-form-label">Final odometer (km)<input class="tc-form-control" type="number" name="final_odometer" min="<?= (int)$r['vehicle_odometer'] ?>" value="<?= (int)$r['vehicle_odometer'] ?>" required><small>Current reading: <?= number_format((int)$r['vehicle_odometer']) ?> km</small></label>
    <label class="tc-form-label">Toll / parking (<?= e(currency_symbol()) ?>)<input class="tc-form-control" type="number" name="toll_fee" min="0" step="0.01" value="0.00" required></label>
   </div></section>
   <fieldset class="dt-condition"><legend>Vehicle condition</legend><div class="dt-condition-options">
    <?php foreach(['Good','Needs Inspection','Defect Reported'] as $condition): ?><label class="dt-condition-option"><input type="radio" name="vehicle_condition" value="<?= e($condition) ?>" <?= $condition==='Good'?'checked':'' ?> required><span><?= e($condition) ?></span></label><?php endforeach; ?>
   </div></fieldset>
   <fieldset class="dt-issue-fields" data-completion-issue hidden disabled><legend class="visually-hidden">Vehicle issue details</legend><div class="dt-form-grid">
    <label class="tc-form-label">Issue type<select class="tc-form-select" name="issue_type" required><option value="">Select reported issue</option><?php foreach(MAINTENANCE_ISSUE_TYPES as $type): ?><option><?= e($type) ?></option><?php endforeach; ?></select></label>
    <label class="tc-form-label">Severity<select class="tc-form-select" name="issue_priority" required><option>Critical</option><option>Medium</option><option>Low</option></select></label>
   </div><label class="tc-form-label dt-full-label">What did you observe?<textarea class="tc-form-control" name="issue_description" rows="3" maxlength="2000" required placeholder="Describe the noise, warning, damage or safety concern."></textarea></label></fieldset>
   <label class="tc-form-label dt-full-label">Completion notes (optional)<textarea class="tc-form-control" name="completion_notes" maxlength="2000" rows="2" placeholder="Delivery or return notes"></textarea></label>
   <p class="dt-info"><?= !empty($maintenanceBlocks[$r['assigned_vehicle_id']])?'An open maintenance order already exists. Trip observations will be added to that order.':'Reported issues are sent to Maintenance. Repair findings and costs are recorded after inspection.' ?></p>
  </div>
  <footer class="dt-dialog-footer"><button type="button" class="tc-btn tc-btn-secondary" data-close-dialog>Cancel</button><button type="submit" class="tc-btn tc-btn-accent">Confirm Completion</button></footer>
 </form>
</dialog>
<?php endif; ?>
<?php if(!$closed && $r['assigned_vehicle_id'] && $r['trip_id'] && empty($maintenanceBlocks[$r['assigned_vehicle_id']])): ?>
<dialog class="dt-dialog dt-dialog-small" id="issue-<?= e($modalKey) ?>" aria-labelledby="issue-title-<?= e($modalKey) ?>">
 <header class="dt-dialog-header"><div><h2 id="issue-title-<?= e($modalKey) ?>">Report Vehicle Issue</h2><p><?= e($r['id'].' · '.$r['trip_id']) ?></p></div><button type="button" class="dt-dialog-close" data-close-dialog aria-label="Close issue report">×</button></header>
 <form method="post" action="<?= BASE_URL ?>/actions/driver-vehicle-issue.php">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['driver_issue_csrf']) ?>"><input type="hidden" name="vehicle_id" value="<?= e($r['assigned_vehicle_id']) ?>"><input type="hidden" name="trip_id" value="<?= e($r['trip_id']) ?>"><input type="hidden" name="return" value="<?= e(BASE_URL.'/modules/driver-portal/driver-trips.php') ?>">
  <div class="dt-dialog-body"><div class="dt-trip-summary"><strong><?= e($vehicleLabel) ?></strong></div><div class="dt-form-grid">
   <label class="tc-form-label">Issue type<select class="tc-form-select" name="issue_type" required><option value="">Select reported issue</option><?php foreach(MAINTENANCE_ISSUE_TYPES as $type): ?><option><?= e($type) ?></option><?php endforeach; ?></select></label>
   <label class="tc-form-label">Severity<select class="tc-form-select" name="severity" required><option>Critical</option><option selected>Medium</option><option>Low</option></select></label>
  </div><label class="tc-form-label dt-full-label">What did you observe?<textarea class="tc-form-control" name="description" rows="4" maxlength="2000" required placeholder="Describe the noise, warning, damage or safety concern."></textarea></label><p class="dt-info">This sends an issue report to Maintenance. Complete the trip separately when you return.</p></div>
  <footer class="dt-dialog-footer"><button type="button" class="tc-btn tc-btn-secondary" data-close-dialog>Cancel</button><button type="submit" class="tc-btn tc-btn-primary">Send to Maintenance</button></footer>
 </form>
</dialog>
<?php endif; ?>
<?php endforeach; ?>
