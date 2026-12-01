<?php
 
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('driver.portal');
require_once ROOT_PATH.'/includes/trip_funding.php';
require_once ROOT_PATH.'/includes/maintenance.php';

$pdo = db();

$driver = $pdo->prepare('SELECT * FROM drivers WHERE user_id = ?');
$driver->execute([$current_user['id']]);
$driver = $driver->fetch();

$myTrips = [];
if ($driver) {
    $tripsStmt = $pdo->prepare(
        "SELECT r.*, v.plate_number, v.odometer AS vehicle_odometer, v.brand, v.model, v.status AS vehicle_status, t.id AS trip_id, t.route_history_id,
          CASE WHEN r.status IN ('Cancelled','Rejected') THEN r.status ELSE COALESCE(t.status,r.status) END AS trip_status, t.actual_arrival, t.final_odometer,
          t.vehicle_condition, t.completion_notes, t.toll_fee FROM reservations r
          LEFT JOIN vehicles v ON v.id = r.assigned_vehicle_id
          LEFT JOIN trips t ON t.reservation_id = r.id
         WHERE r.assigned_driver_id = ?
         ORDER BY CASE WHEN COALESCE(t.status, r.status) IN ('In Transit','Returning to Depot') THEN 0
                       WHEN r.status IN ('Completed','Cancelled') OR t.status = 'Completed' THEN 2 ELSE 1 END,
                  CASE WHEN r.status NOT IN ('Completed','Cancelled') AND COALESCE(t.status, '') <> 'Completed'
                       THEN r.departure_date END ASC NULLS LAST,
                  CASE WHEN r.status NOT IN ('Completed','Cancelled') AND COALESCE(t.status, '') <> 'Completed'
                       THEN r.departure_time END ASC NULLS LAST,
                  CASE WHEN r.status IN ('Completed','Cancelled') OR t.status = 'Completed'
                       THEN COALESCE(t.actual_arrival, r.cancelled_at, r.created_at) END DESC NULLS LAST,
                  r.created_at DESC, r.id DESC"
    );
    $tripsStmt->execute([$driver['id']]);
    $myTrips = $tripsStmt->fetchAll();
}

$_SESSION['driver_trip_csrf'] ??= bin2hex(random_bytes(32));
$maintenanceBlocks=[];
foreach($myTrips as $trip){if($trip['assigned_vehicle_id']&&!array_key_exists($trip['assigned_vehicle_id'],$maintenanceBlocks))$maintenanceBlocks[$trip['assigned_vehicle_id']]=maintenance_creation_block_reason($pdo,['id'=>$trip['assigned_vehicle_id'],'status'=>$trip['vehicle_status']]);}
$_SESSION['driver_issue_csrf'] ??= bin2hex(random_bytes(32));
$active_page = 'driver-trips';
$body_class = trim(($body_class ?? '').' driver-trips-page');
$page_title = 'My Trips';
require ROOT_PATH.'/includes/header.php';
?>
<div class="driver-trips-heading">
 <div><h1 class="mb-1">My Trips</h1><p class="text-muted-custom mb-0">View your assignments, routes and trip status.</p></div>
 <a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/modules/driver-portal/driver-dashboard.php">Dashboard</a>
