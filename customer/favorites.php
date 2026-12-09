<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
if (is_post()) {
    csrf_verify();
    Database::query('DELETE FROM favorites WHERE user_id = :u AND facility_id = :f', ['u' => (int) $user['id'], 'f' => input_int('facility')]);
    flash('success', 'Removed from saved places.');
    redirect('customer/favorites.php');
}
$rows = Database::fetchAll(
    "SELECT f.*, (SELECT MIN(hourly_rate) FROM facility_rates r WHERE r.facility_id = f.id) AS min_rate
       FROM favorites fv JOIN parking_facilities f ON f.id = fv.facility_id
      WHERE fv.user_id = :u AND f.status = 'approved' ORDER BY fv.created_at DESC",
    ['u' => (int) $user['id']]
);
page_title('Saved places');
$active = 'favorites';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Saved places</h1><p>Car parks you use often. Tap the heart on any car park page to save it.</p></div></div>
<?php if (!$rows): ?><section class="card"><?= empty_state('heart', 'No saved places', 'Save a car park to book it again in two taps.', '<a class="btn" href="' . e(url('search.php')) . '">Browse car parks</a>') ?></section><?php endif; ?>
<div class="grid grid-2">
<?php foreach ($rows as $f): $f['stats'] = Facility::stats((int) $f['id']); ?>
  <div class="card">
    <div class="row-between" style="align-items:flex-start">
      <div><h3 class="mb-0"><?= e($f['name']) ?></h3><div class="small muted"><?= icon('map-pin', 14) ?> <?= e($f['area']) ?> · <?= e(Facility::hoursLabel($f)) ?></div></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="facility" value="<?= (int) $f['id'] ?>"><button class="btn btn-ghost btn-icon" type="submit" aria-label="Remove from saved" title="Remove"><?= icon('heart', 18) ?></button></form>
    </div>
    <div class="mt-2"><?= capacity_meter($f['stats']) ?></div>
    <div class="row-between mt-2"><?= availability_label($f['stats']) ?><span class="price"><?= e(money($f['min_rate'] ?? 0)) ?><small>/hour</small></span></div>
    <a class="btn btn-block mt-2" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>">Book here</a>
  </div>
<?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
