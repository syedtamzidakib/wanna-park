</main>
<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <a class="brand" href="<?= e(url('index.php')) ?>" style="color:#fff"><?= logo_mark() ?> Wanna Park</a>
        <p class="mt-2" style="max-width:320px">Book your parking before you arrive. A smart parking reservation &amp; management platform for Sylhet — a Metropolitan University CSE project.</p>
        <p class="small" style="color:#8e8e96">University demo: the places are real, but their parking spaces, prices, bookings, reviews, payments and sensors are simulated and they are not Wanna Park partners.</p>
      </div>
      <div>
        <h4>Drivers</h4>
        <a href="<?= e(url('search.php')) ?>">Find parking</a>
        <a href="<?= e(url('register.php')) ?>">Create account</a>
        <a href="<?= e(url('find-booking.php')) ?>">Find my booking</a>
      </div>
      <div>
        <h4>Car parks</h4>
        <a href="<?= e(url('partner-register.php')) ?>">Become a partner</a>
        <a href="<?= e(url('login.php')) ?>">Partner login</a>
        <a href="<?= e(url('index.php')) ?>#iot">Smart sensors</a>
      </div>
      <div>
        <h4>Project</h4>
        <a href="<?= e(url('index.php')) ?>#how">How it works</a>
        <a href="<?= e(url('setup-check.php')) ?>">Installation check</a>
        <a href="https://github.com/syedtamzidakib/wanna-park" rel="noopener" target="_blank">GitHub</a>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> Wanna Park · Metropolitan University, Sylhet · Department of CSE</span>
      <span>Developed by <strong style="color:#fff">Syed Tamzid Akib</strong> and <strong style="color:#fff">Claude Code</strong></span>
      <span>Prices in Bangladeshi Taka (৳) · Times in Asia/Dhaka</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e(asset($s)) ?>"></script>
<?php endforeach; ?>
<?= $inlineScript ?? '' ?>
</body>
</html>
