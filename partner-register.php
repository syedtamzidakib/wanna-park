<?php
require __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(dashboard_url_for(current_role()));
}
$errors = [];
if (is_post()) {
    csrf_verify();
    [$userId, $errors] = AuthService::register($_POST, 'partner');
    if ($userId) {
        AuthService::login(User::find($userId));
        flash('success', 'Application received! An administrator will review your business shortly.');
        redirect('partner/dashboard.php');
    }
    remember_input($_POST);
}
page_title('Become a parking partner');
$navActive = 'partners';
require __DIR__ . '/includes/header.php';
$authHeadline = 'Turn empty spaces into planned revenue.';
$authSub = 'List your car park, choose which spaces are bookable, set your prices and check drivers in with a QR scan. You keep ' . (100 - Setting::int('platform_commission_percent')) . '% of every booking.';
?>
<div class="auth-wrap">
  <?php require __DIR__ . '/includes/auth_side.php'; ?>
  <div class="auth-form">
    <div class="inner" style="max-width:520px">
      <span class="eyebrow"><?= icon('building', 14) ?> Partner application</span>
      <h1>Register your car park</h1>
      <p class="muted">Every partner is verified by the Wanna Park team before car parks go live.</p>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <h3 class="mt-2">Business</h3>
        <div class="field"><label for="business_name">Business name</label><input class="input <?= isset($errors['business_name']) ? 'is-invalid' : '' ?>" id="business_name" name="business_name" value="<?= e(old('business_name')) ?>" required><?= field_error($errors, 'business_name') ?></div>
        <div class="form-row">
          <div class="field"><label for="business_type">Business type</label>
            <select class="input" id="business_type" name="business_type">
              <?php foreach (Facility::TYPES as $t): ?><option value="<?= e($t) ?>" <?= old('business_type') === $t ? 'selected' : '' ?>><?= e(facility_type_label($t)) ?></option><?php endforeach; ?>
            </select><?= field_error($errors, 'business_type') ?></div>
          <div class="field"><label for="trade_license_no">Trade licence no. <span class="muted">(optional)</span></label><input class="input" id="trade_license_no" name="trade_license_no" value="<?= e(old('trade_license_no')) ?>"><?= field_error($errors, 'trade_license_no') ?></div>
        </div>
        <div class="field"><label for="business_address">Business address</label><input class="input" id="business_address" name="business_address" value="<?= e(old('business_address')) ?>" placeholder="Area, road, Sylhet"></div>
        <h3 class="mt-2">Contact person</h3>
        <div class="field"><label for="full_name">Full name</label><input class="input <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>" id="full_name" name="full_name" value="<?= e(old('full_name')) ?>" required><?= field_error($errors, 'full_name') ?></div>
        <div class="form-row">
          <div class="field"><label for="email">Email</label><input class="input <?= isset($errors['email']) ? 'is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" required><?= field_error($errors, 'email') ?></div>
          <div class="field"><label for="phone">Mobile number</label><input class="input <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" placeholder="01712345678" required><?= field_error($errors, 'phone') ?></div>
        </div>
        <div class="form-row">
          <div class="field"><label for="password">Password</label><input class="input <?= isset($errors['password']) ? 'is-invalid' : '' ?>" type="password" id="password" name="password" required><?= field_error($errors, 'password') ?></div>
          <div class="field"><label for="password_confirm">Confirm password</label><input class="input <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" type="password" id="password_confirm" name="password_confirm" required><?= field_error($errors, 'password_confirm') ?></div>
        </div>
        <label class="check mb-2"><input type="checkbox" name="terms" value="1"> <span>I confirm I am authorised to list this parking facility and accept the partner terms (revenue share, check-in duties).</span></label>
        <?= field_error($errors, 'terms') ?>
        <button class="btn btn-lg btn-block mt-2" type="submit">Submit application</button>
      </form>
    </div>
  </div>
</div>
<?php clear_old(); require __DIR__ . '/includes/footer.php';
