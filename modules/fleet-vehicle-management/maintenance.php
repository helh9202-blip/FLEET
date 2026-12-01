<?php
 
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('vehicles.view');
require_once ROOT_PATH.'/includes/maintenance.php';

$pdo = db();

$orders = $pdo->query(
    "SELECT wo.*, v.plate_number, v.brand, v.model, v.type AS vehicle_type, reporter.name reporter_name, recorder.name recorder_name
       FROM maintenance_orders wo
       JOIN vehicles v ON v.id = wo.vehicle_id
       LEFT JOIN users reporter ON reporter.id=wo.reported_by
       LEFT JOIN users recorder ON recorder.id=wo.recorded_by
      ORDER BY CASE WHEN wo.status = 'Completed' THEN 1 ELSE 0 END,
               CASE WHEN wo.status <> 'Completed' THEN
                 CASE wo.priority WHEN 'Critical' THEN 0 WHEN 'Medium' THEN 1 ELSE 2 END END,
               CASE WHEN wo.status <> 'Completed' THEN wo.scheduled_date END ASC,
               wo.created_at DESC, wo.id DESC"
)->fetchAll();

 
$vehicles = $pdo->query("SELECT id, plate_number, brand, model, type, service_category, payload_capacity_kg, status FROM vehicles WHERE NOT is_archived AND status <> 'Retired' ORDER BY id")->fetchAll();
$creationBlocks=[];foreach($vehicles as $vehicle)$creationBlocks[$vehicle['id']]=maintenance_creation_block_reason($pdo,$vehicle);
$hasEligibleVehicle=count(array_filter($creationBlocks,fn($reason)=>$reason===''))>0;
if (can('vehicles.manage') && empty($_SESSION['maintenance_csrf'])) $_SESSION['maintenance_csrf'] = bin2hex(random_bytes(32));

$active_page = 'maintenance';
$body_class = trim(($body_class ?? '') . ' fleet-vehicles-module fleet-maintenance-page');
$page_title  = 'Maintenance & Work Orders';
require ROOT_PATH . '/includes/header.php';
?>

<div class="fleet-vehicles-page-shell">
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1">Maintenance & Work Orders</h1>
    <p class="text-muted-custom mb-0">Review driver reports, manage repairs and track service costs.</p>
  </div>
  <div class="d-flex gap-2">
    <a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/modules/fleet-vehicle-management/vehicle-directory.php">Vehicle Directory</a>
    <?php if (can('vehicles.manage')): ?>
      <button class="tc-btn tc-btn-primary tc-btn-sm" onclick="App.openModal('modal-add-work-order')" <?= !$hasEligibleVehicle?'disabled title="No vehicle is available for a new work order; continue the existing maintenance record."':'' ?>><i class="bi bi-plus-lg"></i> Create Work Order</button>
    <?php endif; ?>
  </div>
</div>

<div class="tc-card maintenance-records">
  <div class="tc-card-header maintenance-toolbar">
    <h2 class="mb-0 fw-bold fs-6">Service Records</h2>
    <div class="maintenance-filters">
      <label class="maintenance-search"><i class="bi bi-search" aria-hidden="true"></i><input id="maintenance-search" type="search" class="tc-form-control" aria-label="Search work orders" placeholder="Search order or vehicle"></label>
      <select id="maintenance-status" class="tc-form-select" aria-label="Filter work orders by status"><option value="">All statuses</option><option>Scheduled</option><option>In Repair</option><option>Completed</option></select>
    </div>
  </div>
  <div class="tc-table-container border-0">
    <table class="tc-table maintenance-table">
      <colgroup><col class="maintenance-col-order"><col class="maintenance-col-vehicle"><col class="maintenance-col-issue"><col class="maintenance-col-schedule"><col class="maintenance-col-status"><col class="maintenance-col-cost"><col class="maintenance-col-action"></colgroup>
      <thead><tr><th scope="col">Work Order</th><th scope="col">Vehicle</th><th scope="col">Reported Issue / Service</th><th scope="col">Schedule</th><th scope="col">Status</th><th scope="col">Costs</th><th scope="col" class="text-end">Action</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o):
        $legacy=$o['status']==='Completed' && $o['actual_cost']===null;
        $reviewLabel=$o['status']==='Completed'?'View Record':(can('vehicles.manage')?($o['status']==='Scheduled'?'Review & Start':'Review Repair'):'View Record');
        $due=$o['status']==='Scheduled' && strtotime($o['scheduled_date'])<=strtotime('+'.(int)fleet_setting('maintenance.reminder_days','7').' days',strtotime('today'));
        $vehicleName=$o['brand'].' '.$o['model'];
      ?>
        <tr data-maintenance-record data-status="<?= e($o['status']) ?>">
          <td id="record-<?= e($o['id']) ?>"><strong class="maintenance-order-id"><?= e($o['id']) ?></strong><small><?= $o['source_trip_id']?'Trip: '.e($o['source_trip_id']):'Not trip-linked' ?></small></td>
          <td><strong class="maintenance-plate"><?= e($o['plate_number']) ?></strong><span class="maintenance-vehicle-name" title="<?= e($vehicleName) ?>"><?= e($vehicleName) ?></span><small><?= e($o['vehicle_id']) ?></small></td>
          <td><strong class="maintenance-issue-title" title="<?= e($o['reported_issue_type']?:$o['service_type']) ?>"><?= e($o['reported_issue_type']?:$o['service_type']) ?></strong><span class="maintenance-issue-summary" title="<?= e($o['reported_issue']?:($o['source_trip_id']?'Legacy inspection request':$o['service_type'])) ?>"><?= e($o['reported_issue']?:($o['source_trip_id']?'Legacy inspection request':$o['service_type'])) ?></span><span class="maintenance-priority maintenance-priority-<?= e(strtolower($o['priority'])) ?>"><?= e($o['priority']) ?> priority</span></td>
          <td><span class="maintenance-date"><?= e(date('M d, Y',strtotime($o['scheduled_date']))) ?></span><?php if($due): ?><span class="maintenance-due"><?= strtotime($o['scheduled_date'])<strtotime('today')?'Overdue':'Due soon' ?></span><?php endif; ?></td>
          <td><span class="status-badge <?= status_badge_class($o['status']) ?>"><?= e($o['status']) ?></span></td>
          <td><dl class="maintenance-costs"><dt>Quote</dt><dd><?= $o['estimated_cost']===null?'Pending':money($o['estimated_cost']) ?></dd><dt>Final</dt><dd><?= $o['actual_cost']!==null?money($o['actual_cost']):($legacy?'Not recorded':'—') ?></dd></dl><?php if($legacy): ?><small class="maintenance-legacy">Legacy record</small><?php endif; ?></td>
          <td class="text-end"><a class="tc-btn tc-btn-secondary tc-btn-sm maintenance-review" href="?order=<?= rawurlencode($o['id']) ?>"><?= e($reviewLabel) ?></a></td>
        </tr>
      <?php endforeach; ?>
        <tr id="maintenance-empty" <?= $orders?'hidden':'' ?>><td colspan="7" class="text-center text-muted-custom py-4"><?= $orders?'No work orders match your search.':'No maintenance work orders on file.' ?></td></tr>
      </tbody>
    </table>
  </div>
  <div class="maintenance-records-footer" id="maintenance-record-count" role="status" aria-live="polite">Showing <?= count($orders) ?> work order<?= count($orders)===1?'':'s' ?></div>
