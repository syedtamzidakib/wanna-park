<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
$scopeIds = null;
$reportsBase = 'admin';
page_title('Reports');
$active = 'reports';
ob_start();
require dirname(__DIR__) . '/includes/reports_page.php';
$body = ob_get_clean();
require dirname(__DIR__) . '/includes/app_header.php';
echo $body;
require dirname(__DIR__) . '/includes/app_footer.php';
