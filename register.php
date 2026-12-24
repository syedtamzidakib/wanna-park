<?php
require __DIR__ . '/includes/bootstrap.php';

$return = safe_return(input('return'));
if (is_logged_in()) {
    redirect($return ?: dashboard_url_for(current_role()));
}
$errors = [];
if (is_post()) {
    csrf_verify();
    [$userId, $errors] = AuthService::register($_POST, 'customer');
    if ($userId) {
        AuthService::login(User::find($userId));
        flash('success', $return ? 'Account created! Add your vehicle to finish your booking.' : 'Account created! Add your vehicle to start booking.');
        redirect('customer/vehicles.php', ['new' => 1] + ($return ? ['return' => $return] : []));
    }
    remember_input($_POST);
}
page_title('Create account');
require __DIR__ . '/includes/header.php';
$authHeadline = 'Stop circling. Start parking.';
$authSub = 'Create a free driver account to reserve parking across Sylhet.';
?>
<div class="auth-wrap">
  <?php require __DIR__ . '/includes/auth_side.php'; ?>
  <div class="auth-form">
    <div class="inner">
      <h1>Create your account</h1>
      <p class="muted">Takes less than a minute. Already registered? <a class="link" href="<?= e(url('login.php', $return ? ['return' => $return] : [])) ?>">Log in</a></p>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <?php if ($return): ?><input type="hidden" name="return" value="<?= e($return) ?>"><?php endif; ?>
        <div class="field"><label for="full_name">Full name</label><input class="input <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>" id="full_name" name="full_name" value="<?= e(old('full_name')) ?>" autocomplete="name" required><?= field_error($errors, 'full_name') ?></div>
        <div class="form-row">
          <div class="field"><label for="email">Email</label><input class="input <?= isset($errors['email']) ? 'is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required><?= field_error($errors, 'email') ?></div>
          <div class="field"><label for="phone">Mobile number</label><input class="input <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" placeholder="01712345678" autocomplete="tel" required><?= field_error($errors, 'phone') ?></div>
        </div>
        <div class="form-row">
          <div class="field"><label for="password">Password</label><input class="input <?= isset($errors['password']) ? 'is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="new-password" required><?= field_error($errors, 'password') ?><p class="hint">8+ characters, letters and numbers.</p></div>
          <div class="field"><label for="password_confirm">Confirm password</label><input class="input <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required><?= field_error($errors, 'password_confirm') ?></div>
        </div>
        <label class="check mb-2"><input type="checkbox" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?>> <span>I agree to the booking, cancellation and overstay rules shown on Wanna Park.</span></label>
        <?= field_error($errors, 'terms') ?>
        <button class="btn btn-lg btn-block mt-2" type="submit">Create account</button>
      </form>
    </div>
  </div>
</div>
<?php clear_old(); require __DIR__ . '/includes/footer.php';
