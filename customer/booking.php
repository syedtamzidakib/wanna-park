<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$b = Booking::findOwnedByCode((string) input('code'), (int) $user['id']);
if (!$b) {
    abort(404, 'Booking not found — check the Booking ID.');
}

if (is_post()) {
    csrf_verify();
    $action = (string) input('action');
    try {
        if ($action === 'extend') {
            $newEnd = dt($b['end_time'])->modify('+' . max(30, input_int('extra')) . ' minutes');
            $r = BookingService::extend((int) $b['id'], (int) $user['id'], $newEnd, (string) input('method', 'demo_bkash'));
            flash('success', 'Extended until ' . fmt_time($newEnd) . '. Demo payment of ' . money($r['extra_amount']) . ' recorded.');
        } elseif ($action === 'review') {
            if ($b['status'] !== 'completed') {
                throw new DomainException('You can review after your parking is completed.');
            }
            $rating = input_int('rating');
            if ($rating < 1 || $rating > 5) {
                throw new DomainException('Choose a rating from 1 to 5 stars.');
            }
            if (Database::value('SELECT COUNT(*) FROM reviews WHERE booking_id = :b', ['b' => (int) $b['id']])) {
                throw new DomainException('You already reviewed this booking.');
            }
            Database::insert('reviews', [
                'booking_id' => (int) $b['id'], 'user_id' => (int) $user['id'], 'facility_id' => (int) $b['facility_id'],
                'rating' => $rating, 'comment' => mb_substr((string) input('comment', ''), 0, 1000) ?: null, 'created_at' => now_sql(),
            ]);
            flash('success', 'Thanks for your review!');
        }
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect('customer/booking.php', ['code' => $b['booking_code']]);
}

$payments = Booking::payments((int) $b['id']);
$cancellation = Database::fetch('SELECT * FROM cancellations WHERE booking_id = :b', ['b' => (int) $b['id']]);
$review = Database::fetch('SELECT * FROM reviews WHERE booking_id = :b', ['b' => (int) $b['id']]);
$preview = BookingService::cancellationPreview($b);
$qrUrl = absolute_url('partner/checkin.php', ['t' => $b['qr_token']]);
$start = dt($b['start_time']);
$end = dt($b['end_time']);
$canCancel = $b['status'] === 'pending' || ($b['status'] === 'confirmed' && now() < $start);
$canExtend = in_array($b['status'], ['confirmed', 'active'], true);
$showQr = in_array($b['status'], ['confirmed', 'active'], true);

page_title('Booking ' . $b['booking_code']);
$active = 'bookings';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head no-print">
  <div><a class="muted small" href="<?= e(url('customer/bookings.php')) ?>"><?= icon('arrow-left', 14) ?> My bookings</a><h1 class="mt-1">Booking <?= e($b['booking_code']) ?></h1><p><?= e(Booking::statusHelp($b)) ?></p></div>
  <div class="row row-wrap">
    <?php if ($showQr): ?><button class="btn btn-outline btn-sm" data-print><?= icon('printer', 16) ?> Print e-ticket</button><?php endif; ?>
    <a class="btn btn-outline btn-sm" href="<?= e(url('facility.php', ['id' => $b['facility_id']])) ?>"><?= icon('repeat', 16) ?> Book again</a>
  </div>
</div>

<?php if ($b['status'] === 'pending'): ?>
  <div class="alert alert-warning no-print"><?= icon('timer', 18) ?><div>Payment pending — the slot is held for <span class="countdown" data-countdown="<?= e(dt($b['hold_expires_at'])->format(DATE_ATOM)) ?>" data-reload>--:--</span>. <a class="link" href="<?= e(url('customer/pay.php', ['code' => $b['booking_code']])) ?>">Pay now</a></div></div>
<?php endif; ?>
<?php if ($b['payment_status'] === 'overstay_due'): ?>
  <div class="alert alert-error no-print"><?= icon('alert', 18) ?><div>You stayed <?= e(fmt_minutes((int) $b['overstay_minutes'])) ?> past your booking. An overstay charge of <strong><?= e(money($b['overstay_amount'])) ?></strong> is due. <a class="link" href="<?= e(url('customer/pay.php', ['code' => $b['booking_code']])) ?>">Pay now</a> or pay at the gate.</div></div>
<?php endif; ?>
<?php if ($b['status'] === 'active' && $end < now()): ?>
  <div class="alert alert-error no-print"><?= icon('alert', 18) ?><div>Your booked time ended at <?= e(fmt_time($end)) ?>. Overstay charges start after <?= Setting::int('overstay_buffer_minutes') ?> minutes — extend below or check out at the gate.</div></div>
<?php endif; ?>

<div class="grid grid-main">
  <div class="stack">
    <article class="ticket">
      <div class="ticket-head">
        <div class="row-between">
          <div><div class="muted small" style="color:#a3a3ab">Booking ID</div><div class="code"><?= e($b['booking_code']) ?></div></div>
          <?= status_badge($b['status']) ?>
        </div>
        <div class="mt-1" style="color:#d0d0d5"><?= e($b['facility_name']) ?> · <?= e($b['facility_area']) ?></div>
      </div>
      <div class="ticket-body">
        <div>
          <?php if ($showQr): ?>
            <div class="qr-box" data-qr="<?= e($qrUrl) ?>" aria-label="Booking QR code"></div>
            <p class="hint text-center">Show this at the entrance</p>
          <?php else: ?>
            <div class="qr-box" style="aspect-ratio:1;color:var(--muted)"><div class="text-center"><?= icon('qr', 48) ?><p class="small mt-1 mb-0">QR available once<br>the booking is confirmed</p></div></div>
          <?php endif; ?>
        </div>
        <dl class="kv">
          <div><dt>Space</dt><dd style="font-size:1.5rem;font-weight:800;letter-spacing:-0.02em"><?= e($b['slot_code']) ?></dd></div>
          <div><dt>Type · Floor</dt><dd><?= e(slot_type_label($b['slot_type'])) ?> · <?= e(Slot::floorName($b['floor_label'])) ?></dd></div>
          <div><dt>Date</dt><dd><?= e(fmt_date($start)) ?></dd></div>
          <div><dt>Time</dt><dd><?= e(fmt_time($start)) ?> – <?= e(fmt_time($end)) ?></dd></div>
          <div><dt>Vehicle</dt><dd><span class="plate"><?= e($b['registration_number']) ?></span></dd></div>
          <div><dt>Paid</dt><dd><?= e(money($b['total_amount'])) ?> <?= status_badge($b['payment_status']) ?></dd></div>
        </dl>
      </div>
      <div class="ticket-cut"></div>
      <div style="padding:16px 24px" class="small muted">
        <?= icon('map-pin', 14) ?> <?= e($b['facility_address']) ?> · <?= icon('phone', 14) ?> <?= e($b['facility_phone']) ?><br>
        <?php if (in_array($b['status'], ['pending', 'confirmed'], true)): ?>Arrive between <?= e(fmt_time($start->modify('-' . Setting::int('early_checkin_minutes') . ' minutes'))) ?> and <?= e(fmt_time($start->modify('+' . Setting::int('grace_period_minutes') . ' minutes'))) ?>. <?php endif; ?>If your phone dies, staff can find this booking by its ID or your plate number<?= $showQr ? ', or open “Find my booking” on any phone' : '' ?>.
      </div>
    </article>

    <?php if ($b['status'] === 'completed' && !$review): ?>
      <section class="card no-print">
        <h3>How was your parking?</h3>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review">
          <div class="rating-input mb-2">
            <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>"><label for="r<?= $i ?>" title="<?= $i ?> stars"><?= icon('star', 30) ?></label><?php endfor; ?>
          </div>
          <div class="field"><textarea class="input" name="comment" maxlength="1000" placeholder="Was the space ready? Was check-in quick? (optional)"></textarea></div>
          <button class="btn" type="submit">Submit review</button>
        </form>
      </section>
    <?php elseif ($review): ?>
      <section class="card"><h3>Your review</h3><?= stars((float) $review['rating'], 18) ?><?php if ($review['comment']): ?><p class="mt-1 mb-0"><?= e($review['comment']) ?></p><?php endif; ?></section>
    <?php endif; ?>

    <section class="card no-print">
      <h3>Payments</h3>
      <?php if (!$payments): ?><p class="muted mb-0">No payments yet.</p><?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Transaction</th><th>Purpose</th><th>Method</th><th>Status</th><th class="num">Amount</th></tr></thead>
        <tbody><?php foreach ($payments as $p): ?>
          <tr><td><div class="cell-main mono"><?= e($p['transaction_id']) ?></div><div class="cell-sub"><?= e(fmt_datetime($p['paid_at'] ?? $p['created_at'])) ?></div></td>
            <td><?= e(label($p['purpose'])) ?></td><td><?= e(payment_method_label($p['method'])) ?><?php if ($p['payer_reference']): ?><div class="cell-sub"><?= e($p['payer_reference']) ?></div><?php endif; ?></td>
            <td><?= status_badge($p['status']) ?><?php if ($p['status'] === 'failed' && $p['failure_reason']): ?><div class="cell-sub"><?= e($p['failure_reason']) ?></div><?php endif; ?></td>
            <td class="num"><?= $p['purpose'] === 'refund' ? '−' : '' ?><?= e(money($p['amount'])) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </section>
  </div>

  <aside class="stack no-print">
    <section class="card">
      <h3>Timeline</h3>
      <ul class="timeline mt-2">
        <li class="done"><strong>Booked</strong><br><span class="muted"><?= e(fmt_datetime($b['created_at'])) ?></span></li>
        <?php $paid = array_filter($payments, static fn ($p) => $p['purpose'] === 'booking' && $p['status'] === 'success'); $paidRow = reset($paid); ?>
        <li class="<?= $paidRow ? 'done' : ($b['status'] === 'pending' ? 'now' : '') ?>"><strong>Paid</strong><br><span class="muted"><?= $paidRow ? e(fmt_datetime($paidRow['paid_at'])) : ($b['status'] === 'pending' ? 'Waiting for payment' : 'Not paid') ?></span></li>
        <?php if ($b['status'] === 'cancelled'): ?>
          <li class="done"><strong>Cancelled</strong><br><span class="muted"><?= e(fmt_datetime($cancellation['created_at'] ?? null)) ?><?= $cancellation && (float) $cancellation['refund_amount'] > 0 ? ' · refund ' . e(money($cancellation['refund_amount'])) : '' ?></span></li>
        <?php elseif (in_array($b['status'], ['expired', 'no_show'], true)): ?>
          <li class="done"><strong><?= $b['status'] === 'expired' ? 'Expired' : 'No-show' ?></strong><br><span class="muted">Slot released</span></li>
        <?php else: ?>
          <li class="<?= $b['checked_in_at'] ? 'done' : ($b['status'] === 'confirmed' ? 'now' : '') ?>"><strong>Checked in</strong><br><span class="muted"><?= $b['checked_in_at'] ? e(fmt_datetime($b['checked_in_at'])) . ($b['late_checkin'] ? ' · late arrival' : '') : 'From ' . e(fmt_time($start->modify('-' . Setting::int('early_checkin_minutes') . ' minutes'))) ?></span></li>
          <li class="<?= $b['checked_out_at'] ? 'done' : ($b['status'] === 'active' ? 'now' : '') ?>"><strong>Checked out</strong><br><span class="muted"><?= $b['checked_out_at'] ? e(fmt_datetime($b['checked_out_at'])) . ' · ' . e(fmt_minutes((int) $b['actual_minutes'])) . ' parked' : 'By ' . e(fmt_time($end)) ?></span></li>
        <?php endif; ?>
      </ul>
    </section>

    <?php if ($canExtend): ?>
      <section class="card">
        <h3>Need more time?</h3>
        <p class="muted small">Extend if the slot is free after <?= e(fmt_time($end)) ?>. Charged at <?= e(money($b['hourly_rate'])) ?>/h.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="extend">
          <div class="form-row">
            <div class="field"><label for="extra">Add</label><select class="input" id="extra" name="extra"><?php foreach ([30, 60, 90, 120, 180] as $m): ?><option value="<?= $m ?>"><?= fmt_minutes($m) ?> (<?= e(money(PricingService::amountFor((float) $b['hourly_rate'], $m))) ?>)</option><?php endforeach; ?></select></div>
            <div class="field"><label for="method">Pay with</label><select class="input" id="method" name="method"><option value="demo_bkash">bKash (demo)</option><option value="demo_nagad">Nagad (demo)</option><option value="demo_card">Card (demo)</option></select></div>
          </div>
          <button class="btn btn-block" type="submit"><?= icon('clock', 16) ?> Extend booking</button>
        </form>
      </section>
    <?php endif; ?>

    <?php if ($canCancel): ?>
      <section class="card">
        <h3>Cancel booking</h3>
        <p class="muted small"><?php if ($b['status'] === 'pending'): ?>Not paid yet — cancelling simply releases the slot.<?php else: ?>If you cancel now you get <strong><?= (float) $preview['percent'] ?>%</strong> back (<?= e(money($preview['amount'])) ?>). Full refund until <?= Setting::int('free_cancel_hours') ?>h before the start.<?php endif; ?></p>
        <form method="post" action="<?= e(url('customer/cancel.php')) ?>" data-confirm="Cancel booking <?= e($b['booking_code']) ?>?"><?= csrf_field() ?>
          <input type="hidden" name="code" value="<?= e($b['booking_code']) ?>">
          <div class="field"><select class="input" name="reason"><option>Plans changed</option><option>Found other parking</option><option>Booked the wrong time</option><option>Other</option></select></div>
          <button class="btn btn-danger-outline btn-block" type="submit">Cancel booking</button>
        </form>
      </section>
    <?php endif; ?>

    <section class="card card-tight">
      <a class="row" href="<?= e(url('customer/complaints.php', ['booking' => $b['booking_code']])) ?>"><span class="notif-icon"><?= icon('message', 18) ?></span><span class="grow"><strong>Problem with this booking?</strong><br><span class="muted small">Report it to Wanna Park support</span></span><?= icon('chevron-right', 18) ?></a>
    </section>
  </aside>
</div>
<?php
$scripts = ['vendor/qrcode.js'];
require dirname(__DIR__) . '/includes/app_footer.php';
