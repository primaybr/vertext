<?php /* Totals of $document below $span columns */ use App\Modules\ErpCore\Money; ?>
<tfoot>
  <tr class="erp-total"><td colspan="<?php echo $span; ?>">Net</td><td class="erp-num"><?php echo htmlspecialchars(Money::format($document['net'])); ?></td></tr>
  <?php foreach (json_decode($document['taxes'], true) as $tax): ?>
  <tr><td colspan="<?php echo $span; ?>"><?php echo htmlspecialchars("{$tax['name']} {$tax['rate']}"); ?></td><td class="erp-num"><?php echo htmlspecialchars(Money::format($tax['amount'])); ?></td></tr>
  <?php endforeach; ?>
  <?php if (!Money::isZero($document['rounding'] ?? '0')): ?>
  <tr><td colspan="<?php echo $span; ?>">Rounding</td><td class="erp-num"><?php echo htmlspecialchars(Money::format($document['rounding'])); ?></td></tr>
  <?php endif; ?>
  <tr class="erp-total"><td colspan="<?php echo $span; ?>">Total</td><td class="erp-num"><?php echo htmlspecialchars(Money::withSymbol($document['total'])); ?></td></tr>
</tfoot>
