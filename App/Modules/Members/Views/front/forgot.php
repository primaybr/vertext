<div class="mb-auth-wrap">
  <div class="mb-card">
    <h1 class="mb-title">Forgot your password?</h1>
    <p class="mb-sub">Enter your email address and we will send you a link to choose a new one.</p>

    <?php if (!empty($flash['message'])): ?>
    <div class="mb-alert mb-alert-<?php echo htmlspecialchars($flash['type'] ?? 'info'); ?>">
      <?php echo htmlspecialchars($flash['message']); ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo $baseUrl; ?>/account/forgot">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

      <div class="mb-field">
        <label class="mb-label" for="mb-email">Email</label>
        <input class="mb-input" type="email" id="mb-email" name="email" required autocomplete="email" autofocus>
      </div>

      <button type="submit" class="mb-btn">Send link</button>
    </form>

    <p class="mb-alt">
      <a href="<?php echo $baseUrl; ?>/account/login">Back to sign in</a>
    </p>
  </div>
</div>
