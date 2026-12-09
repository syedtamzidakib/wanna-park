<?php
/** Shared notifications page for every role. Include after bootstrap from {role}/notifications.php. */
$user = require_role($notifRole);
$uid = (int) $user['id'];
if (is_post()) {
    csrf_verify();
    NotificationService::markAllRead($uid);
    flash('success', 'All notifications marked as read.');
    redirect($notifRole . '/notifications.php');
}
$items = NotificationService::latest($uid, 100);
// Opening the page marks what you've seen as read (after we've rendered the unread dots).
$unreadIds = array_column(array_filter($items, static fn ($n) => !$n['is_read']), 'id');
$typeIcon = static function (string $t): string {
    $map = ['booking' => 'ticket', 'payment' => 'wallet', 'refund' => 'wallet', 'reminder' => 'clock', 'overstay' => 'alert',
            'no_show' => 'x-circle', 'checkin' => 'log-in', 'checkout' => 'logout', 'complaint' => 'message', 'partner' => 'building',
            'facility' => 'building', 'sensor' => 'radio', 'incident' => 'flag', 'account' => 'user', 'system' => 'info', 'checked_in' => 'log-in', 'checked_out' => 'logout', 'new_booking' => 'ticket', 'welcome' => 'sparkle', 'slot' => 'repeat'];
    foreach ($map as $k => $ic) {
        if (strpos($t, $k) === 0) {
            return $ic;
        }
    }
    return 'bell';
};

page_title('Notifications');
$active = 'notifications';
require __DIR__ . '/app_header.php';
?>
<div class="page-head">
  <div><h1>Notifications</h1><p>Booking updates, reminders and alerts.</p></div>
  <?php if ($unreadIds): ?><form method="post"><?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit"><?= icon('check', 16) ?> Mark all read</button></form><?php endif; ?>
</div>
<section class="card">
  <?php if (!$items): ?><?= empty_state('bell', 'No notifications', 'We will let you know when something happens.') ?><?php endif; ?>
  <?php foreach ($items as $n): ?>
    <div class="notif<?= $n['is_read'] ? '' : ' unread' ?>">
      <span class="notif-icon"><?= icon($typeIcon($n['type']), 18) ?></span>
      <div class="grow">
        <div class="notif-title"><?= e($n['title']) ?></div>
        <div class="small"><?= e($n['message']) ?></div>
        <div class="cell-sub"><?= e(time_ago($n['created_at'])) ?><?php if ($n['link']): ?> · <a class="link" href="<?= e(url($n['link'])) ?>">Open</a><?php endif; ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</section>
<?php
if ($unreadIds) {
    Database::query('UPDATE notifications SET is_read = 1 WHERE user_id = :u AND id IN (' . implode(',', array_map('intval', $unreadIds)) . ')', ['u' => $uid]);
}
require __DIR__ . '/app_footer.php';
