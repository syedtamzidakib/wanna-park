<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
$pid = (int) $partner['id'];
$editing = input_int('id') ? Facility::findOwned(input_int('id'), $pid) : null;
if (input_int('id') && !$editing) {
    abort(404, 'Car park not found.');
}
$rateTypes = ['normal', 'accessible', 'ev', 'motorcycle', 'family', 'vip'];
$f = $editing ?? ['id' => 0, 'name' => '', 'facility_type' => $partner['business_type'], 'description' => '', 'address' => '', 'area' => '',
    'latitude' => '', 'longitude' => '', 'contact_phone' => $user['phone'], 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_24h' => 0, 'image_path' => null];
$amen = $editing ? Facility::amenities((int) $editing['id']) : ['cctv'];
$rates = $editing ? Facility::rates((int) $editing['id']) : ['normal' => 40, 'motorcycle' => 15];
$errors = [];

if (is_post()) {
    csrf_verify();
    $data = [
        'name' => trim((string) input('name')), 'facility_type' => (string) input('facility_type'), 'description' => trim((string) input('description')),
        'address' => trim((string) input('address')), 'area' => trim((string) input('area')), 'latitude' => trim((string) input('latitude')),
        'longitude' => trim((string) input('longitude')), 'contact_phone' => trim((string) input('contact_phone')),
        'opening_time' => (string) input('opening_time'), 'closing_time' => (string) input('closing_time'), 'is_24h' => input('is_24h') ? 1 : 0,
    ];
    $v = new Validator($data);
    $v->required('name', 'Name')->max('name', 150)->in('facility_type', Facility::TYPES, 'type')->max('description', 2000)
      ->required('address', 'Address')->max('address', 255)->required('area', 'Area')->max('area', 80)
      ->required('contact_phone', 'Contact phone')->phone('contact_phone')
      ->numeric('latitude', 20.5, 26.7, 'Latitude')->numeric('longitude', 88.0, 92.7, 'Longitude');
    if (!$data['is_24h']) {
        $v->time('opening_time')->time('closing_time');
        $v->custom($data['opening_time'] < $data['closing_time'], 'closing_time', 'Closing time must be after opening time (overnight hours: tick “Open 24 hours”).');
    }
    $newRates = [];
    foreach ($rateTypes as $t) {
        $raw = trim((string) ($_POST['rate'][$t] ?? ''));
        if ($raw === '') {
            continue;
        }
        if (!is_numeric($raw) || (float) $raw < 5 || (float) $raw > 2000) {
            $v->custom(false, 'rates', 'Hourly prices must be between ৳5 and ৳2,000.');
            continue;
        }
        $newRates[$t] = round((float) $raw);
    }
    $v->custom(isset($newRates['normal']) || isset($newRates['motorcycle']), 'rates', 'Set at least a Normal car or Motorcycle price.');
    $newAmen = array_values(array_intersect((array) ($_POST['amenities'] ?? []), Facility::AMENITIES));

    $image = null;
    if (!$v->fails()) {
        try {
            $image = UploadService::facilityImage($_FILES['image'] ?? []);
        } catch (DomainException $e) {
            $v->custom(false, 'image', $e->getMessage());
        }
    }
    if ($v->fails()) {
        $errors = $v->errors();
        $f = array_merge($f, $data);
        $amen = $newAmen;
        $rates = $newRates;
    } else {
        $row = $data;
        $row['description'] = $row['description'] ?: null;
        $row['latitude'] = $row['latitude'] === '' ? null : $row['latitude'];
        $row['longitude'] = $row['longitude'] === '' ? null : $row['longitude'];
        $row['contact_phone'] = User::normalizePhone($row['contact_phone']);
        if ($row['is_24h']) {
            $row['opening_time'] = '00:00:00';
            $row['closing_time'] = '23:59:00';
        }
        Database::transaction(static function () use (&$editing, $row, $image, $newAmen, $newRates, $pid, $rateTypes) {
            if ($image) {
                $row['image_path'] = $image;
            }
            if ($editing) {
                Database::update('parking_facilities', $row, ['id' => (int) $editing['id']]);
                $id = (int) $editing['id'];
                if ($image) {
                    UploadService::delete($editing['image_path']);
                }
            } else {
                $row += ['partner_id' => $pid, 'city' => 'Sylhet', 'status' => 'pending', 'created_at' => now_sql()];
                $id = Database::insert('parking_facilities', $row);
            }
            Facility::setAmenities($id, $newAmen);
            Database::query('DELETE FROM facility_rates WHERE facility_id = :f', ['f' => $id]);
            foreach ($newRates as $t => $r) {
                Facility::setRate($id, $t, $r);
            }
            // staff/emergency spaces are never sold, but give them a reference price
            Facility::setRate($id, 'staff', $newRates['normal'] ?? $newRates['motorcycle']);
            Facility::setRate($id, 'emergency', $newRates['normal'] ?? $newRates['motorcycle']);
            $editing = ['id' => $id, 'existed' => (bool) $editing];
        });
        if ($editing['existed']) {
            ActivityLog::record('facility.updated', 'facility', $editing['id'], $row['name']);
            flash('success', 'Car park details saved.');
            redirect('partner/facilities.php');
        }
        ActivityLog::record('facility.created', 'facility', $editing['id'], $row['name']);
        NotificationService::toAdmins('facility_submitted', 'New car park to review', $partner['business_name'] . ' submitted “' . $row['name'] . '”.', 'admin/facilities.php?status=pending');
        flash('success', 'Car park submitted for review. Now add its parking spaces.');
        redirect('partner/slots.php', ['facility' => $editing['id']]);
    }
}

page_title($editing ? 'Edit car park' : 'Add car park');
$active = 'facilities';
require dirname(__DIR__) . '/includes/app_header.php';
$t = static fn ($x) => substr((string) $x, 0, 5);
?>
<div class="page-head"><div><a class="muted small" href="<?= e(url('partner/facilities.php')) ?>"><?= icon('arrow-left', 14) ?> Car parks</a><h1 class="mt-1"><?= $editing ? 'Edit ' . e($f['name']) : 'Add a car park' ?></h1></div></div>
<form method="post" enctype="multipart/form-data" novalidate class="grid grid-main">
  <?= csrf_field() ?>
  <div class="stack">
    <section class="card">
      <h3>Basics</h3>
      <div class="field"><label for="name">Car park name</label><input class="input" id="name" name="name" value="<?= e($f['name']) ?>" placeholder="e.g. Zindabazar City Centre Parking" required><?= field_error($errors, 'name') ?></div>
      <div class="form-row">
        <div class="field"><label for="facility_type">Type of place</label><select class="input" id="facility_type" name="facility_type"><?php foreach (Facility::TYPES as $ty): ?><option value="<?= e($ty) ?>" <?= $f['facility_type'] === $ty ? 'selected' : '' ?>><?= e(facility_type_label($ty)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="contact_phone">Gate phone</label><input class="input" id="contact_phone" name="contact_phone" value="<?= e($f['contact_phone']) ?>"><?= field_error($errors, 'contact_phone') ?></div>
      </div>
      <div class="field"><label for="description">Description</label><textarea class="input" id="description" name="description" rows="3" maxlength="2000" placeholder="Entrance from which road, height limit, anything drivers should know."><?= e($f['description']) ?></textarea></div>
    </section>
    <section class="card">
      <h3>Location</h3>
      <div class="field"><label for="address">Street address</label><input class="input" id="address" name="address" value="<?= e($f['address']) ?>" placeholder="Holding, road, area"><?= field_error($errors, 'address') ?></div>
      <div class="form-row-3">
        <div class="field"><label for="area">Area</label><input class="input" id="area" name="area" value="<?= e($f['area']) ?>" list="areas" placeholder="Zindabazar"><datalist id="areas"><?php foreach (Facility::areas() as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist><?= field_error($errors, 'area') ?></div>
        <div class="field"><label for="latitude">Latitude</label><input class="input" id="latitude" name="latitude" value="<?= e($f['latitude']) ?>" placeholder="24.8967"><?= field_error($errors, 'latitude') ?></div>
        <div class="field"><label for="longitude">Longitude</label><input class="input" id="longitude" name="longitude" value="<?= e($f['longitude']) ?>" placeholder="91.8714"><?= field_error($errors, 'longitude') ?></div>
      </div>
      <p class="hint">Tip: in Google Maps, right-click the entrance and copy the coordinates. They place your car park on the customer map.</p>
    </section>
    <section class="card">
      <h3>Hourly prices</h3>
      <p class="small muted">Leave blank for space types you don't have. Customers are billed in <?= Setting::int('billing_block_minutes') ?>-minute blocks.</p>
      <div class="form-row-3">
        <?php foreach ($rateTypes as $ty): ?>
          <div class="field"><label for="rate_<?= e($ty) ?>"><?= e(slot_type_label($ty)) ?></label><div class="input-icon"><span class="icon" style="font-weight:600">৳</span><input class="input" id="rate_<?= e($ty) ?>" name="rate[<?= e($ty) ?>]" inputmode="decimal" value="<?= isset($rates[$ty]) ? e((string) (int) $rates[$ty]) : '' ?>"></div></div>
        <?php endforeach; ?>
      </div>
      <?= field_error($errors, 'rates') ?>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <h3>Opening hours</h3>
      <label class="check mb-2"><input type="checkbox" name="is_24h" value="1" <?= $f['is_24h'] ? 'checked' : '' ?>> Open 24 hours</label>
      <div class="form-row">
        <div class="field"><label for="opening_time">Opens</label><input class="input" type="time" id="opening_time" name="opening_time" value="<?= e($t($f['opening_time'])) ?>"></div>
        <div class="field"><label for="closing_time">Closes</label><input class="input" type="time" id="closing_time" name="closing_time" value="<?= e($t($f['closing_time'])) ?>"><?= field_error($errors, 'closing_time') ?></div>
      </div>
    </section>
    <section class="card">
      <h3>Facilities</h3>
      <div class="check-grid">
        <?php foreach (Facility::AMENITIES as $a): ?><label class="check"><input type="checkbox" name="amenities[]" value="<?= e($a) ?>" <?= in_array($a, $amen, true) ? 'checked' : '' ?>> <?= e(amenity_label($a)) ?></label><?php endforeach; ?>
      </div>
    </section>
    <section class="card">
      <h3>Photo</h3>
      <?php if (!empty($f['image_path'])): ?><img src="<?= e(url($f['image_path'])) ?>" alt="" style="border-radius:12px;margin-bottom:10px;aspect-ratio:16/10;object-fit:cover;width:100%"><?php endif; ?>
      <input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp">
      <p class="hint">JPG, PNG or WebP up to <?= round(config('upload_max_bytes') / 1048576) ?> MB.</p><?= field_error($errors, 'image') ?>
    </section>
    <button class="btn btn-lg btn-block" type="submit"><?= $editing ? 'Save changes' : 'Submit for review' ?></button>
  </aside>
</form>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
