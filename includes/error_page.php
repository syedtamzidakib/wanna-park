<?php
$err = $GLOBALS['wp_error'] ?? ['title' => 'Error', 'message' => '', 'detail' => null];
page_title($err['title']);
$bodyClass = 'error';
$safe = true;
try { require __DIR__ . '/header.php'; } catch (Throwable $t) { $safe = false; }
if (!$safe): ?><!DOCTYPE html><html><head><meta charset="utf-8"><title>Wanna Park</title><?php require __DIR__ . '/theme_head.php'; ?><link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"></head><body><?php endif; ?>
<section class="error-page">
  <div>
    <div class="big"><?= isset($err['code']) ? (int) $err['code'] : '!' ?></div>
    <h1 class="mt-2"><?= e($err['title']) ?></h1>
    <p class="muted" style="max-width:560px;margin:0 auto 24px"><?= e($err['message']) ?></p>
    <div class="row" style="justify-content:center">
      <a class="btn" href="<?= e(url('index.php')) ?>">Go home</a>
      <?php if (empty($err['code'])): ?><a class="btn btn-outline" href="<?= e(url('setup-check.php')) ?>">Run installation check</a><?php endif; ?>
    </div>
    <?php if (!empty($err['detail'])): ?><pre class="mt-3"><?= e($err['detail']) ?></pre><?php endif; ?>
  </div>
</section>
<?php if ($safe) { require __DIR__ . '/footer.php'; } else { echo '</body></html>'; } ?>
