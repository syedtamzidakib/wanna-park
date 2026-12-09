<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('admin');
$c = Database::fetch(
    "SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer') AS customers,
            (SELECT COUNT(*) FROM parking_partners WHERE status = 'approved') AS partners,
            (SELECT COUNT(*) FROM parking_partners WHERE status = 'pending') AS pending_partners,
            (SELECT COUNT(*) FROM parking_facilities WHERE status = 'approved') AS facilities,
            (SELECT COUNT(*) FROM parking_facilities WHERE status = 'pending') AS pending_facilities,
            (SELECT COUNT(*) FROM parking_slots s JOIN parking_facilities f ON f.id = s.facility_id WHERE f.status = 'approved') AS slots,
            (SELECT COUNT(*) FROM bookings WHERE status = 'active') AS parked,
            (SELECT COUNT(*) FROM bookings WHERE DATE(created_at) = :d) AS bookings_today,
            (SELECT COUNT(*) FROM complaints WHERE status IN ('open','in_review')) AS complaints,
            (SELECT COUNT(*) FROM sensors WHERE status <> 'online') AS sensors_down,
            (SELECT COUNT(*) FROM sensors) AS sensors",
    ['d' => now()->format('Y-m-d')]
);
$occ = Database::fetch(
    "SELECT SUM(s.occupancy_state = 'occupied') AS occ, COUNT(*) AS total FROM parking_slots s JOIN parking_facilities f ON f.id = s.facility_id
      WHERE f.status = 'approved' AND s.status = 'active'"
);
$occPct = $occ['total'] ? round($occ['occ'] / $occ['total'] * 100) : 0;
$revToday = ReportService::revenueToday(null);
$revMonth = ReportService::revenueThisMonth(null);
$series = ReportService::revenueSeries(null, 14);
$chart = [];
foreach ($series as $d => $v) {
    $chart[dt($d)->format('j M')] = $v;
}
$counts = ReportService::statusCounts(null, now()->modify('-30 days')->format('Y-m-d H:i:s'));
$perf = ReportService::facilityPerformance(null);
$pendingPartners = Database::fetchAll("SELECT p.*, u.full_name, u.email FROM parking_partners p JOIN users u ON u.id = p.user_id WHERE p.status = 'pending' ORDER BY p.created_at LIMIT 5");
$pendingFac = Database::fetchAll("SELECT f.*, p.business_name FROM parking_facilities f JOIN parking_partners p ON p.id = f.partner_id WHERE f.status = 'pending' ORDER BY f.created_at LIMIT 5");
$activity = Database::fetchAll('SELECT a.*, u.full_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC, a.id DESC LIMIT 8');

page_title('Admin overview');
$active = 'dashboard';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Platform overview</h1><p>Sylhet · <?= e(fmt_datetime(now())) ?></p></div><a class="btn btn-outline" href="<?= e(url('admin/reports.php')) ?>"><?= icon('chart', 16) ?> Full reports</a></div>

<?php if ($c['pending_partners'] || $c['pending_facilities'] || $c['complaints']): ?>
<div class="alert alert-info"><?= icon('bell', 18) ?><div>Waiting for you:
  <?php if ($c['pending_partners']): ?><a class="link" href="<?= e(url('admin/users.php', ['role' => 'partner', 'status' => 'pending'])) ?>"><?= (int) $c['pending_partners'] ?> partner application(s)</a> · <?php endif; ?>
  <?php if ($c['pending_facilities']): ?><a class="link" href="<?= e(url('admin/facilities.php', ['status' => 'pending'])) ?>"><?= (int) $c['pending_facilities'] ?> car park(s) to review</a> · <?php endif; ?>
  <?php if ($c['complaints']): ?><a class="link" href="<?= e(url('admin/complaints.php')) ?>"><?= (int) $c['complaints'] ?> open complaint(s)</a><?php endif; ?>
</div></div>
<?php endif; ?>

