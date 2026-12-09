<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$admin = require_role('admin');
if (is_post()) {
    csrf_verify();
    $c = Database::fetch('SELECT * FROM complaints WHERE id = :id', ['id' => input_int('id')]);
    if (!$c) {
        abort(404);
    }
    $status = (string) input('status');
    $resp = trim((string) input('response', ''));
    if (!in_array($status, ['open', 'in_review', 'resolved', 'rejected'], true)) {
        abort(422);
    }
    if (in_array($status, ['resolved', 'rejected'], true) && $resp === '') {
        flash('error', 'Write a short response to the customer before closing the complaint.');
        redirect('admin/complaints.php', ['id' => $c['id']]);
    }
    Database::update('complaints', [
        'status' => $status, 'admin_response' => $resp !== '' ? mb_substr($resp, 0, 3000) : $c['admin_response'], 'handled_by' => (int) $admin['id'],
        'resolved_at' => in_array($status, ['resolved', 'rejected'], true) ? now_sql() : null,
    ], ['id' => (int) $c['id']]);
    if ($resp !== '' || $status !== $c['status']) {
        NotificationService::send((int) $c['user_id'], 'complaint_update', 'Update on complaint #' . $c['id'], 'Status: ' . label($status) . ($resp !== '' ? '. ' . mb_strimwidth($resp, 0, 200, '…') : ''), 'customer/complaints.php');
    }
    ActivityLog::record('complaint.' . $status, 'complaint', (int) $c['id']);
    flash('success', 'Complaint #' . $c['id'] . ' updated and the customer was notified.');
    redirect('admin/complaints.php', ['status' => input('status_view', 'open')]);
}
$view = in_array(input('status'), ['open', 'in_review', 'resolved', 'rejected', 'all'], true) ? input('status') : 'open';
$focus = input_int('id');
$rows = Database::fetchAll(
    'SELECT c.*, u.full_name, u.email, u.phone, b.booking_code, b.status AS booking_status, f.name AS facility_name, h.full_name AS handler
       FROM complaints c JOIN users u ON u.id = c.user_id LEFT JOIN bookings b ON b.id = c.booking_id
       LEFT JOIN parking_facilities f ON f.id = c.facility_id LEFT JOIN users h ON h.id = c.handled_by'
    . ($focus ? ' WHERE c.id = :id' : ($view === 'all' ? '' : ($view === 'open' ? " WHERE c.status IN ('open','in_review')" : ' WHERE c.status = :st')))
    . ' ORDER BY c.created_at DESC LIMIT 200',
    $focus ? ['id' => $focus] : (in_array($view, ['all', 'open'], true) ? [] : ['st' => $view])
);
page_title('Complaints');
$active = 'complaints';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Complaints</h1><p>Respond to customers and close the loop. Every reply notifies the customer.</p></div></div>
<nav class="tabs">
  <?php foreach (['open' => 'Open', 'resolved' => 'Resolved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $t): ?><a class="<?= !$focus && $view === $k ? 'active' : '' ?>" href="<?= e(url('admin/complaints.php', ['status' => $k])) ?>"><?= $t ?></a><?php endforeach; ?>
</nav>
<div class="stack">
<?php if (!$rows): ?><section class="card"><?= empty_state('message', 'No complaints here', 'Nice.') ?></section><?php endif; ?>
<?php foreach ($rows as $c): ?>
  <section class="card">
    <div class="row-between" style="align-items:flex-start">
      <div><div class="cell-sub">#<?= (int) $c['id'] ?> · <?= e(label($c['category'])) ?> · <?= e(fmt_datetime($c['created_at'])) ?></div><h3 class="mt-1 mb-0"><?= e($c['subject']) ?></h3>
        <div class="small muted"><?= e($c['full_name']) ?> · <?= e($c['email']) ?> · <?= e($c['phone']) ?></div></div>
      <?= status_badge($c['status']) ?>
    </div>
    <p class="mt-2"><?= nl2br(e($c['description'])) ?></p>
    <?php if ($c['booking_code']): ?><p class="small"><?= icon('ticket', 14) ?> <a class="link" href="<?= e(url('admin/bookings.php', ['q' => $c['booking_code']])) ?>"><?= e($c['booking_code']) ?></a> · <?= e($c['facility_name']) ?> · booking <?= e(label($c['booking_status'])) ?></p><?php endif; ?>
    <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="status_view" value="<?= e($view) ?>">
      <div class="field"><textarea class="input" name="response" rows="2" maxlength="3000" placeholder="Response to the customer"><?= e($c['admin_response'] ?? '') ?></textarea></div>
      <div class="row row-wrap">
        <select class="input input-sm" name="status" style="max-width:180px"><?php foreach (['open', 'in_review', 'resolved', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $c['status'] === $s ? 'selected' : '' ?>><?= e(label($s)) ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm" type="submit">Save &amp; notify</button>
        <?php if ($c['handler']): ?><span class="small muted">Last handled by <?= e($c['handler']) ?></span><?php endif; ?>
      </div>
    </form>
  </section>
<?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
