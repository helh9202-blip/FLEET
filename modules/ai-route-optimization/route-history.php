<?php
 
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
require_permission('ai.view');

$pdo = db();
if (($current_user['role_code'] ?? '') === 'driver') {
    $historyStmt = $pdo->prepare(
        'SELECT rh.* FROM route_history rh
          JOIN trips t ON t.id = rh.trip_id
          JOIN drivers d ON d.id = t.driver_id
         WHERE d.user_id = ? ORDER BY rh.generated_date DESC'
    );
    $historyStmt->execute([$current_user['id']]);
    $history = $historyStmt->fetchAll();
} else {
    $history = $pdo->query('SELECT * FROM route_history ORDER BY generated_date DESC')->fetchAll();
}

$perPage = 10;
$totalRecords = count($history);
$totalPages = max(1, (int)ceil($totalRecords / $perPage));
$currentPage = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$offset = ($currentPage - 1) * $perPage;
$pagedHistory = array_slice($history, $offset, $perPage);

$active_page = 'route-history';
$body_class = trim(($body_class ?? '') . ' ai-route-optimization-module route-history-page');
$page_title  = 'AI Route Generation History & Logs';
require ROOT_PATH . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 ai-route-page-heading">
  <div>
    <h1 class="mb-1">AI Route Generation History & Logs</h1>
    <p class="text-muted-custom mb-0">Audit logs of all previously generated route polylines and real-world variance accuracy.</p>
  </div>
  <a class="tc-btn tc-btn-secondary tc-btn-sm" href="<?= BASE_URL ?>/modules/ai-route-optimization/ai-route-planner.php">← Back to Map</a>
</div>

<div class="tc-card">
  <div class="tc-table-container border-0">
    <table class="tc-table align-middle">
      <thead>
        <tr>
          <th>Log ID</th>
          <th>Route Title</th>
          <th>Vehicle</th>
          <th>Generated Date</th>
          <th>Optimization Mode</th>
          <th>Model Version</th>
          <th>Est. Duration</th>
          <th>Est. Fuel</th>
          <th>Route Score</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pagedHistory)): ?>
          <tr><td colspan="9" class="text-center text-muted-custom py-4">No route generation logs recorded yet.</td></tr>
        <?php else: foreach ($pagedHistory as $h):
          $savedRoute = json_decode((string)($h['route_data_json'] ?? ''), true);
          $isDepotRoute = is_array($savedRoute) && ($savedRoute['phase'] ?? '') === 'return';
        ?>
          <tr>
            <td><strong><?= e($h['log_id']) ?></strong></td>
            <td>
              <?= e($h['route_title']) ?>
              <?php if ($isDepotRoute): ?>
                <div class="mt-1"><span class="badge bg-info-subtle text-info-emphasis border">Return to Depot</span></div>
              <?php endif; ?>
            </td>
            <td><?= e($h['vehicle'] ?? '—') ?></td>
            <td><?= e(date('Y-m-d H:i', strtotime($h['generated_date']))) ?></td>
            <td><span class="badge bg-primary"><?= e($h['selected_mode']) ?></span></td>
            <td><span class="badge bg-light text-dark border"><?= e($h['model_version'] ?? 'v0-kinematic') ?></span></td>
            <td><?= !empty($h['predicted_duration_mins']) ? e($h['predicted_duration_mins']) . ' min' : '—' ?></td>
            <td><?= !empty($h['predicted_fuel_liters']) ? e($h['predicted_fuel_liters']) . ' L' : '—' ?></td>
            <td><span class="badge bg-success-subtle text-success border"><?= e($h['variance_accuracy'] ?? 'Optimal') ?></span></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalRecords > 0): ?>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-top">
    <span class="small text-muted-custom">Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalRecords) ?> of <?= $totalRecords ?> records</span>
    <?php if ($totalPages > 1): ?>
    <nav aria-label="Route History pages">
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= max(1, $currentPage - 1) ?>" aria-label="Previous page">&lsaquo;</a></li>
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>"><a class="page-link" href="?page=<?= $p ?>"<?= $p === $currentPage ? ' aria-current="page"' : '' ?>><?= $p ?></a></li>
        <?php endfor; ?>
        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= min($totalPages, $currentPage + 1) ?>" aria-label="Next page">&rsaquo;</a></li>
      </ul>
    </nav>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<script src="<?= BASE_URL ?>/js/ai-route-optimization.js?v=<?= (int)filemtime(ROOT_PATH . '/js/ai-route-optimization.js') ?>"></script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
