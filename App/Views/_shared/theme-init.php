<script src="<?php echo htmlspecialchars($baseUrl ?? ''); ?>/assets/js/theme-init.js?v=<?php echo substr(hash('crc32b', \App\CMS\Version::APP), 0, 8); ?>"></script>
<?php if (!empty($site['ga_measurement_id'])): ?>
<script src="<?php echo htmlspecialchars($baseUrl ?? ''); ?>/assets/js/ga.js" data-ga-id="<?php echo htmlspecialchars($site['ga_measurement_id']); ?>"></script>
<?php endif; ?>
