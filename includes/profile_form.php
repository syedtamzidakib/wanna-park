<?php
/** Shared "edit profile + change password" handling. Expects $user. Sets $errors, $pwErrors. */
$errors = [];
$pwErrors = [];
if (is_post() && in_array(input('action'), ['profile', 'password'], true)) {
    csrf_verify();
    if (is_protected_demo_account($user)) {
        flash('error', 'Shared demo accounts cannot be changed online. Create your own account to try this.');
        redirect(current_role() . '/profile.php');
    }
    $uid = (int) $user['id'];
    if (input('action') === 'profile') {
        $data = ['full_name' => trim((string) input('full_name')), 'phone' => trim((string) input('phone'))];
        $v = new Validator($data);
        $v->required('full_name', 'Full name')->max('full_name', 100)->required('phone', 'Mobile number')->phone('phone');
        $phone = User::normalizePhone($data['phone']);
        if (!$v->fails()) {
            $other = User::findByPhone($phone);
            $v->custom(!$other || (int) $other['id'] === $uid, 'phone', 'This mobile number is used by another account.');
        }
        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            Database::update('users', ['full_name' => $data['full_name'], 'phone' => $phone], ['id' => $uid]);
            ActivityLog::record('profile_updated', 'user', $uid);
            flash('success', 'Profile saved.');
            redirect(current_role() . '/profile.php');
        }
    } else {
        $data = ['current' => (string) input('current_password'), 'new' => (string) input('new_password'), 'confirm' => (string) input('confirm_password')];
        $v = new Validator($data);
        $v->required('current', 'Current password')->required('new', 'New password')->strongPassword('new')->matches('confirm', 'new', 'The two new passwords do not match.');
        $hash = (string) Database::value('SELECT password_hash FROM users WHERE id = :id', ['id' => $uid]);
        if (!$v->fails()) {
            $v->custom(password_verify($data['current'], $hash), 'current', 'Your current password is not correct.');
        }
        if ($v->fails()) {
            $pwErrors = $v->errors();
        } else {
            Database::update('users', ['password_hash' => password_hash($data['new'], PASSWORD_DEFAULT)], ['id' => $uid]);
            session_regenerate_id(true);
            ActivityLog::record('password_changed', 'user', $uid);
            flash('success', 'Password changed.');
            redirect(current_role() . '/profile.php');
        }
    }
}

/** Render the two forms. */
function render_profile_forms(array $user, array $errors, array $pwErrors): void
{
    ?>
    <section class="card">
      <h3>Personal details</h3>
      <form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="field"><label for="full_name">Full name</label><input class="input" id="full_name" name="full_name" value="<?= e($errors ? input('full_name') : $user['full_name']) ?>" required><?= field_error($errors, 'full_name') ?></div>
        <div class="field"><label for="email">Email</label><input class="input" id="email" value="<?= e($user['email']) ?>" disabled><p class="hint">Contact support to change your login email.</p></div>
        <div class="field"><label for="phone">Mobile number</label><input class="input" id="phone" name="phone" value="<?= e($errors ? input('phone') : $user['phone']) ?>" required><?= field_error($errors, 'phone') ?></div>
        <button class="btn" type="submit">Save changes</button>
      </form>
    </section>
    <section class="card">
      <h3>Change password</h3>
      <form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="field"><label for="current_password">Current password</label><input class="input" type="password" id="current_password" name="current_password" autocomplete="current-password"><?= field_error($pwErrors, 'current') ?></div>
        <div class="form-row">
          <div class="field"><label for="new_password">New password</label><input class="input" type="password" id="new_password" name="new_password" autocomplete="new-password"><?= field_error($pwErrors, 'new') ?></div>
          <div class="field"><label for="confirm_password">Repeat new password</label><input class="input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"><?= field_error($pwErrors, 'confirm') ?></div>
        </div>
        <p class="hint">At least 8 characters with letters and numbers.</p>
        <button class="btn btn-outline" type="submit">Update password</button>
      </form>
    </section>
    <?php
}
