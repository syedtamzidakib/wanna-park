<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$uid = (int) $user['id'];

$activeBookings = Booking::forUser($uid, 'active', 5);
$upcoming = Booking::forUser($uid, 'upcoming', 5);
$recent = Booking::forUser($uid, 'history', 4);
$vehicles = Vehicle::forUser($uid);
$stats = Database::fetch(
    "SELECT COUNT(*) AS total,
            SUM(status = 'completed') AS completed,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(actual_minutes, duration_minutes) END), 0) AS minutes,
            COALESCE(SUM(CASE WHEN payment_status IN ('paid','partially_refunded','overstay_due') THEN total_amount END), 0) AS spent
       FROM bookings WHERE user_id = :u",
    ['u' => $uid]
);
$favs = Database::fetchAll(
    "SELECT f.* FROM favorites fv JOIN parking_facilities f ON f.id = fv.facility_id WHERE fv.user_id = :u AND f.status = 'approved' ORDER BY fv.created_at DESC LIMIT 3",
    ['u' => $uid]
);
$notifs = NotificationService::latest($uid, 4);

page_title('Overview');
$active = 'dashboard';
require dirname(__DIR__) . '/includes/app_header.php';
$firstName = explode(' ', $user['full_name'])[0];
?>
<div class="welcome mb-3">
  <div><h2>Hi <?= e($firstName) ?> 👋</h2><p>Reserve a space before you leave home — no more circling the block.</p></div>
  <a class="btn btn-brand btn-lg" href="<?= e(url('search.php')) ?>"><?= icon('search', 18) ?> Find parking</a>
</div>

<?php if ((int) $user['no_show_count'] > 0): ?>
  <div class="alert alert-warning"><?= icon('alert', 18) ?><div>You have <?= (int) $user['no_show_count'] ?> missed booking<?= (int) $user['no_show_count'] === 1 ? '' : 's' ?>. After <?= Setting::int('no_show_block_threshold') ?> no-shows new bookings are blocked until support reviews your account. Cancel early if your plans change.</div></div>
<?php endif; ?>
<?php if (!$vehicles): ?>
  <div class="alert alert-info"><?= icon('car', 18) ?><div>Add your vehicle first — you need one to book. <a class="link" href="<?= e(url('customer/vehicles.php')) ?>">Add vehicle</a></div></div>
<?php endif; ?>

<?php foreach ($activeBookings as $b): ?>
  <section class="card card-dark mb-3">
    <div class="row-between row-wrap">
      <div>
        <span class="badge badge-green">Parked now</span>
        <h3 class="mt-1 mb-0" style="color:#fff"><?= e($b['facility_name']) ?> · <?= e($b['slot_code']) ?></h3>
        <p class="mb-0" style="color:#b5b5bc">Checked in <?= e(fmt_time($b['checked_in_at'])) ?> · check out by <strong style="color:#fff"><?= e(fmt_time($b['end_time'])) ?></strong> (<span data-countdown="<?= e(dt($b['end_time'])->format(DATE_ATOM)) ?>">--</span> left)</p>
      </div>
      <a class="btn btn-light" href="<?= e(url('customer/booking.php', ['code' => $b['booking_code']])) ?>"><?= icon('ticket', 16) ?> View ticket</a>
    </div>
  </section>
<?php endforeach; ?>

<div class="grid grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h3>Upcoming</h3><a class="small link" href="<?= e(url('customer/bookings.php', ['tab' => 'upcoming'])) ?>">See all</a></div>
      <?php if (!$upcoming): ?><?= empty_state('calendar', 'Nothing booked yet', 'Find a car park near where you are going.', '<a class="btn" href="' . e(url('search.php')) . '">Book parking</a>') ?><?php endif; ?>
      <?php foreach ($upcoming as $b) { echo booking_row($b); } ?>
    </section>
    <div class="grid grid-4">
      <?= stat_tile('ticket', 'Total bookings', (string) (int) $stats['total']) ?>
      <?= stat_tile('check-circle', 'Completed', (string) (int) $stats['completed']) ?>
      <?= stat_tile('clock', 'Hours parked', (string) round(((int) $stats['minutes']) / 60)) ?>
      <?= stat_tile('wallet', 'Total spent', e(money($stats['spent']))) ?>
    </div>
    <section class="card">
      <div class="card-head"><h3>Recent</h3><a class="small link" href="<?= e(url('customer/bookings.php', ['tab' => 'history'])) ?>">History</a></div>
      <?php if (!$recent): ?><p class="muted mb-0">No past bookings.</p><?php endif; ?>
      <?php foreach ($recent as $b) { echo booking_row($b); } ?>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h3>My vehicles</h3><a class="small link" href="<?= e(url('customer/vehicles.php')) ?>">Manage</a></div>
      <?php foreach ($vehicles as $v): ?>
        <div class="row mb-1"><span class="vehicle-icon"><?= vehicle_icon($v['vehicle_type']) ?></span><div><span class="plate"><?= e($v['registration_number']) ?></span><div class="cell-sub"><?= e(trim($v['brand'] . ' ' . $v['model'])) ?: e(vehicle_type_label($v['vehicle_type'])) ?><?= $v['is_default'] ? ' · default' : '' ?><?= $v['is_ev'] ? ' · EV' : '' ?></div></div></div>
      <?php endforeach; ?>
      <?php if (!$vehicles): ?><a class="btn btn-outline btn-block" href="<?= e(url('customer/vehicles.php')) ?>"><?= icon('plus', 16) ?> Add vehicle</a><?php endif; ?>
    </section>
    <?php if ($favs): ?>
    <section class="card">
      <div class="card-head"><h3>Saved places</h3><a class="small link" href="<?= e(url('customer/favorites.php')) ?>">All</a></div>
      <?php foreach ($favs as $f): $st = Facility::stats((int) $f['id']); ?>
        <a class="row mb-1" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>"><span class="notif-icon"><?= icon(facility_type_icon($f['facility_type']), 18) ?></span><span class="grow"><strong><?= e($f['name']) ?></strong><br><span class="small muted"><?= (int) $st['available'] ?> free now</span></span><?= icon('chevron-right', 16) ?></a>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <section class="card">
      <div class="card-head"><h3>Notifications</h3><a class="small link" href="<?= e(url('customer/notifications.php')) ?>">All</a></div>
      <?php if (!$notifs): ?><p class="muted mb-0">You're all caught up.</p><?php endif; ?>
      <?php foreach ($notifs as $n): ?>
        <div class="small mb-1<?= $n['is_read'] ? ' muted' : '' ?>"><strong><?= e($n['title']) ?></strong><br><?= e(time_ago($n['created_at'])) ?></div>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
