<?php
/**
 * 登录 / 首次创建账号页。未登录时由 index.php 直接输出，不渲染主界面。
 * 文案走 core/i18n.php：languages/*.lng。
 */
$ms_login_version = defined('MC_VERSION') ? MC_VERSION : '1.9.4';
if (!class_exists('i18n')) {
    include_once dirname(__DIR__) . '/core/i18n.php';
    i18n::boot('auto');
}
$ms_html_lang = htmlspecialchars(ms_t('meta.html_lang', 'zh-CN'), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?php echo $ms_html_lang; ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b0d12">
  <title><?php echo ms_t('login.cardTitle'); ?> · Music Searcher</title>
  <link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="favicon.png" sizes="256x256">
<link rel="apple-touch-icon" href="favicon.png">
  <link rel="stylesheet" href="static/css/auth.css?v=2.7.1">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-intro" aria-label="Music Searcher">
      <a class="auth-brand" href="./" aria-label="Music Searcher">
        <span class="auth-brand-mark" aria-hidden="true">
          <svg viewBox="0 0 48 48" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M11 33V15l18-4v18" stroke-linecap="round"></path>
            <circle cx="9" cy="35" r="5"></circle>
            <circle cx="27" cy="31" r="5"></circle>
            <path d="M29 17v-8" stroke-linecap="round"></path>
          </svg>
        </span>
        <span>
          <strong class="auth-brand-name">Music Searcher</strong>
          <small class="auth-brand-sub">SEARCH / STREAM / KEEP</small>
        </span>
      </a>

      <p class="auth-kicker"><?php echo ms_t('login.kicker'); ?></p>
      <h1><?php echo ms_t('login.title'); ?></h1>
      <p><?php echo ms_t('login.desc'); ?></p>
      <div class="auth-footnote"><b></b> <?php echo ms_t('login.cookieNote'); ?></div>
    </section>

    <section class="auth-card" aria-label="<?php echo ms_t('login.cardTitle'); ?>">
      <div class="auth-card-head">
        <span class="auth-card-kicker">ACCOUNT ACCESS</span>
        <h2><?php echo ms_t('login.cardTitle'); ?></h2>
        <p class="auth-card-sub"><?php echo ms_t('login.cardSub'); ?></p>
      </div>

      <form id="auth-form" novalidate>
        <div class="auth-field">
          <label for="auth-username"><?php echo ms_t('login.username'); ?></label>
          <input class="auth-input" id="auth-username" name="username" type="text" autocomplete="username" maxlength="32" spellcheck="false" autofocus placeholder="<?php echo htmlspecialchars(ms_t('login.usernamePlaceholder'), ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="auth-field">
          <label for="auth-password"><?php echo ms_t('login.password'); ?></label>
          <input class="auth-input" id="auth-password" name="password" type="password" autocomplete="current-password" maxlength="128" placeholder="<?php echo htmlspecialchars(ms_t('login.passwordPlaceholder'), ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="auth-error" id="auth-error" role="alert"></div>
        <button class="auth-submit" id="auth-submit" type="submit"><?php echo ms_t('login.submit'); ?></button>
      </form>

      <div class="auth-users" id="auth-users" hidden>
        <p class="auth-users-label"><?php echo ms_t('login.users'); ?></p>
        <div class="auth-user-list" id="auth-user-list"></div>
      </div>

      <p class="auth-note"><?php echo ms_t('login.note'); ?><br><a class="auth-guest-link" href="./?classic=1"><?php echo ms_t('login.classic'); ?></a></p>
    </section>
  </main>

  <script src="static/js/auth.js?v=2.7.1"></script>
</body>
</html>