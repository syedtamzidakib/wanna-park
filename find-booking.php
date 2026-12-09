<?php
/**
 * Find a booking without logging in (e.g. on a friend's phone): Booking ID + the mobile number on the account.
 * Rate-limited per IP to stop guessing.
 */
require __DIR__ . '/includes/bootstrap.php';
$booking = null;
$error = null;
$key = 'find:' . client_ip();
if (is_post()) {
    csrf_verify();
    $recent = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE email = :e AND attempted_at > :t', ['e' => $key, 't' => now()->modify('-15 minutes')->format('Y-m-d H:i:s')]);
    if ($recent >= 8) {
        $error = 'Too many attempts. Please wait 15 minutes and try again.';
    } else {
        $b = Booking::findByCode((string) input('code'));
        $phone = User::normalizePhone((string) input('phone'));
        if ($b && $phone !== '' && hash_equals((string) $b['customer_phone'], $phone)) {
            $booking = $b;
        } else {
            Database::insert('login_attempts', ['email' => $key, 'ip_address' => client_ip(), 'attempted_at' => now_sql()]);
            $error = 'No booking matches that Booking ID and mobile number.';
        }
    }
}
page_title('Find my booking');
$navActive = 'find';
require __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container container-narrow">
    <?php if (!$booking): ?>
      <div class="card" style="max-width:520px;margin:0 auto">
        <span class="eyebrow">Phone battery died?</span>
        <h1 style="font-size:1.8rem;letter-spacing:-.03em">Find my booking</h1>
        <p class="muted">Enter your Booking ID (from the SMS-style confirmation or e-ticket) and the mobile number on your account. Gate staff can also find you by number plate.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= icon('x-circle', 18) ?><div><?= e($error) ?></div></div><?php endif; ?>
        <form method="post" novalidate><?= csrf_field() ?>
          <div class="field"><label for="code">Booking ID</label><input class="input mono" id="code" name="code" value="<?= e(input('code', '')) ?>" placeholder="WP-7K3M9Q" autocomplete="off" required></div>
          <div class="field"><label for="phone">Mobile number</label><input class="input" id="phone" name="phone" inputmode="tel" value="<?= e(input('phone', '')) ?>" placeholder="01712345678" required></div>
          <button class="btn btn-lg btn-block" type="submit"><?= icon('search', 18) ?> Find booking</button>
        </form>
      </div>
    <?php else: $b = $booking; $show = in_array($b['status'], ['confirmed', 'active'], true); ?>
      <div style="max-width:560px;margin:0 auto">
        <article class="ticket">
          <div class="ticket-head">
            <div class="row-between"><div><div class="small" style="color:#a3a3ab">Booking ID</div><div class="code"><?= e($b['booking_code']) ?></div></div><?= status_badge($b['status']) ?></div>
            <div class="mt-1" style="color:#d0d0d5"><?= e($b['facility_name']) ?> · <?= e($b['facility_area']) ?></div>
          </div>
          <div class="ticket-body">
            <div><?php if ($show): ?><div class="qr-box" data-qr="<?= e(absolute_url('partner/checkin.php', ['t' => $b['qr_token']])) ?>"></div><?php else: ?><div class="qr-box muted small text-center">No QR — booking is <?= e(label($b['status'])) ?></div><?php endif; ?></div>
            <dl class="kv">
              <div><dt>Space</dt><dd style="font-size:1.5rem;font-weight:800"><?= e($b['slot_code']) ?></dd></div>
              <div><dt>When</dt><dd><?= e(fmt_range($b['start_time'], $b['end_time'])) ?></dd></div>
              <div><dt>Vehicle</dt><dd><span class="plate"><?= e($b['registration_number']) ?></span></dd></div>
            </dl>
          </div>
        </article>
        <p class="text-center small muted mt-2">Show this screen at the gate. <a class="link" href="<?= e(url('login.php')) ?>">Log in</a> to manage the booking.</p>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
$scripts = ['vendor/qrcode.js'];
require __DIR__ . '/includes/footer.php';
