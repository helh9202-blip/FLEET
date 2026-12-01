<?php // Evidence workspace and versioned questionnaire, inside the existing trip modal. ?>
<section class="performance-section performance-evidence-section">
 <h5 class="performance-section-title">1. Trip Evidence</h5>
 <p class="small text-muted-custom">Upload supporting evidence, review its contents, then verify it before using it to support an answer. One file may support several questions.</p>
 <?php if($isDispatcher||$isDriver): ?>
 <form class="performance-upload-form" method="post" enctype="multipart/form-data" action="<?= BASE_URL ?>/actions/trip-performance.php" data-upload-limit="<?= PERFORMANCE_UPLOAD_LIMIT-count($uploadedEvidence) ?>">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['trip_performance_csrf']) ?>"><input type="hidden" name="trip_id" value="<?= e($selectedId) ?>"><input type="hidden" name="operation" value="add_evidence"><input type="hidden" name="source" value="upload">
  <div class="performance-upload-top"><div class="performance-upload-dropzone">
   <i class="bi bi-file-earmark-arrow-up" aria-hidden="true"></i>
   <strong>Upload Supporting Document / Image</strong>
   <span>Choose files or drag them here</span>
   <label class="tc-btn tc-btn-secondary">Choose Files<input type="file" class="performance-file-input" name="evidence_files[]" accept=".pdf,.jpg,.jpeg,.png" multiple <?= count($uploadedEvidence)>=PERFORMANCE_UPLOAD_LIMIT?'disabled':'' ?>></label>
   <small>PDF, JPG or PNG · Maximum 5 MB per file · Up to <?= PERFORMANCE_UPLOAD_LIMIT ?> files per trip</small>
   <small><?= count($uploadedEvidence) ?> of <?= PERFORMANCE_UPLOAD_LIMIT ?> upload slots used. Choose supported questions separately for each file.</small>
  </div>
  <?php if($uploadedEvidence): $recentUpload=$uploadedEvidence[count($uploadedEvidence)-1];$recentPreview=BASE_URL.'/actions/trip-performance-evidence.php?id='.(int)$recentUpload['id'].'&preview=1'; ?>
  <div class="performance-upload-existing"><div class="performance-file-preview">
   <?php if(str_starts_with($recentUpload['mime_type'],'image/')): ?><img src="<?= e($recentPreview) ?>" alt="Preview of <?= e($recentUpload['original_filename']) ?>"><?php else: ?><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><?php endif; ?>
   <div><strong class="performance-file-name"><?= e($recentUpload['original_filename']) ?></strong><small class="d-block text-muted-custom"><?= number_format((int)$recentUpload['file_size']/1024,1) ?> KB</small><span class="performance-status <?= $recentUpload['verified_at']?'verified':'pending' ?>"><?= $recentUpload['verified_at']?'Verified':'Pending Verification' ?></span><div class="mt-2"><a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= e($recentPreview) ?>" target="_blank" rel="noopener">Preview File</a></div></div>
  </div><div class="small mt-3 fw-semibold">Supports these questions</div><div class="performance-upload-criteria mt-2"><?php foreach(json_decode($recentUpload['criteria'],true) as $criterion): ?><span class="small"><i class="bi bi-check-square-fill text-primary" aria-hidden="true"></i> <?= e(PERFORMANCE_CRITERIA[$criterion]??$criterion) ?></span><?php endforeach; ?></div><p class="small text-muted-custom mt-3 mb-0">Review and verify each file separately in Linked Trip Evidence below.</p></div>
  <?php endif; ?></div>
  <div class="performance-upload-message small" role="status" aria-live="polite"></div>
  <div class="performance-selected-files"></div>
  <button class="tc-btn tc-btn-primary mt-2" type="submit" data-upload-submit hidden>Upload Evidence</button>
 </form>
 <template id="performance-upload-template">
  <article class="performance-upload-card">
   <div class="performance-upload-heading"><div class="performance-file-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></div><div><strong data-file-name></strong><div class="small text-muted-custom" data-file-size></div><span class="performance-status pending">Not uploaded yet</span></div></div>
   <label class="d-block mt-2 small">What does this file establish?<input class="form-control form-control-sm" data-field="description" required maxlength="2000"></label>
   <input type="hidden" data-field="kind" value="Supporting Document">
   <fieldset class="mt-2"><legend class="fs-6">Supports these questions</legend><div class="performance-upload-criteria">
    <?php foreach(PERFORMANCE_CRITERIA as $key=>$label): ?><label><input type="checkbox" data-field="criteria" value="<?= e($key) ?>"> <?= e($label) ?></label><?php endforeach; ?>
   </div></fieldset>
   <label class="small mt-2"><input type="checkbox" data-field="includes_pod" value="1"> Contains Proof of Delivery (POD) / signed delivery receipt</label>
  </article>
 </template>
 <p class="performance-evidence-warning small mt-2"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Uploading a file does not verify it. Each file requires separate review.</p>
 <?php endif; ?>
 <h6 class="fw-bold mt-3">Linked Trip Evidence</h6>
 <div class="table-responsive"><table class="table table-sm align-middle performance-evidence-table"><thead><tr><th>Record / Supporting Questions</th><th>Preview &amp; Notes</th><th>Verification</th></tr></thead><tbody>
 <?php if(!$evidence): ?><tr><td colspan="3" class="text-muted-custom">No evidence linked. Add a file or link an existing record.</td></tr><?php endif; ?>
 <?php foreach($evidence as $item): ?>
 <tr><td><strong>#<?= (int)$item['id'] ?> <?= e($item['kind']) ?></strong><div class="small text-muted-custom"><?= e(implode(', ',array_map(fn($k)=>PERFORMANCE_CRITERIA[$k]??$k,json_decode($item['criteria'],true)))) ?></div>
 <?php if(!empty(json_decode($item['snapshot'],true)['includes_pod'])||$item['kind']==='POD'): ?><span class="performance-status">Includes POD</span><?php endif; ?></td>
 <td>
 <?php if($item['stored_filename']): $preview=BASE_URL.'/actions/trip-performance-evidence.php?id='.(int)$item['id'].'&preview=1'; ?>
 <div class="performance-file-preview"><?php if(str_starts_with($item['mime_type'],'image/')): ?><a href="<?= e($preview) ?>" target="_blank" rel="noopener"><img src="<?= e($preview) ?>" alt="Preview of <?= e($item['original_filename']) ?>" loading="lazy"></a><?php else: ?><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><?php endif; ?><div><strong class="small performance-file-name"><?= e($item['original_filename']) ?></strong><small class="d-block text-muted-custom"><?= e(strtoupper(pathinfo($item['stored_filename'],PATHINFO_EXTENSION))) ?> · <?= number_format((int)$item['file_size']/1024,1) ?> KB</small><a class="small" href="<?= e($preview) ?>" target="_blank" rel="noopener">Preview</a> · <a class="small" href="<?= BASE_URL ?>/actions/trip-performance-evidence.php?id=<?= (int)$item['id'] ?>">Download</a></div></div>
 <?php endif; ?>
 <details class="small mt-1"><summary>Record notes</summary><p><?= e($item['description']) ?></p><?php if(!$item['stored_filename'])performance_render_facts(performance_display_facts($item['snapshot'])); ?></details>
 <?php if($item['stored_filename']&&($isDispatcher||has_role('fleet_admin')||($isDriver&&(int)$item['added_by']===(int)$current_user['id']&&!$item['verified_at']))&&(!$evaluation||$evaluation['status']!=='Finalized')): performance_form_start('remove_upload',$selectedId); ?><input type="hidden" name="evidence_id" value="<?= (int)$item['id'] ?>"><button class="tc-btn tc-btn-secondary tc-btn-sm mt-1">Remove File</button></form><?php endif; ?>
 </td><td>
 <?php if($item['verified_at']): ?><span class="performance-status verified">Verified</span><div class="small"><?= e($item['verifier_name']) ?></div><div class="small text-muted-custom"><?= e(performance_display_date($item['verified_at'])) ?></div><details class="small"><summary>Verification notes</summary><?= e($item['verification_notes']) ?></details>
 <?php else: ?><span class="performance-status pending">Pending Verification</span>
 <?php if($isDispatcher): performance_form_start('verify_evidence',$selectedId); ?><input type="hidden" name="evidence_id" value="<?= (int)$item['id'] ?>"><label class="small d-block mt-1">Verification notes<textarea class="form-control form-control-sm" name="verification_notes" required maxlength="2000" rows="2"></textarea></label><button class="tc-btn tc-btn-primary tc-btn-sm mt-1">Verify Evidence</button></form><?php else: ?><p class="small">Awaiting Dispatcher review.</p><?php endif; ?>
 <?php endif; ?></td></tr>
 <?php endforeach; ?></tbody></table></div>
 <p class="small text-muted-custom mb-0">Pending files cannot be selected as verified evidence. A fuel purchase alone does not establish fuel consumption.</p>
 <?php if($isDispatcher&&$sources): ?><details class="mt-3"><summary class="text-primary">Link Existing Trip Record</summary><?php performance_form_start('add_evidence',$selectedId); ?>
 <div class="row g-2 mt-1"><label class="col-md-6">Existing Record<select class="form-select form-select-sm" name="source" required><?php foreach($sources as $key=>$source): ?><option value="<?= e($key) ?>"><?= e($source['kind'].' · '.$source['source_table'].' #'.$source['source_id']) ?></option><?php endforeach; ?></select></label><label class="col-md-6">Evidence Description<input class="form-control form-control-sm" name="description" required maxlength="2000"></label></div><button class="tc-btn tc-btn-secondary tc-btn-sm mt-2">Link Record</button></form></details><?php endif; ?>
