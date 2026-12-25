<?php require __DIR__ . '/_report_head.php'; ?>
<div class="row g-3">
  <?php foreach ($groups as $title => [$categories, $total]): ?>
  <div class="col-lg-6">
    <div class="vtx-panel">
      <div class="vtx-panel-head"><h2 class="vtx-panel-title"><?php echo $title; ?></h2></div>
      <div class="vtx-table-wrap">
        <table class="vtx-table">
          <tbody><?php foreach ($categories as $category) { $section = $sections[$category]; require __DIR__ . '/_report_section.php'; } ?></tbody>
          <tfoot><tr class="erp-total"><td></td><td>Total</td><td class="erp-num"><?php echo htmlspecialchars(\App\Modules\ErpCore\Money::format($total)); ?></td></tr></tfoot>
        </table>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
