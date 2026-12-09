<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
$q = trim((string) input('q', ''));
$params = [];
$where = '1=1';
if ($q !== '') {
    $where = '(a.action LIKE :q1 OR a.details LIKE :q2 OR u.full_name LIKE :q3 OR a.ip_address LIKE :q4)';
    $params = ['q1' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%", 'q4' => "%$q%"];
}
$rows = Database::fetchAll("SELECT a.*, u.full_name, u.role FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE {$where} ORDER BY a.id DESC LIMIT 300", $params);
page_title('Activity log');
$active = 'activity';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Activity log</h1><p>Audit trail of logins, bookings, payments, check-ins and admin decisions.</p></div>
  <form method="get" class="row"><div class="input-icon"><?= icon('search', 16) ?><input class="input input-sm" name="q" value="<?= e($q) ?>" placeholder="Action, user, IP…"></div><button class="btn btn-sm">Search</button></form></div>
<section class="card card-flush"><div class="table-wrap"><table class="table">
  <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
  <tbody><?php foreach ($rows as $a): ?>
    <tr class="small"><td class="nowrap"><?= e(fmt_datetime($a['created_at'])) ?></td><td><?= e($a['full_name'] ?? 'System') ?><?php if ($a['role']): ?><div class="cell-sub"><?= e(label($a['role'])) ?></div><?php endif; ?></td>
      <td><span class="tag mono"><?= e($a['action']) ?></span><?php if ($a['entity_type']): ?><div class="cell-sub"><?= e($a['entity_type']) ?> #<?= (int) $a['entity_id'] ?></div><?php endif; ?></td>
      <td style="max-width:380px"><?= e($a['details'] ?? '') ?></td><td class="mono"><?= e($a['ip_address'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div><?php if (!$rows): ?><div style="padding:24px"><?= empty_state('history', 'No activity found', '') ?></div><?php endif; ?></section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
