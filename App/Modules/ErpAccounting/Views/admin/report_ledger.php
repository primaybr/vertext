<?php use App\Modules\ErpCore\Money; $cell = static fn(string $v): string => Money::isZero($v) ? '' : htmlspecialchars(Money::format($v)); require __DIR__ . '/_report_head.php'; ?>
<div class="vtx-panel">
  <?php if ($account === null): ?>
  <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-layers"></i></div><div class="vtx-empty-title">Choose an account</div></div>
  <?php else: $last = $page >= $pages; ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Journal</th><th>Description</th><th>Contact</th><th class="erp-num">Debit</th><th class="erp-num">Credit</th><th class="erp-num">Balance</th></tr></thead>
      <tbody>
        <?php if ($page === 1): ?><tr class="cell-muted"><td class="erp-nowrap"><?php echo date('M j, Y', (int) strtotime($from)); ?></td><td></td><td colspan="4">Opening balance</td><td class="erp-num"><?php echo htmlspecialchars(Money::format($opening)); ?></td></tr><?php endif; ?>
        <?php foreach ($lines as $line): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($line['entry_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/accounting/journals/<?php echo htmlspecialchars($line['journal_id']); ?>"><?php echo htmlspecialchars($line['number']); ?></a></td>
          <td><?php echo htmlspecialchars($line['description'] ?: $line['journal_description']); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($line['contact_name'] ?? ''); ?></td>
          <td class="erp-num"><?php echo $cell($line['debit']); ?></td>
          <td class="erp-num"><?php echo $cell($line['credit']); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($line['balance'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($last): ?><tfoot><tr class="erp-total"><td colspan="6">Closing balance</td><td class="erp-num"><?php echo htmlspecialchars(Money::format($closing)); ?></td></tr></tfoot><?php endif; ?>
    </table>
  </div>
  <?php if ($pages > 1): $link = static fn(int $p): string => '?' . htmlspecialchars(http_build_query(['account' => $account['id'], 'from' => $from, 'to' => $to, 'page' => $p])); ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
    <span>
      <?php if ($page > 1): ?><a href="<?php echo $link($page - 1); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if (!$last): ?><a href="<?php echo $link($page + 1); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
