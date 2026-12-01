<?php
function reports_export_menu(array $params): void
{
    ?>
    <div class="dropdown report-export"><button type="button" class="tc-btn tc-btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i> Export</button>
    <ul class="dropdown-menu dropdown-menu-end">
    <?php foreach(['xlsx'=>['file-earmark-excel','Excel (.xlsx)'],'pdf'=>['file-earmark-pdf','PDF (.pdf)'],'csv'=>['filetype-csv','CSV (.csv)']] as $format=>$option): ?>
    <li><a class="dropdown-item report-download" href="<?= e(BASE_URL.'/actions/export.php?'.http_build_query($params+['format'=>$format])) ?>"><i class="bi bi-<?= $option[0] ?> me-2" aria-hidden="true"></i><?= $option[1] ?></a></li>
    <?php endforeach; ?></ul></div>
    <?php
}
function reports_ui_assets(): void
{
    global $page_scripts;
    $page_scripts='<script src="'.BASE_URL.'/js/reports.js?v='.filemtime(ROOT_PATH.'/js/reports.js').'"></script>';
}

function reports_period_form(array $range, ?string $type=null): void
{
    ?>
    <section class="tc-card report-period"><h2><?= $type?'Filter Report':'Reporting Period' ?></h2>
    <form method="get" action="<?= e(BASE_URL.($type?'/report-preview.php':'/reports.php')) ?>" class="report-period-form">
    <?php if($type): ?><input type="hidden" name="report" value="<?= e($type) ?>"><?php endif; ?>
    <div class="report-period-choice"><label for="report-period">Reporting period</label><select id="report-period" name="period"><?php foreach(reports_periods() as $key=>$label): ?><option value="<?= e($key) ?>" <?= $range['period']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div id="report-custom" class="report-custom"><div><label for="report-from">From</label><input id="report-from" type="date" name="from" min="2000-01-01" max="2100-12-31" value="<?= e($range['from']) ?>" required></div><div><label for="report-to">To</label><input id="report-to" type="date" name="to" min="2000-01-01" max="2100-12-31" value="<?= e($range['to']) ?>" required></div></div>
    <button class="tc-btn tc-btn-primary" type="submit"><?= $type?'Apply Filters':'Apply Period' ?></button></form>
    <p class="report-period-caption"><i class="bi bi-calendar3" aria-hidden="true"></i> Applied period: <?= e($range['label'].' · '.company_timezone()) ?></p></section>
    <?php
}
