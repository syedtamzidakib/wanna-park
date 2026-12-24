<?php
/**
 * Installation checker: open http://localhost/wanna-park/setup-check.php
 * Works even when the database is missing (it does NOT load the full app bootstrap).
 * On localhost it can import sql/wanna_park.sql with one click when the database is empty.
 */
declare(strict_types=1);
define('WP_ROOT', __DIR__);
session_name('wannapark_setup');
session_start();
if (empty($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(16));
}
require __DIR__ . '/services/SqlImporter.php';
$app = require __DIR__ . '/config/app.php';
date_default_timezone_set($app['timezone']);
$db = require __DIR__ . '/config/database.php';
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$checks = [];
$add = static function (string $label, bool $ok, string $detail, bool $required = true) use (&$checks) {
    $checks[] = compact('label', 'ok', 'detail', 'required');
};
$add('PHP version 8.0 or newer', PHP_VERSION_ID >= 80000, 'You have PHP ' . PHP_VERSION . (PHP_VERSION_ID >= 80000 ? '' : ' — install XAMPP 8.x'));
foreach (['pdo_mysql' => 'Database driver', 'mbstring' => 'Unicode text (৳, Bangla)', 'fileinfo' => 'Checking uploaded photos', 'json' => 'API responses', 'session' => 'Logins'] as $ext => $why) {
    $add("PHP extension “{$ext}”", extension_loaded($ext), extension_loaded($ext) ? $why : "Missing — enable extension={$ext} in php.ini, then restart Apache");
}
$add('storage/logs is writable', is_writable(__DIR__ . '/storage/logs'), is_writable(__DIR__ . '/storage/logs') ? 'Error log location' : 'Give the web server write permission to storage/logs');
$add('uploads/facilities is writable', is_writable(__DIR__ . '/uploads/facilities'), is_writable(__DIR__ . '/uploads/facilities') ? 'Car park photos' : 'Give the web server write permission to uploads/facilities', false);

$server = null;
$dbExists = false;
$tables = 0;
$users = 0;
$message = null;
try {
    $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], (int) $db['port']), $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $add('MySQL / MariaDB server reachable', true, 'Connected to ' . $db['host'] . ':' . $db['port'] . ' as ' . $db['username'] . ' (server ' . $server->getAttribute(PDO::ATTR_SERVER_VERSION) . ')');
} catch (PDOException $e) {
    $add('MySQL / MariaDB server reachable', false, 'Cannot connect: ' . $e->getMessage() . ' — start MySQL in the XAMPP Control Panel and check config/database.php');
}

if ($server && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    if (!$isLocal) {
        $message = ['error', 'One-click import is only allowed from localhost.'];
    } elseif (!hash_equals($_SESSION['setup_csrf'], (string) ($_POST['_csrf'] ?? ''))) {
        $message = ['error', 'Form expired — reload the page and try again.'];
    } else {
        try {
            @set_time_limit(120);
            $n = SqlImporter::run($server, (string) file_get_contents(__DIR__ . '/sql/wanna_park.sql'), $db['database'] === 'wanna_park' ? null : $db['database']);
            $message = ['success', "Imported sql/wanna_park.sql ({$n} statements). You can log in now."];
        } catch (Throwable $e) {
            $message = ['error', 'Import failed: ' . $e->getMessage()];
        }
    }
}

if ($server) {
    $dbExists = (bool) $server->query('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ' . $server->quote($db['database']))->fetchColumn();
    if ($dbExists) {
        $tables = (int) $server->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ' . $server->quote($db['database']))->fetchColumn();
        if ($tables) {
            try {
                $users = (int) $server->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $db['database']) . '`.users')->fetchColumn();
            } catch (PDOException $e) {
                $users = 0;
            }
        }
    }
    $add('Database “' . $db['database'] . '” exists', $dbExists, $dbExists ? 'Found' : 'Not imported yet — use the button below or phpMyAdmin → Import → sql/wanna_park.sql');
    if ($dbExists) {
        $add('All 20 tables present', $tables >= 20, $tables . ' tables found' . ($tables >= 20 ? '' : ' — re-import sql/wanna_park.sql'));
        $add('Demo accounts loaded', $users > 0, $users . ' user accounts');
    }
}
$allOk = !array_filter($checks, static fn ($c) => $c['required'] && !$c['ok']);
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup check · Wanna Park</title><?php require __DIR__ . '/includes/theme_head.php'; ?><link rel="stylesheet" href="<?= $h($base) ?>/assets/css/app.css"><link rel="icon" href="<?= $h($base) ?>/assets/images/favicon.svg"></head>
<body style="background:var(--bg-page)">
<div class="container container-narrow" style="padding-top:48px;padding-bottom:48px;max-width:760px">
  <div class="row mb-2"><span class="brand-mark" style="width:36px;height:36px;border-radius:10px;display:grid;place-items:center;font-weight:800">P</span><strong style="font-size:1.2rem">Wanna Park · Setup check</strong></div>
  <?php if ($message): ?><div class="alert alert-<?= $h($message[0]) ?>"><div><?= $h($message[1]) ?></div></div><?php endif; ?>
  <div class="card">
    <h1 style="font-size:1.5rem;letter-spacing:-.02em"><?= $allOk ? '✅ Everything looks good' : '⚠️ A few things need attention' ?></h1>
    <ul class="checklist mt-2">
      <?php foreach ($checks as $c): ?>
        <li class="<?= $c['ok'] ? 'ok' : ($c['required'] ? 'bad' : 'unknown') ?>"><span style="font-size:1.1rem"><?= $c['ok'] ? '✔' : ($c['required'] ? '✖' : '!') ?></span><div><strong><?= $h($c['label']) ?></strong><br><span class="small muted"><?= $h($c['detail']) ?></span></div></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($server && (!$dbExists || $tables < 20 || !$users)): ?>
      <div class="mt-3">
        <?php if ($isLocal): ?>
          <form method="post"><input type="hidden" name="_csrf" value="<?= $h($_SESSION['setup_csrf']) ?>"><input type="hidden" name="action" value="import">
            <button class="btn btn-brand btn-lg" type="submit">Import demo database now</button></form>
          <p class="hint">Runs sql/wanna_park.sql (creates database “<?= $h($db['database']) ?>”, 20 tables and demo data). Takes a few seconds.</p>
        <?php else: ?><p class="small">Import <code>sql/wanna_park.sql</code> with phpMyAdmin.</p><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($allOk): ?>
      <div class="row row-wrap mt-3"><a class="btn btn-lg" href="<?= $h($base) ?>/index.php">Open Wanna Park →</a><a class="btn btn-outline btn-lg" href="<?= $h($base) ?>/login.php">Log in</a></div>
      <p class="small muted mt-2 mb-0">Demo logins: admin@wannapark.test / Admin@123 · partner@wannapark.test / Partner@123 · customer@wannapark.test / Customer@123</p>
    <?php endif; ?>
  </div>
  <p class="small muted mt-2">PHP <?= $h(PHP_VERSION) ?> · time zone <?= $h(date_default_timezone_get()) ?> · <?= $h(date('Y-m-d H:i')) ?></p>
</div></body></html>
