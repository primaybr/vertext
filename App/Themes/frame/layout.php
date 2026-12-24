<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php include ROOT . 'App' . DS . 'Views' . DS . '_shared' . DS . 'seo-meta.php'; ?>
  <?php include ROOT . 'App' . DS . 'Views' . DS . '_shared' . DS . 'theme-init.php'; ?>
  <link rel="icon" type="image/svg+xml" href="<?php echo htmlspecialchars($baseUrl . '/assets/images/logo/favicon.svg'); ?>">
  <?php if (!empty($feedUrl)): ?>
  <link rel="alternate" type="application/rss+xml" title="<?php echo htmlspecialchars($siteName . ' RSS Feed'); ?>" href="<?php echo htmlspecialchars($feedUrl); ?>">
  <?php endif; ?>
  <?php
    // mtime-based cache-busting: Version::APP only changes on a release cut, so any
    // CSS/JS edit made between releases (e.g. this session's Landing Blocks styling)
    // never invalidated already-cached copies of these files - a tab left open, or
    // reloaded without a hard-refresh, kept serving pre-edit CSS indefinitely, while
    // the Theme Customizer's live-preview iframe (which force-reloads with its own
    // timestamp on every edit) always showed the current file. Falls back to the old
    // version-hash scheme only if the file is somehow unreadable.
    $__stylesV = @filemtime(ROOT . 'Public' . DS . 'assets' . DS . 'css' . DS . 'styles.css') ?: substr(hash('crc32b', \App\CMS\Version::APP), 0, 8);
    $__themeV  = @filemtime(ROOT . 'Public' . DS . 'themes' . DS . basename(__DIR__) . DS . 'css' . DS . 'theme.css') ?: substr(hash('crc32b', \App\CMS\Version::APP), 0, 8);
    $__themeJsV = @filemtime(ROOT . 'Public' . DS . 'themes' . DS . basename(__DIR__) . DS . 'js' . DS . 'theme.js') ?: substr(hash('crc32b', \App\CMS\Version::APP), 0, 8);
    $__frontJsV = @filemtime(ROOT . 'Public' . DS . 'assets' . DS . 'js' . DS . 'front.js') ?: substr(hash('crc32b', \App\CMS\Version::APP), 0, 8);
  ?>
  <link rel="stylesheet" href="<?php echo htmlspecialchars($baseUrl . '/assets/css/styles.css'); ?>?v=<?php echo $__stylesV; ?>">
  <link rel="stylesheet" href="<?php echo htmlspecialchars($themeUrl . '/css/theme.css'); ?>?v=<?php echo $__themeV; ?>">
  <?php foreach (\App\CMS\ModuleLoader::frontAssets($currentModule ?? null)['css'] as $__mAsset): ?>
  <link rel="stylesheet" href="<?php echo htmlspecialchars($baseUrl . '/assets/' . $__mAsset); ?>">
  <?php endforeach; ?>
  <?php // hreflang alternates for locale path-prefix routing (i18n v0.0.2) ?>
  <?php foreach (\App\CMS\I18n::getSupportedLocales() as $__hl): ?>
  <link rel="alternate" hreflang="<?php echo htmlspecialchars($__hl); ?>" href="<?php echo htmlspecialchars($baseUrl . '/' . $__hl . ($_SERVER['REQUEST_URI'] ?? '/')); ?>">
  <?php endforeach; ?>
  <?php if (class_exists('App\Modules\ThemeCustomizer\ThemeCustomizerHelper')):
      $__tcCssUrl = \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::cssUrl($baseUrl);
      if ($__tcCssUrl !== ''): ?>
  <link rel="stylesheet" href="<?php echo htmlspecialchars($__tcCssUrl); ?>">
  <?php endif; endif; ?>
</head>
<body>

<header class="site-header">
  <div class="container">
    <a href="<?php echo htmlspecialchars($baseUrl ?: '/'); ?>" class="site-name">
      <?php
      $tcLogo = class_exists('App\Modules\ThemeCustomizer\ThemeCustomizerHelper')
          ? \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::getLogoUrl() : '';
      if ($tcLogo): ?>
      <img src="<?php echo htmlspecialchars($tcLogo); ?>" alt="<?php echo htmlspecialchars($siteName); ?>" loading="lazy" class="site-logo-img">
      <?php else: echo htmlspecialchars($siteName); endif; ?>
    </a>
    <nav class="site-nav">
      <?php
      $navItems = \App\CMS\NavHelper::getMenu('primary');
      if (!empty($navItems)):
          foreach ($navItems as $navItem):
              $target = !empty($navItem['open_in_new']) ? ' target="_blank" rel="noopener"' : '';
              if (!empty($navItem['children'])):
      ?>
      <div class="nav-dropdown">
        <a href="<?php echo htmlspecialchars($navItem['url']); ?>"<?php echo $target; ?> class="nav-dropdown-toggle">
          <?php echo htmlspecialchars($navItem['label']); ?>
        </a>
        <div class="nav-dropdown-menu">
          <?php foreach ($navItem['children'] as $child):
              $ctarget = !empty($child['open_in_new']) ? ' target="_blank" rel="noopener"' : ''; ?>
          <a href="<?php echo htmlspecialchars($child['url']); ?>"<?php echo $ctarget; ?>>
            <?php echo htmlspecialchars($child['label']); ?>
          </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php else: ?>
      <a href="<?php echo htmlspecialchars($navItem['url']); ?>"<?php echo $target; ?>>
        <?php echo htmlspecialchars($navItem['label']); ?>
      </a>
      <?php
          endif;
          endforeach;
      endif; ?>
    </nav>
    <div class="header-actions">
      <button id="theme-toggle" class="theme-toggle" aria-label="Toggle color theme">
        <svg class="icon-sun" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
        <svg class="icon-moon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
      </button>
      <button class="nav-toggle" aria-label="Toggle navigation" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>
    </div>
  </div>
</header>

<main>
  <?php echo $content; ?>
</main>

<footer class="site-footer">
  <div class="container">
    <div class="site-footer-inner">
      <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($siteName); ?></p>
      <p>Powered by <a href="https://github.com/primaybr/vertext" target="_blank" rel="noopener">Vertext</a></p>
    </div>
  </div>
</footer>

<script src="<?php echo htmlspecialchars($themeUrl . '/js/theme.js'); ?>?v=<?php echo $__themeJsV; ?>"></script>
<script src="<?php echo htmlspecialchars($baseUrl . '/assets/js/front.js'); ?>?v=<?php echo $__frontJsV; ?>"></script>
<?php foreach (\App\CMS\ModuleLoader::frontAssets($currentModule ?? null)['js'] as $__mAsset): ?>
<script src="<?php echo htmlspecialchars($baseUrl . '/assets/' . $__mAsset); ?>"></script>
<?php endforeach; ?>
<?php if (!empty($data['preview'])): ?>
<script src="<?php echo htmlspecialchars($baseUrl . '/assets/js/preview-mode.js'); ?>"></script>
<?php endif; ?>
</body>
</html>