</div>
<div class="tc-card driver-trips-card">
 <div class="driver-trips-toolbar">
  <label class="driver-trips-search"><i class="bi bi-search" aria-hidden="true"></i><input id="driver-trips-search" class="tc-form-control" type="search" placeholder="Search trip or location" aria-label="Search trip or location"></label>
  <select id="driver-trips-status" class="tc-form-select" aria-label="Filter trips by status"><option value="">All statuses</option><?php foreach(array_unique(array_column($myTrips,'trip_status')) as $status): ?><option><?= e($status) ?></option><?php endforeach; ?></select>
 </div>
 <div class="tc-table-container border-0">
  <table class="tc-table driver-trips-table">
   <colgroup><col class="dt-col-trip"><col class="dt-col-route"><col class="dt-col-load"><col class="dt-col-status"><col class="dt-col-actions"></colgroup>
   <thead><tr><th scope="col">Trip / Client</th><th scope="col">Route</th><th scope="col">Schedule / Load</th><th scope="col">Status / Funding</th><th scope="col" class="text-end">Actions</th></tr></thead>
   <tbody>
   <?php foreach($myTrips as $r):
    $status=$r['trip_status'];
    $closed=in_array($status,['Completed','Cancelled','Rejected','Incomplete'],true);
    $canComplete=$status==='Returning to Depot';
    $canReport=!$closed && !empty($r['assigned_vehicle_id']) && !empty($r['trip_id']) && empty($maintenanceBlocks[$r['assigned_vehicle_id']]);
    $funding=null;$fundingStatus='Not Requested';
    if(!$closed && $r['trip_id']){
     $funding=funding_request($pdo,$r['trip_id']);$fundingStatus=$funding['status']??'Not Requested';
     if($funding && in_array($status,['Assigned','Confirmed','Scheduled'],true) && !funding_matches($funding,funding_trip($pdo,$r['trip_id'])))$fundingStatus='Not Confirmed';
    }
   ?>
    <tr data-driver-trip data-status="<?= e($status) ?>" data-trip-id="<?= e($r['trip_id']??'') ?>">
     <td><strong class="dt-trip-id"><?= e($r['id']) ?></strong><small><?= e($r['trip_id']?:'Trip pending') ?> · <?= e($r['client_name']) ?></small><small><?= ($r['request_kind']??'Passenger')==='Cargo'?e(cargo_display_name($r)):e($r['trip_type']) ?></small></td>
     <td><div class="dt-route-line"><span>From</span><strong title="<?= e($r['origin']) ?>"><?= e($r['origin']) ?></strong></div><div class="dt-route-line"><span>To</span><strong title="<?= e($r['destination']) ?>"><?= e($r['destination']) ?></strong></div><button type="button" class="dt-details-link" data-trip-dialog="details-<?= e($r['id']) ?>">View trip details</button></td>
     <td><span class="dt-date"><?= e(date('M d, Y',strtotime($r['departure_date']))) ?></span><small><?= e(substr($r['departure_time'],0,5)) ?></small><span class="dt-load"><?php if(($r['request_kind']??'Passenger')==='Cargo'): ?><?= e(cargo_quantity_display($r)) ?> · <?= $r['cargo_weight_kg']!==null?e(rtrim(rtrim(number_format((float)$r['cargo_weight_kg'],3,'.',''),'0'),'.')).' kg':'Weight unavailable' ?> · <?= $r['cargo_volume_m3']!==null?e(rtrim(rtrim(number_format((float)$r['cargo_volume_m3'],3,'.',''),'0'),'.')).' m³':'Volume unavailable' ?><?php else: ?><?= (int)$r['passenger_count'] ?> passengers<?php endif; ?></span></td>
     <td><span class="status-badge <?= status_badge_class($status) ?>"><?= e($status) ?></span><?php if(!$closed && $r['trip_id']): ?><div class="dt-funding <?= $fundingStatus==='Funding Confirmed'?'is-confirmed':'' ?>"><?= e($fundingStatus==='Funding Confirmed'?'Funding confirmed':'Funding: '.$fundingStatus) ?></div><small><?= e($funding['method_name']??'No funding method') ?></small><?php endif; ?></td>
     <td><div class="dt-actions">
      <?php if($canComplete): ?><button type="button" class="tc-btn tc-btn-accent tc-btn-sm" data-trip-dialog="complete-<?= e($r['id']) ?>">Complete Trip</button><?php endif; ?>
      <?php if(!$closed && $r['trip_id']): ?>
       <a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/modules/ai-route-optimization/ai-route-planner.php?trip_id=<?= urlencode($r['trip_id']) ?><?= $canComplete?'&return=1':'' ?>"><?= in_array($status,['In Transit','Returning to Depot','Dispatched'],true)?'Navigate':'View Route' ?></a>
       <?php if($status==='In Transit'): ?><form method="post" action="<?= BASE_URL ?>/actions/trip-status.php"><input type="hidden" name="reservation_id" value="<?= e($r['id']) ?>"><input type="hidden" name="status" value="Returning to Depot"><input type="hidden" name="return" value="<?= e(BASE_URL.'/modules/driver-portal/driver-trips.php') ?>"><button type="submit" class="tc-btn tc-btn-primary tc-btn-sm"><?= ($r['request_kind']??'Passenger')==='Cargo'?'Delivery Drop-off / Return':'Passenger Drop-off / Return' ?></button></form><?php endif; ?>
      <?php endif; ?>
      <?php if($canReport): ?><button type="button" class="tc-btn tc-btn-secondary tc-btn-sm" data-trip-dialog="issue-<?= e($r['id']) ?>">Report Issue</button><?php endif; ?>
      <?php if(!$closed&&!empty($maintenanceBlocks[$r['assigned_vehicle_id']??''])): ?><small title="<?= e($maintenanceBlocks[$r['assigned_vehicle_id']]) ?>">Maintenance pending</small><?php endif; ?>
      <?php if($closed): ?><button type="button" class="tc-btn tc-btn-secondary tc-btn-sm" data-trip-dialog="details-<?= e($r['id']) ?>">View Details</button><?php elseif(!in_array($status,['Dispatched','In Transit','Returning to Depot'],true)): ?><small>Awaiting dispatch</small><?php endif; ?>
     </div></td>
    </tr>
   <?php endforeach; ?>
    <tr id="driver-trips-empty" <?= $myTrips?'hidden':'' ?>><td colspan="5" class="text-center text-muted-custom py-4"><?= $myTrips?'No trips match your search.':'No trips assigned to you yet.' ?></td></tr>
   </tbody>
  </table>
 </div>
 <div class="driver-trips-count" id="driver-trips-count" role="status" aria-live="polite">Showing <?= count($myTrips) ?> trips</div>
</div>
<?php require ROOT_PATH.'/includes/driver-trip-dialogs.php'; ?>
<script src="<?= BASE_URL ?>/js/driver-trips.js?v=<?= (int)filemtime(ROOT_PATH.'/js/driver-trips.js') ?>"></script>
<?php require ROOT_PATH.'/includes/footer.php'; ?>
