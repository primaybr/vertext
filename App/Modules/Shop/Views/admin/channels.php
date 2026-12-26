<?php $manage = \App\CMS\Auth::can('shop.channels'); ?>
<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-external-link me-2 text-primary"></i>Marketplaces</h1>
    <p class="vtx-page-desc">Where customers can buy. Each product gets a button for every marketplace it has a link to.</p>
  </div>
  <?php if ($manage): ?>
  <button type="button" class="btn btn-primary" data-form-url="{{baseUrl}}/admin/shop/channels/form" data-form-title="New Marketplace" data-form-size="modal-md"><i class="pi pi-plus me-1"></i> Add Marketplace</button>
  <?php endif; ?>
</div>

<div class="vtx-panel" id="shop-channels" data-ajax-refreshable>
  <?php if (empty($channels)): ?>
  <div class="vtx-empty">
    <div class="vtx-empty-ico"><i class="pi pi-external-link"></i></div>
    <div class="vtx-empty-title">No marketplaces yet</div>
  </div>
  <?php else: ?>
  <div class="vtx-table-wrap">
    <table class="vtx-table">
      <thead><tr><th>Name</th><th>Accepted websites</th><th class="text-end">Products with a link</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($channels as $channel): $id = htmlspecialchars($channel['id']); $name = htmlspecialchars($channel['name']); ?>
        <tr>
          <td class="cell-primary"><?php echo $name; ?><?php if (!$channel['is_active']): ?><span class="vtx-tag gray ms-2">Hidden</span><?php endif; ?></td>
          <td class="cell-muted"><?php echo htmlspecialchars(implode(', ', json_decode($channel['hosts'], true))); ?></td>
          <td class="text-end"><?php echo (int) $channel['links']; ?></td>
          <td>
            <?php if ($manage): ?>
            <div class="cell-actions">
              <button type="button" class="vtx-icon-btn" title="Edit" data-form-url="{{baseUrl}}/admin/shop/channels/<?php echo $id; ?>/form" data-form-title="Edit Marketplace" data-form-size="modal-md"><i class="pi pi-edit"></i></button>
              <form id="del-channel-<?php echo $id; ?>" method="POST" action="{{baseUrl}}/admin/shop/channels/<?php echo $id; ?>/delete" hidden><input type="hidden" name="csrf_token" value="{{csrf_token}}"></form>
              <button type="button" class="vtx-icon-btn danger" title="Delete" data-confirm-form="del-channel-<?php echo $id; ?>"
                      data-confirm-title="Delete marketplace" data-confirm-message="Delete &quot;<?php echo $name; ?>&quot;?"
                      data-confirm-label="Delete" data-confirm-ajax="true" data-confirm-action="refresh"><i class="pi pi-trash"></i></button>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
