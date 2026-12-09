<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$uid = (int) $user['id'];
$tab = in_array(input('tab'), ['upcoming', 'active', 'history'], true) ? input('tab') : 'upcoming';
$counts = Database::fetch(
    "SELECT SUM(status IN ('pending','confirmed')) AS upcoming, SUM(status = 'active') AS active,
            SUM(status IN ('completed','cancelled','expired','no_show')) AS history FROM bookings WHERE user_id = :u",
    ['u' => $uid]
);
$list = Booking::forUser($uid, $tab, 200);

page_title('My bookings');
$active = 'bookings';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>My bookings</h1><p>Open a booking to see its QR ticket, extend, cancel or leave a review.</p></div>
  <a class="btn btn-brand" href="<?= e(url('search.php')) ?>"><?= icon('plus', 16) ?> New booking</a>
</div>
<nav class="tabs">
  <?php foreach (['upcoming' => 'Upcoming', 'active' => 'Parked now', 'history' => 'History'] as $k => $t): ?>
    <a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= e(url('customer/bookings.php', ['tab' => $k])) ?>"><?= e($t) ?> <span class="count"><?= (int) ($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>
<section class="card">
  <?php if (!$list): ?>
    <?= empty_state('ticket', $tab === 'history' ? 'No past bookings' : 'No bookings here', 'Bookings you make will appear here.', '<a class="btn" href="' . e(url('search.php')) . '">Find parking</a>') ?>
  <?php endif; ?>
  <?php foreach ($list as $b) { echo booking_row($b); } ?>
</section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
