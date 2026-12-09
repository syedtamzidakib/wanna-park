<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$in = implode(',', array_map('intval', $facilityIds ?: [0]));
if (is_post()) {
    csrf_verify();
    $inc = Database::fetch("SELECT * FROM slot_incidents WHERE id = :id AND facility_id IN ($in)", ['id' => input_int('id')]);
    if (!$inc) {
        abort(404);
    }
    Database::update('slot_incidents', ['status' => 'resolved', 'resolved_at' => now_sql(), 'notes' => mb_substr(trim(($inc['notes'] ?? '') . ' | Resolved: ' . trim((string) input('resolution', 'done'))), 0, 500)], ['id' => (int) $inc['id']]);
    ActivityLog::record('incident.resolved', 'incident', (int) $inc['id']);
    flash('success', 'Incident #' . $inc['id'] . ' resolved.');
    redirect('partner/incidents.php', ['status' => input('status_view', 'open')]);
}
$status = input('status') === 'resolved' ? 'resolved' : (input('status') === 'all' ? 'all' : 'open');
$rows = Database::fetchAll(
    "SELECT i.*, s.slot_code, f.name AS facility_name, b.booking_code, u.full_name AS reporter
       FROM slot_incidents i JOIN parking_slots s ON s.id = i.slot_id JOIN parking_facilities f ON f.id = i.facility_id
       LEFT JOIN bookings b ON b.id = i.booking_id LEFT JOIN users u ON u.id = i.reported_by
      WHERE i.facility_id IN ($in)" . ($status === 'all' ? '' : ' AND i.status = :st') . ' ORDER BY i.created_at DESC LIMIT 200',
    $status === 'all' ? [] : ['st' => $status]
);
$counts = Database::fetch("SELECT SUM(status='open') AS open, SUM(status='resolved') AS resolved, COUNT(*) AS total FROM slot_incidents WHERE facility_id IN ($in)");
page_title('Incidents');
$active = 'incidents';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Incidents</h1><p>Wrong vehicles, blocked reserved spaces, sensor faults — logged from the gate desk.</p></div></div>
<nav class="tabs">
  <?php foreach (['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'] as $k => $t): ?><a class="<?= $status === $k ? 'active' : '' ?>" href="<?= e(url('partner/incidents.php', ['status' => $k])) ?>"><?= $t ?> <span class="count"><?= (int) ($k === 'all' ? $counts['total'] : $counts[$k]) ?></span></a><?php endforeach; ?>
</nav>
<section class="card card-flush">
  <?php if (!$rows): ?><div style="padding:24px"><?= empty_state('flag', 'No incidents', 'Nothing to follow up.') ?></div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>#</th><th>What</th><th>Where</th><th>Details</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr>
        <td class="muted">#<?= (int) $r['id'] ?><div class="cell-sub"><?= e(time_ago($r['created_at'])) ?></div></td>
        <td><strong><?= e(label($r['incident_type'])) ?></strong><?php if ($r['plate_seen']): ?><div><span class="plate"><?= e($r['plate_seen']) ?></span></div><?php endif; ?></td>
        <td><?= e($r['slot_code']) ?><div class="cell-sub"><?= e($r['facility_name']) ?></div></td>
        <td class="small" style="max-width:340px"><?= e($r['notes'] ?? '') ?><?php if ($r['booking_code']): ?><div class="cell-sub">Booking <a class="link" href="<?= e(url('partner/checkin.php', ['q' => $r['booking_code']])) ?>"><?= e($r['booking_code']) ?></a></div><?php endif; ?><div class="cell-sub">by <?= e($r['reporter'] ?? 'system') ?></div></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="text-right"><?php if ($r['status'] === 'open'): ?>
          <form method="post" class="row" style="justify-content:flex-end"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status_view" value="<?= e($status) ?>">
            <input class="input input-sm" name="resolution" placeholder="How was it solved?" maxlength="120" style="width:180px"><button class="btn btn-sm" type="submit">Resolve</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
