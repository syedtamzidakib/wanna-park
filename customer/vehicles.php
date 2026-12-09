<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$uid = (int) $user['id'];
$return = (string) input('return', '');
// Only allow returning to a local facility page.
$returnUrl = preg_match('/^facility\.php\?id=\d+(&[\w=&:%-]*)?$/', $return) ? $return : '';

$editing = input_int('edit') ? Vehicle::findOwned(input_int('edit'), $uid) : null;
$errors = [];

if (is_post()) {
    csrf_verify();
    $action = (string) input('action');
    if ($action === 'save') {
        $id = input_int('id');
        $existing = $id ? Vehicle::findOwned($id, $uid) : null;
        if ($id && !$existing) {
            abort(404);
        }
        $data = [
            'registration_number' => trim((string) input('registration_number')),
            'vehicle_type' => (string) input('vehicle_type', 'car'),
            'brand' => trim((string) input('brand')),
            'model' => trim((string) input('model')),
            'color' => trim((string) input('color')),
            'is_ev' => input('is_ev') ? 1 : 0,
        ];
        $v = new Validator($data);
        $v->required('registration_number', 'Registration number')->max('registration_number', 30)
          ->in('vehicle_type', Vehicle::TYPES)->max('brand', 50)->max('model', 50)->max('color', 30);
        if (mb_strlen(normalize_plate($data['registration_number'])) < 4) {
            $v->custom(false, 'registration_number', 'Enter the full number plate, e.g. Sylhet Metro-Ga 11-2345.');
        }
        if (!$v->fails() && Vehicle::plateTaken($data['registration_number'], $id ?: null)) {
            $v->custom(false, 'registration_number', 'This plate is already registered on Wanna Park.');
        }
        if ($data['vehicle_type'] === 'motorcycle') {
            $data['is_ev'] = 0;
        }
        if ($v->fails()) {
            $errors = $v->errors();
            $editing = array_merge($existing ?? [], $data, ['id' => $id]);
        } else {
            $row = $data + ['plate_normalized' => normalize_plate($data['registration_number'])];
            $row['brand'] = $row['brand'] ?: null;
            $row['model'] = $row['model'] ?: null;
            $row['color'] = $row['color'] ?: null;
            if ($existing) {
                Database::update('vehicles', $row, ['id' => $id]);
                flash('success', 'Vehicle updated.');
            } else {
                $row['user_id'] = $uid;
                $row['is_default'] = Vehicle::forUser($uid) ? 0 : 1;
                $row['created_at'] = now_sql();
                $id = Database::insert('vehicles', $row);
                ActivityLog::record('vehicle_added', 'vehicle', $id, $row['registration_number']);
                flash('success', 'Vehicle added.');
            }
            if ($returnUrl) {
                redirect($returnUrl . (strpos($returnUrl, 'vehicle_id=') === false ? '&vehicle_id=' . $id : ''));
            }
            redirect('customer/vehicles.php');
        }
    } elseif ($action === 'default') {
        $v = Vehicle::findOwned(input_int('id'), $uid);
        if ($v) {
            Database::query('UPDATE vehicles SET is_default = (id = :id) WHERE user_id = :u', ['id' => (int) $v['id'], 'u' => $uid]);
            flash('success', $v['registration_number'] . ' is now your default vehicle.');
        }
        redirect('customer/vehicles.php');
    } elseif ($action === 'delete') {
        $v = Vehicle::findOwned(input_int('id'), $uid);
        if ($v) {
            $busy = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE vehicle_id = :v AND status IN ('pending','confirmed','active')", ['v' => (int) $v['id']]);
            if ($busy) {
                flash('error', 'This vehicle has upcoming or active bookings. Cancel or finish them first.');
            } else {
                // Soft delete keeps old bookings readable.
                Database::update('vehicles', ['deleted_at' => now_sql(), 'is_default' => 0], ['id' => (int) $v['id']]);
                if ($v['is_default']) {
                    Database::query('UPDATE vehicles SET is_default = 1 WHERE user_id = :u AND deleted_at IS NULL ORDER BY created_at LIMIT 1', ['u' => $uid]);
                }
                flash('success', 'Vehicle removed.');
            }
        }
        redirect('customer/vehicles.php');
    }
}

