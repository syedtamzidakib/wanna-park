<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
$scopeIds = null;
$bookingsBase = 'admin';
$facilityOptions = [];
foreach (Database::fetchAll('SELECT id, name FROM parking_facilities ORDER BY name') as $f) {
    $facilityOptions[(int) $f['id']] = $f['name'];
}
page_title('Bookings');
$active = 'bookings';
ob_start();
require dirname(__DIR__) . '/includes/bookings_table.php';
$table = ob_get_clean();
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>All bookings</h1><p>Search across every car park. Admin cancellations always refund 100%.</p></div></div>
<?= $table ?>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
