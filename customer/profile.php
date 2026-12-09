<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
require dirname(__DIR__) . '/includes/profile_form.php';
$since = dt($user['created_at']);
page_title('Profile');
$active = 'profile';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Profile</h1><p>Member since <?= e(fmt_date($since, 'F Y')) ?></p></div></div>
<div class="grid grid-main">
  <div class="stack"><?php render_profile_forms($user, $errors, $pwErrors); ?></div>
  <aside class="stack">
    <section class="card">
      <div class="row"><span class="avatar avatar-lg"><?= e(initials($user['full_name'])) ?></span><div><strong><?= e($user['full_name']) ?></strong><div class="small muted"><?= e($user['email']) ?></div></div></div>
      <dl class="kv mt-2">
        <div><dt>Account</dt><dd><?= status_badge($user['status']) ?></dd></div>
        <div><dt>Missed bookings</dt><dd><?= (int) $user['no_show_count'] ?> of <?= Setting::int('no_show_block_threshold') ?> allowed</dd></div>
        <div><dt>Last login</dt><dd><?= e(fmt_datetime($user['last_login_at'])) ?></dd></div>
      </dl>
    </section>
    <section class="card card-tight small muted"><?= icon('shield', 16) ?> Your password is stored as a one-way hash. Wanna Park staff can never see it.</section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
