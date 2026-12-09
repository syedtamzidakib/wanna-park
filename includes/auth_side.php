<aside class="auth-side">
  <a class="brand" href="<?= e(url('index.php')) ?>" style="color:#fff"><span class="brand-mark">P</span> Wanna Park</a>
  <div>
    <h2><?= e($authHeadline ?? 'Your space is waiting.') ?></h2>
    <p style="color:#a3a3ab;max-width:400px"><?= e($authSub ?? 'Reserve a specific slot, pay in seconds and scan in at the gate.') ?></p>
    <div class="lot-illus" aria-hidden="true">
      <?php foreach (['o','f','r','o','f','f','f','o','o','r','f','o'] as $c): ?><span class="<?= $c ?>"></span><?php endforeach; ?>
    </div>
  </div>
  <p class="small" style="color:#6b6b73">Metropolitan University · CSE project · Sylhet</p>
</aside>
