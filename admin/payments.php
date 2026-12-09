<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
$purpose = in_array(input('purpose'), ['booking', 'overstay', 'refund', 'extension'], true) ? input('purpose') : '';
$status = in_array(input('status'), ['pending', 'success', 'failed'], true) ? input('status') : '';
$method = array_key_exists((string) input('method'), ['demo_bkash' => 1, 'demo_nagad' => 1, 'demo_card' => 1, 'cash' => 1, 'refund_original' => 1]) ? input('method') : '';
$q = trim((string) input('q', ''));
$where = ['1=1'];
$params = [];
foreach (['purpose' => $purpose, 'status' => $status, 'method' => $method] as $col => $val) {
    if ($val !== '') {
        $where[] = "p.{$col} = :{$col}";
        $params[$col] = $val;
    }
}
if ($q !== '') {
    $where[] = '(p.transaction_id LIKE :q1 OR b.booking_code LIKE :q2 OR u.full_name LIKE :q3)';
    $params += ['q1' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%"];
}
$sql = 'SELECT p.*, b.booking_code, u.full_name, f.name AS facility_name FROM payments p
          JOIN bookings b ON b.id = p.booking_id JOIN users u ON u.id = p.user_id JOIN parking_facilities f ON f.id = b.facility_id
         WHERE ' . implode(' AND ', $where) . ' ORDER BY p.created_at DESC, p.id DESC';
if (input('export') === 'csv') {
    $rows = Database::fetchAll($sql . ' LIMIT 20000', $params);
    ReportService::streamCsv('wanna-park-payments-' . now()->format('Ymd') . '.csv', ['Transaction', 'Booking', 'Customer', 'Car park', 'Purpose', 'Method', 'Status', 'Amount', 'Paid at', 'Failure'],
        array_map(static fn ($p) => [$p['transaction_id'], $p['booking_code'], $p['full_name'], $p['facility_name'], $p['purpose'], $p['method'], $p['status'], $p['amount'], $p['paid_at'], $p['failure_reason']], $rows));
}
$rows = Database::fetchAll($sql . ' LIMIT 300', $params);
$tot = Database::fetch(
    "SELECT COALESCE(SUM(CASE WHEN status = 'success' AND purpose <> 'refund' THEN amount END), 0) AS collected,
            COALESCE(SUM(CASE WHEN status = 'success' AND purpose = 'refund' THEN amount END), 0) AS refunded,
            SUM(status = 'failed') AS failed, COALESCE(SUM(CASE WHEN status = 'pending' THEN amount END), 0) AS pending
       FROM payments"
);
page_title('Payments');
$active = 'payments';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Payments</h1><p>All transactions are <strong>simulated</strong> (demo bKash, Nagad, card, gate cash). No real money is processed.</p></div></div>
<div class="grid grid-4 mb-3">
  <?= stat_tile('wallet', 'Collected', e(money($tot['collected'])), '', true) ?>
  <?= stat_tile('refresh', 'Refunded', e(money($tot['refunded']))) ?>
  <?= stat_tile('timer', 'Outstanding overstay', e(money($tot['pending']))) ?>
  <?= stat_tile('x-circle', 'Failed attempts', (string) (int) $tot['failed']) ?>
</div>
<form method="get" class="filters mb-2">
  <div class="input-icon" style="min-width:220px"><?= icon('search', 16) ?><input class="input input-sm" name="q" value="<?= e($q) ?>" placeholder="Txn, booking, customer"></div>
  <select class="input input-sm" name="purpose" data-autosubmit><option value="">Any purpose</option><?php foreach (['booking', 'extension', 'overstay', 'refund'] as $x): ?><option value="<?= $x ?>" <?= $purpose === $x ? 'selected' : '' ?>><?= e(label($x)) ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="method" data-autosubmit><option value="">Any method</option><?php foreach (['demo_bkash', 'demo_nagad', 'demo_card', 'cash', 'refund_original'] as $x): ?><option value="<?= $x ?>" <?= $method === $x ? 'selected' : '' ?>><?= e(payment_method_label($x)) ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="status" data-autosubmit><option value="">Any status</option><?php foreach (['success', 'pending', 'failed'] as $x): ?><option value="<?= $x ?>" <?= $status === $x ? 'selected' : '' ?>><?= e(label($x)) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm" type="submit">Filter</button>
  <a class="btn btn-outline btn-sm" href="<?= e(url('admin/payments.php', array_filter(['q' => $q, 'purpose' => $purpose, 'method' => $method, 'status' => $status, 'export' => 'csv']))) ?>"><?= icon('download', 16) ?> CSV</a>
</form>
<section class="card card-flush"><div class="table-wrap"><table class="table">
  <thead><tr><th>Transaction</th><th>Booking</th><th>Purpose</th><th>Method</th><th>Status</th><th class="num">Amount</th></tr></thead>
  <tbody><?php foreach ($rows as $p): ?>
    <tr><td class="mono small"><?= e($p['transaction_id']) ?><div class="cell-sub"><?= e(fmt_datetime($p['paid_at'] ?? $p['created_at'])) ?></div></td>
      <td><a class="link" href="<?= e(url('admin/bookings.php', ['q' => $p['booking_code']])) ?>"><?= e($p['booking_code']) ?></a><div class="cell-sub"><?= e($p['full_name']) ?> · <?= e($p['facility_name']) ?></div></td>
      <td><?= e(label($p['purpose'])) ?></td><td><?= e(payment_method_label($p['method'])) ?><?php if ($p['payer_reference']): ?><div class="cell-sub"><?= e($p['payer_reference']) ?></div><?php endif; ?></td>
      <td><?= status_badge($p['status']) ?><?php if ($p['failure_reason']): ?><div class="cell-sub"><?= e($p['failure_reason']) ?></div><?php endif; ?></td>
      <td class="num"><?= $p['purpose'] === 'refund' ? '−' : '' ?><?= e(money($p['amount'])) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div><?php if (!$rows): ?><div style="padding:24px"><?= empty_state('receipt', 'No payments', 'Try another filter.') ?></div><?php endif; ?></section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