</section>
<section class="performance-section performance-matrix-section">
 <h5 class="performance-section-title">2. Performance Questions <small>Total maximum: <?= array_sum($weights) ?>%</small></h5>
 <p class="small text-muted-custom">Select one answer per question using verified evidence. Each answer shows its earned score. Unsupported or unanswered questions remain Not Evaluated.</p>
 <?php if($fuelExcludable): ?><div class="small alert alert-info">Fuel Efficiency is excluded because no fuel consumption record exists. The remaining <?= array_sum($weights)-$weights['fuel'] ?>% is normalized to 100%. No fuel score is invented.</div><?php endif; ?>
 <?php if($editable): ?><form id="performance-evaluation-form" data-delivery-variance="<?= e($timing['variance_minutes']??'') ?>" data-distance-km="<?= e($selectedTrip['distance_km']??'') ?>" method="post" action="<?= BASE_URL ?>/actions/trip-performance.php">
 <input type="hidden" name="csrf" value="<?= e($_SESSION['trip_performance_csrf']) ?>"><input type="hidden" name="trip_id" value="<?= e($selectedId) ?>"><input type="hidden" name="revision" value="<?= (int)($evaluation['revision']??0) ?>"><input type="hidden" name="questionnaire_version" value="1">
 <?php endif; ?>
 <div class="performance-question-grid">
 <?php foreach(PERFORMANCE_CRITERIA as $key=>$label): $row=$scores[$key]??[];$excluded=$key==='fuel'&&($editable?$fuelExcludable:($row['status']??'')==='excluded');$hasLegacy=isset($row['score'])&&!isset($row['answer']);$answer=$row['answer']??($hasLegacy?'legacy':'not_evaluated'); ?>
 <article class="performance-question" data-criterion="<?= e($key) ?>" data-criterion-label="<?= e($label) ?>" data-legacy-outcome="<?= e($row['delivery_outcome']??'') ?>" data-weight="<?= (int)$weights[$key] ?>" data-excluded-criterion="<?= $excluded?'true':'false' ?>">
  <header><h6><?= e($label) ?></h6><span>Maximum: <?= (int)$weights[$key] ?>%</span></header>
  <div class="performance-question-content"><fieldset <?= !$editable||$excluded?'disabled':'' ?>><legend><?= e(PERFORMANCE_QUESTIONS[$key]['question']) ?></legend>
  <?php $options=PERFORMANCE_QUESTIONS[$key]['options']+['not_evaluated'=>'Insufficient evidence'];if($hasLegacy)$options=['legacy'=>'Retain previously saved rating ('.$row['score'].' / 100)']+$options;
  foreach($options as $value=>$text): $percent=$value==='legacy'?(float)$row['score']:performance_answer_score($key,(string)$value); ?>
  <label class="performance-answer"><input type="radio" name="scores[<?= e($key) ?>][answer]" value="<?= e($value) ?>" data-score="<?= $percent===null?'':e($percent) ?>" <?= (string)$answer===(string)$value?'checked':'' ?>><span><?= e($text) ?></span><strong><?= $percent===null?($value==='review'?'Needs review':'Not Evaluated'):e(rtrim(rtrim(number_format($percent*$weights[$key]/100,2,'.',''),'0'),'.')).'%' ?></strong></label>
  <?php endforeach; ?></fieldset>
  <?php if($excluded): ?><p class="small text-muted-custom">Excluded — no recorded fuel consumption.</p><?php endif; ?>
  <?php if($key==='on_time'): ?><p class="small text-muted-custom">Delay bands use verified arrival time. External delays require review and cannot reduce the driver’s score.</p><?php endif; ?>
  <?php if($key==='fuel'&&!$excluded): ?><div class="performance-fuel-measurement"><label>Approved target (L)<input aria-label="Approved fuel target in liters" type="number" min="0.001" max="100000" step="any" class="form-control form-control-sm" name="scores[fuel][target_liters]" value="<?= e($row['target_liters']??'') ?>" <?= !$editable?'disabled':'' ?>></label><label>Actual consumed (L)<input aria-label="Actual fuel consumed in liters" type="number" min="0.001" max="100000" step="any" class="form-control form-control-sm" name="scores[fuel][actual_liters]" value="<?= e($row['actual_liters']??'') ?>" <?= !$editable?'disabled':'' ?>></label></div><p class="small text-muted-custom">Enter documented consumption, not purchased liters. Review load, route and traffic before attributing excess consumption.</p><?php endif; ?>
  <fieldset class="performance-question-evidence"><legend>Verified evidence</legend>
  <?php $matches=0;foreach($evidence as $item): if(!in_array($key,json_decode($item['criteria'],true),true))continue;$matches++; ?>
  <label class="small d-block <?= !$item['verified_at']?'text-muted-custom':'' ?>"><input type="checkbox" name="scores[<?= e($key) ?>][evidence_ids][]" value="<?= (int)$item['id'] ?>" data-evidence-kind="<?= e($item['kind']) ?>" data-source-table="<?= e($item['source_table']??'') ?>" data-includes-pod="<?= !empty(json_decode($item['snapshot'],true)['includes_pod'])?'1':'0' ?>" <?= in_array((int)$item['id'],array_map('intval',$row['evidence_ids']??[]),true)?'checked':'' ?> <?= !$editable||!$item['verified_at']||$excluded?'disabled':'' ?>> #<?= (int)$item['id'] ?> <?= e($item['original_filename']?:$item['kind']) ?><?= !$item['verified_at']?' · Pending verification':'' ?></label>
  <?php endforeach;if(!$matches): ?><p class="small text-muted-custom mb-0">No evidence linked for this question.</p><?php endif; ?>
  </fieldset>
  <label class="d-block small mt-2">Explanation<?php if($editable): ?><textarea class="form-control form-control-sm" name="scores[<?= e($key) ?>][notes]" maxlength="2000" rows="2" placeholder="Explain the answer and cite its evidence."><?= e($row['notes']??'') ?></textarea><?php else: ?><span class="d-block"><?= e($row['notes']??'Not recorded') ?></span><?php endif; ?></label>
  <?php if(!$editable&&isset($row['score'])): ?><p class="small mt-2 mb-0"><strong>Earned score: <?= number_format($row['score']*$weights[$key]/100,2) ?>%</strong></p><?php endif; ?>
  </div>
 </article><?php endforeach; ?></div>
 <div class="row g-2 mt-3 performance-delay"><div class="col-md-4"><label class="d-block">Delay Responsibility</label><?php if($editable): ?><select class="form-select form-select-sm" name="delay_cause"><?php foreach(['Unknown','External','Driver','None'] as $cause): ?><option <?= ($evaluation['delay_cause']??'Unknown')===$cause?'selected':'' ?>><?= $cause ?></option><?php endforeach; ?></select><?php else: ?><?= e($evaluation['delay_cause']??'Unknown') ?><?php endif; ?></div><div class="col-md-8"><label class="d-block">Delay Explanation</label><?php if($editable): ?><textarea class="form-control form-control-sm" name="delay_notes" maxlength="2000" rows="2"><?= e($evaluation['delay_notes']??'') ?></textarea><?php else: ?><?= e($evaluation['delay_notes']??'Not recorded') ?><?php endif; ?></div></div>
 <label class="d-block mt-3 fw-semibold">Dispatcher Remarks<?php $remarks=$evaluation?json_decode($evaluation['timing_snapshot'],true)['remarks']??'':'';if($editable): ?><textarea class="form-control" name="remarks" maxlength="2000" rows="2" placeholder="Additional remarks, clarifications or follow-up actions."><?= e($remarks) ?></textarea><?php else: ?><span class="d-block small fw-normal"><?= e($remarks?:'Not recorded') ?></span><?php endif; ?></label>
 <div class="performance-result mt-3" aria-live="polite"><div><span><?= $editable?'Provisional overall score':'Overall performance score' ?></span><strong data-performance-total><?= $evaluation&&$evaluation['overall_score']!==null?number_format($evaluation['overall_score'],2).'%':'Not Evaluated' ?></strong><small data-performance-calculation></small></div><div><strong data-performance-progress><?= count(array_filter($scores,fn($r)=>isset($r['score']))) ?> of 6 answered</strong><small><?= !$editable&&$evaluation&&$evaluation['status']==='Finalized'?'Finalized evaluation. Original scores and supporting evidence are preserved.':'Unanswered or unsupported criteria do not count as zero. Final approval requires all applicable criteria.' ?></small></div></div>
 <?php if($editable): ?>
 <?php if($isReviewer): ?><label class="d-block mt-3">Review / Adjustment Reason<textarea class="form-control" name="change_reason" required maxlength="2000"></textarea></label><?php endif; ?>
 <p class="small text-muted-custom mt-2" data-draft-status role="status">Drafts are kept in this browser tab until submitted.</p>
 <div class="performance-submit-actions"><button type="button" class="tc-btn tc-btn-secondary" data-performance-draft>Save Draft</button><?php if($isReviewer): ?><button form="performance-evaluation-form" class="tc-btn tc-btn-secondary" name="operation" value="adjust">Save Review</button><button form="performance-evaluation-form" class="tc-btn tc-btn-primary" name="operation" value="finalize">Approve &amp; Finalize</button><?php else: ?><button form="performance-evaluation-form" class="tc-btn tc-btn-primary" name="operation" value="submit">Submit for Review</button><?php endif; ?></div></form>
 <?php endif; ?>
</section>
