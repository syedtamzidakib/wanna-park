<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/partner_context.php';
page_title('Car parks & slots');
$active = 'facilities';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>Car parks &amp; slots</h1><p>New car parks and big changes go to Wanna Park for a quick review before customers see them.</p></div>
  <a class="btn" href="<?= e(url('partner/facility-form.php')) ?>"><?= icon('plus', 16) ?> Add car park</a>
</div>
<?php if (!$facilities): ?><section class="card"><?= empty_state('building', 'No car parks yet', 'Add your first car park with its opening hours, prices and spaces.', '<a class="btn" href="' . e(url('partner/facility-form.php')) . '">Add car park</a>') ?></section><?php endif; ?>
<div class="stack">
<?php foreach ($facilities as $f): $rates = Facility::rates((int) $f['id']); ?>
  <section class="card">
    <div class="row" style="align-items:flex-start;gap:20px">
      <div style="width:160px;flex-shrink:0" class="hide-sm"><?= facility_thumb($f) ?></div>
      <div class="grow">
        <div class="row-between" style="align-items:flex-start">
          <div><h3 class="mb-0"><?= e($f['name']) ?></h3><div class="small muted"><?= e(facility_type_label($f['facility_type'])) ?> · <?= e($f['area']) ?> · <?= e(Facility::hoursLabel($f)) ?></div></div>
          <?= status_badge($f['status']) ?>
        </div>
        <?php if ($f['status'] === 'pending'): ?><div class="alert alert-info mt-2 mb-0"><?= icon('clock', 18) ?><div>Waiting for admin approval. You can still set up slots and prices meanwhile.</div></div><?php endif; ?>
        <?php if (in_array($f['status'], ['rejected', 'suspended'], true) && $f['review_note']): ?><div class="alert alert-error mt-2 mb-0"><?= icon('alert', 18) ?><div><?= e($f['review_note']) ?></div></div><?php endif; ?>
        <div class="mt-2"><?= capacity_meter($f['stats']) ?></div>
        <div class="row row-wrap mt-1 small">
          <span><strong><?= (int) $f['stats']['total'] ?></strong> spaces</span><span class="muted">·</span>
          <span><strong><?= (int) $f['stats']['reservable'] ?></strong> bookable online</span><span class="muted">·</span>
          <span><strong><?= (int) $f['stats']['maintenance'] ?></strong> in maintenance</span><span class="muted">·</span>
          <span>from <strong><?= e(money($rates ? min($rates) : 0)) ?></strong>/h</span>
        </div>
        <div class="row row-wrap mt-2">
          <a class="btn btn-sm" href="<?= e(url('partner/slots.php', ['facility' => $f['id']])) ?>"><?= icon('grid', 16) ?> Manage slots</a>
          <a class="btn btn-outline btn-sm" href="<?= e(url('partner/facility-form.php', ['id' => $f['id']])) ?>"><?= icon('edit', 16) ?> Edit details &amp; prices</a>
          <?php if ($f['status'] === 'approved'): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('partner/occupancy.php', ['facility' => $f['id']])) ?>"><?= icon('radio', 16) ?> Live map</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>" target="_blank" rel="noopener"><?= icon('external', 16) ?> Public page</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
<?php endforeach; ?>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
