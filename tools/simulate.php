<?php
/**
 * Drive the SIMULATED sensor network from the terminal.
 *   php tools/simulate.php                 one tick for every approved car park
 *   php tools/simulate.php 1 --hour=18     replay 6 pm at car park #1 (jumps straight to that occupancy)
 *   php tools/simulate.php 1 --loop=10     tick every 10 seconds until Ctrl+C
 *   php tools/simulate.php 1 --scenario=unauthorized|early_leave|sensor_offline|restore_sensors
 *   php tools/simulate.php --send=70B3D5E750100025 --payload=115F012C   push one raw LoRa frame through the ingest service
 */
if (PHP_SAPI !== 'cli') {
    exit('Run from the command line.');
}
require dirname(__DIR__) . '/includes/bootstrap.php';
// Simple argument parsing (PHP's getopt() stops at the first plain argument).
$opts = [];
$fid = null;
foreach (array_slice($argv, 1) as $a) {
    if (ctype_digit($a)) {
        $fid = (int) $a;
    } elseif (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
if (isset($opts['send'])) {
    $r = SensorIngestService::ingestUplink((string) $opts['send'], (string) ($opts['payload'] ?? ''), -95, 7.0, 'hardware');
    echo "Slot {$r['slot_code']} → " . ($r['occupied'] ? 'occupied' : 'empty') . ($r['changed'] ? ' (changed)' : ' (no change)') . PHP_EOL;
    exit;
}
$ids = $fid ? [$fid] : array_map('intval', Database::column("SELECT id FROM parking_facilities WHERE status = 'approved'"));
if (isset($opts['scenario'])) {
    foreach ($ids as $id) {
        echo "#{$id}: " . SensorSimulator::scenario($id, (string) $opts['scenario']) . PHP_EOL;
    }
    exit;
}
$hour = isset($opts['hour']) ? (float) $opts['hour'] : null;
do {
    foreach ($ids as $id) {
        $r = SensorSimulator::tick($id, $hour, $hour !== null);
        printf("[%s] #%d target %d%% · %d uplinks · %d changes · %d%% occupied · %d free\n", date('H:i:s'), $id, $r['target_pct'], $r['uplinks'], count($r['changes']), $r['stats']['occupancy_pct'], $r['stats']['available']);
    }
    if (isset($opts['loop'])) {
        sleep(max(2, (int) $opts['loop']));
        MaintenanceService::run();
    }
} while (isset($opts['loop']));