<div class="grid grid-4 mb-3">
  <?= stat_tile('wallet', 'Revenue today', e(money($revToday)), 'Month ' . e(money($revMonth)) . ' · commission ' . e(money(PricingService::split($revMonth)['platform'])), true) ?>
  <?= stat_tile('ticket', 'Bookings today', (string) (int) $c['bookings_today'], (int) $c['parked'] . ' vehicles parked now') ?>
  <?= stat_tile('gauge', 'City occupancy', $occPct . '%', (int) $occ['occ'] . ' of ' . (int) $occ['total'] . ' active spaces') ?>
  <?= stat_tile('radio', 'Sensors', ((int) $c['sensors'] - (int) $c['sensors_down']) . ' / ' . (int) $c['sensors'], (int) $c['sensors_down'] ? (int) $c['sensors_down'] . ' offline or faulty' : 'all online') ?>
</div>
<div class="grid grid-4 mb-3">
  <?= stat_tile('users', 'Customers', (string) (int) $c['customers']) ?>
  <?= stat_tile('briefcase', 'Partners', (string) (int) $c['partners'], (int) $c['pending_partners'] . ' pending') ?>
  <?= stat_tile('building', 'Live car parks', (string) (int) $c['facilities'], (int) $c['pending_facilities'] . ' pending') ?>
  <?= stat_tile('grid', 'Spaces', (string) (int) $c['slots']) ?>
</div>

<div class="grid grid-main">
  <div class="stack">
    <section class="card"><div class="card-head"><h3>Net revenue · 14 days</h3></div><?= bar_chart($chart, ['money' => true, 'color' => 'brand', 'every' => 2]) ?></section>
    <section class="card"><h3>Booking outcomes · 30 days</h3><?= status_bars($counts) ?></section>
    <section class="card card-flush">
      <div class="card-head" style="padding:20px 20px 0"><h3>Car parks right now</h3><a class="small link" href="<?= e(url('admin/facilities.php')) ?>">Manage</a></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Car park</th><th>Occupancy</th><th class="num">Free</th><th class="num">30-day revenue</th><th></th></tr></thead>
        <tbody><?php foreach ($perf as $r): ?>
          <tr><td><strong><?= e($r['name']) ?></strong><div class="cell-sub"><?= e($r['area']) ?></div></td>
            <td style="min-width:160px"><?= capacity_meter($r['stats']) ?></td><td class="num"><?= (int) $r['stats']['available'] ?></td><td class="num"><?= e(money($r['revenue'])) ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/iot.php', ['facility' => $r['id']])) ?>">Live</a></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h3>Approvals</h3></div>
      <?php if (!$pendingPartners && !$pendingFac): ?><p class="small muted mb-0">Nothing waiting.</p><?php endif; ?>
      <?php foreach ($pendingPartners as $p): ?>
        <a class="row mb-1" href="<?= e(url('admin/users.php', ['role' => 'partner', 'status' => 'pending'])) ?>"><span class="notif-icon"><?= icon('briefcase', 18) ?></span><span class="small grow"><strong><?= e($p['business_name']) ?></strong><br><span class="muted">Partner application · <?= e(time_ago($p['created_at'])) ?></span></span></a>
      <?php endforeach; ?>
      <?php foreach ($pendingFac as $f): ?>
        <a class="row mb-1" href="<?= e(url('admin/facilities.php', ['status' => 'pending'])) ?>"><span class="notif-icon"><?= icon('building', 18) ?></span><span class="small grow"><strong><?= e($f['name']) ?></strong><br><span class="muted"><?= e($f['business_name']) ?> · <?= e(time_ago($f['created_at'])) ?></span></span></a>
      <?php endforeach; ?>
    </section>
    <section class="card">
      <div class="card-head"><h3>Recent activity</h3><a class="small link" href="<?= e(url('admin/activity.php')) ?>">All</a></div>
      <?php foreach ($activity as $a): ?>
        <div class="small mb-1"><strong><?= e($a['full_name'] ?? 'System') ?></strong> · <?= e(str_replace(['.', '_'], ' ', $a['action'])) ?><?= $a['details'] ? ' — ' . e(mb_strimwidth($a['details'], 0, 60, '…')) : '' ?><br><span class="muted"><?= e(time_ago($a['created_at'])) ?></span></div>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
