<?php
require_once dirname(__DIR__,2).'/includes/bootstrap.php';
require_login();
if(!has_role('driver')){http_response_code(403);return;}
require_once ROOT_PATH.'/includes/driver_performance_analytics.php';
$analytics=driver_performance_analytics(db(),(int)$current_user['id']);
$results=$analytics['trips'];$approved=$analytics['finalized'];$latest=$analytics['latest'];
$active_page='trip-performance';$page_title='My Trip Performance';
$body_class=trim(($body_class??'').' my-trip-performance-page');
require ROOT_PATH.'/includes/header.php';
?>
<div class="mtp-heading"><h1>My Trip Performance</h1><p>Your finalized trip scores and performance trends.</p></div>
<div class="mtp-charts">
 <section class="tc-card mtp-panel" aria-labelledby="mtp-chart-title">
  <h2 id="mtp-chart-title">Final Score by Trip</h2><p class="mtp-subtitle">Approved final score for each trip.</p>
  <?php if($approved):
   $chartWidth=max(620,count($approved)*96+70);$plotLeft=46;$plotWidth=$chartWidth-64;$plotTop=32;$plotHeight=210;$baseline=$plotTop+$plotHeight;
  ?>
  <div class="mtp-chart-scroll" role="region" aria-label="Final scores by trip; scroll horizontally for more trips" tabindex="0">
   <svg class="mtp-score-chart" viewBox="0 0 <?= $chartWidth ?> 282" style="min-width:<?= count($approved)>6?$chartWidth:0 ?>px" role="img" aria-labelledby="mtp-svg-title mtp-svg-description">
    <title id="mtp-svg-title">Final Score by Trip</title><desc id="mtp-svg-description"><?php foreach($approved as $trip): ?><?= e($trip['id']) ?>: <?= number_format($trip['final_score'],2) ?> out of 100. <?php endforeach; ?></desc>
    <text x="4" y="16" class="mtp-unit">/100</text>
    <?php foreach([0,25,50,75,100] as $tick):$y=$baseline-$plotHeight*$tick/100; ?>
     <line x1="<?= $plotLeft ?>" y1="<?= $y ?>" x2="<?= $chartWidth-18 ?>" y2="<?= $y ?>" class="mtp-gridline"/>
     <text x="<?= $plotLeft-12 ?>" y="<?= $y+4 ?>" text-anchor="end" class="mtp-axis-label"><?= $tick ?></text>
    <?php endforeach; ?>
    <line x1="<?= $plotLeft ?>" y1="<?= $plotTop ?>" x2="<?= $plotLeft ?>" y2="<?= $baseline ?>" class="mtp-axis"/>
    <line x1="<?= $plotLeft ?>" y1="<?= $baseline ?>" x2="<?= $chartWidth-18 ?>" y2="<?= $baseline ?>" class="mtp-axis"/>
    <?php foreach($approved as $index=>$trip):$center=$plotLeft+$plotWidth*($index+0.5)/count($approved);$barWidth=min(48,$plotWidth/count($approved)*0.5);$height=$plotHeight*$trip['final_score']/100;$top=$baseline-$height; ?>
     <g class="mtp-bar" data-trip="<?= e($trip['id']) ?>" data-score="<?= e($trip['final_score']) ?>"><title><?= e($trip['id']) ?>: <?= number_format($trip['final_score'],2) ?> / 100</title>
      <?php if($height>0): ?><path d="M <?= $center-$barWidth/2 ?> <?= $baseline ?> V <?= $top+min(4,$height) ?> Q <?= $center-$barWidth/2 ?> <?= $top ?> <?= $center-$barWidth/2+4 ?> <?= $top ?> H <?= $center+$barWidth/2-4 ?> Q <?= $center+$barWidth/2 ?> <?= $top ?> <?= $center+$barWidth/2 ?> <?= $top+min(4,$height) ?> V <?= $baseline ?> Z"/><?php endif; ?>
      <text x="<?= $center ?>" y="<?= $top-10 ?>" text-anchor="middle" class="mtp-bar-value"><?= number_format($trip['final_score'],2) ?></text>
      <text x="<?= $center ?>" y="<?= $baseline+25 ?>" text-anchor="middle" class="mtp-axis-label"><?= e($trip['id']) ?></text>
     </g>
    <?php endforeach; ?>
   </svg>
  </div>
  <p class="mtp-chart-caption"><?= count($approved) ?> finalized trip<?= count($approved)===1?'':'s' ?> · Only approved scores are shown.</p>
  <?php else: ?><div class="mtp-empty" role="status"><i class="bi bi-bar-chart" aria-hidden="true"></i><strong>No finalized scores yet</strong><span>Your approved trip scores will appear here.</span></div><?php endif; ?>
 </section>
 <section class="tc-card mtp-panel" aria-labelledby="mtp-breakdown-title">
  <h2 id="mtp-breakdown-title">Latest Score Breakdown</h2>
  <?php if($latest):$savedScores=json_decode($latest['final_scores'],true)?:[];$savedWeights=json_decode($latest['saved_weights'],true)?:[];$excludedWeight=0; ?>
   <p class="mtp-subtitle"><?= e($latest['id']) ?> · Finalized</p>
   <dl class="mtp-breakdown">
   <?php foreach(['on_time','completion','safety','documentation','conduct','fuel'] as $key):$row=$savedScores[$key]??[];$excluded=($row['status']??'')==='excluded';$value=$row['score']??null;$hasScore=!$excluded&&is_numeric($value)&&(float)$value>=0&&(float)$value<=100;if($excluded)$excludedWeight+=(float)($savedWeights[$key]??0); ?>
    <div class="mtp-criterion"><dt><?= e(PERFORMANCE_CRITERIA[$key]) ?></dt><dd><span class="mtp-track" aria-hidden="true"><?php if($hasScore): ?><span class="mtp-fill <?= (float)$value===100.0?'is-full':'' ?>" style="width:<?= (float)$value ?>%"></span><?php endif; ?></span><span class="mtp-criterion-value"><?= $hasScore?e(rtrim(rtrim(number_format((float)$value,2,'.',''),'0'),'.')).' / 100':($excluded?'Excluded':'Not evaluated') ?></span></dd></div>
   <?php endforeach; ?>
   </dl>
   <p class="mtp-breakdown-note">Overall: <?= number_format($latest['final_score'],2) ?> / 100. <?php if($excludedWeight>0): ?>Excluded criteria are omitted; the remaining <?= e(array_sum($savedWeights)-$excludedWeight) ?>% is normalized to 100%.<?php else: ?>Uses the scoring weights saved with this evaluation.<?php endif; ?></p>
  <?php else: ?><div class="mtp-empty" role="status"><strong>No finalized breakdown yet</strong><span>Category scores appear after final approval.</span></div><?php endif; ?>
 </section>
