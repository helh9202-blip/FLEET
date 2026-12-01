<?php
require_once dirname(__DIR__,2).'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/driver_requests.php';
require_login();require_permission('drivers.view');
if(!driver_requests_allowed($current_user)){http_response_code(403);exit('Forbidden');}
$pdo=db();$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);$selected=null;$events=[];
if($id){$q=$pdo->prepare('SELECT r.*,u.name AS requester_name,h.name AS handoff_name FROM driver_requests r JOIN users u ON u.id=r.requested_by LEFT JOIN users h ON h.id=r.handoff_by WHERE r.id=?');$q->execute([$id]);$selected=$q->fetch();if(!$selected){http_response_code(404);exit('Request not found.');}$q=$pdo->prepare('SELECT e.*,u.name AS actor_name FROM driver_request_events e JOIN users u ON u.id=e.actor_id WHERE request_id=? ORDER BY e.id');$q->execute([$id]);$events=$q->fetchAll();}
if(isset($_GET['print'])){
    if(!$selected){http_response_code(404);exit('Select a saved request to print.');}
    header('Cache-Control: private, no-store');
    require ROOT_PATH.'/includes/driver-request-document.php';return;
}
$requests=$pdo->query('SELECT r.*,u.name AS requester_name FROM driver_requests r JOIN users u ON u.id=r.requested_by ORDER BY r.id DESC')->fetchAll();
$drOpen=isset($_GET['edit']);$drInput=[];
if($drOpen&&$selected&&$selected['status']==='Draft')$drInput=json_decode($selected['requirements'],true)+['id'=>$selected['id'],'revision'=>$selected['revision']];
if($drOpen&&!empty($_SESSION['driver_request_input'])){$drInput=$_SESSION['driver_request_input'];unset($_SESSION['driver_request_input']);}
$drCsrf=$_SESSION['driver_request_csrf']??=bin2hex(random_bytes(32));
$active_page='drivers';$body_class='driver-trip-monitoring-module driver-performance-page';$page_title='Driver Requests';
require ROOT_PATH.'/includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/css/driver-requests.css?v=<?= filemtime(ROOT_PATH.'/css/driver-requests.css') ?>">
<div class="dr-no-print">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3"><div><h1>Driver Requests</h1><p class="text-muted-custom mb-0">Prepare and track staffing requests for HR 1.</p></div><a href="<?= BASE_URL ?>/modules/driver-trip-performance/driver-requests.php?edit=1" class="tc-btn tc-btn-primary"><i class="bi bi-plus-lg"></i> Request Driver</a></div>
 <nav class="dr-tabs" aria-label="Driver records"><a href="<?= BASE_URL ?>/modules/driver-trip-performance/driver-performance.php">Drivers</a><a aria-current="page" href="<?= BASE_URL ?>/modules/driver-trip-performance/driver-requests.php">Driver Requests</a></nav>
 <div class="dr-notice mb-3">Requests are stored locally. Print or save a PDF and send it to HR 1 manually. “Manually Submitted” records your handoff; it does not confirm HR receipt or approval.</div>
 <div class="tc-card dr-history"><div class="tc-table-container"><table class="tc-table"><thead><tr><th>Request</th><th>Requirements</th><th>Needed by</th><th>Requested by</th><th>Status</th><th>Action</th></tr></thead><tbody>
 <?php foreach($requests as $r): $requirements=json_decode($r['requirements'],true); ?><tr><td><strong><?= e(driver_request_reference($r)) ?></strong><small><?= e(date('M d, Y',strtotime($r['created_at']))) ?></small></td><td><?= e((string)($requirements['driver_count']??'—')) ?> driver(s)<small><?= e($requirements['vehicle_type']??'Not specified') ?> · <?= e($requirements['priority']??'Normal') ?></small></td><td><?= e($requirements['needed_by']?:'Not specified') ?></td><td><?= e($r['requester_name']) ?></td><td><span class="dr-status"><?= e($r['status']) ?></span></td><td><a class="tc-btn tc-btn-secondary tc-btn-sm" href="?id=<?= (int)$r['id'] ?>">View Request</a></td></tr><?php endforeach; ?>
 <?php if(!$requests): ?><tr><td colspan="6" class="text-center py-5 text-muted-custom">No driver requests yet. Create a request to specify what you need from HR 1.</td></tr><?php endif; ?>
 </tbody></table></div></div>
