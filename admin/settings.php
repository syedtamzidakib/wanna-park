<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
// Allowed range per setting: [min, max]
$ranges = [
    'grace_period_minutes' => [0, 120], 'early_checkin_minutes' => [0, 120], 'payment_hold_minutes' => [2, 60], 'min_booking_minutes' => [15, 240],
    'max_booking_hours' => [1, 72], 'max_advance_days' => [1, 90], 'billing_block_minutes' => [5, 60], 'free_cancel_hours' => [0, 72],
    'late_cancel_refund_percent' => [0, 100], 'early_departure_refund_percent' => [0, 100], 'overstay_buffer_minutes' => [0, 60],
    'overstay_rate_multiplier' => [1, 5], 'platform_commission_percent' => [0, 50], 'no_show_block_threshold' => [1, 20], 'sensor_stale_minutes' => [5, 240],
    'simulator_autorun' => [0, 1], 'demo_payment_failure_percent' => [0, 100],
];
$errors = [];
if (is_post()) {
    csrf_verify();
    $vals = [];
    foreach (Setting::DEFAULTS as $key => $meta) {
        $raw = trim((string) ($_POST['s'][$key] ?? ''));
        [$min, $max] = $ranges[$key] ?? [0, 100000];
        if (!is_numeric($raw) || (float) $raw < $min || (float) $raw > $max) {
            $errors[$key] = "Enter a number from {$min} to {$max}.";
            continue;
        }
        $vals[$key] = (string) (0 + $raw);
    }
    if (!$errors) {
        $changed = [];
        foreach ($vals as $k => $v) {
            if (Setting::get($k) !== $v) {
                $changed[] = "{$k}: " . Setting::get($k) . " → {$v}";
                Setting::set($k, $v);
            }
        }
        if ($changed) {
            ActivityLog::record('settings.updated', 'settings', null, mb_substr(implode('; ', $changed), 0, 500));
        }
        flash('success', $changed ? count($changed) . ' setting(s) saved. They apply to new bookings immediately.' : 'No changes.');
        redirect('admin/settings.php');
    }
}
$groups = [
    'Booking rules' => ['payment_hold_minutes', 'min_booking_minutes', 'max_booking_hours', 'max_advance_days', 'billing_block_minutes'],
    'Arrival & departure' => ['early_checkin_minutes', 'grace_period_minutes', 'overstay_buffer_minutes', 'overstay_rate_multiplier', 'no_show_block_threshold'],
    'Cancellations & refunds' => ['free_cancel_hours', 'late_cancel_refund_percent', 'early_departure_refund_percent'],
    'Business' => ['platform_commission_percent'],
    'Sensors & demo' => ['sensor_stale_minutes', 'simulator_autorun', 'demo_payment_failure_percent'],
];
page_title('Policies & settings');
$active = 'settings';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Policies &amp; settings</h1><p>Business rules used by the booking engine. Changes are logged in the activity log.</p></div></div>
<form method="post" novalidate><?= csrf_field() ?>
<div class="grid grid-2">
<?php foreach ($groups as $title => $keys): ?>
  <section class="card">
    <h3><?= e($title) ?></h3>
    <?php foreach ($keys as $k): [$def, $lbl, $desc] = Setting::DEFAULTS[$k]; ?>
      <div class="field">
        <label for="s_<?= e($k) ?>"><?= e($lbl) ?></label>
        <input class="input" id="s_<?= e($k) ?>" name="s[<?= e($k) ?>]" inputmode="decimal" value="<?= e($errors ? ($_POST['s'][$k] ?? '') : Setting::get($k)) ?>">
        <p class="hint"><?= e($desc) ?> <span class="mono">(default <?= e($def) ?>)</span></p><?= field_error($errors, $k) ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
</div>
<div class="mt-3"><button class="btn btn-lg" type="submit">Save settings</button></div>
</form>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
