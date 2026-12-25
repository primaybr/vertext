<?php /* What is left of the yearly quotas: $quotas, $year */ use App\Modules\ErpHr\Leaves; ?>
<div class="vtx-table-wrap">
  <table class="vtx-table">
    <thead><tr><th>Quota <?php echo $year; ?></th><th class="erp-num">Days</th><th class="erp-num">Taken</th><th class="erp-num">Asked for</th><th class="erp-num">Left</th></tr></thead>
    <tbody>
      <?php foreach ($quotas as $quota): ?>
      <tr>
        <td class="cell-primary"><?php echo htmlspecialchars($quota['name']); ?></td>
        <?php foreach (['quota', 'taken', 'pending', 'left'] as $column): ?><td class="erp-num"><?php echo Leaves::number($quota[$column]); ?></td><?php endforeach; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
