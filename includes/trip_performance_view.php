<?php
// Included only by the existing Trip Performance page.
require_once __DIR__.'/trip_performance_presentation.php';
$isDriver=has_role('driver');$isDispatcher=has_role('dispatcher');$isReviewer=performance_reviewer($current_user);
$tripList=$pdo->prepare("SELECT t.*,d.name AS driver_name,r.cargo_type,r.status AS reservation_status,e.status AS evaluation_status,EXISTS(SELECT 1 FROM reservation_events ev WHERE ev.reservation_id=r.id AND ev.status='Verified Completed') AS delivery_verified FROM trips t JOIN reservations r ON r.id=t.reservation_id LEFT JOIN drivers d ON d.id=t.driver_id LEFT JOIN trip_performance_evaluations e ON e.trip_id=t.id WHERE r.request_kind='Cargo'".($isDriver?' AND d.user_id=?':'')." ORDER BY COALESCE(t.actual_arrival,t.scheduled_departure,t.created_at) DESC,t.id");
$tripList->execute($isDriver?[$current_user['id']]:[]);$cargoTrips=$tripList->fetchAll();
$selectedId=trim((string)($_GET['trip']??''));$selectedTrip=null;$performanceError=null;
if($selectedId!==''){try{$selectedTrip=performance_trip($pdo,$selectedId,$current_user);}catch(RuntimeException $e){$performanceError=$e->getMessage();}}
$configWeights=performance_config($pdo);
function performance_display_date($value): string {
 if(!$value)return 'Not recorded';
 try{return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone(company_timezone()))->format('M j, Y · g:i A');}catch(Exception $e){return (string)$value;}
}
function performance_form_start(string $operation,string $tripId): void { ?>
 <form method="post" action="<?= BASE_URL ?>/actions/trip-performance.php">
 <input type="hidden" name="csrf" value="<?= e($_SESSION['trip_performance_csrf']) ?>">
 <input type="hidden" name="trip_id" value="<?= e($tripId) ?>">
 <input type="hidden" name="operation" value="<?= e($operation) ?>">
<?php }
?>
<div class="tc-card p-3 mb-4">
 <h4 class="fw-bold fs-6">Trip Performance Evaluation Matrix</h4>
 <p class="text-muted-custom small mb-2">Current evaluation categories and maximum scores. Open a trip record to view or evaluate its evidence. Previously saved evaluations retain their original scoring.</p>
 <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Criterion</th><th>Maximum Score</th></tr></thead><tbody>
 <?php foreach(PERFORMANCE_CRITERIA as $key=>$label): ?><tr><td><?= e($label) ?></td><td><?= (int)$configWeights[$key] ?>%</td></tr><?php endforeach; ?>
 </tbody></table></div>
