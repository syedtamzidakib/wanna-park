<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('partner');
$partner = Partner::current();
$bizErrors = [];
if (is_post() && input('action') === 'business') {
    csrf_verify();
    $data = ['business_name' => trim((string) input('business_name')), 'trade_license_no' => trim((string) input('trade_license_no')), 'business_address' => trim((string) input('business_address'))];
    $v = new Validator($data);
    $v->required('business_name', 'Business name')->max('business_name', 150)->max('trade_license_no', 60)->max('business_address', 255);
    if ($v->fails()) {
        $bizErrors = $v->errors();
    } else {
        Database::update('parking_partners', ['business_name' => $data['business_name'], 'trade_license_no' => $data['trade_license_no'] ?: null, 'business_address' => $data['business_address'] ?: null], ['id' => (int) $partner['id']]);
        ActivityLog::record('partner.updated', 'partner', (int) $partner['id']);
        flash('success', 'Business details saved.');
        redirect('partner/profile.php');
    }
}
require dirname(__DIR__) . '/includes/profile_form.php';
page_title('Business profile');
$active = 'profile';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Business profile</h1><p>Partner since <?= e(fmt_date($partner['created_at'], 'F Y')) ?> · <?= status_badge($partner['status']) ?></p></div></div>
<div class="grid grid-main">
  <div class="stack">
    <section class="card">
      <h3>Business</h3>
      <form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="business">
        <div class="field"><label for="business_name">Business name</label><input class="input" id="business_name" name="business_name" value="<?= e($bizErrors ? input('business_name') : $partner['business_name']) ?>"><?= field_error($bizErrors, 'business_name') ?></div>
        <div class="form-row">
          <div class="field"><label for="trade_license_no">Trade licence no.</label><input class="input" id="trade_license_no" name="trade_license_no" value="<?= e($partner['trade_license_no']) ?>"></div>
          <div class="field"><label>Business type</label><input class="input" value="<?= e(facility_type_label($partner['business_type'])) ?>" disabled></div>
        </div>
        <div class="field"><label for="business_address">Business address</label><input class="input" id="business_address" name="business_address" value="<?= e($partner['business_address']) ?>"></div>
        <button class="btn" type="submit">Save business details</button>
      </form>
    </section>
    <?php render_profile_forms($user, $errors, $pwErrors); ?>
  </div>
  <aside class="stack">
    <section class="card">
      <h3>Revenue share</h3>
      <div class="stat-value"><?= e((string) (100 - Setting::float('platform_commission_percent'))) ?>%</div>
      <p class="small muted mb-0">of every booking goes to you; Wanna Park keeps <?= e((string) Setting::float('platform_commission_percent')) ?>% as platform commission. Payouts are simulated in this project.</p>
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
