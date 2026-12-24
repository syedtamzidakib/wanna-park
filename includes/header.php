<?php
/** Public layout header. Set $navActive before including (e.g. 'search'). */
$navActive = $navActive ?? '';
$user = current_user();
$wpTitle = $GLOBALS['page_title'] ?? null;
$unread = $user ? NotificationService::unreadCount((int) $user['id']) : 0;
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($wpTitle ? $wpTitle . ' · Wanna Park' : 'Wanna Park — Book your parking before you arrive') ?></title>
<meta name="description" content="Wanna Park lets drivers in Sylhet find, reserve and pay for a parking space before they arrive.">
<meta name="theme-color" content="#0b0b0c">
<?php require __DIR__ . '/theme_head.php'; ?>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php if (!empty($withMap)): ?><link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>"><?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<?= public_demo_notice() ?>
<header class="topnav" id="topnav">
  <div class="container">
    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="Wanna Park home">
      <?= logo_mark() ?> Wanna Park
    </a>
    <nav class="nav-links" aria-label="Main">
      <a href="<?= e(url('search.php')) ?>" class="<?= $navActive === 'search' ? 'active' : '' ?>">Find parking</a>
      <a href="<?= e(url('index.php')) ?>#how" class="">How it works</a>
      <a href="<?= e(url('partner-register.php')) ?>" class="<?= $navActive === 'partners' ? 'active' : '' ?>">For car parks</a>
      <a href="<?= e(url('find-booking.php')) ?>" class="<?= $navActive === 'find' ? 'active' : '' ?>">Find my booking</a>
    </nav>
    <div class="nav-right">
      <?= theme_toggle() ?>
      <?php if ($user): ?>
        <a class="bell" href="<?= e(url(($user['role'] === 'customer' ? 'customer' : $user['role']) . '/notifications.php')) ?>" aria-label="Notifications">
          <?= icon('bell', 20) ?><?php if ($unread): ?><span class="dot"><?= $unread > 9 ? '9+' : (int) $unread ?></span><?php endif; ?>
        </a>
        <a class="btn btn-light btn-sm" href="<?= e(url(dashboard_url_for($user['role']))) ?>"><?= icon('grid', 16) ?> <span class="hide-sm">Dashboard</span></a>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm hide-sm" href="<?= e(url('login.php')) ?>">Log in</a>
        <a class="btn btn-light btn-sm" href="<?= e(url('register.php')) ?>">Sign up</a>
      <?php endif; ?>
      <button class="nav-toggle" type="button" aria-label="Menu" data-toggle-nav><?= icon('menu', 22) ?></button>
    </div>
  </div>
</header>
<?php require __DIR__ . '/flash.php'; ?>
<main id="main">
