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
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="dark" data-skin="<?php echo htmlspecialchars($ms_skin, ENT_QUOTES, 'UTF-8'); ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b0d14">
  <title>Music Searcher · 多站音乐检索</title>
  <link rel="icon" href="favicon.ico">
  <link rel="preload" href="static/fonts/fontawesome-webfont.woff?v=4.3.0" as="font" type="font/woff" crossorigin>
  <link rel="stylesheet" href="static/css/amazeui.min.css?v=2.7.0">
  <link rel="stylesheet" href="static/css/APlayer.min.css">
  <link rel="stylesheet" href="static/css/app.css?v=2.8.1">
  <link rel="stylesheet" id="ms-skin-css" href="appearance/config/<?php echo htmlspecialchars($ms_skin, ENT_QUOTES, 'UTF-8'); ?>/appearance.css?v=3">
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
          <span class="ms-brand-sub">搜遍全网 · 一处试听</span>
        </div>
      </div>

      <nav class="ms-side-nav" aria-label="侧边导航">
        <p class="ms-side-label">LIBRARY</p>
        <button type="button" class="ms-side-link" id="ms-history-open">
          <span class="ms-side-icon">◷</span>
          <span>历史记录</span>
          <span class="ms-side-count" id="ms-history-count">0</span>
        </button>
        <button type="button" class="ms-side-link" id="j-fab" title="下载队列">
          <span class="ms-side-icon">↓</span>
          <span>下载队列</span>
          <span class="ms-side-count" id="j-fab-badge">0</span>
        </button>
        <button type="button" class="ms-side-link" id="ms-appearance-open">
          <span class="ms-side-icon">◈</span>
          <span>外观</span>
          <span class="ms-side-meta" id="ms-appearance-label">极光</span>
        </button>
        <button type="button" class="ms-side-link" id="j-settings-fab">
          <span class="ms-side-icon">⌘</span>
          <span>下载与转码设置</span>
        </button>
        <a class="ms-side-link" href="?classic=1">
          <span class="ms-side-icon">↩</span>
          <span>经典界面</span>
        </a>
      </nav>

      <div class="ms-side-note">
        <span class="ms-side-note-dot"></span>
        <p><b>20 套可扩展外观</b><br>亮色 / 暗色 / 跟随系统</p>
      </div>

      <footer class="ms-side-footer">
        <span>v<?php echo MC_VERSION; ?></span>
        <a href="javascript:void(0)" data-am-modal="{target: '#copr-info'}">免责声明</a>
      </footer>
    </aside>

    <main class="ms-main">
      <header class="ms-topbar">
        <div class="ms-topbar-copy">
          <span class="ms-eyebrow">SEARCH / STREAM / KEEP</span>
          <span class="ms-topbar-title">全网音乐检索台</span>
        </div>
        <div class="ms-topbar-actions">
          <div class="ms-account" id="ms-account">
            <img class="ms-account-avatar" id="ms-account-avatar" src="<?php echo htmlspecialchars($ms_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="">
            <span class="ms-account-name" title="<?php echo htmlspecialchars($ms_username, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($ms_username, ENT_QUOTES, 'UTF-8'); ?></span>
            <button type="button" class="ms-account-logout" id="ms-logout-open" title="退出登录（保留账号数据）">退出</button>
          </div>
          <button type="button" class="ms-pill-btn" id="ms-theme-toggle" title="切换亮暗">
            <span class="ms-pill-icon" id="ms-theme-icon">☾</span>
            <span id="ms-theme-label">暗色</span>
          </button>
          <button type="button" class="ms-pill-btn ms-pill-btn--accent" id="ms-appearance-open-top">外观</button>
        </div>
      </header>

      <section class="ms-hero">
        <div class="ms-hero-copy">
          <p class="ms-hero-kicker">ONE SEARCH, EVERY SOURCE</p>
          <h1>把想听的，<span>一次找到。</span></h1>
          <p class="ms-hero-desc">网易云、QQ 音乐、酷狗、酷我、咪咕、喜马拉雅……<br>输入歌名或歌曲 ID，剩下的交给这里。</p>
          <div class="ms-hero-stats">
            <span><b>13</b> 个来源</span>
            <span><b>20</b> 套外观</span>
            <span><b>∞</b> 次检索</span>
          </div>
        </div>

        <form id="j-validator" class="ms-search-card" method="post" autocomplete="off" novalidate>
          <div class="ms-search-card-head">
            <span class="ms-search-label">SEARCH MODE</span>
            <span class="ms-search-hint">支持名称 / ID / 页面地址</span>
          </div>
          <ul id="j-nav" class="ms-tabs">
            <li class="am-active" data-filter="name"><a>名称</a></li>
            <li data-filter="id"><a>歌曲 ID</a></li>
            <li data-filter="url"><a>页面地址</a></li>
          </ul>
          <div class="am-form-group ms-search-input-wrap">
            <span class="ms-search-glyph" aria-hidden="true">⌕</span>
            <input id="j-input" data-filter="name" class="ms-search-input" placeholder="例如：不要说话 陈奕迅" pattern="^.+$" required>
            <button id="j-submit" type="submit" class="am-btn ms-search-btn" data-am-loading="{spinner: 'cog', loadingText: '正在搜索...', resetText: '搜索'}">搜索</button>
            <div class="am-alert am-alert-danger am-animation-shake"></div>
          </div>
          <div id="j-type" class="ms-types">
            <?php foreach ($music_type_list as $key => $val) { ?>
              <label class="ms-type-chip">
                <input type="radio" name="music_type" value="<?php echo $key; ?>" <?php if ($key === 'netease') echo 'checked'; ?>>
                <span><?php echo $val; ?></span>
              </label>
            <?php } ?>
          </div>
          <div class="ms-search-tip"><kbd>Enter</kbd> 搜索 · <kbd>Esc</kbd> 返回</div>
        </form>
      </section>

      <section class="ms-empty" id="ms-empty-state">
        <div class="ms-empty-art" aria-hidden="true">
          <span></span><span></span><span></span><span></span><span></span>
        </div>
        <p>还没有开始检索</p>
        <span>在上方输入歌名，或者切换“歌曲 ID / 页面地址”。</span>
      </section>

      <section id="j-main" class="ms-results music-main">
        <div class="ms-results-head">
          <div>
            <span class="ms-results-kicker">NOW IN THE STUDIO</span>
            <h2>正在试听</h2>
          </div>
          <button type="button" id="j-back" class="ms-ghost-btn">＋ 新搜索</button>
        </div>

        <div class="ms-now-grid">
          <div class="ms-player-card">
            <div id="j-show">
              <div id="j-player" class="aplayer"></div>
            </div>
          </div>

          <aside class="ms-track-card">
            <div class="ms-cover-glow" aria-hidden="true"></div>
            <span class="ms-track-kicker">CURRENT TRACK</span>
            <input id="j-name" class="ms-track-title" readonly placeholder="歌曲名称">
            <input id="j-author" class="ms-track-artist" readonly placeholder="歌手">
            <div class="ms-track-actions">
              <button type="button" id="j-transcode-btn" class="ms-primary-btn">转码并下载</button>
              <button type="button" id="j-add-to-list" class="ms-secondary-btn">加入下载列表</button>
            </div>

            <details class="ms-source-drawer" open>
              <summary>音源直链（128k / 320k）</summary>
              <div class="ms-source-grid">
                <div id="j-src320-wrapper" class="ms-source-block" style="display:none;">
                  <label>320k 直链</label>
                  <div class="ms-source-line">
                    <textarea id="j-src320" rows="2" readonly></textarea>
                    <a id="j-src320-btn" href="javascript:;">下载</a>
                  </div>
                  <progress id="j-progress-320" value="0" max="100"></progress>
                </div>
                <div class="ms-source-block">
                  <label>128k 直链</label>
                  <div class="ms-source-line">
                    <textarea id="j-src" rows="2" readonly></textarea>
                    <a id="j-src-btn" href="javascript:;">下载</a>
                  </div>
                  <progress id="j-progress-128" value="0" max="100"></progress>
                </div>
              </div>
            </details>

            <details class="ms-track-details" open>
              <summary>歌曲信息 / 歌词 / 页面地址</summary>
              <div class="ms-field">
                <span>页面地址</span>
                <textarea id="j-link" rows="2" readonly></textarea>
                <a id="j-link-btn" href="javascript:;" target="_blank" rel="noopener">打开</a>
              </div>
              <div class="ms-field">
                <span>歌曲 ID</span>
                <input id="j-songid" readonly>
                <button type="button" class="j-copy-btn" data-clipboard-target="#j-songid">复制</button>
              </div>
              <div class="ms-field">
                <span>歌词</span>
                <input id="j-lrc" readonly>
                <a id="j-lrc-btn" href="javascript:;" download>下载</a>
              </div>
            </details>
          </aside>
        </div>

        <div id="j-single-progress" class="ms-transcode-progress" style="display:none;">
          <div class="ms-progress-copy"><span id="j-pull-text">正在拉取源文件...</span><span id="j-pull-percent">0%</span></div>
          <progress id="j-pull-bar" value="0" max="100"></progress>
          <div class="ms-progress-copy"><span id="j-trans-text">正在处理...</span><span id="j-trans-percent">0%</span></div>
          <progress id="j-trans-bar" value="0" max="100"></progress>
        </div>

        <details class="ms-help">
          <summary>支持站点与地址示例</summary>
          <div id="j-quote" class="ms-help-body">
            <p><span>网易：</span><u>https://music.163.com/#/song?id=<b>25906124</b></u></p>
            <p><span>QQ：</span><u>https://y.qq.com/n/yqq/song/<b>002B2EAA3brD5b</b>.html</u></p>
            <p><span>酷狗：</span><u>http://www.kugou.com/song/#hash=<b>08228af3cb404e8a4e7e9871bf543ff6</b></u></p>
            <p><span>酷我：</span><u>https://www.kuwo.cn/play_detail/<b>175264544</b>/</u></p>
            <p><span>千千：</span><u>https://music.taihe.com/song/<b>266069</b></u></p>
            <p><span>一听：</span><u>https://www.1ting.com/player/b6/player_<b>357838</b>.html</u></p>
            <p><span>咪咕：</span><u>https://music.migu.cn/v3/music/song/<b>477803</b></u></p>
            <p><span>荔枝：</span><u>https://www.lizhi.fm/1947925/<b>2498707770886461446</b></u></p>
            <p><span>蜻蜓：</span><u>https://www.qingting.fm/channels/<b>158696</b>/programs/<b>5266259</b></u></p>
            <p><span>喜马拉雅：</span><u>https://www.ximalaya.com/51701370/sound/<b>24755731</b></u></p>
            <p><span>5sing 原创：</span><u>http://5sing.kugou.com/yc/<b>3082899</b>.html</u></p>
            <p><span>5sing 翻唱：</span><u>http://5sing.kugou.com/fc/<b>14369766</b>.html</u></p>
            <p><span>全民 K 歌：</span>请使用歌曲 ID 或页面地址。</p>
          </div>
          <div id="j-more" class="ms-help-more">查看更多</div>
        </details>
      </section>

      <footer class="ms-footer">
        <span>数据来自各音乐平台，本站只做检索与试听。</span>
        <a href="javascript:void(0)" data-am-modal="{target: '#copr-info'}">免责声明</a>
      </footer>
    </main>
  </div>

  <div class="modal-overlay" id="j-modal-overlay"></div>

  <div class="custom-modal ms-modal ms-confirm-modal" id="ms-confirm-modal" role="dialog" aria-modal="true">
    <div class="custom-modal-header">
      <span id="ms-confirm-title">确认操作</span>
      <button type="button" class="ms-modal-close" id="ms-confirm-close">×</button>
    </div>
    <div class="custom-modal-body">
      <p class="ms-confirm-text" id="ms-confirm-message"></p>
    </div>
    <div class="custom-modal-footer ms-confirm-actions">
      <button type="button" class="ms-ghost-btn" id="ms-confirm-cancel">取消</button>
      <button type="button" class="ms-primary-btn" id="ms-confirm-ok">确定</button>
    </div>
  </div>

  <div class="custom-modal ms-modal" id="j-download-panel">
    <div class="custom-modal-header">
      <span>下载队列</span>
      <button type="button" class="ms-modal-close" id="j-panel-close">×</button>
    </div>
    <div class="custom-modal-body">
      <ul class="download-list" id="j-download-list-ul"></ul>
      <div id="j-download-progress" class="ms-download-progress">准备中...</div>
    </div>
    <div class="custom-modal-footer">
      <button type="button" class="ms-primary-btn ms-block" id="j-download-all-128">下载列表全部 128k</button>
      <button type="button" class="ms-secondary-btn ms-block" id="j-download-all-320" style="display:none;">下载列表全部 320k</button>
      <button type="button" class="ms-secondary-btn ms-block" id="j-transcode-all">批量转码列表</button>
      <button type="button" class="ms-ghost-btn ms-block" id="j-clear-list">清空列表</button>
    </div>
  </div>

  <div class="custom-modal ms-modal" id="j-settings-panel">
    <div class="custom-modal-header">
      <span>账号与偏好设置</span>
      <button type="button" class="ms-modal-close" id="j-settings-close">×</button>
    </div>
    <div class="custom-modal-body">
      <div class="ms-setting-group ms-account-settings">
        <label>当前账号</label>
        <div class="ms-avatar-editor">
          <img class="ms-avatar-preview" id="j-avatar-preview" src="<?php echo htmlspecialchars($ms_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="">
          <div class="ms-avatar-controls">
            <input type="file" id="j-avatar-file" accept=".svg,.ico,.png,.jpg,.jpeg,.webp,.gif,image/*">
            <button type="button" class="ms-secondary-btn" id="j-avatar-upload">上传头像</button>
            <small>svg / ico / png / jpg / webp / gif，最大 2 MB</small>
          </div>
        </div>
      </div>


      <div class="ms-setting-group">
        <label>自定义命名格式</label>
        <input type="text" id="j-name-format" value="{title}" placeholder="可用 {title} {author} {songid} {quality} {random}">
      </div>
      <div class="ms-setting-group">
        <label>搜索与播放</label>
        <div class="ms-setting-row">
          <label class="ms-inline-setting">默认来源
            <select id="j-default-type">
              <?php foreach ($music_type_list as $key => $val) { ?>
                <option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php } ?>
            </select>
          </label>
          <label class="ms-inline-setting">音量 <input type="range" id="j-volume" min="0" max="1" step="0.05" value="0.8"><b id="j-volume-value">80%</b></label>
        </div>
        <label class="ms-inline-setting"><input type="checkbox" id="j-show-lrc-toggle"> 播放器显示歌词</label>
      </div>
      <div class="ms-setting-group">
        <label>转码输出</label>
        <div class="ms-setting-row">
          <select id="j-transcode-fmt">
            <option value="opus">Opus (.ogg)</option>
            <option value="mp3">MP3 (.mp3)</option>
            <option value="wav">WAV (.wav)</option>
            <option value="flac">FLAC (.flac)</option>
          </select>
          <input type="number" id="j-transcode-sr" value="48000" step="100" placeholder="采样率">
        </div>
        <div class="ms-setting-row">
          <select id="j-transcode-ch">
            <option value="1">单声道</option>
            <option value="2">立体声</option>
          </select>
          <input type="number" id="j-transcode-br" value="128" step="1" placeholder="码率 (0=VBR)">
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
        <label>记录到当前用户数据库</label>
        <label><input type="checkbox" id="j-record-query-toggle"> 记录搜索关键词</label>
        <label><input type="checkbox" id="j-record-search-toggle"> 记录搜索结果歌曲</label>
        <label><input type="checkbox" id="j-record-play-toggle"> 记录播放历史</label>
        <label><input type="checkbox" id="j-record-download-toggle"> 记录下载历史</label>
        <label><input type="checkbox" id="j-persist-toggle"> 持久化下载列表</label>
        <label><input type="checkbox" id="j-use-320-toggle"> 优先用 320k 作为转码源</label>
        <label><input type="checkbox" id="j-autoplay-toggle"> 自动播放</label>
        <label class="ms-inline-setting">每页 <input type="number" id="j-page-size" value="10" min="1" max="50"> 首</label>
      </div>

      <div class="ms-setting-group">
        <label>共享歌词缓存</label>
        <div class="ms-setting-row">
          <small>歌词正文保存在 <code>store/lyric/</code>，按内容 hash 去重；引用计数为 0 时清理文件和条目。</small>
          <button type="button" class="ms-secondary-btn" id="j-clean-lyrics">清理死歌词</button>
        </div>
      </div>

      <div class="ms-setting-danger">
        <div>
          <b>注销用户</b>
          <small>永久删除账号、头像、配置和全部历史，不可恢复。</small>
        </div>
        <button type="button" class="ms-danger-btn" id="j-delete-account">注销用户</button>
      </div>
    </div>
  </div>

  <div class="custom-modal ms-modal ms-history-modal" id="ms-history-modal">
    <div class="custom-modal-header">
      <div>
        <span class="ms-modal-kicker">LIBRARY</span>
        <span>搜索 · 播放 · 下载历史</span>
      </div>
      <button type="button" class="ms-modal-close" id="ms-history-close">×</button>
    </div>
    <div class="ms-history-toolbar">
      <div class="ms-history-tabs" role="tablist">
        <button type="button" data-history-kind="query">关键词 <b data-history-count="query">0</b></button>
        <button type="button" class="is-active" data-history-kind="search">搜索 <b data-history-count="search">0</b></button>
        <button type="button" data-history-kind="play">播放 <b data-history-count="play">0</b></button>
        <button type="button" data-history-kind="download">下载 <b data-history-count="download">0</b></button>
        <button type="button" data-history-kind="all">全部 <b data-history-count="all">0</b></button>
      </div>
      <input type="search" id="ms-history-search" placeholder="在历史库中搜索歌名 / 歌手 / 关键词">
    </div>
    <div class="custom-modal-body ms-history-body">
      <div class="ms-history-head">
        <span id="ms-history-meta">按时间倒序</span>
        <div>
          <button type="button" class="ms-ghost-btn" id="ms-history-clear">清空当前分类</button>
          <button type="button" class="ms-ghost-btn" id="ms-history-clear-all">清空全部</button>
        </div>
      </div>
      <div id="ms-history-list" class="ms-history-list"></div>
      <button type="button" class="ms-history-more" id="ms-history-more" hidden>加载更多</button>
    </div>
  </div>

  <div class="custom-modal ms-modal ms-appearance-modal" id="ms-appearance-modal">
    <div class="custom-modal-header">
      <div>
        <span class="ms-modal-kicker">APPEARANCE</span>
        <span>选择一套外观</span>
      </div>
      <button type="button" class="ms-modal-close" id="ms-appearance-close">×</button>
    </div>
    <div class="custom-modal-body">
      <div class="ms-appearance-grid" id="ms-appearance-grid"></div>
      <div class="ms-appearance-foot">
        <span>外观配置位于 <code>appearance/</code>，新增一套即可扩展。</span>
        <div class="ms-segment" id="ms-theme-segment">
          <button type="button" data-theme-mode="auto">跟随系统</button>
          <button type="button" data-theme-mode="light">亮色</button>
          <button type="button" data-theme-mode="dark">暗色</button>
        </div>
      </div>
    </div>
  </div>

  <div class="am-popup" id="copr-info">
    <div class="am-popup-inner">
      <div class="am-popup-hd">
        <h4 class="am-popup-title">免责声明</h4>
        <span data-am-modal-close class="am-close">&times;</span>
      </div>
      <div class="am-popup-bd">
        <p>本站音频文件来自各网站接口，本站不会修改任何音频文件。</p>
        <p>音频版权来自各网站，本站只提供数据查询服务，不提供任何音频存储和贩卖服务。</p>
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
        array('user' => $ms_user, 'config' => $ms_config),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
      );
    ?>;
  </script>
  <script src="static/js/history.js?v=2.8.1"></script>
  <script src="static/js/app/ui.js?v=2.8.1"></script>
  <script src="static/js/music.js?v=2.6.0"></script>
</body>
</html>





