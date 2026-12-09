<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('partner');
$partner = Partner::current();

page_title('Partner overview');
$active = 'dashboard';

if ($partner['status'] !== 'approved') {
    require dirname(__DIR__) . '/includes/app_header.php';
    $steps = [
        ['Application received', true, fmt_datetime($partner['created_at'])],
        ['Admin review', $partner['status'] !== 'pending', $partner['status'] === 'pending' ? 'Usually within 1–2 working days' : label($partner['status'])],
        ['Add your car park & slots', false, 'Unlocked after approval'],
        ['Start accepting bookings', false, ''],
    ];
    ?>
    <div class="page-head"><div><h1>Welcome, <?= e($partner['business_name']) ?></h1><p>Your partner account is <?= e(strtolower(label($partner['status']))) ?>.</p></div></div>
    <?php if ($partner['status'] === 'pending'): ?>
      <div class="alert alert-info"><?= icon('clock', 18) ?><div>Thanks for applying! A Wanna Park admin is reviewing your business details (trade licence <?= e($partner['trade_license_no'] ?: 'not provided') ?>). You'll get a notification when you're approved.</div></div>
    <?php else: ?>
      <div class="alert alert-error"><?= icon('ban', 18) ?><div>Your application was <?= e(strtolower(label($partner['status']))) ?>.<?php if ($partner['review_note']): ?> Reason: <?= e($partner['review_note']) ?><?php endif; ?> Contact support@wannapark.test for help.</div></div>
    <?php endif; ?>
    <section class="card" style="max-width:640px">
      <h3>Onboarding</h3>
      <ul class="timeline mt-2">
        <?php foreach ($steps as [$t, $done, $sub]): ?><li class="<?= $done ? 'done' : '' ?>"><strong><?= e($t) ?></strong><?php if ($sub): ?><br><span class="muted"><?= e($sub) ?></span><?php endif; ?></li><?php endforeach; ?>
      </ul>
    </section>
    <?php
    require dirname(__DIR__) . '/includes/app_footer.php';
    exit;
}

require dirname(__DIR__) . '/includes/partner_context.php';
$ids = $facilityIds ?: [0];
$in = implode(',', array_map('intval', $ids));
$today = now()->format('Y-m-d');
$kpi = Database::fetch(
    "SELECT SUM(status = 'active') AS parked,
            SUM(status = 'confirmed' AND DATE(start_time) = :d1) AS arrivals,
            SUM(DATE(start_time) = :d2 AND status IN ('confirmed','active','completed')) AS today_total,
            SUM(payment_status = 'overstay_due') AS overstay_due
       FROM bookings WHERE facility_id IN ($in)",
    ['d1' => $today, 'd2' => $today]
);
$revToday = ReportService::revenueToday($ids);
$revMonth = ReportService::revenueThisMonth($ids);
$series = ReportService::revenueSeries($ids, 14);
$chartSeries = [];
foreach ($series as $d => $v) {
    $chartSeries[dt($d)->format('j M')] = $v;
}
$issues = [];
foreach ($approvedFacilities as $f) {
    foreach (SlotStateService::discrepancies(SlotStateService::forFacility((int) $f['id'])) as $s) {
        $issues[] = ['facility' => $f, 'slot' => $s];
    }
}
usort($issues, static fn ($a, $b) => ($b['slot']['verdict']['severity'] === 'critical') <=> ($a['slot']['verdict']['severity'] === 'critical'));
$recent = Database::fetchAll("SELECT b.*, s.slot_code, v.registration_number, u.full_name AS customer_name FROM bookings b JOIN parking_slots s ON s.id = b.slot_id JOIN vehicles v ON v.id = b.vehicle_id JOIN users u ON u.id = b.user_id WHERE b.facility_id IN ($in) ORDER BY b.created_at DESC LIMIT 8");
$openIncidents = (int) Database::value("SELECT COUNT(*) FROM slot_incidents WHERE facility_id IN ($in) AND status = 'open'");

require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1><?= e($partner['business_name']) ?></h1><p><?= count($approvedFacilities) ?> live car park<?= count($approvedFacilities) === 1 ? '' : 's' ?> · you keep <?= e((string) (100 - Setting::float('platform_commission_percent'))) ?>% of parking revenue</p></div>
  <div class="row"><a class="btn btn-outline" href="<?= e(url('partner/occupancy.php')) ?>"><?= icon('radio', 16) ?> Live map</a><a class="btn" href="<?= e(url('partner/checkin.php')) ?>"><?= icon('scan', 16) ?> Gate desk</a></div>
</div>

