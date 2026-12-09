<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$rows = PaymentService::forUser((int) $user['id']);
$paid = 0.0; $refunded = 0.0;
foreach ($rows as $p) {
    if ($p['status'] !== 'success') { continue; }
    if ($p['purpose'] === 'refund') { $refunded += (float) $p['amount']; } else { $paid += (float) $p['amount']; }
}
$due = Database::fetchAll("SELECT booking_code, overstay_amount FROM bookings WHERE user_id = :u AND payment_status = 'overstay_due'", ['u' => (int) $user['id']]);

page_title('Payments');
$active = 'payments';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Payments</h1><p>Every charge and refund on your account. All payments in this project are demo transactions — no real money moves.</p></div></div>
<?php foreach ($due as $d): ?>
  <div class="alert alert-error"><?= icon('alert', 18) ?><div>Overstay charge of <strong><?= e(money($d['overstay_amount'])) ?></strong> due for <?= e($d['booking_code']) ?>. <a class="link" href="<?= e(url('customer/pay.php', ['code' => $d['booking_code']])) ?>">Pay now</a></div></div>
<?php endforeach; ?>
<div class="grid grid-3 mb-3">
  <?= stat_tile('wallet', 'Total paid', e(money($paid))) ?>
  <?= stat_tile('refresh', 'Refunded', e(money($refunded))) ?>
  <?= stat_tile('receipt', 'Net spent', e(money($paid - $refunded))) ?>
</div>
<section class="card card-flush">
  <?php if (!$rows): ?><div style="padding:24px"><?= empty_state('receipt', 'No payments yet', 'Your receipts will appear here.') ?></div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date</th><th>Transaction</th><th>Booking</th><th>Purpose</th><th>Method</th><th>Status</th><th class="num">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_datetime($p['paid_at'] ?? $p['created_at'])) ?></td>
        <td class="mono small"><?= e($p['transaction_id']) ?></td>
        <td><a class="link" href="<?= e(url('customer/booking.php', ['code' => $p['booking_code']])) ?>"><?= e($p['booking_code']) ?></a><div class="cell-sub"><?= e($p['facility_name']) ?></div></td>
        <td><?= e(label($p['purpose'])) ?></td>
        <td><?= e(payment_method_label($p['method'])) ?><?php if ($p['payer_reference']): ?><div class="cell-sub"><?= e($p['payer_reference']) ?></div><?php endif; ?></td>
        <td><?= status_badge($p['status']) ?></td>
        <td class="num nowrap"><?= $p['purpose'] === 'refund' ? '<span style="color:var(--brand-ink)">+' . e(money($p['amount'])) . '</span>' : e(money($p['amount'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
