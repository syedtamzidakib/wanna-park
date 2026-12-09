<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
page_title('Live occupancy');
$active = 'occupancy';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>Live occupancy</h1><p>What's booked vs. what the sensors actually see — mismatches are flagged for staff.</p></div>
  <?= partner_facility_switcher($approvedFacilities, $facility) ?>
</div>
<?php if (!$facility): ?>
  <section class="card"><?= empty_state('building', 'No approved car park yet', 'Once an admin approves your car park, its live map appears here.', '<a class="btn" href="' . e(url('partner/facilities.php')) . '">My car parks</a>') ?></section>
<?php else: require dirname(__DIR__) . '/includes/occupancy_board.php'; endif; ?>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