$vehicles = Vehicle::forUser($uid);
$showForm = $editing || !$vehicles || input('add') || $errors;
$f = $editing ?? ['id' => 0, 'registration_number' => '', 'vehicle_type' => 'car', 'brand' => '', 'model' => '', 'color' => '', 'is_ev' => 0];

page_title('Vehicles');
$active = 'vehicles';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>My vehicles</h1><p>Staff check your number plate at the gate, so keep it exact.</p></div>
  <?php if (!$showForm): ?><a class="btn" href="<?= e(url('customer/vehicles.php', ['add' => 1])) ?>"><?= icon('plus', 16) ?> Add vehicle</a><?php endif; ?>
</div>
<div class="grid grid-main">
  <div class="stack">
    <?php if (!$vehicles): ?><?= empty_state('car', 'No vehicles yet', 'Add the car or bike you will park.') ?><?php endif; ?>
    <?php foreach ($vehicles as $v): ?>
      <div class="vehicle-card">
        <span class="vehicle-icon"><?= vehicle_icon($v['vehicle_type']) ?></span>
        <div class="grow">
          <span class="plate"><?= e($v['registration_number']) ?></span>
          <?php if ($v['is_default']): ?><span class="badge badge-ink">Default</span><?php endif; ?>
          <?php if ($v['is_ev']): ?><span class="badge badge-green"><?= icon('zap', 12) ?> EV</span><?php endif; ?>
          <div class="cell-sub mt-1"><?= e(vehicle_type_label($v['vehicle_type'])) ?><?= $v['brand'] ? ' · ' . e(trim($v['brand'] . ' ' . $v['model'])) : '' ?><?= $v['color'] ? ' · ' . e($v['color']) : '' ?></div>
        </div>
        <div class="row row-wrap">
          <?php if (!$v['is_default']): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="default"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Make default</button></form>
          <?php endif; ?>
          <a class="btn btn-ghost btn-icon" href="<?= e(url('customer/vehicles.php', ['edit' => $v['id']])) ?>" aria-label="Edit"><?= icon('edit', 16) ?></a>
          <form method="post" data-confirm="Remove <?= e($v['registration_number']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="btn btn-ghost btn-icon" type="submit" aria-label="Remove"><?= icon('trash', 16) ?></button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($showForm): ?>
  <aside>
    <section class="card">
      <h3><?= $f['id'] ? 'Edit vehicle' : 'Add a vehicle' ?></h3>
      <form method="post" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
        <?php if ($returnUrl): ?><input type="hidden" name="return" value="<?= e($returnUrl) ?>"><?php endif; ?>
        <div class="field"><label for="registration_number">Number plate</label><input class="input" id="registration_number" name="registration_number" value="<?= e($f['registration_number']) ?>" placeholder="Sylhet Metro-Ga 11-2345" required><?= field_error($errors, 'registration_number') ?></div>
        <div class="field"><label for="vehicle_type">Type</label><select class="input" id="vehicle_type" name="vehicle_type"><?php foreach (Vehicle::TYPES as $t): ?><option value="<?= e($t) ?>" <?= $f['vehicle_type'] === $t ? 'selected' : '' ?>><?= e(vehicle_type_label($t)) ?></option><?php endforeach; ?></select></div>
        <div class="form-row">
          <div class="field"><label for="brand">Brand</label><input class="input" id="brand" name="brand" value="<?= e($f['brand']) ?>" placeholder="Toyota"></div>
          <div class="field"><label for="model">Model</label><input class="input" id="model" name="model" value="<?= e($f['model']) ?>" placeholder="Axio"></div>
        </div>
        <div class="field"><label for="color">Colour</label><input class="input" id="color" name="color" value="<?= e($f['color']) ?>" placeholder="White"></div>
        <label class="check mb-2"><input type="checkbox" name="is_ev" value="1" <?= $f['is_ev'] ? 'checked' : '' ?>> Electric vehicle (can use EV charging spaces)</label>
        <div class="row"><button class="btn" type="submit">Save vehicle</button><?php if ($vehicles): ?><a class="btn btn-ghost" href="<?= e(url('customer/vehicles.php')) ?>">Cancel</a><?php endif; ?></div>
      </form>
    </section>
  </aside>
  <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
