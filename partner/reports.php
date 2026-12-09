<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$scopeIds = $facilityIds ?: [0];
$reportsBase = 'partner';
page_title('Reports');
$active = 'reports';
ob_start();
require dirname(__DIR__) . '/includes/reports_page.php';
$body = ob_get_clean();
require dirname(__DIR__) . '/includes/app_header.php';
echo $body;
require dirname(__DIR__) . '/includes/app_footer.php';
