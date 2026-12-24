<?php
/**
 * Dashboard layout (customer / partner / admin). Set $active to the current nav key.
 */
$user = current_user();
$wpRole = $user['role'];
$active = $active ?? '';
$wpTitle = $GLOBALS['page_title'] ?? 'Dashboard';
$unread = NotificationService::unreadCount((int) $user['id']);
$wpNav = [];
if ($wpRole === 'customer') {
    $wpNav = [
        ['dashboard', 'customer/dashboard.php', 'home', 'Overview'],
        ['find', 'search.php', 'search', 'Find parking'],
        ['bookings', 'customer/bookings.php', 'ticket', 'My bookings'],
        ['vehicles', 'customer/vehicles.php', 'car', 'Vehicles'],
        ['payments', 'customer/payments.php', 'receipt', 'Payments'],
        ['favorites', 'customer/favorites.php', 'heart', 'Saved places'],
        ['complaints', 'customer/complaints.php', 'message', 'Help & complaints'],
        ['notifications', 'customer/notifications.php', 'bell', 'Notifications', $unread],
        ['profile', 'customer/profile.php', 'user', 'Profile'],
    ];
} elseif ($wpRole === 'partner') {
    $wpPartnerRow = Partner::forUser((int) $user['id']);
    $wpApproved = $wpPartnerRow && $wpPartnerRow['status'] === 'approved';
    $wpNav = [['dashboard', 'partner/dashboard.php', 'home', 'Overview']];
    if ($wpApproved) {
        $wpNav = array_merge($wpNav, [
            ['checkin', 'partner/checkin.php', 'scan', 'Check-in / out'],
            ['occupancy', 'partner/occupancy.php', 'radio', 'Live occupancy'],
            ['bookings', 'partner/bookings.php', 'ticket', 'Bookings'],
            ['facilities', 'partner/facilities.php', 'building', 'Car parks & slots'],
            ['incidents', 'partner/incidents.php', 'flag', 'Incidents'],
            ['reports', 'partner/reports.php', 'chart', 'Reports'],
        ]);
    }
    $wpNav[] = ['notifications', 'partner/notifications.php', 'bell', 'Notifications', $unread];
    $wpNav[] = ['profile', 'partner/profile.php', 'user', 'Business profile'];
} else {
    $wpPendingFac = (int) Database::value("SELECT COUNT(*) FROM parking_facilities WHERE status = 'pending'");
    $wpPendingPartners = (int) Database::value("SELECT COUNT(*) FROM parking_partners WHERE status = 'pending'");
    $wpOpenComplaints = (int) Database::value("SELECT COUNT(*) FROM complaints WHERE status IN ('open','in_review')");
    $wpNav = [
        ['dashboard', 'admin/dashboard.php', 'home', 'Overview'],
        ['users', 'admin/users.php', 'users', 'Users & partners', $wpPendingPartners],
        ['facilities', 'admin/facilities.php', 'building', 'Car parks', $wpPendingFac],
        ['bookings', 'admin/bookings.php', 'ticket', 'Bookings'],
        ['payments', 'admin/payments.php', 'wallet', 'Payments'],
        ['complaints', 'admin/complaints.php', 'message', 'Complaints', $wpOpenComplaints],
        ['iot', 'admin/iot.php', 'radio', 'Sensor network'],
        ['reports', 'admin/reports.php', 'chart', 'Reports'],
        ['activity', 'admin/activity.php', 'history', 'Activity log'],
        ['settings', 'admin/settings.php', 'settings', 'Policies & settings'],
        ['notifications', 'admin/notifications.php', 'bell', 'Notifications', $unread],
    ];
}
$wpRoleLabel = ['customer' => 'Customer', 'partner' => 'Parking partner', 'admin' => 'Administrator'][$wpRole];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($wpTitle) ?> · Wanna Park</title>
<meta name="theme-color" content="#0b0b0c">
<?php require __DIR__ . '/theme_head.php'; ?>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php if (!empty($withMap)): ?><link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>"><?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
</head>
<body class="app role-<?= e($wpRole) ?>">
<?= public_demo_notice() ?>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('index.php')) ?>"><?= logo_mark() ?> Wanna Park</a>
    <div class="side-role"><?= e($wpRoleLabel) ?></div>
    <nav class="side-nav" aria-label="Dashboard">
      <?php foreach ($wpNav as $wpNavItem): [$wpKey, $wpHref, $wpIc, $wpText] = $wpNavItem; $wpCount = $wpNavItem[4] ?? 0; ?>
        <a href="<?= e(url($wpHref)) ?>" class="<?= $active === $wpKey ? 'active' : '' ?>"><?= icon($wpIc, 18) ?> <?= e($wpText) ?><?php if ($wpCount): ?><span class="count"><?= (int) $wpCount ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <div class="side-user">
        <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
        <div><div class="name"><?= e($user['full_name']) ?></div><div class="email"><?= e($user['email']) ?></div></div>
      </div>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm btn-block mt-1" type="submit"><?= icon('logout', 16) ?> Log out</button>
      </form>
    </div>
  </aside>
  <div class="app-main">
    <header class="app-top">
      <button class="btn btn-ghost btn-icon side-toggle" type="button" data-toggle-side aria-label="Open menu"><?= icon('menu', 20) ?></button>
      <h1><?= e($wpTitle) ?></h1>
      <div class="right">
        <?php if ($wpRole === 'customer'): ?><a class="btn btn-brand btn-sm hide-sm" href="<?= e(url('search.php')) ?>"><?= icon('plus', 16) ?> Book parking</a><?php endif; ?>
        <?php if ($wpRole === 'partner' && !empty($wpApproved)): ?><a class="btn btn-sm hide-sm" href="<?= e(url('partner/checkin.php')) ?>"><?= icon('scan', 16) ?> Check-in</a><?php endif; ?>
        <?= theme_toggle() ?>
        <a class="bell" href="<?= e(url($wpRole . '/notifications.php')) ?>" aria-label="Notifications"><?= icon('bell', 20) ?><?php if ($unread): ?><span class="dot"><?= $unread > 9 ? '9+' : (int) $unread ?></span><?php endif; ?></a>
      </div>
    </header>
    <?php require __DIR__ . '/flash.php'; ?>
    <div class="app-content">
