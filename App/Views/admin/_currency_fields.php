<?php
/* Needs $currency, as Currency::current() returns it, and $locked: whether code and decimals are fixed. Read with Currency::fromForm() */
$numberFormat = array_search([$currency['thousands_separator'], $currency['decimal_separator']], \App\CMS\Currency::FORMATS, true) ?: 'comma';
?>
<div class="vtx-field col-md-3">
  <label class="vtx-label" for="cur-code">Currency code</label>
  <input class="form-control" type="text" id="cur-code" name="currency_code" maxlength="3" value="<?php echo htmlspecialchars((string) $currency['currency_code']); ?>" <?php echo $locked ? 'disabled' : 'required'; ?>>
</div>
<div class="vtx-field col-md-3">
  <label class="vtx-label" for="cur-symbol">Symbol</label>
  <input class="form-control" type="text" id="cur-symbol" name="currency_symbol" maxlength="8" value="<?php echo htmlspecialchars((string) $currency['currency_symbol']); ?>">
</div>
<div class="vtx-field col-md-3">
  <label class="vtx-label" for="cur-decimals">Decimals</label>
  <input class="form-control" type="number" id="cur-decimals" name="currency_decimals" min="0" max="4" value="<?php echo (int) $currency['currency_decimals']; ?>" <?php echo $locked ? 'disabled' : 'required'; ?>>
  <div class="vtx-help">Amounts are rounded to this.</div>
</div>
<div class="vtx-field col-md-3">
  <label class="vtx-label" for="cur-format">Numbers look like</label>
  <select class="form-select" id="cur-format" name="number_format" data-vtx-select>
    <?php foreach (['dot' => '1.234.567,89', 'comma' => '1,234,567.89', 'space' => '1 234 567,89', 'none' => '1234567.89'] as $key => $example): ?>
    <option value="<?php echo $key; ?>" <?php echo $key === $numberFormat ? 'selected' : ''; ?>><?php echo $example; ?></option>
    <?php endforeach; ?>
  </select>
</div>
