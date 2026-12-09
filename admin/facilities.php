<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$admin = require_role('admin');
if (is_post()) {
    csrf_verify();
    $f = Facility::find(input_int('facility_id'));
    if (!$f) {
        abort(404);
    }
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended', 'reopen' => 'approved'];
    $action = (string) input('action');
    if (isset($map[$action])) {
        $note = trim((string) input('note', '')) ?: null;
        $new = $map[$action];
        if ($new !== 'approved') {
            $future = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE facility_id = :f AND status IN ('pending','confirmed')", ['f' => (int) $f['id']]);
            if ($future && !input('cancel_future')) {
                flash('error', "{$f['name']} has {$future} upcoming booking(s). Tick “cancel & refund upcoming bookings” to continue.");
                redirect_back('admin/facilities.php');
            }
            foreach (Database::column("SELECT id FROM bookings WHERE facility_id = :f AND status IN ('pending','confirmed')", ['f' => (int) $f['id']]) as $bid) {
                BookingService::cancel((int) $bid, (int) $admin['id'], 'Car park ' . $new . ' by Wanna Park', true);
            }
        }
        $upd = ['status' => $new, 'review_note' => $note];
        if ($new === 'approved') {
            $upd += ['approved_by' => (int) $admin['id'], 'approved_at' => now_sql()];
        }
        Database::update('parking_facilities', $upd, ['id' => (int) $f['id']]);
        NotificationService::toFacilityOwner((int) $f['id'], 'facility_' . $new, 'Car park ' . $new, "“{$f['name']}” is now {$new}." . ($note ? ' Note: ' . $note : ''), 'partner/facilities.php');
        ActivityLog::record('facility.' . $new, 'facility', (int) $f['id'], $f['name'] . ($note ? ' — ' . $note : ''));
        flash('success', "{$f['name']} is now {$new}.");
    }
    redirect_back('admin/facilities.php');
}
$status = in_array(input('status'), ['pending', 'approved', 'rejected', 'suspended', 'closed'], true) ? input('status') : '';
$rows = Database::fetchAll(
    'SELECT f.*, p.business_name, p.status AS partner_status, u.full_name AS owner_name, u.phone AS owner_phone,
            (SELECT COUNT(*) FROM parking_slots s WHERE s.facility_id = f.id) AS slots,
            (SELECT MIN(hourly_rate) FROM facility_rates r WHERE r.facility_id = f.id) AS min_rate
       FROM parking_facilities f JOIN parking_partners p ON p.id = f.partner_id JOIN users u ON u.id = p.user_id'
    . ($status ? ' WHERE f.status = :s' : '') . " ORDER BY (f.status = 'pending') DESC, f.name",
    $status ? ['s' => $status] : []
);
page_title('Car parks');
$active = 'facilities';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Car parks</h1><p>Approve new car parks before customers can book them. Suspending cancels and fully refunds upcoming bookings.</p></div></div>
<nav class="tabs">
  <?php foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Live', 'suspended' => 'Suspended', 'rejected' => 'Rejected'] as $k => $t): ?><a class="<?= $status === $k ? 'active' : '' ?>" href="<?= e(url('admin/facilities.php', $k ? ['status' => $k] : [])) ?>"><?= $t ?></a><?php endforeach; ?>
</nav>
<div class="stack">
<?php if (!$rows): ?><section class="card"><?= empty_state('building', 'Nothing here', 'No car parks with this status.') ?></section><?php endif; ?>
<?php foreach ($rows as $f): $st = Facility::stats((int) $f['id']); ?>
  <section class="card">
    <div class="row" style="align-items:flex-start;gap:20px">
      <div style="width:150px;flex-shrink:0" class="hide-sm"><?= facility_thumb($f) ?></div>
      <div class="grow">
        <div class="row-between" style="align-items:flex-start">
          <div><h3 class="mb-0"><?= e($f['name']) ?></h3><div class="small muted"><?= e(facility_type_label($f['facility_type'])) ?> · <?= e($f['address']) ?> · <?= e(Facility::hoursLabel($f)) ?></div>
            <div class="small mt-1">Owner: <strong><?= e($f['business_name']) ?></strong> (<?= e($f['owner_name']) ?>, <?= e($f['owner_phone']) ?>) <?= $f['partner_status'] !== 'approved' ? status_badge($f['partner_status']) : '' ?></div></div>
          <?= status_badge($f['status']) ?>
        </div>
        <div class="row row-wrap small mt-1"><span><strong><?= (int) $f['slots'] ?></strong> spaces</span><span class="muted">·</span><span>from <?= e(money($f['min_rate'] ?? 0)) ?>/h</span><span class="muted">·</span><span><?= $f['latitude'] ? 'GPS ' . e(round((float) $f['latitude'], 4) . ', ' . round((float) $f['longitude'], 4)) : '<span style="color:var(--red-ink)">no map location</span>' ?></span><?php if ($f['status'] === 'approved'): ?><span class="muted">·</span><span><?= (int) $st['occupancy_pct'] ?>% full now</span><?php endif; ?></div>
        <?php if ($f['review_note']): ?><p class="small muted mt-1 mb-0">Note: <?= e($f['review_note']) ?></p><?php endif; ?>
        <form method="post" class="row row-wrap mt-2"><?= csrf_field() ?><input type="hidden" name="facility_id" value="<?= (int) $f['id'] ?>">
          <input class="input input-sm" name="note" placeholder="Note to partner (optional)" style="max-width:240px">
          <?php if ($f['status'] === 'pending'): ?>
            <button class="btn btn-brand btn-sm" name="action" value="approve" <?= $f['partner_status'] !== 'approved' || !$f['slots'] ? 'disabled title="Partner must be approved and car park needs spaces"' : '' ?>>Approve</button>
            <button class="btn btn-danger-outline btn-sm" name="action" value="reject">Reject</button>
          <?php elseif ($f['status'] === 'approved'): ?>
            <label class="check small"><input type="checkbox" name="cancel_future" value="1"> cancel &amp; refund upcoming bookings</label>
            <button class="btn btn-danger-outline btn-sm" name="action" value="suspend" data-confirm-click="Suspend <?= e($f['name']) ?>?">Suspend</button>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/iot.php', ['facility' => $f['id']])) ?>">Live map</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>" target="_blank" rel="noopener">Public page</a>
          <?php else: ?>
            <button class="btn btn-outline btn-sm" name="action" value="reopen">Approve / re-open</button>
          <?php endif; ?>
        </form>
      </div>
    </div>
  </section>
<?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
