<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo htmlspecialchars("{$document['title']} {$document['number']}"); ?></title>
  <link rel="stylesheet" href="{{baseUrl}}/assets/modules/erp-core/erp-print.css?v=<?php echo htmlspecialchars($version); ?>">
</head>
<body>
  <div class="ep-bar"><button type="button" id="ep-print">Print or save as PDF</button></div>
  <main class="ep-page">
    <header class="ep-head">
      <div>
        <strong class="ep-company"><?php echo htmlspecialchars($company['legal_name']); ?></strong>
        <?php foreach (array_filter([$company['address'], trim("{$company['postal_code']} {$company['city']}"), $company['phone'], $company['email'], $company['tax_number'] === '' ? '' : "Tax number {$company['tax_number']}"]) as $line): ?><div><?php echo nl2br(htmlspecialchars($line)); ?></div><?php endforeach; ?>
      </div>
      <div class="ep-title">
        <h1><?php echo htmlspecialchars($document['title']); ?></h1>
        <div><?php echo htmlspecialchars($document['number']); ?></div>
        <?php if (($document['mark'] ?? '') !== ''): ?><div class="ep-mark"><?php echo htmlspecialchars($document['mark']); ?></div><?php endif; ?>
      </div>
    </header>
    <section class="ep-info">
      <div>
        <span class="ep-label"><?php echo htmlspecialchars($document['party_label']); ?></span>
        <strong><?php echo htmlspecialchars($document['party']); ?></strong>
        <div><?php echo nl2br(htmlspecialchars($document['party_address'])); ?></div>
      </div>
      <table>
        <?php foreach (array_filter($document['facts'], static fn(string $value): bool => $value !== '') as $label => $value): ?><tr><th><?php echo htmlspecialchars($label); ?></th><td><?php echo htmlspecialchars($value); ?></td></tr><?php endforeach; ?>
      </table>
    </section>
    <table class="ep-lines">
      <thead><tr><?php foreach ($document['columns'] as $label => $isNumber): ?><th <?php echo $isNumber ? 'class="ep-num"' : ''; ?>><?php echo htmlspecialchars($label); ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php $numeric = array_values($document['columns']); foreach ($document['rows'] as $row): ?>
        <tr><?php foreach ($row as $i => $cell): ?><td <?php echo $numeric[$i] ? 'class="ep-num"' : ''; ?>><?php echo nl2br(htmlspecialchars($cell)); ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($document['totals'] !== []): ?>
    <table class="ep-totals">
      <?php foreach ($document['totals'] as $label => $value): ?><tr><th><?php echo htmlspecialchars($label); ?></th><td class="ep-num"><?php echo htmlspecialchars($value); ?></td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>
    <?php if ($document['note'] !== ''): ?><p class="ep-note"><?php echo nl2br(htmlspecialchars($document['note'])); ?></p><?php endif; ?>
    <?php if (($document['footer'] ?? '') !== ''): ?><p class="ep-note"><?php echo nl2br(htmlspecialchars($document['footer'])); ?></p><?php endif; ?>
    <?php if (($document['signatures'] ?? []) !== []): ?><section class="ep-signs"><?php foreach ($document['signatures'] as $label): ?><div><?php echo htmlspecialchars($label); ?></div><?php endforeach; ?></section><?php endif; ?>
  </main>
  <script src="{{baseUrl}}/assets/modules/erp-core/erp-print.js?v=<?php echo htmlspecialchars($version); ?>"></script>
</body>
</html>
