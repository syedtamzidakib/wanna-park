<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$b = Booking::findOwnedByCode((string) input('code'), (int) $user['id']);
if (!$b) {
    abort(404, 'Booking not found.');
}
$purpose = $b['payment_status'] === 'overstay_due' ? 'overstay' : 'booking';
if ($purpose === 'booking' && $b['status'] !== 'pending') {
    redirect('customer/booking.php', ['code' => $b['booking_code']]);
}
$amount = $purpose === 'overstay' ? (float) $b['overstay_amount'] : (float) $b['total_amount'];
$error = null;
if (is_post()) {
    csrf_verify();
    $method = (string) input('method');
    $ref = (string) input('payer_ref');
    try {
        if ($purpose === 'overstay') {
            PaymentService::payOverstay((int) $b['id'], (int) $user['id'], $method, $ref);
            flash('success', 'Overstay charge paid. Thank you!');
            redirect('customer/booking.php', ['code' => $b['booking_code']]);
        }
        $p = PaymentService::payBooking((int) $b['id'], (int) $user['id'], $method, $ref);
        if ($p['status'] === 'success') {
            flash('success', 'Payment successful — your space is reserved!');
            redirect('customer/booking.php', ['code' => $b['booking_code'], 'new' => 1]);
        }
        $error = 'Payment failed: ' . $p['failure_reason'] . ' Your slot is still held — try another method.';
    } catch (DomainException $e) {
        $error = $e->getMessage();
        $b = Booking::find((int) $b['id']);
        if ($purpose === 'booking' && $b['status'] !== 'pending') {
            flash('error', $error);
            redirect('customer/booking.php', ['code' => $b['booking_code']]);
        }
    }
}
$attempts = Database::fetchAll("SELECT * FROM payments WHERE booking_id = :b AND status = 'failed' ORDER BY id DESC LIMIT 3", ['b' => (int) $b['id']]);
page_title('Payment');
$active = 'bookings';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="grid grid-main">
  <div class="card">
    <div class="row-between mb-2">
      <h2 class="mb-0"><?= $purpose === 'overstay' ? 'Pay overstay charge' : 'Complete your payment' ?></h2>
      <span class="demo-label"><?= icon('info', 12) ?> Demo payment — no real money</span>
    </div>
    <?php if ($purpose === 'booking'): ?>
      <div class="alert alert-warning"><?= icon('timer', 18) ?><div>Slot <strong><?= e($b['slot_code']) ?></strong> is held for you for <span class="countdown" data-countdown="<?= e(dt($b['hold_expires_at'])->format(DATE_ATOM)) ?>" data-reload>--:--</span> minutes.</div></div>
    <?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= icon('x-circle', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
    <form method="post" novalidate id="pay-form">
      <?= csrf_field() ?>
      <span class="label">Payment method</span>
      <div class="pay-methods">
        <label class="pay-method"><input type="radio" name="method" value="demo_bkash" <?= input('method', 'demo_bkash') === 'demo_bkash' ? 'checked' : '' ?>><span><i class="pay-logo" style="background:#e2136e">bKash</i>bKash</span></label>
        <label class="pay-method"><input type="radio" name="method" value="demo_nagad" <?= input('method') === 'demo_nagad' ? 'checked' : '' ?>><span><i class="pay-logo" style="background:#f6921e">Nagad</i>Nagad</span></label>
        <label class="pay-method"><input type="radio" name="method" value="demo_card" <?= input('method') === 'demo_card' ? 'checked' : '' ?>><span><i class="pay-logo" style="background:#1a1f71">VISA</i>Card</span></label>
      </div>
      <div class="field" id="ref-field">
        <label for="payer_ref" id="ref-label">Wallet number</label>
        <input class="input" id="payer_ref" name="payer_ref" inputmode="numeric" autocomplete="off" value="<?= e((string) input('payer_ref', $user['phone'])) ?>">
        <p class="hint" id="ref-hint">Any valid-looking number works in demo mode.</p>
      </div>
      <button class="btn btn-brand btn-lg btn-block" type="submit">Pay <?= e(money($amount)) ?></button>
      <p class="hint text-center">This is a simulated payment for the university demo. No account will be charged. Test card <span class="mono">4000 0000 0000 0002</span> always fails.</p>
    </form>
    <?php if ($attempts): ?>
      <h4 class="mt-3">Failed attempts</h4>
      <?php foreach ($attempts as $a): ?><p class="small muted mb-1"><?= e(fmt_time($a['created_at'])) ?> · <?= e(payment_method_label($a['method'])) ?> · <?= e($a['failure_reason']) ?></p><?php endforeach; ?>
    <?php endif; ?>
  </div>
  <aside class="card">
    <h3>Booking summary</h3>
    <dl class="kv mt-2">
      <div><dt>Car park</dt><dd><?= e($b['facility_name']) ?></dd></div>
      <div><dt>Space</dt><dd><?= e($b['slot_code']) ?> · <?= e(slot_type_label($b['slot_type'])) ?></dd></div>
      <div><dt>When</dt><dd><?= e(fmt_range($b['start_time'], $b['end_time'])) ?></dd></div>
      <div><dt>Vehicle</dt><dd><span class="plate"><?= e($b['registration_number']) ?></span></dd></div>
    </dl>
    <div class="quote mt-2">
      <?php if ($purpose === 'overstay'): ?>
        <div class="quote-row"><span>Overstay (<?= fmt_minutes((int) $b['overstay_minutes']) ?>)</span><span><?= e(money($amount)) ?></span></div>
      <?php else: ?>
        <div class="quote-row"><span><?= e(money($b['hourly_rate'])) ?>/h × <?= e(fmt_minutes(PricingService::billableMinutes((int) $b['duration_minutes']))) ?></span><span><?= e(money($b['base_amount'])) ?></span></div>
      <?php endif; ?>
      <div class="quote-row quote-total"><span>Total</span><span><?= e(money($amount)) ?></span></div>
    </div>
    <p class="hint">Booking ID <span class="mono"><?= e($b['booking_code']) ?></span></p>
    <?php if ($purpose === 'booking'): ?>
      <form method="post" action="<?= e(url('customer/cancel.php')) ?>" data-confirm="Release this slot and cancel the booking?"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($b['booking_code']) ?>"><button class="btn btn-ghost btn-sm btn-block" type="submit">Cancel and release the slot</button></form>
    <?php endif; ?>
  </aside>
</div>
<?php
$inlineScript = '<script>(function(){var f=document.getElementById("pay-form");function upd(){var m=f.querySelector("input[name=method]:checked").value;var card=m==="demo_card";document.getElementById("ref-label").textContent=card?"Card number":(m==="demo_nagad"?"Nagad number":"bKash number");document.getElementById("payer_ref").placeholder=card?"4242 4242 4242 4242":"01712345678";if(card&&/^01/.test(document.getElementById("payer_ref").value)){document.getElementById("payer_ref").value="4242 4242 4242 4242";}if(!card&&!/^01/.test(document.getElementById("payer_ref").value)){document.getElementById("payer_ref").value="' . e($user['phone']) . '";}}f.querySelectorAll("input[name=method]").forEach(function(r){r.addEventListener("change",upd);});upd();})();</script>';
require dirname(__DIR__) . '/includes/app_footer.php';
