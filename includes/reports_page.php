<?php
/** Shared reports (partner: own car parks; admin: everything). Expects $scopeIds (array|null), $reportsBase. */
$perf = ReportService::facilityPerformance($scopeIds);
$series = ReportService::revenueSeries($scopeIds, 30);
$chart = [];
foreach ($series as $d => $v) {
    $chart[dt($d)->format('j M')] = $v;
}
$peak = ReportService::peakHours($scopeIds);
$peakChart = [];
foreach ($peak as $h => $n) {
    $peakChart[sprintf('%02d', $h)] = $n;
}
$counts = ReportService::statusCounts($scopeIds, now()->modify('-30 days')->format('Y-m-d H:i:s'));
$rev30 = array_sum($series);
$split = PricingService::split($rev30);
$avgDur = ReportService::averageDurationMinutes($scopeIds);
$finished = $counts['completed'] + $counts['no_show'];
$noShowRate = $finished ? round($counts['no_show'] / $finished * 100, 1) : 0;
$busiest = array_keys($peak, max($peak ?: [0]))[0] ?? 0;

if (input('export') === 'csv') {
    ReportService::streamCsv('wanna-park-report-' . now()->format('Ymd') . '.csv',
        ['Car park', 'Area', 'Bookings (30d)', 'No-shows (30d)', 'Net revenue (30d)', 'Partner share', 'Platform commission', 'Occupancy now %', 'Avg rating'],
        array_map(static fn ($r) => [$r['name'], $r['area'], $r['bookings'], $r['no_shows'], $r['revenue'], $r['split']['partner'], $r['split']['platform'], $r['stats']['occupancy_pct'], $r['rating'] ? round((float) $r['rating'], 2) : ''], $perf));
}
?>
<div class="page-head">
  <div><h1>Reports</h1><p>Last 30 days, calculated live from bookings and demo payments.</p></div>
  <div class="row"><a class="btn btn-outline btn-sm" href="<?= e(url($reportsBase . '/reports.php', ['export' => 'csv'])) ?>"><?= icon('download', 16) ?> Export CSV</a><button class="btn btn-ghost btn-sm" data-print><?= icon('printer', 16) ?> Print</button></div>
</div>
<div class="grid grid-4 mb-3">
  <?= stat_tile('wallet', 'Net revenue (30d)', e(money($rev30)), ($reportsBase === 'admin' ? 'Commission ' : 'Your share ') . e(money($reportsBase === 'admin' ? $split['platform'] : $split['partner'])), true) ?>
  <?= stat_tile('ticket', 'Bookings (30d)', (string) array_sum($counts), (int) $counts['completed'] . ' completed') ?>
  <?= stat_tile('clock', 'Average stay', e(fmt_minutes($avgDur)), 'busiest start hour ' . sprintf('%02d:00', $busiest)) ?>
  <?= stat_tile('x-circle', 'No-show rate', $noShowRate . '%', (int) $counts['cancelled'] . ' cancelled') ?>
</div>
<div class="grid grid-2 mb-3">
  <section class="card"><h3>Daily net revenue</h3><?= bar_chart($chart, ['money' => true, 'color' => 'brand', 'every' => 5, 'label' => 'Daily revenue']) ?></section>
  <section class="card"><h3>Bookings by start hour</h3><?= bar_chart($peakChart, ['every' => 3, 'label' => 'Bookings by hour']) ?></section>
</div>
<section class="card mb-3"><h3>Booking outcomes</h3><?= status_bars($counts) ?></section>
<section class="card card-flush">
  <div class="card-head" style="padding:20px 20px 0"><h3>By car park</h3></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Car park</th><th class="num">Bookings</th><th class="num">No-shows</th><th class="num">Net revenue</th><th class="num">Partner share</th><th class="num">Commission</th><th>Occupancy now</th><th>Rating</th></tr></thead>
    <tbody><?php foreach ($perf as $r): ?>
      <tr><td><strong><?= e($r['name']) ?></strong><div class="cell-sub"><?= e($r['area']) ?></div></td>
        <td class="num"><?= (int) $r['bookings'] ?></td><td class="num"><?= (int) $r['no_shows'] ?></td>
        <td class="num"><?= e(money($r['revenue'])) ?></td><td class="num"><?= e(money($r['split']['partner'])) ?></td><td class="num"><?= e(money($r['split']['platform'])) ?></td>
        <td style="min-width:140px"><?= capacity_meter($r['stats']) ?><div class="cell-sub"><?= (int) $r['stats']['occupancy_pct'] ?>%</div></td>
        <td><?= $r['rating'] ? stars((float) $r['rating'], 12) . ' ' . number_format((float) $r['rating'], 1) : '<span class="muted">—</span>' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<p class="small muted mt-2">Revenue = successful demo payments (bookings, extensions, overstay) minus refunds. Commission is <?= e((string) Setting::float('platform_commission_percent')) ?>% (Policies &amp; settings).</p>
