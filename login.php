<?php
require __DIR__ . '/includes/bootstrap.php';

$return = safe_return(input('return'));
if (is_logged_in()) {
    redirect($return ?: dashboard_url_for(current_role()));
}
$errors = [];
if (is_post()) {
    csrf_verify();
    $email = (string) input('email', '');
    try {
        $user = AuthService::attempt($email, (string) ($_POST['password'] ?? ''));
        $intended = $_SESSION['intended'] ?? null;
        unset($_SESSION['intended']);
        flash('success', 'Welcome back, ' . explode(' ', $user['full_name'])[0] . '!');
        if ($return && $user['role'] === 'customer') {
            redirect($return);
        }
        // Only follow same-app relative paths after login (no open redirect).
        if ($intended && strpos($intended, base_url() . '/') === 0 && strpos($intended, '//') !== 0) {
            header('Location: ' . $intended);
            exit;
        }
        redirect(dashboard_url_for($user['role']));
    } catch (DomainException $e) {
        $errors['form'] = $e->getMessage();
        remember_input(['email' => $email]);
    }
}
page_title('Log in');
require __DIR__ . '/includes/header.php';
$authHeadline = 'Your space is waiting.';
?>
<div class="auth-wrap">
  <?php require __DIR__ . '/includes/auth_side.php'; ?>
  <div class="auth-form">
    <div class="inner">
      <h1>Log in</h1>
      <p class="muted"><?= $return ? 'Log in to finish your booking. We saved your car park and time.' : 'Customers, parking partners and administrators all sign in here.' ?></p>
      <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= icon('x-circle', 18) ?><div><?= e($errors['form']) ?></div></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <?php if ($return): ?><input type="hidden" name="return" value="<?= e($return) ?>"><?php endif; ?>
        <div class="field"><label for="email">Email</label><input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus></div>
        <div class="field"><label for="password">Password</label><input class="input" type="password" id="password" name="password" autocomplete="current-password" required></div>
        <button class="btn btn-lg btn-block" type="submit">Log in <?= icon('arrow-right', 18) ?></button>
      </form>
      <p class="mt-2 small">New to Wanna Park? <a class="link" href="<?= e(url('register.php', $return ? ['return' => $return] : [])) ?>">Create a driver account</a> · <a class="link" href="<?= e(url('partner-register.php')) ?>">Register your car park</a></p>
      <div class="demo-accounts">
        <div class="row-between mb-1"><strong>Demo accounts</strong><span class="demo-label">Sample data</span></div>
        <?php foreach ([['Customer', 'customer@wannapark.test', 'Customer@123'], ['Parking partner', 'partner@wannapark.test', 'Partner@123'], ['Administrator', 'admin@wannapark.test', 'Admin@123']] as [$r, $em, $pw]): ?>
          <button type="button" data-fill-login="<?= e($em . '|' . $pw) ?>"><span><strong><?= e($r) ?></strong><br><span class="muted"><?= e($em) ?> · <?= e($pw) ?></span></span><?= icon('chevron-right', 16) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php clear_old(); require __DIR__ . '/includes/footer.php';
