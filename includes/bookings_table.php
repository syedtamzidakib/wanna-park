<?php
/**
 * Shared bookings list for partner & admin. Expects: $scopeIds (array|null), $bookingsBase ('partner'|'admin'),
 * $facilityOptions (id => name). Handles CSV export and operator cancellation (full refund).
 */
$filters = [
    'facility_ids' => $scopeIds,
    'status' => (string) input('status', ''),
    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('date', '')) ? input('date') : '',
    'q' => trim((string) input('q', '')),
];
$fFacility = input_int('facility');
if ($fFacility && isset($facilityOptions[$fFacility])) {
    $filters['facility_ids'] = [$fFacility];
}

if (is_post() && input('action') === 'cancel') {
    csrf_verify();
    $b = Booking::find(input_int('booking_id'));
    if (!$b || ($scopeIds !== null && !in_array((int) $b['facility_id'], $scopeIds, true))) {
        abort(404);
    }
    try {
        $r = BookingService::cancel((int) $b['id'], (int) current_user_id(), 'Cancelled by ' . ($bookingsBase === 'admin' ? 'Wanna Park admin' : 'car park') . ': ' . trim((string) input('reason', 'operational reasons')), true);
        flash('success', $b['booking_code'] . ' cancelled. Customer refunded ' . money($r['refund_amount']) . ' in full and notified.');
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect_back($bookingsBase . '/bookings.php');
}

$rows = Booking::search($filters, input('export') ? 5000 : 300);

if (input('export') === 'csv') {
    ReportService::streamCsv('wanna-park-bookings-' . now()->format('Ymd-His') . '.csv',
        ['Booking ID', 'Car park', 'Slot', 'Customer', 'Phone', 'Vehicle', 'Start', 'End', 'Status', 'Payment', 'Rate/h', 'Base', 'Overstay', 'Total', 'Checked in', 'Checked out'],
        array_map(static fn ($b) => [$b['booking_code'], $b['facility_name'], $b['slot_code'], $b['customer_name'], $b['customer_phone'], $b['registration_number'],
            $b['start_time'], $b['end_time'], $b['status'], $b['payment_status'], $b['hourly_rate'], $b['base_amount'], $b['overstay_amount'], $b['total_amount'],
            $b['checked_in_at'], $b['checked_out_at']], $rows));
}
$exportUrl = url($bookingsBase . '/bookings.php', array_filter(['status' => $filters['status'], 'date' => $filters['date'], 'q' => $filters['q'], 'facility' => $fFacility ?: null, 'export' => 'csv']));
?>
<form method="get" class="filters mb-2">
  <div class="input-icon" style="min-width:240px"><?= icon('search', 16) ?><input class="input input-sm" name="q" value="<?= e($filters['q']) ?>" placeholder="Booking ID, plate, name, phone"></div>
  <?php if (count($facilityOptions) > 1): ?>
  <select class="input input-sm" name="facility" data-autosubmit aria-label="Car park"><option value="">All car parks</option><?php foreach ($facilityOptions as $id => $n): ?><option value="<?= (int) $id ?>" <?= $fFacility === (int) $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <select class="input input-sm" name="status" data-autosubmit aria-label="Status"><option value="">Any status</option><?php foreach (Booking::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($s === 'no_show' ? 'No-show' : label($s)) ?></option><?php endforeach; ?></select>
  <input class="input input-sm" type="date" name="date" value="<?= e($filters['date']) ?>" data-autosubmit aria-label="Date">
  <button class="btn btn-sm" type="submit">Filter</button>
  <?php if ($filters['q'] || $filters['status'] || $filters['date'] || $fFacility): ?><a class="btn btn-ghost btn-sm" href="<?= e(url($bookingsBase . '/bookings.php')) ?>">Clear</a><?php endif; ?>
  <a class="btn btn-outline btn-sm" href="<?= e($exportUrl) ?>"><?= icon('download', 16) ?> CSV</a>
</form>
<section class="card card-flush">
  <?php if (!$rows): ?><div style="padding:24px"><?= empty_state('ticket', 'No bookings found', 'Try another filter.') ?></div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Booking</th><th>Customer &amp; vehicle</th><th>Time</th><th>Status</th><th class="num">Total</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $b): ?>
      <tr>
        <td><strong class="mono"><?= e($b['booking_code']) ?></strong><div class="cell-sub"><?= e($b['slot_code']) ?> · <?= e($b['facility_name']) ?></div></td>
        <td><?= e($b['customer_name']) ?> <span class="cell-sub"><?= e($b['customer_phone']) ?></span><div><span class="plate"><?= e($b['registration_number']) ?></span></div></td>
        <td class="nowrap"><?= e(fmt_date($b['start_time'], 'j M')) ?> · <?= e(fmt_time($b['start_time'])) ?>–<?= e(fmt_time($b['end_time'])) ?><?php if ($b['checked_in_at']): ?><div class="cell-sub">In <?= e(fmt_time($b['checked_in_at'])) ?><?= $b['checked_out_at'] ? ' · out ' . e(fmt_time($b['checked_out_at'])) : '' ?></div><?php endif; ?></td>
        <td><?= status_badge($b['status']) ?><div class="mt-1"><?= status_badge($b['payment_status']) ?></div></td>
        <td class="num"><?= e(money($b['total_amount'])) ?><?php if ((float) $b['overstay_amount'] > 0): ?><div class="cell-sub">incl. <?= e(money($b['overstay_amount'])) ?> overstay</div><?php endif; ?></td>
        <td class="nowrap text-right">
          <?php if ($bookingsBase === 'partner'): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('partner/checkin.php', ['id' => $b['id']])) ?>">Open</a><?php endif; ?>
          <?php if (in_array($b['status'], ['pending', 'confirmed'], true)): ?>
            <form method="post" style="display:inline" data-confirm="Cancel <?= e($b['booking_code']) ?> and refund the customer in full?"><?= csrf_field() ?>
              <input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="reason" value="space unavailable">
              <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red-ink)">Cancel</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (count($rows) >= 300): ?><p class="pagination-note">Showing the latest 300 — use filters or export CSV for everything.</p><?php endif; ?>
  <?php endif; ?>
</section>
