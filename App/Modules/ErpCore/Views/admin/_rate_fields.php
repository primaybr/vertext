<div class="row g-3">
  <div class="vtx-field col-md-6">
    <label class="vtx-label" for="rate-value">Rate in percent <span class="text-danger">*</span></label>
    <input class="form-control" type="text" id="rate-value" name="rate" inputmode="decimal" required>
  </div>
  <div class="vtx-field col-md-6">
    <label class="vtx-label" for="rate-from">Applies from <span class="text-danger">*</span></label>
    <input class="form-control" type="date" id="rate-from" name="valid_from" value="<?php echo date('Y-m-d'); ?>" required>
  </div>
  <div class="vtx-field col-md-6">
    <label class="vtx-label" for="rate-num">Taxed share of the price</label>
    <div class="d-flex align-items-center gap-2">
      <input class="form-control" type="number" id="rate-num" name="base_numerator" min="1" max="10000" value="1" required>
      <span>/</span>
      <input class="form-control" type="number" name="base_denominator" min="1" max="10000" value="1" aria-label="Divided by" required>
    </div>
    <div class="vtx-help">1/1 taxes the full price. Indonesian PPN uses 11/12.</div>
  </div>
  <div class="vtx-field col-md-6">
    <label class="vtx-label" for="rate-source">Source</label>
    <input class="form-control" type="text" id="rate-source" name="source" maxlength="255" placeholder="The regulation, for later reference">
  </div>
</div>
