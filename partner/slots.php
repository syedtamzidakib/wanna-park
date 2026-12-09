<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$fac = Facility::findOwned(input_int('facility'), (int) $partner['id']);
if (!$fac) {
    abort(404, 'Car park not found.');
}
$fid = (int) $fac['id'];
$types = Slot::TYPES;
$errors = [];

if (is_post()) {
    csrf_verify();
    $action = (string) input('action');
    try {
        if ($action === 'bulk') {
            $floor = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) input('floor')));
            $zone = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) input('zone')));
            $type = (string) input('slot_type');
            $count = input_int('count');
            $withSensor = (bool) input('with_sensor');
            if ($floor === '' || strlen($floor) > 4 || $zone === '' || strlen($zone) > 3) {
                throw new DomainException('Floor (e.g. G, B1, L2) and zone (e.g. A) are required — letters and numbers only.');
            }
            if (!in_array($type, $types, true) || $count < 1 || $count > 100) {
                throw new DomainException('Choose a space type and a count between 1 and 100.');
            }
            $added = Database::transaction(static function () use ($fid, $floor, $zone, $type, $count, $withSensor) {
                $existing = array_flip(Database::column('SELECT slot_code FROM parking_slots WHERE facility_id = :f', ['f' => $fid]));
                $order = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) FROM parking_slots WHERE facility_id = :f', ['f' => $fid]);
                $n = 0;
                $i = 1;
                while ($n < $count && $i < 1000) {
                    $code = sprintf('%s-%s%02d', $floor, $zone, $i++);
                    if (isset($existing[$code])) {
                        continue;
                    }
                    $slotId = Database::insert('parking_slots', [
                        'facility_id' => $fid, 'slot_code' => $code, 'floor_label' => $floor, 'zone' => $zone, 'slot_type' => $type,
                        'is_reservable' => in_array($type, Slot::NON_BOOKABLE_TYPES, true) ? 0 : 1, 'status' => 'active',
                        'occupancy_state' => $withSensor ? 'empty' : 'unknown', 'sort_order' => ++$order, 'created_at' => now_sql(),
                    ]);
                    if ($withSensor) {
                        Database::insert('sensors', [
                            'facility_id' => $fid, 'slot_id' => $slotId, 'device_eui' => '70B3D5E75' . strtoupper(sprintf('%07X', 0x100000 + $slotId * 37)),
                            'status' => 'online', 'battery_percent' => 100, 'last_seen_at' => now_sql(), 'installed_at' => now_sql(),
                        ]);
                    }
                    $n++;
                }
                return $n;
            });
            ActivityLog::record('slots.added', 'facility', $fid, "{$added} × {$type} on {$floor}-{$zone}");
            flash('success', "Added {$added} space(s) on floor {$floor}, zone {$zone}" . ($withSensor ? ' with simulated sensors.' : '.'));
        } elseif ($action === 'update') {
            $slot = Slot::find(input_int('slot_id'));
            if (!$slot || (int) $slot['facility_id'] !== $fid) {
                abort(404);
            }
            $type = (string) input('slot_type');
            $status = (string) input('status');
            if (!in_array($type, $types, true) || !in_array($status, ['active', 'maintenance', 'disabled'], true)) {
                throw new DomainException('Invalid slot settings.');
            }
            $reservable = in_array($type, Slot::NON_BOOKABLE_TYPES, true) ? 0 : (input('is_reservable') ? 1 : 0);
            $future = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE slot_id = :s AND status IN ('pending','confirmed','active') AND end_time > :n", ['s' => (int) $slot['id'], 'n' => now_sql()]);
            if ($future && ($status !== 'active' || !$reservable || $type !== $slot['slot_type'])) {
                throw new DomainException("{$slot['slot_code']} has {$future} upcoming/active booking(s). Reassign or cancel them first (Bookings page), then change the space.");
            }
            Database::update('parking_slots', ['slot_type' => $type, 'status' => $status, 'is_reservable' => $reservable], ['id' => (int) $slot['id']]);
            ActivityLog::record('slot.updated', 'slot', (int) $slot['id'], "{$slot['slot_code']}: {$type}, {$status}, reservable {$reservable}");
            flash('success', "{$slot['slot_code']} updated.");
        } elseif ($action === 'delete') {
            $slot = Slot::find(input_int('slot_id'));
            if (!$slot || (int) $slot['facility_id'] !== $fid) {
                abort(404);
            }
            if ((int) Database::value('SELECT COUNT(*) FROM bookings WHERE slot_id = :s', ['s' => (int) $slot['id']])) {
                throw new DomainException("{$slot['slot_code']} has booking history, so it can't be deleted. Set it to Disabled instead.");
            }
            Database::query('DELETE FROM parking_slots WHERE id = :id', ['id' => (int) $slot['id']]);
            flash('success', "{$slot['slot_code']} deleted.");
        }
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect('partner/slots.php', ['facility' => $fid, 'floor' => input('floor_view')]);
}

$slots = Slot::forFacility($fid);
$byFloor = Slot::byFloor($slots);
$floorView = (string) input('floor', '');
if (!isset($byFloor[$floorView])) {
    $floorView = (string) array_key_first($byFloor);
}
$upcoming = [];
foreach (Database::fetchAll("SELECT slot_id, COUNT(*) AS n FROM bookings WHERE facility_id = :f AND status IN ('pending','confirmed','active') AND end_time > :n GROUP BY slot_id", ['f' => $fid, 'n' => now_sql()]) as $r) {
    $upcoming[(int) $r['slot_id']] = (int) $r['n'];
}

