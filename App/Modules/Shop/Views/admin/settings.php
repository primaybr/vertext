<div class="vtx-page-head">
  <div>
    <h1 class="vtx-page-title"><i class="pi pi-settings me-2 text-primary"></i>Shop Settings</h1>
    <p class="vtx-page-desc">The currency is under <a href="{{baseUrl}}/admin/settings">Settings</a>, or in the company profile if you use the ERP.</p>
  </div>
</div>

<form method="POST" action="{{baseUrl}}/admin/shop/settings" data-ajax-form class="vtx-panel">
  <input type="hidden" name="csrf_token" value="{{csrf_token}}">
  <div class="vtx-panel-body">
    <div class="row g-3">
      <div class="vtx-field col-md-8">
        <label class="vtx-label" for="ss-title">Name of the shop <span class="text-danger">*</span></label>
        <input class="form-control" type="text" id="ss-title" name="shop_title" maxlength="100" required value="<?php echo htmlspecialchars($settings['shop_title']); ?>">
      </div>
      <div class="vtx-field col-md-4">
        <label class="vtx-label" for="ss-page">Products on a page</label>
        <input class="form-control" type="number" id="ss-page" name="shop_per_page" min="4" max="96" value="<?php echo (int) $settings['shop_per_page']; ?>">
      </div>
      <div class="vtx-field col-12">
        <label class="vtx-label" for="ss-intro">Text below the name</label>
        <textarea class="form-control" id="ss-intro" name="shop_intro" rows="2" maxlength="500"><?php echo htmlspecialchars($settings['shop_intro']); ?></textarea>
        <div class="vtx-help">Search engines show it too.</div>
      </div>
      <div class="vtx-field col-12">
        <label class="vtx-label" for="ss-note">Text below the marketplace buttons</label>
        <input class="form-control" type="text" id="ss-note" name="shop_note" maxlength="300" value="<?php echo htmlspecialchars($settings['shop_note']); ?>" placeholder="Prices on marketplaces can differ.">
      </div>
      <div class="vtx-field col-12">
        <div class="vtx-field-check">
          <input type="checkbox" class="form-check-input" id="ss-code" name="shop_show_code" value="1"<?php echo $settings['shop_show_code'] === '1' ? ' checked' : ''; ?>>
          <label for="ss-code">Show the product code</label>
        </div>
      </div>
      <div class="vtx-field col-12">
        <div class="vtx-field-check">
          <input type="checkbox" class="form-check-input" id="ss-ask" name="shop_ask" value="1"<?php echo $canAsk && $settings['shop_ask'] === '1' ? ' checked' : ''; ?><?php echo $canAsk ? '' : ' disabled'; ?>>
          <label for="ss-ask">Show a button to ask about a product</label>
        </div>
        <div class="vtx-help"><?php echo $canAsk ? 'It opens the contact page with the name of the product filled in.' : 'Needs the Contact module.'; ?></div>
      </div>
    </div>
  </div>
  <div class="vtx-panel-foot d-flex justify-content-end"><button type="submit" class="btn btn-primary">Save Settings</button></div>
</form>
