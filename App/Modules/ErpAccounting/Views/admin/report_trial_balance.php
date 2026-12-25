<?php use App\Modules\ErpCore\Money; $cell = static fn(string $v): string => Money::isZero($v) ? '-' : htmlspecialchars(Money::format($v)); require __DIR__ . '/_report_head.php'; ?>
<div class="vtx-panel">
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Code</th><th>Account</th><th class="erp-num">Opening</th><th class="erp-num">Debit</th><th class="erp-num">Credit</th><th class="erp-num">Closing</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td class="cell-muted"><?php echo htmlspecialchars($row['code']); ?></td>
          <td class="cell-primary"><?php if ($row['id'] === null): echo htmlspecialchars($row['name']); else: ?><a href="{{baseUrl}}/admin/erp/accounting/reports/ledger?<?php echo htmlspecialchars(http_build_query(['account' => $row['id'], 'from' => $from, 'to' => $to])); ?>"><?php echo htmlspecialchars($row['name']); ?></a><?php endif; ?></td>
          <?php foreach (['opening', 'debit', 'credit', 'closing'] as $column): ?><td class="erp-num"><?php echo $cell($row[$column]); ?></td><?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="6" class="cell-muted">Nothing was posted up to this date.</td></tr><?php endif; ?>
      </tbody>
      <tfoot><tr class="erp-total"><td></td><td>Total</td><?php foreach ([$opening, $debit, $credit, $closing] as $sum): ?><td class="erp-num"><?php echo $cell($sum); ?></td><?php endforeach; ?></tr></tfoot>
    </table>
  </div>
  <div class="vtx-panel-body text-muted small">Opening and closing balances are debit minus credit, so what you owe and earn is negative. Both add up to zero.</div>
</div>