</div>
<section class="tc-card mtp-results" aria-labelledby="mtp-results-title">
 <div class="mtp-results-heading"><h2 id="mtp-results-title">Trip Performance Results</h2><p>Final scores appear after approval. Pending results are not included in performance analytics.</p></div>
 <div class="tc-table-container border-0"><table class="tc-table mtp-results-table"><thead><tr><th scope="col">Trip</th><th scope="col">Route</th><th scope="col">Completed</th><th scope="col">Evaluation Status</th><th scope="col">Final Score</th></tr></thead><tbody>
 <?php foreach($results as $trip): ?>
  <tr data-result-trip="<?= e($trip['id']) ?>"><td><strong><?= e($trip['id']) ?></strong><small><?= e($trip['reservation_id']) ?></small><?php if($trip['simulation']): ?><span class="mtp-test-label">Simulation</span><?php endif; ?></td><td><div class="mtp-route"><span>From</span><span><?= e($trip['origin']) ?></span></div><div class="mtp-route"><span>To</span><span><?= e($trip['destination']) ?></span></div></td><td class="mtp-date"><?= $trip['actual_arrival']?e((new DateTimeImmutable($trip['actual_arrival'],new DateTimeZone(company_timezone())))->format('M d, Y')):'Not recorded' ?></td><td><span class="mtp-result-status <?= $trip['result_status']==='Finalized'?'is-final':'is-pending' ?>"><?= e($trip['result_status']) ?></span></td><td><?php if($trip['final_score']!==null): ?><strong class="mtp-final-score"><?= number_format($trip['final_score'],2) ?> / 100</strong><?php else: ?><span>—</span><small>Not finalized</small><?php endif; ?></td></tr>
 <?php endforeach; ?>
 <?php if(!$results): ?><tr><td colspan="5" class="text-center text-muted-custom py-4">No completed cargo trips yet.</td></tr><?php endif; ?>
 </tbody></table></div>
 <div class="mtp-results-footer">Showing <?= count($results) ?> trip<?= count($results)===1?'':'s' ?></div>
</section>
<p class="mtp-footnote">Development simulations are labeled in the table and excluded from the charts. Charts use finalized evaluations from verified deliveries.</p>
<?php require ROOT_PATH.'/includes/footer.php'; ?>
