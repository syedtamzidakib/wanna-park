<?php
/**
 * Run the booking lifecycle job manually (it also runs automatically, at most once a minute, on page loads).
 *   php tools/maintenance.php
 */
if (PHP_SAPI !== 'cli') {
    exit('Run from the command line.');
}
require dirname(__DIR__) . '/includes/bootstrap.php';
$r = MaintenanceService::run();
foreach ($r as $k => $v) {
    printf("%-22s %s\n", str_replace('_', ' ', $k), $v);
}
