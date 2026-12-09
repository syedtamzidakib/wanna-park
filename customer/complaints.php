<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
$uid = (int) $user['id'];
const COMPLAINT_CATEGORIES = [
    'slot_occupied' => 'My reserved space was taken', 'wrong_charge' => 'I was charged incorrectly', 'refund' => 'Refund question',
    'staff_behaviour' => 'Staff behaviour', 'vehicle_damage' => 'Vehicle damage', 'facility_issue' => 'Car park problem (lights, cleanliness…)',
    'app_problem' => 'Website / app problem', 'other' => 'Something else',
];
$errors = [];
$prefCode = (string) input('booking', '');

if (is_post()) {
    csrf_verify();
    $data = ['category' => (string) input('category'), 'subject' => trim((string) input('subject')), 'description' => trim((string) input('description')), 'booking' => trim((string) input('booking'))];
    $v = new Validator($data);
    $v->in('category', array_keys(COMPLAINT_CATEGORIES))->required('subject', 'Subject')->max('subject', 150)
      ->required('description', 'Description')->min('description', 15, 'Description')->max('description', 3000);
    $booking = null;
    if ($data['booking'] !== '') {
        $booking = Booking::findOwnedByCode($data['booking'], $uid);
        $v->custom((bool) $booking, 'booking', 'We could not find that Booking ID on your account.');
    }
    $recent = (int) Database::value('SELECT COUNT(*) FROM complaints WHERE user_id = :u AND created_at > :t', ['u' => $uid, 't' => now()->modify('-1 hour')->format('Y-m-d H:i:s')]);
    $v->custom($recent < 5, 'subject', 'You have sent several complaints in the last hour. Please wait before sending another.');
    if ($v->fails()) {
        $errors = $v->errors();
        $prefCode = $data['booking'];
    } else {
        $id = Database::insert('complaints', [
            'user_id' => $uid, 'booking_id' => $booking['id'] ?? null, 'facility_id' => $booking['facility_id'] ?? null,
            'category' => $data['category'], 'subject' => $data['subject'], 'description' => $data['description'],
            'status' => 'open', 'created_at' => now_sql(),
        ]);
        NotificationService::toAdmins('complaint', 'New complaint #' . $id, $user['full_name'] . ': ' . $data['subject'], 'admin/complaints.php?id=' . $id);
        ActivityLog::record('complaint_created', 'complaint', $id, $data['subject']);
        flash('success', 'Thanks — complaint #' . $id . ' was sent. Our team usually replies within one working day.');
        redirect('customer/complaints.php');
    }
}

$list = Database::fetchAll(
    'SELECT c.*, b.booking_code, f.name AS facility_name FROM complaints c
       LEFT JOIN bookings b ON b.id = c.booking_id LEFT JOIN parking_facilities f ON f.id = c.facility_id
      WHERE c.user_id = :u ORDER BY c.created_at DESC',
    ['u' => $uid]
);
$recentBookings = Booking::forUser($uid, 'all', 15);

page_title('Help & complaints');
$active = 'complaints';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head"><div><h1>Help &amp; complaints</h1><p>Tell us what went wrong. Linking a booking helps us sort it out faster.</p></div></div>
<div class="grid grid-main">
  <div class="stack">
    <?php if (!$list): ?><section class="card"><?= empty_state('message', 'No complaints', 'Hopefully it stays that way!') ?></section><?php endif; ?>
    <?php foreach ($list as $c): ?>
      <section class="card">
        <div class="row-between" style="align-items:flex-start">
          <div><div class="cell-sub">#<?= (int) $c['id'] ?> · <?= e(COMPLAINT_CATEGORIES[$c['category']] ?? label($c['category'])) ?> · <?= e(time_ago($c['created_at'])) ?></div><h3 class="mt-1 mb-0"><?= e($c['subject']) ?></h3></div>
          <?= status_badge($c['status']) ?>
        </div>
        <p class="mt-1"><?= nl2br(e($c['description'])) ?></p>
        <?php if ($c['booking_code']): ?><p class="small muted mb-0"><?= icon('ticket', 14) ?> <a class="link" href="<?= e(url('customer/booking.php', ['code' => $c['booking_code']])) ?>"><?= e($c['booking_code']) ?></a> · <?= e($c['facility_name']) ?></p><?php endif; ?>
        <?php if ($c['admin_response']): ?>
          <div class="alert alert-info mt-2 mb-0"><?= icon('message', 18) ?><div><strong>Wanna Park support</strong><br><?= nl2br(e($c['admin_response'])) ?></div></div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <aside>
    <section class="card">
      <h3>New complaint</h3>
      <form method="post" novalidate><?= csrf_field() ?>
        <div class="field"><label for="category">What happened?</label><select class="input" id="category" name="category"><?php foreach (COMPLAINT_CATEGORIES as $k => $t): ?><option value="<?= e($k) ?>" <?= input('category') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="booking">Booking (optional)</label>
          <select class="input" id="booking" name="booking"><option value="">Not about a booking</option>
            <?php foreach ($recentBookings as $b): ?><option value="<?= e($b['booking_code']) ?>" <?= strtoupper($prefCode) === $b['booking_code'] ? 'selected' : '' ?>><?= e($b['booking_code']) ?> · <?= e($b['facility_name']) ?> · <?= e(fmt_date($b['start_time'], 'j M')) ?></option><?php endforeach; ?>
          </select><?= field_error($errors, 'booking') ?></div>
        <div class="field"><label for="subject">Subject</label><input class="input" id="subject" name="subject" maxlength="150" value="<?= e(input('subject', '')) ?>"><?= field_error($errors, 'subject') ?></div>
        <div class="field"><label for="description">Details</label><textarea class="input" id="description" name="description" rows="5" maxlength="3000" placeholder="When, where, and what you expected to happen."><?= e(input('description', '')) ?></textarea><?= field_error($errors, 'description') ?></div>
        <button class="btn btn-block" type="submit">Send complaint</button>
      </form>
    </section>
  </aside>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
