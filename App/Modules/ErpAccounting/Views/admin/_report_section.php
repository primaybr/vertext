<?php use App\Modules\ErpCore\Money; if ($section['rows'] === []) { return; } ?>
<tr class="erp-section"><td colspan="3"><?php echo $section['label']; ?></td></tr>
<?php foreach ($section['rows'] as $row): ?>
<tr>
  <td class="cell-muted erp-code"><?php echo htmlspecialchars($row['code']); ?></td>
  <td><?php if ($row['id'] === null): echo htmlspecialchars($row['name']); else: ?><a href="{{baseUrl}}/admin/erp/accounting/reports/ledger?<?php echo htmlspecialchars(http_build_query(['account' => $row['id'], 'from' => $from, 'to' => $to])); ?>"><?php echo htmlspecialchars($row['name']); ?></a><?php endif; ?></td>
  <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['amount'])); ?></td>
</tr>
<?php endforeach; ?>
<tr class="erp-subtotal"><td></td><td><?php echo $section['label']; ?></td><td class="erp-num"><?php echo htmlspecialchars(Money::format($section['total'])); ?></td></tr>
