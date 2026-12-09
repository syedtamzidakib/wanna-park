<?php $wpFlashes = take_flashes(); if ($wpFlashes): ?>
<div class="flash-stack" role="status" aria-live="polite">
  <?php foreach ($wpFlashes as $wpFlash):
      $wpFlashType = in_array($wpFlash['type'], ['success', 'error', 'warning', 'info'], true) ? $wpFlash['type'] : 'info';
      $wpFlashIcon = ['success' => 'check-circle', 'error' => 'x-circle', 'warning' => 'alert', 'info' => 'info'][$wpFlashType]; ?>
    <div class="alert alert-<?= e($wpFlashType) ?>" data-flash><?= icon($wpFlashIcon, 18) ?><div><?= e($wpFlash['message']) ?></div><button class="flash-close" type="button" aria-label="Dismiss" data-dismiss><?= icon('x', 16) ?></button></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
