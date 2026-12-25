<div class="mb-auth-wrap">
  <div class="mb-card">
    <h1 class="mb-title">Choose a new password</h1>
    <p class="mb-sub">You will be signed out everywhere else.</p>

    <?php if (!empty($flash['message'])): ?>
    <div class="mb-alert mb-alert-<?php echo htmlspecialchars($flash['type'] ?? 'info'); ?>">
      <?php echo htmlspecialchars($flash['message']); ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo $baseUrl; ?>/account/reset">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
      <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

      <div class="mb-field">
        <label class="mb-label" for="mb-password">New password</label>
        <input class="mb-input" type="password" id="mb-password" name="password" minlength="8" required
               placeholder="Minimum 8 characters" autocomplete="new-password" autofocus>
      </div>

      <div class="mb-field">
        <label class="mb-label" for="mb-password-confirm">Confirm password</label>
        <input class="mb-input" type="password" id="mb-password-confirm" name="password_confirm" minlength="8" required
               placeholder="Repeat password" autocomplete="new-password">
      </div>

      <button type="submit" class="mb-btn">Save password</button>
    </form>
  </div>
</div>
