<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$admin = require_role('admin');

if (is_post()) {
    csrf_verify();
    $target = User::find(input_int('user_id'));
    if (!$target) {
        abort(404);
    }
    $tid = (int) $target['id'];
    $action = (string) input('action');
    $note = trim((string) input('note', ''));
    if ($tid === (int) $admin['id'] && in_array($action, ['suspend'], true)) {
        flash('error', 'You cannot suspend your own account.');
        redirect_back('admin/users.php');
    }
    if ($action === 'suspend' && is_protected_demo_account($target)) {
        flash('error', 'Shared demo accounts cannot be suspended online.');
        redirect_back('admin/users.php');
    }
    switch ($action) {
        case 'approve_partner':
        case 'reject_partner':
            $p = Partner::forUser($tid);
            if ($p) {
                $ok = $action === 'approve_partner';
                Database::update('parking_partners', ['status' => $ok ? 'approved' : 'rejected', 'review_note' => $note ?: null, 'approved_by' => (int) $admin['id'], 'approved_at' => now_sql()], ['id' => (int) $p['id']]);
                NotificationService::send($tid, 'partner_' . ($ok ? 'approved' : 'rejected'), $ok ? 'You are approved!' : 'Partner application not approved',
                    $ok ? 'Welcome to Wanna Park. You can now add car parks and manage bookings.' : 'Your application was not approved.' . ($note ? ' Reason: ' . $note : ''), 'partner/dashboard.php');
                ActivityLog::record('partner.' . ($ok ? 'approved' : 'rejected'), 'partner', (int) $p['id'], $p['business_name']);
                flash('success', $p['business_name'] . ($ok ? ' approved.' : ' rejected.'));
            }
            break;
        case 'suspend':
            Database::update('users', ['status' => 'suspended', 'suspended_reason' => $note ?: 'Suspended by admin'], ['id' => $tid]);
            ActivityLog::record('user.suspended', 'user', $tid, $note);
            flash('success', $target['full_name'] . ' suspended. They are logged out on their next request.');
            break;
        case 'activate':
            Database::update('users', ['status' => 'active', 'suspended_reason' => null], ['id' => $tid]);
            NotificationService::send($tid, 'account', 'Account re-activated', 'Your Wanna Park account is active again.');
            ActivityLog::record('user.activated', 'user', $tid);
            flash('success', $target['full_name'] . ' re-activated.');
            break;
        case 'reset_noshow':
            Database::update('users', ['no_show_count' => 0], ['id' => $tid]);
            ActivityLog::record('user.no_show_reset', 'user', $tid);
            flash('success', 'No-show count reset for ' . $target['full_name'] . '.');
            break;
    }
    redirect_back('admin/users.php');
}

