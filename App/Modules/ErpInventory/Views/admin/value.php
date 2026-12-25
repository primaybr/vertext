<?php use App\Modules\ErpCore\Money; ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-chart-bar me-2 text-primary"></i>Stock Value</h1>
    <p class="vtx-page-desc">What was in stock at the end of a day, at cost, in <?php echo htmlspecialchars($company['currency_code']); ?>.</p>
  </div>
  <a class="btn btn-outline-secondary" href="?date=<?php echo htmlspecialchars($date); ?>&amp;export=csv"><i class="pi pi-download me-1"></i> CSV</a>
</div>

<div class="vtx-panel mb-3">
  <div class="vtx-panel-body">
    <form method="GET" action="{{baseUrl}}/admin/erp/inventory/value" class="d-flex align-items-center gap-2">
      <label class="vtx-label mb-0" for="sv-date">As of</label>
      <input class="form-control form-control-sm erp-date" type="date" id="sv-date" name="date" value="<?php echo htmlspecialchars($date); ?>">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Show</button>
    </form>
  </div>
</div>

<?php if ($booked !== null && Money::cmp($booked, $total) !== 0): ?>
<div class="vtx-alert vtx-alert-warning mb-3">The inventory account shows <?php echo htmlspecialchars(Money::withSymbol($booked)); ?>, the stock is worth <?php echo htmlspecialchars(Money::withSymbol($total)); ?>. Somebody may have entered a journal on that account by hand, or chosen another account as the default.</div>
<?php endif; ?>

<div class="vtx-panel">
  <?php if ($rows === []): ?>
  <div class="vtx-empty"><div class="vtx-empty-ico"><i class="pi pi-package"></i></div><div class="vtx-empty-title">Nothing in stock</div></div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Code</th><th>Product</th><th class="erp-num">Quantity</th><th class="erp-num">Value</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo htmlspecialchars($row['code']); ?></td>
          <td class="cell-primary"><a href="{{baseUrl}}/admin/erp/inventory/products/<?php echo htmlspecialchars($row['product_id']); ?>"><?php echo htmlspecialchars($row['name']); ?></a></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::plain($row['quantity']) . ' ' . $row['unit']); ?></td>
          <td class="erp-num"><?php echo htmlspecialchars(Money::format($row['value'])); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr class="erp-total"><td></td><td>Total</td><td></td><td class="erp-num"><?php echo htmlspecialchars(Money::format($total)); ?></td></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>
