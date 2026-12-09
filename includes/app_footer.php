    </div>
  </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e(asset($s)) ?>"></script>
<?php endforeach; ?>
<?= $inlineScript ?? '' ?>
</body>
</html>
