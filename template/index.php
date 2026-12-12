<?php
/**
 * Music-Searcher — 新版界面。
 * 旧版完整保存在 template/classic.php，通过 ?classic=1 回退。
 */
if (!defined('MC_AUTH_OK')) {
    header('Location: ../');
    exit;
}

$ms_auth = isset($ms_auth) ? $ms_auth : new \auth\Auth();
$ms_user = $ms_auth->user();
$ms_config = $ms_auth->configAll();
// 外观数量从 appearance/config 目录实时统计，避免文案写死“21”
$ms_skin_dirs = glob(dirname(__DIR__) . '/appearance/config/*', GLOB_ONLYDIR);
$ms_skin_count = $ms_skin_dirs ? count($ms_skin_dirs) : 0;
$ms_theme_mode = isset($ms_config['ms_theme']) ? (string) $ms_config['ms_theme'] : 'auto';
if (!in_array($ms_theme_mode, array('auto', 'light', 'dark'), true)) {
    $ms_theme_mode = 'auto';
}
$ms_skin = isset($ms_config['ms_skin']) ? (string) $ms_config['ms_skin'] : 'aurora';
$ms_skin = preg_replace('/[^a-z0-9_-]/i', '', $ms_skin);
if ($ms_skin === '') {
    $ms_skin = 'aurora';
}
$ms_username = $ms_user ? (string) $ms_user['username'] : '';
$ms_avatar = $ms_username !== '' ? $ms_auth->avatarUrl($ms_username) : '';

if (!class_exists('i18n')) {
    include_once dirname(__DIR__) . '/core/i18n.php';
    i18n::boot(isset($ms_config['ms_lang']) ? $ms_config['ms_lang'] : 'auto');
}
$ms_html_lang = htmlspecialchars(ms_t('meta.html_lang', 'zh-CN'), ENT_QUOTES, 'UTF-8');
$ms_motion = isset($ms_config['mc_motion']) ? (string) $ms_config['mc_motion'] : 'full';
if (!in_array($ms_motion, array('more', 'full', 'lite', 'none'), true)) {
    $ms_motion = 'full';
}
$ms_langs = i18n::available();
?>
<!DOCTYPE html>
<html lang="<?php echo $ms_html_lang; ?>" data-theme="dark" data-motion="<?php echo $ms_motion; ?>" data-skin="<?php echo htmlspecialchars($ms_skin, ENT_QUOTES, 'UTF-8'); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b0d14">
  <title>Music Searcher · <?php echo ms_t('app.title'); ?></title>
  <link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="favicon.png" sizes="256x256">
<link rel="apple-touch-icon" href="favicon.png">
  <link rel="preload" href="static/fonts/fontawesome-webfont.woff?v=4.3.0" as="font" type="font/woff" crossorigin>
  <link rel="stylesheet" href="static/css/amazeui.min.css?v=2.7.0">
  <link rel="stylesheet" href="static/css/APlayer.min.css">
  <link rel="stylesheet" href="static/css/app.css?v=3.2.3">
  <link rel="stylesheet" id="ms-skin-css" href="appearance/config/<?php echo htmlspecialchars($ms_skin, ENT_QUOTES, 'UTF-8'); ?>/appearance.css?v=2.3.0">
  <script>
    (function () {
      try {
        var mode = <?php echo json_encode($ms_theme_mode); ?>;
        var dark = mode === 'auto'
          ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
          : mode === 'dark';
        document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
      } catch (e) {}
    })();
  </script>
