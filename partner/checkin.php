<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$pid = (int) $partner['id'];
$uid = (int) $user['id'];

/** Load a booking only if it belongs to one of this partner's car parks. */
$ownBooking = static function (int $id) use ($pid): ?array {
    $b = $id ? Booking::find($id) : null;
    return ($b && (int) $b['partner_id'] === $pid) ? $b : null;
};

if (is_post()) {
    csrf_verify();
    $b = $ownBooking(input_int('booking_id'));
    if (!$b) {
        abort(404, 'Booking not found at your car parks.');
    }
    $id = (int) $b['id'];
    try {
        switch ((string) input('action')) {
            case 'checkin':
                CheckinService::checkIn($id, $uid, (string) input('plate_seen'), (bool) input('accept_late'));
                flash('success', $b['booking_code'] . ' checked in. Direct the driver to space ' . $b['slot_code'] . '.');
                break;
            case 'checkout':
                $s = CheckinService::checkOut($id, $uid);
                $msg = $b['booking_code'] . ' checked out after ' . fmt_minutes((int) $s['actual']) . '.';
                if ($s['overstay']['amount'] > 0) {
                    $msg .= ' Overstay ' . fmt_minutes((int) $s['overstay']['minutes']) . ' → ' . money($s['overstay']['amount']) . ' due (collect cash or the customer pays online).';
                } elseif ($s['refund'] > 0) {
                    $msg .= ' Early-departure credit of ' . money($s['refund']) . ' refunded.';
                }
                flash($s['overstay']['amount'] > 0 ? 'warning' : 'success', $msg);
                break;
            case 'cash':
                $p = PaymentService::collectOverstayCash($id, $uid);
                flash('success', 'Cash ' . money($p['amount']) . ' recorded for ' . $b['booking_code'] . '. Receipt ' . $p['transaction_id'] . '.');
                break;
            case 'reassign':
                $r = CheckinService::reassign($id, input_int('new_slot_id'), $uid, (string) input('note'));
                flash('success', 'Moved ' . $b['booking_code'] . ' from ' . $r['from'] . ' to ' . $r['to'] . '. The customer was notified.');
                break;
            case 'incident':
                CheckinService::logIncident((int) $b['facility_id'], (int) $b['slot_id'], $id, (string) input('incident_type'), (string) input('plate'), (string) input('notes'), $uid);
                flash('success', 'Incident logged for slot ' . $b['slot_code'] . '.');
                break;
        }
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect('partner/checkin.php', ['id' => $id]);
}

// --- Lookup -----------------------------------------------------------------
$q = trim((string) (input('q') ?? ''));
if (input('t')) {
    $q = 'checkin.php?t=' . preg_replace('/[^a-f0-9]/i', '', (string) input('t'));
}
$results = [];
$selected = null;
$notFound = false;
if (input_int('id')) {
    $selected = $ownBooking(input_int('id'));
} elseif ($q !== '') {
    $results = CheckinService::lookup($q, $pid);
    if (count($results) === 1) {
        $selected = $results[0];
    }
    $notFound = !$results;
    if ($notFound) {
        // Maybe it exists but at another operator's car park — say so without leaking details.
        $notFound = CheckinService::lookup($q, null) ? 'other' : 'none';
    }
}

$checks = $selected ? CheckinService::verify($selected, (string) input('plate', '')) : [];
$freeSlots = [];
if ($selected && in_array($selected['status'], ['confirmed', 'active'], true)) {
    $vehicle = Vehicle::find((int) $selected['vehicle_id']);
    $from = max(now(), dt($selected['start_time']));
    $to = dt($selected['end_time']) > $from ? dt($selected['end_time']) : $from->modify('+30 minutes');
    foreach (AvailabilityService::slotsForWindow((int) $selected['facility_id'], $from, $to, $vehicle) as $s) {
        if ($s['state'] === 'available' && $s['id'] !== (int) $selected['slot_id']) {
            $freeSlots[] = $s;
        }
    }
}

// --- Today at the gate ------------------------------------------------------
$ids = implode(',', $facilityIds ?: [0]);
$arrivals = Database::fetchAll(
    "SELECT b.booking_code, b.id, b.start_time, b.end_time, s.slot_code, v.registration_number, u.full_name
       FROM bookings b JOIN parking_slots s ON s.id = b.slot_id JOIN vehicles v ON v.id = b.vehicle_id JOIN users u ON u.id = b.user_id
      WHERE b.facility_id IN ($ids) AND b.status = 'confirmed' AND b.start_time BETWEEN :a AND :z ORDER BY b.start_time LIMIT 12",
    ['a' => now()->modify('-1 hour')->format('Y-m-d H:i:s'), 'z' => now()->modify('+3 hours')->format('Y-m-d H:i:s')]
);
$parked = Database::fetchAll(
    "SELECT b.booking_code, b.id, b.end_time, s.slot_code, v.registration_number
       FROM bookings b JOIN parking_slots s ON s.id = b.slot_id JOIN vehicles v ON v.id = b.vehicle_id
      WHERE b.facility_id IN ($ids) AND b.status = 'active' ORDER BY b.end_time LIMIT 100"
);
$dueCash = Database::fetchAll(
    "SELECT b.booking_code, b.id, b.overstay_amount, v.registration_number FROM bookings b JOIN vehicles v ON v.id = b.vehicle_id
      WHERE b.facility_id IN ($ids) AND b.payment_status = 'overstay_due' ORDER BY b.checked_out_at DESC LIMIT 10"
);

page_title('Check-in / out');
$active = 'checkin';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>Gate desk</h1><p>Scan the customer's QR code, or type the Booking ID or number plate.</p></div>
</div>

<div class="grid grid-main">
  <div class="stack">
    <section class="card">
      <form method="get" class="row row-wrap" id="lookup-form">
        <div class="input-icon grow" style="min-width:220px"><?= icon('search', 18) ?><input class="input" name="q" id="q" value="<?= e(input('t') ? '' : $q) ?>" placeholder="WP-7K3M9Q or plate e.g. Ga 11-4527" autocomplete="off" autofocus></div>
        <button class="btn" type="submit">Find</button>
        <button class="btn btn-outline" type="button" id="scan-btn"><?= icon('camera', 16) ?> Scan QR</button>
      </form>
      <div id="scanner-wrap" class="mt-2" hidden>
        <div class="scanner"><video id="scan-video" playsinline muted></video><div class="frame"></div><div class="scan-line"></div></div>
        <div class="row-between mt-1"><span class="small muted" id="scan-status">Starting camera…</span><button class="btn btn-ghost btn-sm" type="button" id="scan-stop">Stop</button></div>
      </div>
    </section>

    <?php if ($notFound === 'none'): ?>
      <div class="alert alert-error"><?= icon('x-circle', 18) ?><div>No booking found for “<?= e($q) ?>”. Check the code or plate and try again.</div></div>
    <?php elseif ($notFound === 'other'): ?>
      <div class="alert alert-error"><?= icon('ban', 18) ?><div>This booking is for a different car park, not one of yours. Do not admit the vehicle — ask the driver to check their ticket.</div></div>
    <?php endif; ?>

    <?php if (count($results) > 1): ?>
      <section class="card">
        <h3><?= count($results) ?> bookings match</h3>
        <?php foreach ($results as $r): ?>
          <a class="booking-row" href="<?= e(url('partner/checkin.php', ['id' => $r['id']])) ?>">
            <div class="grow"><strong><?= e($r['booking_code']) ?></strong> · <span class="plate"><?= e($r['registration_number']) ?></span><div class="cell-sub"><?= e($r['facility_name']) ?> · <?= e($r['slot_code']) ?> · <?= e(fmt_range($r['start_time'], $r['end_time'])) ?></div></div>
            <?= status_badge($r['status']) ?><?= icon('chevron-right', 18) ?>
          </a>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if ($selected): $b = $selected; ?>
      <section class="card">
        <div class="row-between" style="align-items:flex-start">
          <div>
            <div class="cell-sub"><?= e($b['facility_name']) ?></div>
            <h2 class="mb-0 mt-1" style="letter-spacing:-.02em"><?= e($b['booking_code']) ?></h2>
            <div class="mt-1"><?= status_badge($b['status']) ?> <?= status_badge($b['payment_status']) ?><?php if ($b['late_checkin']): ?> <span class="badge badge-amber">Late arrival</span><?php endif; ?></div>
          </div>
          <div class="text-right"><div class="muted small">Space</div><div style="font-size:2rem;font-weight:800;letter-spacing:-.03em;line-height:1"><?= e($b['slot_code']) ?></div><div class="small muted"><?= e(slot_type_label($b['slot_type'])) ?> · <?= e(Slot::floorName($b['floor_label'])) ?></div></div>
        </div>
        <dl class="kv mt-2">
          <div><dt>Customer</dt><dd><?= e($b['customer_name']) ?> · <?= e($b['customer_phone']) ?></dd></div>
          <div><dt>Vehicle</dt><dd><span class="plate"><?= e($b['registration_number']) ?></span> <?= e(trim(($b['color'] ?? '') . ' ' . ($b['brand'] ?? '') . ' ' . ($b['model'] ?? ''))) ?></dd></div>
          <div><dt>Booked time</dt><dd><?= e(fmt_range($b['start_time'], $b['end_time'])) ?></dd></div>
          <?php if ($b['checked_in_at']): ?><div><dt>Checked in</dt><dd><?= e(fmt_datetime($b['checked_in_at'])) ?></dd></div><?php endif; ?>
          <?php if ($b['checked_out_at']): ?><div><dt>Checked out</dt><dd><?= e(fmt_datetime($b['checked_out_at'])) ?> · <?= e(fmt_minutes((int) $b['actual_minutes'])) ?></dd></div><?php endif; ?>
        </dl>

        <?php if ($b['status'] === 'confirmed'): ?>
          <h3 class="mt-3">Verification</h3>
          <ul class="checklist">
            <?php foreach ($checks as [$lbl, $ok, $detail]): ?>
              <li class="<?= $ok === true ? 'ok' : ($ok === false ? 'bad' : 'unknown') ?>"><?= icon($ok === true ? 'check-circle' : ($ok === false ? 'x-circle' : 'eye'), 18) ?><div><strong><?= e($lbl) ?></strong><br><span class="small muted"><?= e($detail) ?></span></div></li>
            <?php endforeach; ?>
          </ul>
          <form method="post" class="mt-2"><?= csrf_field() ?>
            <input type="hidden" name="action" value="checkin"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
            <div class="field"><label for="plate_seen">Type the plate you see on the vehicle</label><input class="input" id="plate_seen" name="plate_seen" required placeholder="<?= e($b['registration_number']) ?>" autocomplete="off"><p class="hint">Spaces and dashes don't matter. It must match the booked vehicle.</p></div>
            <?php if (CheckinService::isLateArrival($b)): ?>
              <label class="check mb-2"><input type="checkbox" name="accept_late" value="1"> Accept late arrival (grace period has ended)</label>
            <?php endif; ?>
            <button class="btn btn-brand btn-lg" type="submit"><?= icon('log-in', 18) ?> Check in</button>
          </form>
        <?php elseif ($b['status'] === 'active'): ?>
          <?php $over = PricingService::overstay((float) $b['hourly_rate'], dt($b['end_time']), now()); ?>
          <div class="alert <?= $over['amount'] > 0 ? 'alert-warning' : 'alert-info' ?> mt-2"><?= icon('timer', 18) ?><div>
            <?php if ($over['amount'] > 0): ?>Overstayed by <?= e(fmt_minutes((int) $over['minutes'])) ?>. Checking out now adds <strong><?= e(money($over['amount'])) ?></strong>.
            <?php elseif (dt($b['end_time']) < now()): ?>Booking ended <?= e(time_ago($b['end_time'])) ?> — still inside the <?= Setting::int('overstay_buffer_minutes') ?>-minute buffer, no charge yet.
            <?php else: ?>Parked. Booking ends at <?= e(fmt_time($b['end_time'])) ?>.<?php endif; ?>
          </div></div>
          <form method="post" data-confirm="Check out <?= e($b['registration_number']) ?>?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="checkout"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
            <button class="btn btn-lg" type="submit"><?= icon('logout', 18) ?> Check out</button>
          </form>
        <?php elseif ($b['payment_status'] === 'overstay_due'): ?>
          <div class="alert alert-warning mt-2"><?= icon('wallet', 18) ?><div>Overstay charge of <strong><?= e(money($b['overstay_amount'])) ?></strong> is unpaid.</div></div>
          <form method="post" data-confirm="Record <?= e(money($b['overstay_amount'])) ?> cash received?"><?= csrf_field() ?>
            <input type="hidden" name="action" value="cash"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
            <button class="btn" type="submit"><?= icon('dollar', 16) ?> Collect <?= e(money($b['overstay_amount'])) ?> cash</button>
          </form>
        <?php else: ?>
          <div class="alert alert-info mt-2"><?= icon('info', 18) ?><div><?= e(Booking::statusHelp($b)) ?></div></div>
        <?php endif; ?>
      </section>

      <?php if (in_array($b['status'], ['confirmed', 'active'], true)): ?>
      <div class="grid grid-2">
        <section class="card">
          <h3><?= icon('repeat', 18) ?> Reassign space</h3>
          <p class="small muted">Use when the booked space is blocked (someone else parked there, or it's out of service).</p>
          <?php if (!$freeSlots): ?><p class="small mb-0">No other suitable space is free for this time.</p><?php else: ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reassign"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
            <div class="field"><select class="input" name="new_slot_id" required><?php foreach ($freeSlots as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['code']) ?> · <?= e($s['type_label']) ?> · <?= e($s['floor']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><input class="input" name="note" maxlength="200" placeholder="Reason (e.g. unbooked car in <?= e($b['slot_code']) ?>)"></div>
            <button class="btn btn-outline btn-block" type="submit">Move booking</button>
          </form>
          <?php endif; ?>
        </section>
        <section class="card">
          <h3><?= icon('flag', 18) ?> Log incident</h3>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="incident"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
            <div class="field"><select class="input" name="incident_type"><option value="occupied_reserved_slot">Reserved slot occupied</option><option value="wrong_vehicle">Wrong vehicle</option><option value="unauthorized_parking">Unauthorised parking</option><option value="overstay">Overstay</option><option value="sensor_fault">Sensor fault</option><option value="other">Other</option></select></div>
            <div class="field"><input class="input" name="plate" maxlength="30" placeholder="Plate of the other vehicle (optional)"></div>
            <div class="field"><input class="input" name="notes" maxlength="500" placeholder="What happened?"></div>
            <button class="btn btn-outline btn-block" type="submit">Log incident</button>
          </form>
        </section>
      </div>
      <?php endif; ?>
    <?php elseif (!$results && $notFound === false): ?>
      <section class="card"><?= empty_state('scan', 'Ready to scan', 'Look up a booking to verify and check the vehicle in or out. Customers without a phone can give their Booking ID or plate.') ?></section>
    <?php endif; ?>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h3>Arriving soon</h3><span class="badge badge-amber"><?= count($arrivals) ?></span></div>
      <?php if (!$arrivals): ?><p class="small muted mb-0">No arrivals in the next 3 hours.</p><?php endif; ?>
      <?php foreach ($arrivals as $a): ?>
        <a class="row mb-1" href="<?= e(url('partner/checkin.php', ['id' => $a['id']])) ?>"><span class="booking-date" style="width:54px"><strong style="font-size:.95rem"><?= e(fmt_time($a['start_time'])) ?></strong></span><span class="grow small"><strong><?= e($a['slot_code']) ?></strong> · <?= e($a['full_name']) ?><br><span class="plate plate-sm"><?= e($a['registration_number']) ?></span></span></a>
      <?php endforeach; ?>
    </section>
    <section class="card">
      <div class="card-head"><h3>Parked now</h3><span class="badge badge-red"><?= count($parked) ?></span></div>
      <?php if (!$parked): ?><p class="small muted mb-0">Nobody is checked in.</p><?php endif; ?>
      <?php foreach (array_slice($parked, 0, 12) as $a): $late = dt($a['end_time']) < now(); ?>
        <a class="row-between mb-1 small" style="flex-wrap:nowrap" href="<?= e(url('partner/checkin.php', ['id' => $a['id']])) ?>"><span><strong><?= e($a['slot_code']) ?></strong><br><span class="plate plate-sm"><?= e($a['registration_number']) ?></span></span><span class="nowrap <?= $late ? 'badge badge-violet' : 'muted' ?>"><?= $late ? 'Overdue' : 'until ' . e(fmt_time($a['end_time'])) ?></span></a>
      <?php endforeach; ?>
      <?php if (count($parked) > 12): ?><a class="small link" href="<?= e(url('partner/bookings.php', ['status' => 'active'])) ?>">+<?= count($parked) - 12 ?> more parked</a><?php endif; ?>
    </section>
    <?php if ($dueCash): ?>
    <section class="card">
      <div class="card-head"><h3>Overstay unpaid</h3></div>
      <?php foreach ($dueCash as $a): ?>
        <a class="row-between mb-1 small" href="<?= e(url('partner/checkin.php', ['id' => $a['id']])) ?>"><span><?= e($a['booking_code']) ?> · <span class="plate"><?= e($a['registration_number']) ?></span></span><strong><?= e(money($a['overstay_amount'])) ?></strong></a>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php
$scripts = ['vendor/jsQR.js', 'js/scanner.js'];
require dirname(__DIR__) . '/includes/app_footer.php';
