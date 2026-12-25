<?php
$kinds = \App\Modules\ErpInventory\Documents::KINDS;
$icons = ['receipt' => 'pi-arrow-down', 'issue' => 'pi-arrow-up', 'transfer' => 'pi-refresh', 'count' => 'pi-clipboard'];
$link  = static fn(array $query): string => '?' . htmlspecialchars(http_build_query(array_filter($query, static fn($v): bool => $v !== '' && $v !== 1)));
?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-refresh me-2 text-primary"></i>Stock Movements</h1>
    <p class="vtx-page-desc">Opening stock, own use, transfers and counts. A draft moves nothing until it is posted.</p>
  </div>
  <?php if (\App\CMS\Auth::can('erp.inventory.draft')): ?>
  <div class="d-flex flex-wrap gap-2">
    <?php foreach ($kinds as $key => [$label, $title]): ?>
    <button type="button" class="btn btn-outline-secondary" data-form-url="{{baseUrl}}/admin/erp/inventory/documents/new/<?php echo $key; ?>" data-form-title="<?php echo $title; ?>" data-form-size="modal-xl"><i class="pi <?php echo $icons[$key]; ?> me-1"></i> <?php echo $label; ?></button>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="erp-stock-documents" data-ajax-refreshable>
  <div class="vtx-filter-tabs">
    <?php foreach (['' => 'All'] + array_map(static fn(array $k): string => $k[0], $kinds) as $key => $label): ?>
    <a href="{{baseUrl}}/admin/erp/inventory/documents<?php echo $link(['kind' => $key]); ?>" class="vtx-filter-tab <?php echo $key === $kind ? 'active' : ''; ?>"><?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if (empty($documents)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-refresh"></i></div>
    <div class="vtx-empty-title">Nothing here yet</div>
    <div class="vtx-empty-desc">Begin with the opening stock: use Stock In, and choose an equity account for it.</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Warehouse</th><th>Note</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($documents as $document): ?>
        <tr>
          <td class="cell-muted erp-nowrap"><?php echo date('M j, Y', (int) strtotime($document['document_date'])); ?></td>
          <td class="cell-primary erp-nowrap"><a href="{{baseUrl}}/admin/erp/inventory/documents/<?php echo htmlspecialchars($document['id']); ?>"><?php echo htmlspecialchars($document['number'] ?? 'Draft'); ?></a></td>
          <td><?php echo $kinds[$document['kind']][0]; ?></td>
          <td><?php echo htmlspecialchars($document['warehouse_name'] . ($document['to_warehouse_name'] === null ? '' : ' to ' . $document['to_warehouse_name'])); ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars($document['note']); ?></td>
          <td><span class="vtx-tag <?php echo ['draft' => 'warning', 'posted' => 'success', 'reversed' => ''][$document['status']]; ?>"><?php echo ucfirst($document['status']); ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="vtx-panel-foot d-flex align-items-center justify-content-between">
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?>, <?php echo $total; ?> documents</span>
    <span>
      <?php if ($page > 1): ?><a href="{{baseUrl}}/admin/erp/inventory/documents<?php echo $link(['kind' => $kind, 'page' => $page - 1]); ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="{{baseUrl}}/admin/erp/inventory/documents<?php echo $link(['kind' => $kind, 'page' => $page + 1]); ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
