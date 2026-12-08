<?php
/**
 * 登录 / 首次创建账号页。未登录时由 index.php 直接输出，不渲染主界面。
 */
$ms_login_version = defined('MC_VERSION') ? MC_VERSION : '1.9.4';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b0d12">
  <title>登录 · Music Searcher</title>
  <link rel="icon" href="favicon.ico">
  <link rel="stylesheet" href="static/css/auth.css?v=2.7.0">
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

      <p class="auth-kicker">PRIVATE LIBRARY</p>
      <h1>你的检索，<br><span>只属于你。</span></h1>
      <p>每个账号拥有独立的配置与历史数据库。登录后才会进入主界面，搜索、试听、下载和外观选择都不会跨账号混在一起。</p>
      <div class="auth-footnote"><b></b> 登录状态保存在此浏览器，直到主动退出</div>
    </section>

    <section class="auth-card" aria-label="账号登录">
      <div class="auth-card-head">
        <span class="auth-card-kicker">ACCOUNT ACCESS</span>
        <h2>登录 / 创建账号</h2>
        <p class="auth-card-sub">首次使用会自动创建独立数据库；已有账号直接输入原密码。</p>
      </div>

      <form id="auth-form" novalidate>
        <div class="auth-field">
          <label for="auth-username">用户名</label>
          <input class="auth-input" id="auth-username" name="username" type="text" autocomplete="username" maxlength="32" spellcheck="false" autofocus placeholder="中文 / 字母 / 数字，1-32 位">
        </div>
        <div class="auth-field">
          <label for="auth-password">密码</label>
          <input class="auth-input" id="auth-password" name="password" type="password" autocomplete="current-password" maxlength="128" placeholder="至少 6 位">
        </div>
        <div class="auth-error" id="auth-error" role="alert"></div>
        <button class="auth-submit" id="auth-submit" type="submit">进入音乐库</button>
      </form>

      <div class="auth-users" id="auth-users" hidden>
        <p class="auth-users-label">已有账号</p>
        <div class="auth-user-list" id="auth-user-list"></div>
      </div>

      <p class="auth-note">登录状态保存在本机 Cookie，用户名、头像、配置和历史保存在服务器。<br>退出登录只清除登录状态，不会删除账号数据。<br><a class="auth-guest-link" href="./?classic=1">← 返回经典界面</a></p>
    </section>
  </main>

  <script src="static/js/auth.js?v=2.7.0"></script>
</body>
</html>