$role = in_array(input('role'), ['customer', 'partner', 'admin'], true) ? input('role') : '';
$status = (string) input('status', '');
$q = trim((string) input('q', ''));
$where = ['1=1'];
$params = [];
if ($role) {
    $where[] = 'u.role = :role';
    $params['role'] = $role;
}
if (in_array($status, ['active', 'suspended'], true)) {
    $where[] = 'u.status = :st';
    $params['st'] = $status;
} elseif (in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $where[] = 'p.status = :pst';
    $params['pst'] = $status;
} elseif ($status === 'flagged') {
    $where[] = 'u.no_show_count >= :th';
    $params['th'] = Setting::int('no_show_block_threshold');
}
if ($q !== '') {
    $where[] = '(u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.phone LIKE :q3 OR p.business_name LIKE :q4)';
    $params += ['q1' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%", 'q4' => "%$q%"];
}
$rows = Database::fetchAll(
    'SELECT u.*, p.id AS partner_id, p.business_name, p.status AS partner_status, p.trade_license_no, p.business_type,
            (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS bookings
       FROM users u LEFT JOIN parking_partners p ON p.user_id = u.id
      WHERE ' . implode(' AND ', $where) . ' ORDER BY (p.status = \'pending\') DESC, u.created_at DESC LIMIT 300',
    $params
);
$threshold = Setting::int('no_show_block_threshold');

page_title('Users & partners');
$active = 'users';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Users &amp; partners</h1><p>Approve parking partners, suspend abusive accounts and review repeat no-shows.</p></div></div>
<form method="get" class="filters mb-2">
  <div class="input-icon" style="min-width:240px"><?= icon('search', 16) ?><input class="input input-sm" name="q" value="<?= e($q) ?>" placeholder="Name, email, phone, business"></div>
  <select class="input input-sm" name="role" data-autosubmit><option value="">All roles</option><?php foreach (['customer', 'partner', 'admin'] as $r): ?><option value="<?= $r ?>" <?= $role === $r ? 'selected' : '' ?>><?= e(label($r)) ?></option><?php endforeach; ?></select>
  <select class="input input-sm" name="status" data-autosubmit>
    <option value="">Any status</option>
    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
    <option value="flagged" <?= $status === 'flagged' ? 'selected' : '' ?>>≥ <?= $threshold ?> no-shows</option>
    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Partner: pending</option><option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Partner: approved</option><option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Partner: rejected</option>
  </select>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>
<section class="card card-flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>User</th><th>Role</th><th>Status</th><th class="num">Bookings</th><th>Joined</th><th class="text-right">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u): ?>
      <tr>
        <td><div class="row"><span class="avatar"><?= e(initials($u['full_name'])) ?></span><div><div class="cell-main"><?= e($u['full_name']) ?></div><div class="cell-sub"><?= e($u['email']) ?> · <?= e($u['phone']) ?></div></div></div></td>
        <td><?= e(label($u['role'])) ?><?php if ($u['business_name']): ?><div class="cell-sub"><?= e($u['business_name']) ?><?= $u['trade_license_no'] ? ' · TL ' . e($u['trade_license_no']) : '' ?></div><?php endif; ?></td>
        <td><?= status_badge($u['status']) ?><?php if ($u['partner_status']): ?> <?= status_badge($u['partner_status']) ?><?php endif; ?>
          <?php if ((int) $u['no_show_count'] > 0): ?><div class="cell-sub" style="<?= (int) $u['no_show_count'] >= $threshold ? 'color:var(--red-ink);font-weight:600' : '' ?>"><?= (int) $u['no_show_count'] ?> no-show<?= (int) $u['no_show_count'] === 1 ? '' : 's' ?></div><?php endif; ?>
          <?php if ($u['status'] === 'suspended' && $u['suspended_reason']): ?><div class="cell-sub"><?= e($u['suspended_reason']) ?></div><?php endif; ?></td>
        <td class="num"><?= (int) $u['bookings'] ?></td>
        <td class="nowrap"><?= e(fmt_date($u['created_at'], 'j M Y')) ?></td>
        <td class="text-right">
          <form method="post" class="row row-wrap" style="justify-content:flex-end"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
            <?php if ($u['partner_status'] === 'pending'): ?>
              <input class="input input-sm" name="note" placeholder="Note (optional)" style="width:150px">
              <button class="btn btn-brand btn-sm" name="action" value="approve_partner">Approve</button>
              <button class="btn btn-danger-outline btn-sm" name="action" value="reject_partner" data-confirm-click="Reject this partner?">Reject</button>
            <?php else: ?>
              <?php if ((int) $u['no_show_count'] > 0): ?><button class="btn btn-ghost btn-sm" name="action" value="reset_noshow">Reset no-shows</button><?php endif; ?>
              <?php if ($u['status'] === 'active' && (int) $u['id'] !== (int) $admin['id']): ?>
                <input type="hidden" name="note" value="<?= (int) $u['no_show_count'] >= $threshold ? 'Repeated no-shows' : 'Suspended by admin' ?>">
                <button class="btn btn-ghost btn-sm" name="action" value="suspend" style="color:var(--red-ink)" data-confirm-click="Suspend <?= e($u['full_name']) ?>?">Suspend</button>
              <?php elseif ($u['status'] === 'suspended'): ?>
                <button class="btn btn-outline btn-sm" name="action" value="activate">Re-activate</button>
              <?php endif; ?>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$rows): ?><div style="padding:24px"><?= empty_state('users', 'No users found', 'Try another filter.') ?></div><?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