</head>
<body class="ms-app">
  <div class="ms-ambient ms-ambient--one"></div>
  <div class="ms-ambient ms-ambient--two"></div>
  <div class="toast-msg" id="j-toast"></div>

  <div class="ms-shell">
    <aside class="ms-sidebar">
      <div class="ms-brand">
        <div class="ms-brand-mark" aria-hidden="true">
          <svg viewBox="0 0 48 48" width="32" height="32" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M11 33V15l18-4v18" stroke-linecap="round"></path>
            <circle cx="9" cy="35" r="5"></circle>
            <circle cx="27" cy="31" r="5"></circle>
            <path d="M29 17v-8" stroke-linecap="round"></path>
          </svg>
        </div>
        <div class="ms-brand-copy">
          <span class="ms-brand-kicker">MULTI-SOURCE INDEX</span>
          <strong>Music Searcher</strong>
          <span class="ms-brand-sub"><?php echo ms_t('app.tagline'); ?></span>
        </div>
      </div>

      <nav class="ms-side-nav" aria-label="<?php echo ms_t('nav.library'); ?>">
        <p class="ms-side-label">LIBRARY</p>
        <button type="button" class="ms-side-link" id="ms-history-open">
          <span class="ms-side-icon">◷</span>
          <span><?php echo ms_t('nav.history'); ?></span>
          <span class="ms-side-count" id="ms-history-count">0</span>
        </button>
        <button type="button" class="ms-side-link" id="j-fab" title="<?php echo ms_t('nav.downloads'); ?>">
          <span class="ms-side-icon">↓</span>
          <span><?php echo ms_t('nav.downloads'); ?></span>
          <span class="ms-side-count" id="j-fab-badge">0</span>
        </button>
        <button type="button" class="ms-side-link" id="ms-appearance-open">
          <span class="ms-side-icon">◈</span>
          <span><?php echo ms_t('nav.appearance'); ?></span>
          <span class="ms-side-meta" id="ms-appearance-label">极光</span>
        </button>
        <button type="button" class="ms-side-link" id="j-settings-fab">
          <span class="ms-side-icon">⌘</span>
          <span><?php echo ms_t('nav.settings'); ?></span>
        </button>
        <a class="ms-side-link" href="?classic=1">
          <span class="ms-side-icon">↩</span>
          <span><?php echo ms_t('nav.classic'); ?></span>
        </a>
      </nav>

      <div class="ms-side-note">
        <span class="ms-side-note-dot"></span>
        <p><b><?php echo $ms_skin_count; ?> <?php echo ms_t('hero.skins'); ?></b><br><?php echo ms_t('appearance.auto'); ?> / <?php echo ms_t('appearance.light'); ?> / <?php echo ms_t('appearance.dark'); ?></p>
      </div>

      <footer class="ms-side-footer">
        <span>v<?php echo MC_VERSION; ?></span>
        <a href="javascript:void(0)" data-am-modal="{target: '#copr-info'}"><?php echo ms_t('nav.disclaimer'); ?></a>
      </footer>
    </aside>

    <main class="ms-main">
      <header class="ms-topbar">
        <div class="ms-topbar-copy">
          <span class="ms-eyebrow"><?php echo ms_t('app.eyebrow'); ?></span>
          <span class="ms-topbar-title"><?php echo ms_t('app.title'); ?></span>
        </div>
        <div class="ms-topbar-actions">
          <div class="ms-account" id="ms-account">
            <img class="ms-account-avatar" id="ms-account-avatar" src="<?php echo htmlspecialchars($ms_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="">
            <span class="ms-account-name" title="<?php echo htmlspecialchars($ms_username, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($ms_username, ENT_QUOTES, 'UTF-8'); ?></span>
            <button type="button" class="ms-account-logout" id="ms-logout-open" title="<?php echo ms_t('nav.logout'); ?>"><?php echo ms_t('nav.logout'); ?></button>
          </div>
          <button type="button" class="ms-pill-btn" id="ms-theme-toggle" title="<?php echo ms_t('theme.dark'); ?> / <?php echo ms_t('theme.light'); ?>">
            <span class="ms-pill-icon" id="ms-theme-icon">☾</span>
            <span id="ms-theme-label"><?php echo ms_t('theme.auto'); ?></span>
          </button>
          <button type="button" class="ms-pill-btn ms-pill-btn--accent" id="ms-appearance-open-top"><?php echo ms_t('nav.appearance'); ?></button>
        </div>
      </header>

      <section class="ms-hero">
        <div class="ms-hero-copy">
          <p class="ms-hero-kicker">ONE SEARCH, EVERY SOURCE</p>
          <h1><?php echo ms_t('hero.title'); ?></h1>
          <p class="ms-hero-desc"><?php echo ms_t('hero.desc'); ?></p>
          <div class="ms-hero-stats">
            <span><b>13</b> <?php echo ms_t('hero.sources'); ?></span>
            <span><b><?php echo $ms_skin_count; ?></b> <?php echo ms_t('hero.skins'); ?></span>
            <span><b>∞</b> <?php echo ms_t('hero.searches'); ?></span>
          </div>
        </div>

        <form id="j-validator" class="ms-search-card" method="post" autocomplete="off" novalidate>
          <div class="ms-search-card-head">
            <span class="ms-search-label"><?php echo ms_t('search.mode'); ?></span>
            <span class="ms-search-hint"><?php echo ms_t('search.hint'); ?></span>
          </div>
          <ul id="j-nav" class="ms-tabs">
            <li class="am-active" data-filter="name"><a><?php echo ms_t('search.name'); ?></a></li>
            <li data-filter="id"><a><?php echo ms_t('search.id'); ?></a></li>
            <li data-filter="url"><a><?php echo ms_t('search.url'); ?></a></li>
          </ul>
          <div class="am-form-group ms-search-input-wrap">
            <span class="ms-search-glyph" aria-hidden="true">⌕</span>
            <input id="j-input" data-filter="name" class="ms-search-input" placeholder="<?php echo htmlspecialchars(ms_t('search.placeholder'), ENT_QUOTES, 'UTF-8'); ?>" pattern="^.+$" required>
            <button id="j-submit" type="submit" class="am-btn ms-search-btn" data-am-loading="{spinner: 'cog', loadingText: '<?php echo ms_t('search.loading'); ?>', resetText: '<?php echo ms_t('search.submit'); ?>'}"><?php echo ms_t('search.submit'); ?></button>
            <div class="am-alert am-alert-danger am-animation-shake"></div>
          </div>
          <div id="j-type" class="ms-types">
            <?php foreach ($music_type_list as $key => $val) { ?>
              <label class="ms-type-chip">
                <input type="radio" name="music_type" value="<?php echo $key; ?>" <?php if ($key === 'netease') echo 'checked'; ?>>
                <span><?php echo ms_t('site.' . $key, $val); ?></span>
              </label>
            <?php } ?>
          </div>
          <div class="ms-search-tip"><kbd>Enter</kbd> <?php echo ms_t('search.shortcut'); ?> · <kbd>Esc</kbd> ↩</div>
        </form>
      </section>

      <section class="ms-empty" id="ms-empty-state">
        <div class="ms-empty-art" aria-hidden="true">
          <span></span><span></span><span></span><span></span><span></span>
        </div>
        <p><?php echo ms_t('empty.title'); ?></p>
        <span><?php echo ms_t('empty.desc'); ?></span>
      </section>

      <section id="j-main" class="ms-results music-main">
        <div class="ms-results-head">
          <div>
            <span class="ms-results-kicker">NOW IN THE STUDIO</span>
            <h2><?php echo ms_t('results.now'); ?></h2>
          </div>
          <button type="button" id="j-back" class="ms-ghost-btn">＋ <?php echo ms_t('results.newSearch'); ?></button>
        </div>

        <div class="ms-now-grid">
          <div class="ms-player-card">
            <div id="j-show">
              <div id="j-player" class="aplayer"></div>
              <div id="ms-gallery-grid" class="ms-gallery-grid" aria-label="<?php echo ms_t('cover.art'); ?>"></div>
            </div>
          </div>

          <aside class="ms-track-card">
            <div class="ms-cover-glow" aria-hidden="true"></div>
            <span class="ms-track-kicker">CURRENT TRACK</span>
            <input id="j-name" class="ms-track-title" readonly placeholder="<?php echo ms_t('track.titlePlaceholder'); ?>">
            <input id="j-author" class="ms-track-artist" readonly placeholder="<?php echo ms_t('track.artistPlaceholder'); ?>">
            <div class="ms-track-actions">
              <button type="button" id="j-transcode-btn" class="ms-primary-btn"><?php echo ms_t('track.transcode'); ?></button>
              <button type="button" id="j-add-to-list" class="ms-secondary-btn"><?php echo ms_t('track.addList'); ?></button>
            </div>

            <details class="ms-source-drawer" open>
              <summary><?php echo ms_t('track.sourceLinks'); ?></summary>
              <div class="ms-source-grid">
                <div id="j-src320-wrapper" class="ms-source-block" style="display:none;">
                  <div class="ms-source-head">
                    <label id="j-src320-label"><?php echo ms_t('track.link320'); ?></label>
                    <div class="ms-source-tools">
                      <button type="button" class="ms-source-copy" data-copy-target="#j-src320"><?php echo ms_t('track.copy'); ?></button>
                      <a id="j-src320-btn" href="javascript:;"><?php echo ms_t('track.download'); ?></a>
                    </div>
                  </div>
                  <textarea id="j-src320" rows="3" readonly spellcheck="false"></textarea>
                  <progress id="j-progress-320" value="0" max="100"></progress>
                </div>
                <div id="j-src-legacy-wrapper" class="ms-source-block" style="display:none;">
                  <div class="ms-source-head">
                    <label><?php echo ms_t('track.link128Classic'); ?></label>
                    <div class="ms-source-tools">
                      <button type="button" class="ms-source-copy" data-copy-target="#j-src-legacy"><?php echo ms_t('track.copy'); ?></button>
                      <a id="j-src-legacy-btn" href="javascript:;"><?php echo ms_t('track.download'); ?></a>
                    </div>
                  </div>
                  <textarea id="j-src-legacy" rows="3" readonly spellcheck="false"></textarea>
                  <progress id="j-progress-legacy" value="0" max="100"></progress>
                </div>
                <div id="j-src-wrapper" class="ms-source-block">
                  <div class="ms-source-head">
                    <label id="j-src-new-label"><?php echo ms_t('track.link128'); ?></label>
                    <div class="ms-source-tools">
                      <button type="button" class="ms-source-copy" data-copy-target="#j-src"><?php echo ms_t('track.copy'); ?></button>
                      <a id="j-src-btn" href="javascript:;"><?php echo ms_t('track.download'); ?></a>
                    </div>
                  </div>
                  <textarea id="j-src" rows="3" readonly spellcheck="false"></textarea>
                  <progress id="j-progress-128" value="0" max="100"></progress>
                </div>
              </div>
            </details>

            <details class="ms-track-details" open>
              <summary><?php echo ms_t('track.details'); ?></summary>
              <div class="ms-field">
                <span><?php echo ms_t('track.pageUrl'); ?></span>
                <textarea id="j-link" rows="2" readonly></textarea>
                <a id="j-link-btn" href="javascript:;" target="_blank" rel="noopener"><?php echo ms_t('track.open'); ?></a>
              </div>
              <div class="ms-field">
                <span><?php echo ms_t('track.songId'); ?></span>
                <input id="j-songid" readonly>
                <button type="button" class="j-copy-btn" data-clipboard-target="#j-songid"><?php echo ms_t('track.copy'); ?></button>
              </div>
              <div class="ms-field">
                <span><?php echo ms_t('track.lyric'); ?></span>
                <input id="j-lrc" readonly>
                <a id="j-lrc-btn" href="javascript:;" download><?php echo ms_t('track.download'); ?></a>
              </div>
            </details>
          </aside>
        </div>

        <div id="j-single-progress" class="ms-transcode-progress" style="display:none;">
          <div class="ms-progress-copy"><span id="j-pull-text"><?php echo ms_t('track.pullText'); ?></span><span id="j-pull-percent">0%</span></div>
          <progress id="j-pull-bar" value="0" max="100"></progress>
          <div class="ms-progress-copy"><span id="j-trans-text"><?php echo ms_t('track.transText'); ?></span><span id="j-trans-percent">0%</span></div>
          <progress id="j-trans-bar" value="0" max="100"></progress>
        </div>

        <details class="ms-help">
          <summary><?php echo ms_t('help.title'); ?></summary>
          <div id="j-quote" class="ms-help-body">
            <p><span><?php echo ms_t('site.netease'); ?>：</span><u>https://music.163.com/#/song?id=<b>25906124</b></u></p>
            <p><span><?php echo ms_t('site.qq'); ?>：</span><u>https://y.qq.com/n/yqq/song/<b>002B2EAA3brD5b</b>.html</u></p>
            <p><span><?php echo ms_t('site.kugou'); ?>：</span><u>http://www.kugou.com/song/#hash=<b>08228af3cb404e8a4e7e9871bf543ff6</b></u></p>
            <p><span><?php echo ms_t('site.kuwo'); ?>：</span><u>https://www.kuwo.cn/play_detail/<b>175264544</b>/</u></p>
            <p><span><?php echo ms_t('site.baidu'); ?>：</span><u>https://music.taihe.com/song/<b>266069</b></u></p>
            <p><span><?php echo ms_t('site.1ting'); ?>：</span><u>https://www.1ting.com/player/b6/player_<b>357838</b>.html</u></p>
            <p><span><?php echo ms_t('site.migu'); ?>：</span><u>https://music.migu.cn/v3/music/song/<b>477803</b></u></p>
            <p><span><?php echo ms_t('site.lizhi'); ?>：</span><u>https://www.lizhi.fm/1947925/<b>2498707770886461446</b></u></p>
            <p><span><?php echo ms_t('site.qingting'); ?>：</span><u>https://www.qingting.fm/channels/<b>158696</b>/programs/<b>5266259</b></u></p>
            <p><span><?php echo ms_t('site.ximalaya'); ?>：</span><u>https://www.ximalaya.com/51701370/sound/<b>24755731</b></u></p>
            <p><span><?php echo ms_t('site.5singyc'); ?>：</span><u>http://5sing.kugou.com/yc/<b>3082899</b>.html</u></p>
            <p><span><?php echo ms_t('site.5singfc'); ?>：</span><u>http://5sing.kugou.com/fc/<b>14369766</b>.html</u></p>
            <p><span><?php echo ms_t('site.kg'); ?>：</span><?php echo ms_t('help.kgNote'); ?></p>
          </div>
          <div id="j-more" class="ms-help-more"><?php echo ms_t('help.more'); ?></div>
        </details>

        <div id="j-netease-notice" class="ms-netease-notice" style="display:none;" role="status">
          <b><?php echo ms_t('netease.legacyTitle'); ?></b>
          <span><?php echo ms_t('netease.legacyBody'); ?></span>
        </div>
      </section>

      <footer class="ms-footer">
        <span><?php echo ms_t('footer.note'); ?></span>
        <a href="javascript:void(0)" data-am-modal="{target: '#copr-info'}"><?php echo ms_t('nav.disclaimer'); ?></a>
      </footer>
    </main>
  </div>

  <div class="modal-overlay" id="j-modal-overlay"></div>

  <div class="custom-modal ms-modal ms-confirm-modal" id="ms-confirm-modal" role="dialog" aria-modal="true">
    <div class="custom-modal-header">
      <span id="ms-confirm-title"><?php echo ms_t('common.confirm'); ?></span>
      <button type="button" class="ms-modal-close" id="ms-confirm-close">×</button>
    </div>
    <div class="custom-modal-body">
      <p class="ms-confirm-text" id="ms-confirm-message"></p>
    </div>
    <div class="custom-modal-footer ms-confirm-actions">
      <button type="button" class="ms-ghost-btn" id="ms-confirm-cancel"><?php echo ms_t('common.cancel'); ?></button>
      <button type="button" class="ms-primary-btn" id="ms-confirm-ok"><?php echo ms_t('common.confirm'); ?></button>
    </div>
  </div>

  <div class="custom-modal ms-modal ms-dl-modal" id="j-download-panel">
    <div class="custom-modal-header">
      <span><?php echo ms_t('download.title'); ?></span>
      <button type="button" class="ms-modal-close" id="j-panel-close">×</button>
    </div>
    <div class="custom-modal-body">
      <div class="ms-dl-overview">
        <div class="ms-dl-overview-head">
          <span class="ms-dl-now" id="j-dl-now"><?php echo ms_t('download.idle'); ?></span>
          <span class="ms-dl-pct" id="j-dl-overall-pct">0%</span>
        </div>
        <progress class="ms-dl-overall-bar" id="j-dl-overall" value="0" max="100"></progress>
        <div class="ms-dl-toolbar">
          <span class="ms-dl-hint" id="j-dl-hint"><?php echo ms_t('download.dragHint'); ?></span>
          <span class="ms-dl-links">
            <button type="button" class="ms-dl-link" id="j-download-all-128"><?php echo ms_t('download.all128'); ?></button>
            <button type="button" class="ms-dl-link" id="j-download-all-320" style="display:none;"><?php echo ms_t('download.all320'); ?></button>
            <button type="button" class="ms-dl-link ms-dl-link--danger" id="j-clear-list"><?php echo ms_t('download.clear'); ?></button>
          </span>
        </div>
      </div>
      <ul class="download-list" id="j-download-list-ul"></ul>
      <div id="j-download-progress" class="ms-download-progress" style="display:none;"><?php echo ms_t('download.preparing'); ?></div>
    </div>
    <div class="custom-modal-footer ms-dl-footer">
      <button type="button" class="ms-primary-btn ms-block" id="j-dl-start"><?php echo ms_t('download.start'); ?></button>
      <button type="button" class="ms-secondary-btn ms-block" id="j-transcode-all"><?php echo ms_t('download.transcodeAll'); ?></button>
    </div>
  </div>

  <div class="custom-modal ms-modal" id="j-settings-panel">
    <div class="custom-modal-header">
      <span><?php echo ms_t('settings.title'); ?></span>
      <button type="button" class="ms-modal-close" id="j-settings-close">×</button>
    </div>
    <div class="custom-modal-body">
      <div class="ms-setting-group ms-account-settings">
        <label><?php echo ms_t('settings.account'); ?></label>
        <div class="ms-avatar-editor">
          <img class="ms-avatar-preview" id="j-avatar-preview" src="<?php echo htmlspecialchars($ms_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="">
          <div class="ms-avatar-controls">
            <input type="file" id="j-avatar-file" accept=".svg,.ico,.png,.jpg,.jpeg,.webp,.gif,image/*">
            <button type="button" class="ms-secondary-btn" id="j-avatar-upload"><?php echo ms_t('settings.avatar'); ?></button>
            <small><?php echo ms_t('settings.avatarHint'); ?></small>
          </div>
        </div>
      </div>


      <div class="ms-setting-group">
        <label><?php echo ms_t('settings.nameFormat'); ?></label>
        <input type="text" id="j-name-format" value="{title}" placeholder="{title} {author} {songid} {quality} {random}">
      </div>
      <div class="ms-setting-group">
        <label><?php echo ms_t('settings.searchPlay'); ?></label>
        <div class="ms-setting-row">
          <label class="ms-inline-setting"><?php echo ms_t('settings.defaultType'); ?>
            <select id="j-default-type">
              <?php foreach ($music_type_list as $key => $val) { ?>
                <option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(ms_t('site.' . $key, $val), ENT_QUOTES, 'UTF-8'); ?></option>
              <?php } ?>
            </select>
          </label>
          <label class="ms-inline-setting"><?php echo ms_t('settings.volume'); ?> <input type="range" id="j-volume" min="0" max="1" step="0.05" value="0.8"><b id="j-volume-value">80%</b></label>
        </div>
        <label class="ms-inline-setting"><input type="checkbox" id="j-show-lrc-toggle"> <?php echo ms_t('settings.lyrics'); ?></label>
        <label class="ms-inline-setting"><input type="checkbox" id="j-play-320-toggle"> <?php echo ms_t('settings.play320'); ?></label>
        <label class="ms-inline-setting"><input type="checkbox" id="j-show-320-hint-toggle"> <?php echo ms_t('settings.show320Hint'); ?></label>
        <label class="ms-inline-setting"><input type="checkbox" id="j-write-meta-toggle"> <?php echo ms_t('settings.writeMeta'); ?></label>
        <div class="ms-meta-fields" id="j-meta-fields">
          <div class="ms-meta-fields-head"><span><?php echo ms_t('settings.metaFields'); ?></span></div>
          <div class="ms-meta-grid">
            <?php foreach (array('title', 'artist', 'album_artist', 'album', 'year', 'track', 'length', 'lyrics', 'comment', 'encoder', 'source', 'cover') as $ms_meta_key) { ?>
              <label class="ms-meta-item"><input type="checkbox" data-meta="<?php echo $ms_meta_key; ?>"> <?php echo ms_t('meta.' . $ms_meta_key); ?></label>
            <?php } ?>
          </div>
        </div>
        <label class="ms-inline-setting"><input type="checkbox" id="j-autoplay-toggle"> <?php echo ms_t('settings.autoplay'); ?></label>
        <div class="ms-setting-row ms-setting-row--wrap">
          <label class="ms-inline-setting"><input type="checkbox" id="j-show-unplayable-toggle"> <?php echo ms_t('settings.showUnplayable'); ?></label>
          <label class="ms-inline-setting"><input type="checkbox" id="j-show-trial-toggle"> <?php echo ms_t('settings.showTrial'); ?></label>
        </div>
        <label class="ms-inline-setting"><?php echo ms_t('settings.trialThreshold'); ?>
          <input type="number" id="j-trial-threshold" value="30" min="5" max="600" step="5">
        </label>
        <label class="ms-inline-setting"><?php echo ms_t('settings.pageSize'); ?>
          <input type="number" id="j-page-size" value="10" min="1" max="50"> <?php echo ms_t('settings.pageSizeUnit'); ?>
        </label>
      </div>

      <div class="ms-setting-group ms-toggle-list">
        <label><?php echo ms_t('settings.interface'); ?></label>
        <div class="ms-setting-row">
          <label class="ms-inline-setting"><?php echo ms_t('settings.theme'); ?>
            <select id="j-theme">
              <option value="auto"><?php echo ms_t('theme.auto'); ?></option>
              <option value="light"><?php echo ms_t('theme.light'); ?></option>
              <option value="dark"><?php echo ms_t('theme.dark'); ?></option>
            </select>
          </label>
          <label class="ms-inline-setting"><?php echo ms_t('settings.language'); ?>
            <select id="j-language">
              <option value="auto"><?php echo ms_t('settings.languageAuto'); ?></option>
              <?php foreach ($ms_langs as $code => $name) { ?>
                <option value="<?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php } ?>
            </select>
          </label>
          <label class="ms-inline-setting"><?php echo ms_t('settings.motion'); ?>
            <select id="j-motion">
              <option value="more"><?php echo ms_t('settings.motionMore'); ?></option>
              <option value="full"><?php echo ms_t('settings.motionFull'); ?></option>
              <option value="lite"><?php echo ms_t('settings.motionLite'); ?></option>
              <option value="none"><?php echo ms_t('settings.motionNone'); ?></option>
            </select>
          </label>
        </div>
      </div>
      <div class="ms-setting-group">
        <label><?php echo ms_t('settings.transcode'); ?></label>
        <div class="ms-setting-row">
          <select id="j-transcode-fmt">
            <option value="opus">Opus (.ogg)</option>
            <option value="mp3">MP3 (.mp3)</option>
            <option value="wav">WAV (.wav)</option>
            <option value="flac">FLAC (.flac)</option>
          </select>
          <input type="number" id="j-transcode-sr" value="48000" step="100" placeholder="<?php echo ms_t('transcode.sampleRate'); ?>">
        </div>
        <div class="ms-setting-row">
          <select id="j-transcode-ch">
            <option value="1"><?php echo ms_t('transcode.mono'); ?></option>
            <option value="2"><?php echo ms_t('transcode.stereo'); ?></option>
          </select>
          <input type="number" id="j-transcode-br" value="128" step="1" placeholder="<?php echo ms_t('transcode.bitrate'); ?>">
        </div>
        <div id="j-format-depth-wrap" style="display:none;">
          <select id="j-transcode-depth">
            <option value="s16le">16-bit (s16le)</option>
            <option value="s24le">24-bit (s24le)</option>
            <option value="s32le">32-bit (s32le)</option>
            <option value="f32le">32-bit Float (f32le)</option>
            <option value="u8">8-bit Unsigned (u8)</option>
          </select>
        </div>
      </div>
      <div class="ms-setting-group ms-toggle-list">
        <label><?php echo ms_t('settings.record'); ?></label>
        <label><input type="checkbox" id="j-record-query-toggle"> <?php echo ms_t('settings.recordQuery'); ?></label>
        <label><input type="checkbox" id="j-record-search-toggle"> <?php echo ms_t('settings.recordSearch'); ?></label>
        <label><input type="checkbox" id="j-record-play-toggle"> <?php echo ms_t('settings.recordPlay'); ?></label>
        <label><input type="checkbox" id="j-record-download-toggle"> <?php echo ms_t('settings.recordDownload'); ?></label>
        <label><input type="checkbox" id="j-persist-toggle"> <?php echo ms_t('settings.persist'); ?></label>
        <label><input type="checkbox" id="j-use-320-toggle"> <?php echo ms_t('settings.use320'); ?></label>
      </div>

      <div class="ms-setting-group">
        <label><?php echo ms_t('settings.lyricCache'); ?></label>
        <div class="ms-setting-row">
          <small><?php echo ms_t('settings.lyricCacheHint'); ?></small>
          <button type="button" class="ms-secondary-btn" id="j-clean-lyrics"><?php echo ms_t('settings.cleanLyrics'); ?></button>
        </div>
      </div>

      <div class="ms-setting-danger">
        <div>
          <b><?php echo ms_t('settings.dangerTitle'); ?></b>
          <small><?php echo ms_t('settings.dangerHint'); ?></small>
        </div>
        <button type="button" class="ms-danger-btn" id="j-delete-account"><?php echo ms_t('settings.dangerTitle'); ?></button>
      </div>
    </div>
  </div>

  <div class="custom-modal ms-modal ms-history-modal" id="ms-history-modal">
    <div class="custom-modal-header">
      <div>
        <span class="ms-modal-kicker">LIBRARY</span>
        <span><?php echo ms_t('history.subtitle'); ?></span>
      </div>
      <button type="button" class="ms-modal-close" id="ms-history-close">×</button>
    </div>
    <div class="ms-history-toolbar">
      <div class="ms-history-tabs" role="tablist">
        <button type="button" data-history-kind="query"><?php echo ms_t('history.query'); ?> <b data-history-count="query">0</b></button>
        <button type="button" class="is-active" data-history-kind="search"><?php echo ms_t('history.search'); ?> <b data-history-count="search">0</b></button>
        <button type="button" data-history-kind="play"><?php echo ms_t('history.play'); ?> <b data-history-count="play">0</b></button>
        <button type="button" data-history-kind="download"><?php echo ms_t('history.download'); ?> <b data-history-count="download">0</b></button>
        <button type="button" data-history-kind="all"><?php echo ms_t('history.all'); ?> <b data-history-count="all">0</b></button>
      </div>
      <input type="search" id="ms-history-search" placeholder="<?php echo htmlspecialchars(ms_t('history.searchPlaceholder'), ENT_QUOTES, 'UTF-8'); ?>">
    </div>
    <div class="custom-modal-body ms-history-body">
      <div class="ms-history-head">
        <span id="ms-history-meta"><?php echo ms_t('history.newest'); ?></span>
        <div>
          <button type="button" class="ms-ghost-btn" id="ms-history-clear"><?php echo ms_t('history.clearKind'); ?></button>
          <button type="button" class="ms-ghost-btn" id="ms-history-clear-all"><?php echo ms_t('history.clearAll'); ?></button>
        </div>
      </div>
      <div id="ms-history-list" class="ms-history-list"></div>
      <button type="button" class="ms-history-more" id="ms-history-more" hidden><?php echo ms_t('history.more'); ?></button>
    </div>
  </div>

  <div class="custom-modal ms-modal ms-appearance-modal" id="ms-appearance-modal">
    <div class="custom-modal-header">
      <div>
        <span class="ms-modal-kicker">APPEARANCE</span>
        <span><?php echo ms_t('appearance.title'); ?></span>
      </div>
      <button type="button" class="ms-modal-close" id="ms-appearance-close">×</button>
    </div>
    <div class="custom-modal-body">
      <div class="ms-appearance-grid" id="ms-appearance-grid"></div>
      <div class="ms-appearance-foot">
        <span><?php echo ms_t('appearance.hint'); ?></span>
        <div class="ms-segment" id="ms-theme-segment">
          <button type="button" data-theme-mode="auto"><?php echo ms_t('appearance.auto'); ?></button>
          <button type="button" data-theme-mode="light"><?php echo ms_t('appearance.light'); ?></button>
          <button type="button" data-theme-mode="dark"><?php echo ms_t('appearance.dark'); ?></button>
        </div>
      </div>
    </div>
  </div>

  <div class="am-popup" id="copr-info">
    <div class="am-popup-inner">
      <div class="am-popup-hd">
        <h4 class="am-popup-title"><?php echo ms_t('disclaimer.title'); ?></h4>
        <span data-am-modal-close class="am-close">&times;</span>
      </div>
      <div class="am-popup-bd">
        <p><?php echo ms_t('disclaimer.text1'); ?></p>
        <p><?php echo ms_t('disclaimer.text2'); ?></p>
      </div>
    </div>
  </div>

  <script src="static/js/jquery.min.js"></script>
  <script src="static/js/amazeui.min.js"></script>
  <script src="static/js/APlayer.min.js"></script>
  <script src="static/js/base64.min.js"></script>
  <script src="static/js/mediabunny.cjs"></script>
  <script src="static/js/mediabunny-flac-encoder.js"></script>
  <script src="static/js/mediabunny-mp3-encoder.js"></script>
  <script>
    window.MS_BOOTSTRAP = <?php
      echo json_encode(
        array(
          'user'   => $ms_user,
          'config' => $ms_config,
          'lang'   => i18n::code(),
          'motion' => $ms_motion,
        ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
      );
    ?>;
    window.MC_VERSION = <?php echo json_encode(MC_VERSION); ?>;
    window.MSLang = <?php
      $ms_dict = array();
      foreach (i18n::dict() as $ms_key => $ms_value) {
          if (strpos($ms_key, 'meta.') === 0) continue;
          $ms_dict[$ms_key] = $ms_value;
      }
      echo json_encode($ms_dict, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
  </script>
  <script src="static/js/history.js?v=2.9.1"></script>
  <script src="static/js/app/ui.js?v=2.10.2"></script>
  <script src="static/js/music.js?v=2.10.4"></script>
</body>
</html>





