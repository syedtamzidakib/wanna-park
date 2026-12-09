<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$scopeIds = $facilityIds ?: [0];
$bookingsBase = 'partner';
$facilityOptions = [];
foreach ($facilities as $f) {
    $facilityOptions[(int) $f['id']] = $f['name'];
}
page_title('Bookings');
$active = 'bookings';
ob_start();
require dirname(__DIR__) . '/includes/bookings_table.php';
$table = ob_get_clean();
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Bookings</h1><p>Every reservation at your car parks. Cancelling here always refunds the customer 100%.</p></div></div>
<?= $table ?>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