page_title('Slots · ' . $fac['name']);
$active = 'facilities';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><a class="muted small" href="<?= e(url('partner/facilities.php')) ?>"><?= icon('arrow-left', 14) ?> Car parks</a><h1 class="mt-1"><?= e($fac['name']) ?></h1><p><?= count($slots) ?> spaces · staff &amp; emergency spaces are never sold online.</p></div>
  <?= status_badge($fac['status']) ?>
</div>
<div class="grid grid-main">
  <div class="stack">
    <?php if (!$slots): ?><section class="card"><?= empty_state('grid', 'No spaces yet', 'Use “Add spaces” to create a row of numbered spaces in one go.') ?></section><?php else: ?>
    <nav class="tabs">
      <?php foreach ($byFloor as $fl => $list): ?><a class="<?= $fl === $floorView ? 'active' : '' ?>" href="<?= e(url('partner/slots.php', ['facility' => $fid, 'floor' => $fl])) ?>"><?= e(Slot::floorName((string) $fl)) ?> <span class="count"><?= count($list) ?></span></a><?php endforeach; ?>
    </nav>
    <section class="card card-flush">
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Space</th><th>Type</th><th>Online booking</th><th>Status</th><th>Sensor</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($byFloor[$floorView] as $s): $formId = 'slot-' . (int) $s['id']; ?>
          <tr>
            <td><strong><?= e($s['slot_code']) ?></strong><div class="cell-sub">Zone <?= e($s['zone']) ?><?= isset($upcoming[(int) $s['id']]) ? ' · ' . $upcoming[(int) $s['id']] . ' upcoming' : '' ?></div></td>
            <td><select class="input input-sm" name="slot_type" form="<?= $formId ?>"><?php foreach ($types as $ty): ?><option value="<?= e($ty) ?>" <?= $s['slot_type'] === $ty ? 'selected' : '' ?>><?= e(slot_type_label($ty)) ?></option><?php endforeach; ?></select></td>
            <td><label class="check"><input type="checkbox" name="is_reservable" value="1" form="<?= $formId ?>" <?= $s['is_reservable'] ? 'checked' : '' ?> <?= in_array($s['slot_type'], Slot::NON_BOOKABLE_TYPES, true) ? 'disabled' : '' ?>> Bookable</label></td>
            <td><select class="input input-sm" name="status" form="<?= $formId ?>"><?php foreach (['active', 'maintenance', 'disabled'] as $st): ?><option value="<?= $st ?>" <?= $s['status'] === $st ? 'selected' : '' ?>><?= e(label($st)) ?></option><?php endforeach; ?></select></td>
            <td class="small"><?php if ($s['sensor_id']): ?><span class="mono"><?= e(substr($s['device_eui'], -6)) ?></span><div class="cell-sub"><?= e($s['sensor_status']) ?> · <?= (int) $s['battery_percent'] ?>%</div><?php else: ?><span class="muted">none</span><?php endif; ?></td>
            <td class="nowrap text-right">
              <form id="<?= $formId ?>" method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="slot_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="floor_view" value="<?= e($floorView) ?>"><button class="btn btn-outline btn-sm" type="submit">Save</button></form>
              <form method="post" style="display:inline" data-confirm="Delete <?= e($s['slot_code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="slot_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="floor_view" value="<?= e($floorView) ?>"><button class="btn btn-ghost btn-icon btn-sm" type="submit" aria-label="Delete"><?= icon('trash', 16) ?></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
    <?php endif; ?>
  </div>
  <aside class="stack">
    <section class="card">
      <h3>Add spaces</h3>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><input type="hidden" name="floor_view" value="<?= e($floorView) ?>">
        <div class="form-row">
          <div class="field"><label for="floor">Floor</label><input class="input" id="floor" name="floor" maxlength="4" value="<?= e($floorView ?: 'G') ?>" placeholder="G, B1, L2"></div>
          <div class="field"><label for="zone">Zone / row</label><input class="input" id="zone" name="zone" maxlength="3" value="A"></div>
        </div>
        <div class="form-row">
          <div class="field"><label for="slot_type">Type</label><select class="input" id="slot_type" name="slot_type"><?php foreach ($types as $ty): ?><option value="<?= e($ty) ?>"><?= e(slot_type_label($ty)) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="count">How many</label><input class="input" id="count" name="count" type="number" min="1" max="100" value="10"></div>
        </div>
        <label class="check mb-2"><input type="checkbox" name="with_sensor" value="1" checked> Install a (simulated) occupancy sensor in each</label>
        <p class="hint mb-2">Spaces are numbered automatically, e.g. G-A01, G-A02…</p>
        <button class="btn btn-block" type="submit"><?= icon('plus', 16) ?> Add spaces</button>
      </form>
    </section>
    <section class="card card-tight small muted">
      <strong style="color:var(--ink)">Space types</strong><br>
      Accessible spaces are for disabled drivers; EV spaces need an electric car; motorcycle spaces only accept bikes; staff &amp; emergency spaces are never sold online.
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