</div>
<div class="tc-card p-3 mb-4">
 <h4 class="fw-bold fs-6">Trip Performance Records</h4>
 <p class="text-muted-custom small">Review cargo delivery evidence, evaluations and approvals.</p>
 <?php
  $totalRecords=count($cargoTrips);
  $perPage=10;
  $totalPages=max(1,(int)ceil($totalRecords/$perPage));
  $currentPage=max(1,min($totalPages,(int)($_GET['page']??1)));
  $offset=($currentPage-1)*$perPage;
  $pagedTrips=array_slice($cargoTrips,$offset,$perPage);
  $eligibleCount=0;
  foreach($cargoTrips as $r){if(performance_delivery_verified($r)&&!$r['evaluation_status'])$eligibleCount++;}
 ?>
 <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Trip ID</th><th>Driver</th><th>Delivery Status</th><th>Evaluation Status</th><th>Actions</th></tr></thead><tbody>
 <?php if(!$cargoTrips): ?><tr><td colspan="5" class="text-center text-muted-custom py-4">No cargo trip records available. Evaluations become available after delivery is verified completed.</td></tr><?php endif; ?>
 <?php foreach($pagedTrips as $record):
  $action=performance_record_action($record,$current_user);
  $deliveryStatus=$record['status']==='Completed'?($record['current_step']==='Verified Completed'?'Verified Completed':'Delivered'):$record['status'];
 ?>
 <tr><td class="fw-semibold text-nowrap"><?= e($record['id']) ?></td><td><?= e($record['driver_name']?:'Unassigned') ?></td><td><?= e($deliveryStatus) ?></td><td><?= e($record['evaluation_status']?:'Not Evaluated') ?></td><td><a class="tc-btn tc-btn-secondary tc-btn-sm text-nowrap" href="?page=<?= $currentPage ?>&trip=<?= rawurlencode($record['id']) ?>" aria-haspopup="dialog"><?= e($action['label']) ?></a></td></tr>
 <?php endforeach; ?></tbody></table></div>
 <?php if($totalRecords>0): ?>
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
  <span class="small text-muted-custom">Showing <?= $offset+1 ?>–<?= min($offset+$perPage,$totalRecords) ?> of <?= $totalRecords ?> records</span>
  <?php if($totalPages>1): ?>
  <nav aria-label="Trip Performance Records pages">
   <ul class="pagination pagination-sm mb-0">
    <li class="page-item <?= $currentPage<=1?'disabled':'' ?>"><a class="page-link" href="?page=<?= max(1,$currentPage-1) ?>" aria-label="Previous page">&lsaquo;</a></li>
    <?php for($p=1;$p<=$totalPages;$p++): ?>
    <li class="page-item <?= $p===$currentPage?'active':'' ?>"><a class="page-link" href="?page=<?= $p ?>"<?= $p===$currentPage?' aria-current="page"':'' ?>><?= $p ?></a></li>
    <?php endfor; ?>
    <li class="page-item <?= $currentPage>=$totalPages?'disabled':'' ?>"><a class="page-link" href="?page=<?= min($totalPages,$currentPage+1) ?>" aria-label="Next page">&rsaquo;</a></li>
   </ul>
  </nav>
  <?php endif; ?>
 </div>
 <?php endif; ?>
 <?php if($cargoTrips&&!$eligibleCount): ?><p class="small text-muted-custom mt-2 mb-0">No verified completed cargo trips are awaiting an initial evaluation.</p><?php endif; ?>
 <?php if($performanceError): ?><p class="text-danger"><?= e($performanceError) ?></p><?php endif; ?>
 </div>
 <?php if($selectedTrip):
  $q=$pdo->prepare('SELECT * FROM trip_performance_evaluations WHERE trip_id=?');$q->execute([$selectedId]);$evaluation=$q->fetch();
  $weights=$evaluation?json_decode($evaluation['weights'],true):$configWeights;$scores=$evaluation?json_decode($evaluation['scores'],true):[];
  $timing=performance_timing($selectedTrip);$evidence=performance_evidence($pdo,$selectedId);$sources=performance_sources($pdo,$selectedTrip);
  $uploadedEvidence=array_values(array_filter($evidence,fn($item)=>!empty($item['stored_filename'])));
  $fuelReadiness=performance_fuel_readiness($selectedTrip,$sources);
  $fuelExcludable=performance_fuel_excludable($pdo,$selectedTrip);
  $editable=performance_delivery_verified($selectedTrip)&&(!$evaluation||$evaluation['status']!=='Finalized')&&($isDispatcher||($isReviewer&&$evaluation&&$evaluation['status']==='Submitted'));
 ?>
 <div id="modal-trip-performance" class="tc-modal-backdrop show" role="dialog" aria-modal="true" aria-labelledby="trip-performance-modal-title" data-trip-id="<?= e($selectedId) ?>" data-evaluation-actor="<?= e($current_user['id'].':'.$current_user['role_code']) ?>">
 <div class="tc-modal tc-modal-xl">
 <div class="tc-card-header"><h4 class="mb-0 fw-bold fs-6" id="trip-performance-modal-title"><?= e($selectedId) ?> · <?= $editable?($isReviewer?'Review Evaluation':'Trip Evaluation'):($evaluation?'View Evaluation':'Trip Evidence') ?></h4><button type="button" class="btn-close" data-performance-close aria-label="Close evaluation"></button></div>
 <div class="tc-card-body performance-modal-body">
 <?php if(preg_match('/DEVELOPMENT TEST|DEVELOPMENT SIMULATION/i',$selectedTrip['cargo_type'].' '.($selectedTrip['completion_notes']??''))): ?><div class="small text-muted-custom mb-2"><span class="badge bg-secondary-subtle text-secondary me-1">Test</span> Simulated evaluation · not an actual driver assessment.</div><?php endif; ?>
 <div class="border rounded p-3 mb-3 performance-trip-summary">
  <div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e($selectedId.' · '.cargo_display_name($selectedTrip).' · '.$selectedTrip['cargo_weight_kg'].' kg') ?></strong><span class="badge bg-primary-subtle text-primary"><?= e($evaluation['status']??'Not Evaluated') ?></span></div>
  <p class="small mt-2 mb-1">Driver: <?= e($selectedTrip['driver_name']?:'Unassigned') ?> · Vehicle: <?= e($selectedTrip['vehicle_id']?:'Unassigned') ?> · Trip status: <?= e($selectedTrip['status']) ?></p>
  <div class="row g-2 small mt-1">
   <div class="col-md-4"><strong>Scheduled Delivery:</strong> <?= e($timing['scheduled_arrival']?:'Not recorded') ?></div>
   <div class="col-md-4"><strong>Actual Arrival:</strong> <?= e($timing['actual_arrival']?:'Not recorded') ?></div>
   <div class="col-md-4"><strong>Delivery Variance:</strong> <?= $timing['variance_minutes']===null?'Not Evaluated':e(($timing['variance_minutes']>0?'+':'').$timing['variance_minutes'].' min') ?></div>
   <div class="performance-overall"><strong>Overall Score:</strong> <?= !$evaluation||$evaluation['overall_score']===null?'Not Evaluated':e($evaluation['overall_score'].' / 100') ?> <?= $evaluation&&$evaluation['status']!=='Finalized'?'(provisional)':'' ?></div>
  </div>
  <details class="small text-muted-custom mt-2 mb-2"><summary>Timing and GPS information</summary><div class="mt-1">Arrival source: <?= e($timing['actual_source']) ?>. Confirm that this represents delivery arrival. Route estimates are predictions.</div><div>Observed GPS coordinates are not retained by the current tracker. Planned destination coordinates do not establish arrival.</div></details>
  <?php if($evaluation): ?><details class="small mt-2"><summary>Saved Timing and Approval</summary><?php performance_render_facts(performance_display_facts($evaluation['timing_snapshot'])); ?>Submitted: <?= e($evaluation['submitted_at']??'Not submitted') ?> · Finalized: <?= e($evaluation['finalized_at']??'Not finalized') ?></details><?php endif; ?>
 </div>
 <?php require __DIR__.'/trip_performance_workspace.php'; ?>
 <?php if($evaluation):
 $q=$pdo->prepare('SELECT p.*,u.name AS driver_account FROM trip_performance_disputes p JOIN users u ON u.id=p.driver_user_id WHERE evaluation_id=? ORDER BY id DESC');$q->execute([$evaluation['id']]);$disputes=$q->fetchAll();$openDispute=false;
 ?>
 <h5 class="fs-6 fw-bold mt-4">Driver Disputes</h5>
 <?php foreach($disputes as $dispute):$openDispute=$openDispute||$dispute['status']==='Open'; ?>
 <div class="border rounded p-2 mb-2 small"><strong><?= e($dispute['status'].' · '.$dispute['created_at']) ?></strong><div><?= e($dispute['reason']) ?></div><div>Evidence: <?= e(implode(', ',array_map(fn($id)=>'#'.$id,json_decode($dispute['evidence_ids'],true)))) ?></div>
 <?php if($dispute['status']==='Open'&&$isReviewer): performance_form_start('resolve',$selectedId); ?><input type="hidden" name="dispute_id" value="<?= (int)$dispute['id'] ?>"><label class="d-block">Decision<select class="form-select form-select-sm" name="decision"><option>Upheld</option><option>Returned for Review</option></select></label><p class="text-muted-custom small">Upheld keeps the evaluation. Returned for Review reopens the same evaluation and retains its previous final approval in the audit trail.</p><label class="d-block">Resolution<textarea class="form-control form-control-sm" name="resolution" maxlength="2000" required></textarea></label><button class="tc-btn tc-btn-secondary tc-btn-sm mt-1">Resolve Dispute</button></form><?php elseif($dispute['resolution']): ?><div><?= e($dispute['resolution'].' · '.$dispute['resolved_at']) ?></div><?php endif; ?></div>
 <?php endforeach; ?>
 <?php if(!$disputes): ?><p class="text-muted-custom small">No disputes submitted.</p><?php endif; ?>
 <?php if($isDriver&&!$openDispute): performance_form_start('dispute',$selectedId); ?><label class="d-block">Dispute Reason<textarea class="form-control" name="reason" required maxlength="2000"></textarea></label><fieldset class="mt-2"><legend class="fs-6">Supporting Evidence (optional)</legend><?php foreach($evidence as $item): ?><label class="d-block small"><input type="checkbox" name="evidence_ids[]" value="<?= (int)$item['id'] ?>"> #<?= (int)$item['id'] ?> <?= e($item['description']) ?></label><?php endforeach; ?></fieldset><button class="tc-btn tc-btn-secondary tc-btn-sm mt-2">Submit Dispute</button></form><?php endif; ?>
 <?php endif; ?>
 <details class="mt-3 performance-section performance-audit"><summary class="text-primary">Evaluation Audit Trail</summary>
 <?php $q=$pdo->prepare("SELECT action,actor_name,actor_role,created_at,old_values,new_values FROM audit_logs WHERE entity_type='trip_performance' AND (new_values->>'trip_id'=? OR (entity_id=? AND action IN ('Evaluation Submitted','Evaluation Adjusted','Evaluation Finalized','Evaluation Disputed','Dispute Resolved'))) ORDER BY id DESC");$q->execute([$selectedId,(string)($evaluation['id']??0)]);$history=$q->fetchAll(); ?>
 <?php if(!$history): ?><p class="small text-muted-custom">No evaluation changes recorded.</p><?php endif; ?>
 <?php foreach($history as $event): ?><details class="small border-bottom p-2"><summary><?= e($event['action'].' · '.$event['actor_name'].' · '.$event['actor_role'].' · '.$event['created_at']) ?></summary><div class="performance-audit-change"><h6>Previous record</h6><?php performance_render_facts(performance_display_facts($event['old_values'])); ?><h6>Updated record</h6><?php performance_render_facts(performance_display_facts($event['new_values'])); ?></div></details><?php endforeach; ?>
 </details>
 </div><div class="tc-card-footer text-end"><button class="tc-btn tc-btn-secondary" type="button" data-performance-close>Close</button></div>
 </div></div>
 <?php endif; ?>