<div class="grid grid-4 mb-3">
  <?= stat_tile('wallet', 'Revenue today', e(money($revToday)), 'This month ' . e(money($revMonth)), true) ?>
  <?= stat_tile('car', 'Parked now', (string) (int) $kpi['parked'], (int) $kpi['overstay_due'] . ' overstay unpaid') ?>
  <?= stat_tile('log-in', 'Still to arrive today', (string) (int) $kpi['arrivals'], (int) $kpi['today_total'] . ' bookings today') ?>
  <?= stat_tile('alert', 'Needs attention', (string) count($issues), $openIncidents . ' open incident' . ($openIncidents === 1 ? '' : 's')) ?>
</div>

<div class="grid grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head"><div><h3>Net revenue · last 14 days</h3><p class="small muted mb-0">Successful demo payments minus refunds, before commission.</p></div><a class="small link" href="<?= e(url('partner/reports.php')) ?>">Reports</a></div>
      <?= bar_chart($chartSeries, ['money' => true, 'color' => 'brand', 'every' => 2, 'label' => 'Revenue last 14 days']) ?>
    </section>
    <section class="card">
      <div class="card-head"><h3>Car parks</h3><a class="small link" href="<?= e(url('partner/facilities.php')) ?>">Manage</a></div>
      <?php foreach ($facilities as $f): ?>
        <div class="booking-row">
          <span class="notif-icon"><?= icon(facility_type_icon($f['facility_type']), 18) ?></span>
          <div class="grow"><strong><?= e($f['name']) ?></strong> <?= $f['status'] !== 'approved' ? status_badge($f['status']) : '' ?><div class="mt-1"><?= capacity_meter($f['stats']) ?></div></div>
          <div class="text-right small"><strong><?= (int) $f['stats']['available'] ?></strong> free<br><span class="muted"><?= (int) $f['stats']['occupancy_pct'] ?>% full</span></div>
          <?php if ($f['status'] === 'approved'): ?><a class="btn btn-ghost btn-icon" href="<?= e(url('partner/occupancy.php', ['facility' => $f['id']])) ?>" aria-label="Live map"><?= icon('chevron-right', 18) ?></a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
    <section class="card card-flush">
      <div class="card-head" style="padding:20px 20px 0"><h3>Latest bookings</h3><a class="small link" href="<?= e(url('partner/bookings.php')) ?>">All bookings</a></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Booking</th><th>Customer</th><th>Time</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($recent as $b): ?>
          <tr><td class="nowrap"><a class="link mono" href="<?= e(url('partner/checkin.php', ['id' => $b['id']])) ?>"><?= e($b['booking_code']) ?></a><div class="cell-sub"><?= e($b['slot_code']) ?> · <?= e(money($b['total_amount'])) ?></div></td>
            <td><?= e($b['customer_name']) ?><div class="cell-sub"><span class="plate"><?= e($b['registration_number']) ?></span></div></td>
            <td><?= e(fmt_date($b['start_time'], 'j M')) ?><div class="cell-sub nowrap"><?= e(fmt_time($b['start_time'])) ?>–<?= e(fmt_time($b['end_time'])) ?></div></td><td><?= status_badge($b['status']) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h3>Needs attention</h3><span class="badge badge-violet"><?= count($issues) ?></span></div>
      <?php if (!$issues): ?><p class="small muted mb-0">All bookings match what the sensors see.</p><?php endif; ?>
      <?php foreach (array_slice($issues, 0, 8) as $i): $v = $i['slot']['verdict']; ?>
        <a class="row mb-1" style="align-items:flex-start" href="<?= e(url('partner/occupancy.php', ['facility' => $i['facility']['id']])) ?>">
          <span class="badge <?= $v['severity'] === 'critical' ? 'badge-red' : 'badge-violet' ?>"><?= e($i['slot']['slot_code']) ?></span>
          <span class="small"><strong><?= e($v['label']) ?></strong><br><span class="muted"><?= e($i['facility']['name']) ?></span></span>
        </a>
      <?php endforeach; ?>
      <?php if (count($issues) > 8): ?><p class="small muted mb-0">+<?= count($issues) - 8 ?> more on the live map</p><?php endif; ?>
    </section>
    <section class="card card-tight small">
      <strong>Payout split (this month)</strong>
      <?php $split = PricingService::split($revMonth); ?>
      <div class="row-between mt-1"><span class="muted">Your share</span><strong><?= e(money($split['partner'])) ?></strong></div>
      <div class="row-between"><span class="muted">Wanna Park commission (<?= e((string) Setting::float('platform_commission_percent')) ?>%)</span><span><?= e(money($split['platform'])) ?></span></div>
      <p class="muted mt-1 mb-0">Demo figures — no real settlement happens.</p>
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