</div>
<?php if($selected): $requirements=json_decode($selected['requirements'],true); ?>
<section class="tc-card dr-detail" aria-labelledby="dr-detail-title">
 <div class="dr-detail-head"><div><h2 id="dr-detail-title" class="fs-4 mb-1"><?= e(driver_request_reference($selected)) ?></h2><span class="dr-status"><?= e($selected['status']) ?></span></div><div class="d-flex gap-2 dr-no-print"><?php if($selected['status']==='Draft'): ?><a class="tc-btn tc-btn-secondary" href="?id=<?= (int)$selected['id'] ?>&edit=1">Edit Draft</a><?php endif; ?><a class="tc-btn tc-btn-secondary" href="?id=<?= (int)$selected['id'] ?>&amp;print=1"><i class="bi bi-printer"></i> Print / Save PDF</a></div></div>
 <p class="mt-3 mb-0">Driver staffing request · Recipient: <strong>HR 1</strong></p>
 <dl class="dr-details-grid">
 <?php foreach(['driver_count'=>'Number of drivers','needed_by'=>'Needed by','assignment_type'=>'Assignment type','priority'=>'Priority','vehicle_type'=>'Vehicle type','experience'=>'Experience','reason'=>'Reason for request','license_requirements'=>'License requirements','preferred_skills'=>'Preferred skills','other_documents'=>'Other document requirements'] as $key=>$label): ?><div><dt><?= e($label) ?></dt><dd><?= e((string)($requirements[$key]??'')?:'Not specified') ?></dd></div><?php endforeach; ?>
 <div><dt>Required documents</dt><dd><?= e(implode("\n",$requirements['documents']??[])?:'Not specified') ?></dd></div><div><dt>Requested by</dt><dd><?= e($selected['requester_name']) ?> · <?= e(date('M d, Y g:i A',strtotime($selected['created_at']))) ?></dd></div>
 </dl>
 <?php if($selected['handoff_at']): ?><div class="dr-notice">Manual submission recorded by <?= e($selected['handoff_name']) ?> on <?= e(date('M d, Y g:i A',strtotime($selected['handoff_at']))) ?>.<br><?= e($selected['handoff_reference']) ?></div><?php else: ?><div class="dr-notice">This request has not been recorded as handed to HR 1. No electronic transmission has occurred.</div><?php endif; ?>
 <?php if($selected['status']==='Pending HR Submission'): ?><form class="dr-handoff dr-no-print" method="post" action="<?= BASE_URL ?>/actions/driver-request.php"><input type="hidden" name="csrf" value="<?= e($drCsrf) ?>"><input type="hidden" name="id" value="<?= (int)$selected['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$selected['revision'] ?>"><input type="hidden" name="intent" value="handoff"><label>Manual handoff details <input class="form-control" name="handoff_reference" maxlength="250" required placeholder="e.g. Printed copy delivered to HR 1, received by…"></label><button class="tc-btn tc-btn-primary">Mark Manually Submitted</button></form><?php endif; ?>
 <div class="dr-no-print"><h3 class="fs-6 mt-4">Request History</h3><ol class="dr-events"><?php foreach($events as $event): ?><li><strong><?= e($event['status']) ?></strong> — <?= e($event['note']) ?><small><?= e($event['actor_name']) ?> · <?= e(date('M d, Y g:i A',strtotime($event['created_at']))) ?></small></li><?php endforeach; ?></ol></div>
</section>
<?php endif; ?>
<?php require ROOT_PATH.'/includes/driver-request-form.php';require ROOT_PATH.'/includes/footer.php'; ?>
