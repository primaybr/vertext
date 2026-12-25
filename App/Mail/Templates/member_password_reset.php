<?php
/**
 * Email: site member password reset link.
 * Variables: $userName, $resetUrl, $siteName, $expiryHours
 */
ob_start();
?>
<h2>Reset your password</h2>
<p>Hi <?php echo htmlspecialchars($userName ?? 'there'); ?>,</p>
<p>Someone asked for a new password for your account on <?php echo htmlspecialchars($siteName ?? 'our site'); ?>. Click the button below to choose one.</p>
<p>
  <a class="btn" href="<?php echo htmlspecialchars($resetUrl ?? '#'); ?>">Choose a new password</a>
</p>
<p style="font-size:13px;color:#64748b;">This link works once and expires in <?php echo (int) ($expiryHours ?? 24); ?> hours.</p>
<p style="font-size:13px;color:#94a3b8;">If this was not you, ignore this email. Your password stays the same.</p>
<?php
$emailContent = ob_get_clean();
$emailTitle   = 'Reset your password';
include __DIR__ . '/base.php';
