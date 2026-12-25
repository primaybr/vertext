<?php require __DIR__ . '/_report_head.php'; $after = ['cogs' => ['Gross profit', $gross], 'expense' => ['Operating result', $operating], 'other_expense' => ['Net result', $net]]; ?>
<div class="vtx-panel">
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <tbody>
        <?php foreach ($sections as $key => $section): require __DIR__ . '/_report_section.php'; if (isset($after[$key])): ?>
        <tr class="erp-total"><td></td><td><?php echo $after[$key][0]; ?></td><td class="erp-num"><?php echo htmlspecialchars(\App\Modules\ErpCore\Money::format($after[$key][1])); ?></td></tr>
        <?php endif; endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
