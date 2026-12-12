/**
 * 新版界面的外观、亮暗色与外观选择器。
 * 外观配置在 appearance/appearances.json；每套外观的 CSS 在
 * appearance/config/<id>/appearance.css，可选 appearance.js。
 */
(function () {
  'use strict';

  var SKIN_KEY = 'ms_skin';
  var MODE_KEY = 'ms_theme';
  var DEFAULT_SKIN = 'aurora';
  var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var bootstrap = window.MS_BOOTSTRAP || {};
  var bootConfig = bootstrap.config || {};
  var pendingConfig = {};
  var configTimer = null;
  var state = {
    mode: 'auto',
    skin: DEFAULT_SKIN,
    appearances: []
  };

  function $(id) { return document.getElementById(id); }

  // 语言包由服务端注入（languages/*.lng → window.MSLang）
  function L(key, fallback) {
    var dict = window.MSLang || {};
    return dict[key] || fallback || key;
  }

  function cfgGet(key, fallback) {
    if (Object.prototype.hasOwnProperty.call(bootConfig, key)) return bootConfig[key];
    return fallback;
  }

  function configSet(key, value) {
    bootConfig[key] = value;
    pendingConfig[key] = value;
    clearTimeout(configTimer);
    configTimer = setTimeout(flushConfig, 260);
  }

  function flushConfig() {
    configTimer = null;
    if (!Object.keys(pendingConfig).length) return;
    var payload = pendingConfig;
    pendingConfig = {};
    fetch('auth.php?action=config', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ items: payload })
    }).then(function (res) {
      if (!res.ok) throw new Error('设置保存失败');
      return res.json();
    }).then(function (json) {
      if (!json || !json.ok) throw new Error((json && json.error) || '设置保存失败');
      if (json.config) bootConfig = json.config;
    }).catch(function (err) {
      if (window.MSNotify) window.MSNotify(err.message || '设置保存失败');
    });
  }

  window.MSConfig = {
    get: cfgGet,
    set: configSet,
    all: function () { return bootConfig; }
  };

  window.MSNotify = function (message, type) {
    var toast = $('j-toast');
    if (!toast) return;
    toast.textContent = message || '';
    toast.classList.toggle('is-error', type === 'error');
    toast.style.display = 'block';
    toast.style.opacity = '1';
    clearTimeout(window.msNotifyTimer);
    window.msNotifyTimer = setTimeout(function () {
      toast.style.opacity = '0';
      setTimeout(function () { toast.style.display = 'none'; }, 180);
    }, 2400);
  };

  function safeGet(key, fallback) {
    return cfgGet(key, fallback);
  }

  // 统一退场动画：按动效档位决定时长，避免“关闭瞬间消失”
  var MS_FX_DURATION = { none: 0, lite: 120, full: 240, more: 380 };

  function msFxDuration() {
    var level = document.documentElement.getAttribute('data-motion') || 'full';
    return MS_FX_DURATION[level] == null ? 240 : MS_FX_DURATION[level];
  }

  // 同一个弹窗可能在关闭动画没跑完时又被打开（例如连续两次确认），
  // 用一个自增令牌让旧的关闭回调失效，否则它会把刚打开的 show 抹掉。
  var fxToken = 0;

  function hideWithFx(el) {
    if (!el || !el.classList.contains('show') || el.classList.contains('ms-closing')) return;
    var dur = msFxDuration();
    if (!dur) { el.classList.remove('show'); return; }
    var token = ++fxToken;
    el.dataset.fxToken = String(token);
    el.classList.add('ms-closing');
    setTimeout(function () {
      if (el.dataset.fxToken !== String(token)) return;
      el.classList.remove('show', 'ms-closing');
    }, dur);
  }

  function showWithFx(el) {
    if (!el) return;
    el.dataset.fxToken = String(++fxToken);
    el.classList.remove('ms-closing');
    el.classList.add('show');
  }

  window.MSModalFx = { hide: hideWithFx, duration: msFxDuration };

  function safeSet(key, value) {
    configSet(key, value);
  }

  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  var confirmCallback = null;

  function closeConfirm() {
    var modal = $('ms-confirm-modal');
    if (modal) hideWithFx(modal);
    confirmCallback = null;
    setTimeout(closeOverlayIfIdle, msFxDuration());
  }

  function closeOverlayIfIdle() {
    if (document.querySelector('.custom-modal.show:not(.ms-closing)')) return;
    var overlay = $('j-modal-overlay');
    if (overlay) hideWithFx(overlay);
    document.body.classList.remove('ms-modal-open');
  }

  window.MSDialog = {
    confirm: function (message, onConfirm, options) {
      options = options || {};
      var modal = $('ms-confirm-modal');
      var overlay = $('j-modal-overlay');
      var title = $('ms-confirm-title');
      var body = $('ms-confirm-message');
      var ok = $('ms-confirm-ok');
      if (!modal) {
        if (typeof onConfirm === 'function') onConfirm();
        return;
      }
      if (title) title.textContent = options.title || L('common.confirm', '确认操作');
      if (body) body.textContent = message || '';
      if (ok) ok.textContent = options.confirmText || L('common.confirm', '确定');
      confirmCallback = typeof onConfirm === 'function' ? onConfirm : null;
      showWithFx(modal);
      showWithFx(overlay);
      document.body.classList.add('ms-modal-open');
      setTimeout(function () {
        var cancel = $('ms-confirm-cancel');
        if (cancel) cancel.focus();
      }, 30);
    },
    close: closeConfirm
  };

  function clearAppKeys() {
    try {
      var keys = [];
      for (var i = 0; i < localStorage.length; i++) {
        var key = localStorage.key(i);
        if (key && (key.indexOf('ms_') === 0 || key.indexOf('mc_') === 0)) keys.push(key);
      }
      keys.forEach(function (key) { localStorage.removeItem(key); });
    } catch (e) {}
  }

  function logoutAccount(button) {
    window.MSDialog.confirm(
      '退出登录后，账号数据库、配置和历史仍会保留；下次用同一用户名和密码登录即可继续使用。确定退出吗？',
      function () {
        if (button) button.disabled = true;
        fetch('auth.php?action=logout', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: '{}'
        }).then(function (res) {
          return res.json().catch(function () { throw new Error('退出失败'); });
        }).then(function (json) {
          if (!json || !json.ok) throw new Error((json && json.error) || '退出失败');
          clearAppKeys();
          window.location.replace('./?login=1');
        }).catch(function (err) {
          if (button) button.disabled = false;
          window.MSNotify(err.message || '退出失败', 'error');
        });
      },
      { title: '退出登录', confirmText: '退出登录' }
    );
  }

  function authRequest(action, options) {
    options = options || {};
    return fetch('auth.php?action=' + encodeURIComponent(action), {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers: options.body instanceof FormData
        ? { 'X-Requested-With': 'XMLHttpRequest' }
        : { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: options.body instanceof FormData ? options.body : (options.body ? JSON.stringify(options.body) : null)
    }).then(function (res) {
      return res.json().catch(function () { throw new Error('账号接口返回异常'); }).then(function (json) {
        if (!res.ok || !json.ok) throw new Error((json && json.error) || '账号操作失败');
        return json;
      });
    });
  }

  function setAvatarPreview(url) {
    var img = $('ms-account-avatar');
    if (img && url) img.src = url;
    var preview = $('j-avatar-preview');
    if (preview && url) preview.src = url;
  }

  function renderUsers(rows) {
    var list = $('j-user-list');
    if (!list) return;
    if (!rows || !rows.length) {
      list.innerHTML = '<p class="ms-user-empty">还没有注册用户</p>';
      return;
    }
    list.innerHTML = rows.map(function (row) {
      return '<div class="ms-user-item' + (row.is_current ? ' is-current' : '') + '">' +
        '<img src="' + esc(row.avatar_url) + '" alt="" loading="lazy">' +
        '<span class="ms-user-name">' + esc(row.username) + '</span>' +
        (row.is_current ? '<span class="ms-user-current">当前</span>' : '') +
      '</div>';
    }).join('');
    var current = rows.filter(function (row) { return row.is_current; })[0];
    if (current) setAvatarPreview(current.avatar_url);
  }

  function loadUsers() {
    return authRequest('users').then(function (json) {
      renderUsers(json.data || []);
      return json.data || [];
    }).catch(function (err) {
      var list = $('j-user-list');
      if (list) list.innerHTML = '<p class="ms-user-empty">' + esc(err.message || '用户列表加载失败') + '</p>';
    });
  }

  function uploadAvatar(button) {
    var input = $('j-avatar-file');
    if (!input || !input.files || !input.files.length) {
      window.MSNotify('先选择一个头像文件', 'error');
      return;
    }
    var file = input.files[0];
    if (file.size > 2 * 1024 * 1024) {
      window.MSNotify('头像不能超过 2 MB', 'error');
      return;
    }
    var form = new FormData();
    form.append('avatar', file);
    if (button) button.disabled = true;
    authRequest('avatar', { method: 'POST', body: form }).then(function (json) {
      if (json.avatar_url) setAvatarPreview(json.avatar_url + '&t=' + Date.now());
      if (json.user) bootConfig.user = json.user;
      window.MSNotify('头像已更新');
    }).catch(function (err) {
      window.MSNotify(err.message || '头像上传失败', 'error');
    }).finally(function () {
      if (button) button.disabled = false;
      if (input) input.value = '';
    });
  }

  function cleanLyrics(button) {
    if (!window.TMSearchHistory || typeof window.TMSearchHistory.cleanLyrics !== 'function') {
      window.MSNotify('歌词清理接口尚未加载', 'error');
      return;
    }
    window.MSDialog.confirm(
      '将从全局歌词引用库删除引用计数为 0 的歌词条目和对应文件。仍在被记录引用的歌词不会删除，确定继续吗？',
      function () {
        if (button) button.disabled = true;
        window.TMSearchHistory.cleanLyrics().then(function (result) {
          var removed = Number(result && result.removed || 0);
          var bytes = Number(result && result.bytes || 0);
          var size = bytes >= 1048576
            ? (bytes / 1048576).toFixed(1) + ' MB'
            : Math.max(1, Math.round(bytes / 1024)) + ' KB';
          window.MSNotify(removed ? ('已清理 ' + removed + ' 个死歌词，释放 ' + size) : '没有发现可清理的死歌词');
          if (window.TMSearchHistory.refreshStats) window.TMSearchHistory.refreshStats();
          if (button) button.disabled = false;
        }).catch(function (err) {
          if (button) button.disabled = false;
          window.MSNotify(err.message || '清理失败', 'error');
        });
      },
      { title: '清理死歌词', confirmText: '开始清理' }
    );
  }

  function deleteAccount(button) {
    window.MSDialog.confirm(
      '注销用户会永久删除账号、头像、配置、搜索历史、播放历史和下载历史，删除后不可恢复。确定继续吗？',
      function () {
        window.MSDialog.confirm(
          '最后一次确认：真的要注销当前用户并删除全部用户数据吗？',
          function () {
            if (button) button.disabled = true;
            authRequest('delete', { method: 'POST', body: {} }).then(function () {
              clearAppKeys();
              window.location.replace('./?login=1');
            }).catch(function (err) {
              if (button) button.disabled = false;
              window.MSNotify(err.message || '注销失败', 'error');
            });
          },
          { title: '再次确认注销', confirmText: '永久注销' }
        );
      },
      { title: '注销用户', confirmText: '继续注销' }
    );
  }

  function actualMode(mode) {
    mode = mode || state.mode;
    if (mode === 'auto') return media && media.matches ? 'dark' : 'light';
    return mode === 'dark' ? 'dark' : 'light';
  }

  function applyMode(mode, remember) {
    state.mode = (mode === 'light' || mode === 'dark' || mode === 'auto') ? mode : 'auto';
    var actual = actualMode(state.mode);
    document.documentElement.setAttribute('data-theme', actual);
    if (remember !== false) {
      safeSet(MODE_KEY, state.mode);
      // 同时写回服务器配置：登录态在 Cookie，配置在 store/<用户名>/user-data.db
      if (window.MSConfig) window.MSConfig.set('ms_theme', state.mode);
    }

    var label = $('ms-theme-label');
    var icon = $('ms-theme-icon');
    var labelText = state.mode === 'auto'
      ? L('theme.auto', '跟随系统')
      : (actual === 'dark' ? L('theme.dark', '暗色') : L('theme.light', '亮色'));
    if (label) label.textContent = labelText;
    if (icon) icon.textContent = actual === 'dark' ? '☾' : '☀';

    document.querySelectorAll('[data-theme-mode]').forEach(function (el) {
      el.classList.toggle('is-active', el.getAttribute('data-theme-mode') === state.mode);
    });
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', actual === 'dark' ? '#090b12' : '#eef2f8');

    var sel = $('j-theme');
    if (sel && sel.value !== state.mode) sel.value = state.mode;
  }

  function applySkin(id, remember) {
    if (!id) id = DEFAULT_SKIN;
    state.skin = id;
    document.documentElement.setAttribute('data-skin', id);
    if (remember !== false) safeSet(SKIN_KEY, id);

    var link = $('ms-skin-css');
    if (link) link.setAttribute('href', 'appearance/config/' + encodeURIComponent(id) + '/appearance.css?v=' + Date.now());

    var item = state.appearances.filter(function (a) { return a.id === id; })[0];
    if (item) {
      var label = $('ms-appearance-label');
      if (label) label.textContent = item.name || id;
      if (item.js) {
        var old = document.querySelector('script[data-appearance-js="' + id + '"]');
        if (!old) {
          var script = document.createElement('script');
          script.src = item.js;
          script.async = true;
          script.setAttribute('data-appearance-js', id);
          document.body.appendChild(script);
        }
      }
    }

    document.querySelectorAll('[data-skin-id]').forEach(function (el) {
      el.classList.toggle('is-selected', el.getAttribute('data-skin-id') === id);
    });

    setTimeout(function () {
      var accent = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim();
      if (accent) window.MS_ACCENT = accent;
    }, 20);
  }

  function fallbackAppearances() {
    return [
      { id: 'aurora', name: '极光', tagline: '冷调玻璃 · 全息渐变', preview: 'appearance/previews/aurora.svg' },
      { id: 'midnight', name: '午夜', tagline: '黑胶俱乐部 · 深色暖光', preview: 'appearance/previews/midnight.svg' },
      { id: 'paper', name: '纸间', tagline: '编辑排版 · 暖白纸张', preview: 'appearance/previews/paper.svg' },
      { id: 'sakura', name: '樱雾', tagline: '柔粉雾面 · 春日气息', preview: 'appearance/previews/sakura.svg' },
      { id: 'terminal', name: '终端', tagline: '青柠代码 · 数据监视器', preview: 'appearance/previews/terminal.svg' },
      { id: 'sunset', name: '落日', tagline: '橙红余晖 · 胶片颗粒', preview: 'appearance/previews/sunset.svg' },
      { id: 'ocean', name: '深海', tagline: '蓝绿深潜 · 冷静通透', preview: 'appearance/previews/ocean.svg' },
      { id: 'mono', name: '墨白', tagline: '黑白极简 · 排版优先', preview: 'appearance/previews/mono.svg' },
      { id: 'cinema', name: '影院', tagline: '悬浮片场 · 金色幕布', preview: 'appearance/previews/cinema.svg' },
      { id: 'deck', name: '卡片', tagline: '横向导航 · 堆叠卡片', preview: 'appearance/previews/deck.svg' },
      { id: 'atelier', name: '工坊', tagline: '宽工作台 · 非对称陶土', preview: 'appearance/previews/atelier.svg' },
      { id: 'pulse', name: '脉冲', tagline: '右侧栏 · 霓虹粉青', preview: 'appearance/previews/pulse.svg' },
      { id: 'zine', name: '杂志', tagline: '无侧栏 · 单栏阅读', preview: 'appearance/previews/zine.svg' },
      { id: 'signal', name: '信号', tagline: '窄控制栏 · 密集双栏', preview: 'appearance/previews/signal.svg' },
      { id: 'citrus', name: '柑橘', tagline: '顶部导航 · 奶油橙与叶绿', preview: 'appearance/previews/citrus.svg' },
      { id: 'ink', name: '墨青', tagline: '窄侧栏 · 青灰纸面与金线', preview: 'appearance/previews/ink.svg' },
      { id: 'candy', name: '糖果', tagline: '右侧栏 · 超大圆角糖果色', preview: 'appearance/previews/candy.svg' },
      { id: 'steel', name: '钢青', tagline: '顶部控制条 · 直角冷灰蓝', preview: 'appearance/previews/steel.svg' },
      { id: 'forest', name: '森林', tagline: '宽侧栏 · 深绿米色衬线', preview: 'appearance/previews/forest.svg' },
      { id: 'lavender', name: '薰衣草', tagline: '右栏 · 雾紫与浅粉', preview: 'appearance/previews/lavender.svg' },
      { id: 'gallery', name: '画廊', tagline: '暗色壁纸站 · 搜索结果封面墙', preview: 'appearance/previews/gallery.svg' }
    ];
  }

  function renderAppearances() {
    var grid = $('ms-appearance-grid');
    if (!grid) return;
    var rows = state.appearances.length ? state.appearances : fallbackAppearances();
    grid.innerHTML = rows.map(function (item) {
      return '<button type="button" class="ms-skin-card' + (item.id === state.skin ? ' is-selected' : '') +
        '" data-skin-id="' + esc(item.id) + '">' +
        '<span class="ms-skin-preview"><img src="' + esc(item.preview || '') + '" alt="" loading="lazy"></span>' +
        '<span class="ms-skin-copy"><b>' + esc(item.name || item.id) + '</b><small>' + esc(item.tagline || '') + '</small></span>' +
        '<span class="ms-skin-check">✓</span>' +
      '</button>';
    }).join('');

    grid.querySelectorAll('[data-skin-id]').forEach(function (el) {
      el.addEventListener('click', function () {
        applySkin(el.getAttribute('data-skin-id'), true);
      });
    });
  }

  function loadAppearances() {
    return fetch('appearance/appearances.json', { cache: 'no-store' })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        state.appearances = (json && json.appearances) || [];
        if (!state.appearances.length) state.appearances = fallbackAppearances();
        if (!state.appearances.some(function (item) { return item.id === state.skin; })) {
          state.skin = state.appearances[0].id || DEFAULT_SKIN;
        }
        renderAppearances();
        applySkin(state.skin, false);
      })
      .catch(function () {
        state.appearances = fallbackAppearances();
        renderAppearances();
        applySkin(state.skin, false);
      });
  }

  function openAppearance() {
    var modal = $('ms-appearance-modal');
    var overlay = $('j-modal-overlay');
    if (modal) { modal.classList.remove('ms-closing'); modal.classList.add('show'); }
    if (overlay) { overlay.classList.remove('ms-closing'); overlay.classList.add('show'); }
    document.body.classList.add('ms-modal-open');
  }

  function closeAppearance() {
    var modal = $('ms-appearance-modal');
    if (modal) hideWithFx(modal);
    setTimeout(closeOverlayIfIdle, msFxDuration());
  }

  document.addEventListener('DOMContentLoaded', function () {
    // 主题属于账号配置，优先读服务器配置（换浏览器也一致），没有才退回本地记录
    var serverMode = cfgGet('ms_theme', '');
    state.mode = (serverMode === 'light' || serverMode === 'dark' || serverMode === 'auto')
      ? serverMode
      : safeGet(MODE_KEY, 'auto');
    state.skin = safeGet(SKIN_KEY, DEFAULT_SKIN);
    applyMode(state.mode, false);
    applySkin(state.skin, false);

    var confirmCancel = $('ms-confirm-cancel');
    var confirmClose = $('ms-confirm-close');
    var confirmOk = $('ms-confirm-ok');
    if (confirmCancel) confirmCancel.addEventListener('click', closeConfirm);
    if (confirmClose) confirmClose.addEventListener('click', closeConfirm);
    if (confirmOk) confirmOk.addEventListener('click', function () {
      var callback = confirmCallback;
      closeConfirm();
      if (typeof callback === 'function') callback();
    });

    var toggle = $('ms-theme-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        var actual = actualMode();
        applyMode(actual === 'dark' ? 'light' : 'dark', true);
      });
    }

    var logoutButton = $('ms-logout-open');
    if (logoutButton) {
      logoutButton.addEventListener('click', function () {
        logoutAccount(logoutButton);
      });
    }

    var avatarFile = $('j-avatar-file');
    if (avatarFile) {
      avatarFile.addEventListener('change', function () {
        var file = avatarFile.files && avatarFile.files[0];
        var preview = $('j-avatar-preview');
        if (file && preview && window.URL && window.URL.createObjectURL) {
          preview.src = window.URL.createObjectURL(file);
        }
      });
    }
    var avatarUpload = $('j-avatar-upload');
    if (avatarUpload) {
      avatarUpload.addEventListener('click', function () {
        uploadAvatar(avatarUpload);
      });
    }
    var deleteButton = $('j-delete-account');
    if (deleteButton) {
      deleteButton.addEventListener('click', function () {
        deleteAccount(deleteButton);
      });
    }

    var cleanButton = $('j-clean-lyrics');
    if (cleanButton) {
      cleanButton.addEventListener('click', function () {
        cleanLyrics(cleanButton);
      });
    }

    document.querySelectorAll('[data-theme-mode]').forEach(function (el) {
      el.addEventListener('click', function () {
        applyMode(el.getAttribute('data-theme-mode'), true);
      });
    });

    var themeSelect = $('j-theme');
    if (themeSelect) {
      themeSelect.value = state.mode || 'auto';
      themeSelect.addEventListener('change', function () {
        applyMode(themeSelect.value, true);
      });
    }

    var open1 = $('ms-appearance-open');
    var open2 = $('ms-appearance-open-top');
    if (open1) open1.addEventListener('click', openAppearance);
    if (open2) open2.addEventListener('click', openAppearance);
    var close = $('ms-appearance-close');
    if (close) close.addEventListener('click', closeAppearance);
    var overlay = $('j-modal-overlay');
    if (overlay) overlay.addEventListener('click', function () {
      if ($('ms-confirm-modal') && $('ms-confirm-modal').classList.contains('show')) {
        closeConfirm();
      } else {
        closeAppearance();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        if ($('ms-confirm-modal') && $('ms-confirm-modal').classList.contains('show')) {
          closeConfirm();
        } else {
          closeAppearance();
        }
      }
    });

    if (media) {
      var onChange = function () { if (state.mode === 'auto') applyMode('auto', false); };
      if (media.addEventListener) media.addEventListener('change', onChange);
      else if (media.addListener) media.addListener(onChange);
    }

    loadAppearances();
  });
})();
