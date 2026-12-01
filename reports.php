<?php
ini_set('display_errors','0');
require_once __DIR__.'/includes/bootstrap.php';
require_once ROOT_PATH.'/includes/reports.php';
require_once ROOT_PATH.'/includes/reports-ui.php';
reports_require();
$active_page='reports'; $page_title='Fleet Operational Reports'; $error=null;
try { $range=reports_period($_GET); } catch(DomainException $e) { $error=$e->getMessage(); $range=reports_period([]); http_response_code(422); }
$params=array_intersect_key($range,array_flip(['period','from','to']));
reports_ui_assets(); require ROOT_PATH.'/includes/header.php';
?>
<div class="report-page">
<div class="report-intro report-heading"><div><p class="report-breadcrumb">System / Reports</p><h1>Reports</h1><p class="text-muted-custom mb-0">Generate, preview and export your fleet operational reports.</p></div><span class="report-type-count"><?= count(reports_allowed()) ?> report types</span></div>
<?php if($error): ?><p class="text-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php reports_period_form($range); ?>
<div class="report-detail-heading"><div><h2>Available Reports</h2><p class="text-muted-custom small">Choose a report to review its records before exporting.</p></div><span class="text-muted-custom small">PDF · Excel · CSV</span></div>
<div class="report-catalog"><?php foreach(reports_allowed() as $key=>$report): ?><article class="tc-card report-card"><div class="report-card-icon"><i class="bi bi-<?= e($report['icon']) ?>" aria-hidden="true"></i></div><h2><?= e($report['title']) ?></h2><p><?= e($report['description']) ?></p><div class="report-actions"><a class="tc-btn tc-btn-secondary report-generate" href="<?= e(BASE_URL.'/report-preview.php?'.http_build_query(['report'=>$key]+$params)) ?>"><i class="bi bi-eye" aria-hidden="true"></i> Preview Report</a><?php reports_export_menu(['report'=>$key]+$params); ?></div></article><?php endforeach; ?></div>
<p class="report-period-caption">The selected reporting period applies to all reports.</p><div id="report-status" class="report-status" role="status" aria-live="polite" hidden></div></div>
<?php require ROOT_PATH.'/includes/footer.php'; ?>