</div>
</div>

<?php if (can('vehicles.manage')): ?>
 
<div id="modal-add-work-order" class="tc-modal-backdrop">
  <div class="tc-modal">
    <div class="tc-card-header">
      <h4 class="mb-0 fw-bold fs-6"><i class="bi bi-tools me-2 text-primary-custom"></i>Create Maintenance Work Order</h4>
      <button type="button" class="btn-close" onclick="App.closeModal('modal-add-work-order')"></button>
    </div>
    <div class="tc-card-body">
      <form method="post" action="<?= BASE_URL ?>/actions/work-order.php">
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['maintenance_csrf']) ?>">
        <input type="hidden" name="return" value="<?= e(BASE_URL . '/modules/fleet-vehicle-management/maintenance.php') ?>">
        <div class="row g-2 mb-3">
          <div class="col-12">
            <label class="tc-form-label">Vehicle</label>
            <select class="tc-form-select" name="vehicle_id" required>
              <option value="">— Choose vehicle —</option>
              <?php foreach ($vehicles as $v): ?>
                <option value="<?= e($v['id']) ?>" <?= $creationBlocks[$v['id']]?'disabled':'' ?>><?= e($v['id']) ?> (<?= e($v['plate_number']) ?>) - <?= e($v['brand']) ?> <?= e($v['model']) ?><?= $creationBlocks[$v['id']]?e(' — '.$creationBlocks[$v['id']]):'' ?></option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted-custom">A vehicle can have only one open work order. Continue its existing Scheduled or In Repair record before creating another.</small>
          </div>
          <div class="col-12">
            <label class="tc-form-label">Service Type</label>
            <input type="text" name="service_type" class="tc-form-control" maxlength="200" placeholder="e.g. Truck PMS, Brake Inspection, Refrigeration Unit Service" required>
          </div>
          <div class="col-6">
            <label class="tc-form-label">Priority</label>
            <select class="tc-form-select" name="priority">
              <option value="Medium">Medium</option>
              <option value="Critical">Critical</option>
              <option value="Low">Low</option>
            </select>
          </div>
          <div class="col-6">
            <label class="tc-form-label">Scheduled Date</label>
            <input type="date" name="scheduled_date" class="tc-form-control" required>
          </div>
          <div class="col-6">
            <label class="tc-form-label">Estimated Cost (<?= e(currency_symbol()) ?>)</label>
            <input type="number" min="0" max="9999999999.99" step="0.01" name="estimated_cost" class="tc-form-control" placeholder="Leave blank until a quotation is received">
          </div>
          <div class="col-6">
            <label class="tc-form-label">Status</label>
            <input type="hidden" name="status" value="Scheduled"><div class="tc-form-control">Scheduled - awaiting inspection / repair</div>
          </div>
          <div class="col-12">
            <label class="tc-form-label">Notes</label>
            <textarea name="notes" class="tc-form-control" rows="2" placeholder="Service notes / bay allocation"></textarea>
          </div>
        </div>
        <div class="d-flex justify-content-end gap-2">
          <button type="button" class="tc-btn tc-btn-secondary" onclick="App.closeModal('modal-add-work-order')">Cancel</button>
          <button type="submit" class="tc-btn tc-btn-primary">Create Work Order</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require ROOT_PATH.'/includes/maintenance-workspace.php'; ?>
<script src="<?= BASE_URL ?>/js/fleet-vehicles.js?v=<?= (int)filemtime(ROOT_PATH . '/js/fleet-vehicles.js') ?>"></script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
