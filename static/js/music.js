'use strict';

$(function() {
  // 文案统一走服务端注入的语言包（window.MSLang，来自 languages/*.lng）
  function L(key, fallback) {
    var dict = window.MSLang || {};
    return dict[key] || fallback || key;
  }

  function q(key) {
    var value = null;
    var tmp = [];
    location.search.substr(1).split('&').forEach(function(v) {
      tmp = v.split('=');
      if (tmp[0] === key) value = decodeURIComponent(tmp[1]);
    });
    return value;
  }

  function pushState(title, link) {
    if (window.history && window.history.pushState) window.history.pushState(null, title, link);
  }

  function getUrl(path) {
    var url = location.href.split('?')[0];
    return path ? url + path : url;
  }

  // 未登录时只能使用经典界面；经典界面走 ?classic=1 进入搜索接口。
  var guestMode = !(window.MS_BOOTSTRAP && window.MS_BOOTSTRAP.user);
  var classicMode = q('classic') === '1' || guestMode;
  function searchUrl() {
    return getUrl(classicMode ? '?classic=1' : '');
  }

  function fitTextarea(el) {
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = (el.scrollHeight + 2) + 'px';
  }

  function fitSourceFields() {
    var supportsFieldSizing = window.CSS && CSS.supports && CSS.supports('field-sizing: content');
    setTimeout(function() {
      ['#j-src', '#j-src320', '#j-link'].forEach(function(sel) {
        var el = document.querySelector(sel);
        if (!el) return;
        // 支持 field-sizing 时交给浏览器按内容撑开，内联 height 反而会把它压回固定行高
        if (supportsFieldSizing) { el.style.height = ''; return; }
        el.style.height = 'auto';
        var h = el.scrollHeight + 2;
        el.style.height = Math.max(74, Math.min(h, 152)) + 'px';
      });
    }, 40);
  }

  $(window).on('resize', fitSourceFields);
  $(document).on('toggle', '.ms-source-drawer', function () { fitSourceFields(); });

  // 直链很长，手动框选很容易漏字符，给个一键复制
  $(document).on('click', '[data-copy-target]', function () {
      var sel = $(this).attr('data-copy-target');
      var el = document.querySelector(sel);
      if (!el || !el.value) return showToast(L('alert.noLink', '暂无链接'));
      var done = function () { showToast(L('alert.copied', '已复制')); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(el.value).then(done, function () {
              el.removeAttribute('readonly'); el.select(); document.execCommand('copy');
              el.setAttribute('readonly', 'readonly'); done();
          });
      } else {
          el.removeAttribute('readonly'); el.select(); document.execCommand('copy');
          el.setAttribute('readonly', 'readonly'); done();
      }
  });

  function showToast(msg) {
      var $toast = $('#j-toast');
      $toast.text(msg).fadeIn(200);
      clearTimeout(window.toastTimer);
      window.toastTimer = setTimeout(function() { $toast.fadeOut(200); }, 2000);
  }

  // 历史库是旁路写入，任何失败都不能影响搜索/播放/下载本身。
  function recordHistory(kind, data, extra) {
      try {
          if (typeof historyEnabled === 'function' && !historyEnabled(kind)) return;
          if (window.TMSearchHistory) window.TMSearchHistory.record(kind, data || {}, extra || {});
      } catch (e) {}
  }

  // 配置由登录账号的 SQLite 提供；缓存只用于当前页面运行，不落 localStorage。
  function configValue(key, fallback) {
      if (window.MSConfig && window.MSConfig.get) {
          var value = window.MSConfig.get(key, fallback);
          return value == null ? fallback : value;
      }
      return fallback;
  }

  function configStore(key, value) {
      if (window.MSConfig && window.MSConfig.set) window.MSConfig.set(key, value);
  }

  // ================== 全局设置 ==================
  var settings = {
      recordQuery: configValue('mc_record_query', 'true') !== 'false',
      recordSearch: configValue('mc_record_search', 'true') !== 'false',
      recordPlay: configValue('mc_record_play', 'true') !== 'false',
      recordDownload: configValue('mc_record_download', 'true') !== 'false',
      isPersist: configValue('mc_persist_list', 'false') === 'true',
      use320ForTranscode: configValue('mc_use_320_transcode', 'false') === 'true',
      autoplay: configValue('mc_autoplay', 'true') !== 'false',
      play320: configValue('mc_play_320', 'true') !== 'false',
      showUnplayable: configValue('mc_show_unplayable', 'false') === 'true',
      showTrial: configValue('mc_show_trial', 'false') === 'true',
      show320Hint: configValue('mc_show_320_hint', 'false') === 'true',
      writeMeta: configValue('mc_write_meta', 'true') !== 'false',
      metaFields: String(configValue('mc_meta_fields', 'title,artist,album_artist,album,year,track,length,lyrics,comment,encoder,source,cover')).split(',').filter(Boolean),
      trialThreshold: parseInt(configValue('mc_trial_threshold', '30'), 10) || 30,
      motion: configValue('mc_motion', 'full'),
      lang: configValue('ms_lang', 'auto'),
      pageSize: parseInt(configValue('mc_page_size', '10'), 10) || 10,
      volume: Math.max(0, Math.min(1, parseFloat(configValue('mc_volume', '0.8'))) || 0.8),
      defaultType: configValue('mc_default_type', 'netease'),
      showLrc: configValue('mc_show_lyrics', 'true') !== 'false',
      nameFormat: configValue('mc_name_format', '{title}'),
      fmt: configValue('mc_trans_fmt', 'opus'),
      sr: configValue('mc_trans_sr', '48000'),
      br: configValue('mc_trans_br', '128'),
      ch: configValue('mc_trans_ch', '2'),
      depth: configValue('mc_trans_depth', 's16le')
  };

  // 4 类历史开关：任何一类关闭后，只停止对应写入，不影响搜索/播放/下载。
  var activeSong = null;

  function sync320Label(song) {
      var same = !!(song && song.url_320_same);
      $('#j-src320-label').text(same && settings.show320Hint
          ? L('track.link320Same', '320k 直链（与 128k 指向同一文件）')
          : L('track.link320', '320k 直链'));
  }
  function historyEnabled(kind) {
      if (kind === 'search') return settings.recordSearch;
      if (kind === 'query') return settings.recordQuery;
      if (kind === 'play') return settings.recordPlay;
      if (kind === 'download') return settings.recordDownload;
      return true;
  }

  function updateFormatUI() {
      if (settings.fmt === 'opus' || settings.fmt === 'mp3') {
          $('#j-format-depth-wrap').hide();
          $('#j-transcode-br').prop('disabled', false).attr('placeholder', '码率 (kbps)').show();
      } else {
          $('#j-format-depth-wrap').show();
          $('#j-transcode-br').prop('disabled', true).attr('placeholder', '无损无需码率').hide();
      }
  }

  // 初始化 UI
  $('#j-record-query-toggle').prop('checked', settings.recordQuery);
  $('#j-record-search-toggle').prop('checked', settings.recordSearch);
  $('#j-record-play-toggle').prop('checked', settings.recordPlay);
  $('#j-record-download-toggle').prop('checked', settings.recordDownload);
  $('#j-persist-toggle').prop('checked', settings.isPersist);
  $('#j-use-320-toggle').prop('checked', settings.use320ForTranscode);
  $('#j-autoplay-toggle').prop('checked', settings.autoplay);
  $('#j-play-320-toggle').prop('checked', settings.play320);
  $('#j-show-unplayable-toggle').prop('checked', settings.showUnplayable);
  $('#j-show-trial-toggle').prop('checked', settings.showTrial);
  $('#j-show-320-hint-toggle').prop('checked', settings.show320Hint);
  $('#j-write-meta-toggle').prop('checked', settings.writeMeta);
  $('#j-meta-fields input[data-meta]').each(function() {
      $(this).prop('checked', settings.metaFields.indexOf(this.getAttribute('data-meta')) !== -1);
  });
  $('#j-meta-fields').toggleClass('is-off', !settings.writeMeta);
  $('#j-trial-threshold').val(settings.trialThreshold);
  $('#j-motion').val(settings.motion);
  $('#j-language').val(settings.lang);
  $('#j-show-lrc-toggle').prop('checked', settings.showLrc);
  $('#j-page-size').val(settings.pageSize);
  $('#j-volume').val(settings.volume);
  $('#j-volume-value').text(Math.round(settings.volume * 100) + '%');
  $('#j-default-type').val(settings.defaultType);
  $('#j-name-format').val(settings.nameFormat);
  $('#j-transcode-fmt').val(settings.fmt);
  $('#j-transcode-sr').val(settings.sr);
  $('#j-transcode-br').val(settings.br);
  $('#j-transcode-ch').val(settings.ch);
  $('#j-transcode-depth').val(settings.depth);
  updateFormatUI();

  if (typeof MediabunnyMp3Encoder !== 'undefined') {
      MediabunnyMp3Encoder.registerMp3Encoder();
  }

  $('#j-transcode-fmt').on('change', function() { settings.fmt = $(this).val(); configStore('mc_trans_fmt', settings.fmt); updateFormatUI(); });
  $('#j-transcode-sr').on('input change', function() { settings.sr = $(this).val(); configStore('mc_trans_sr', settings.sr); });
  $('#j-transcode-br').on('input change', function() { settings.br = $(this).val(); configStore('mc_trans_br', settings.br); });
  $('#j-transcode-ch').on('change', function() { settings.ch = $(this).val(); configStore('mc_trans_ch', settings.ch); });
  $('#j-transcode-depth').on('change', function() { settings.depth = $(this).val(); configStore('mc_trans_depth', settings.depth); });

  var player = null;
  var playerList = [];
  var rerunLastSearch = null;

  // 切换“显示不可播 / 显示试听”后就地重跑上一次搜索（第 1 页），避免手工重输
  function rerenderWithFilter() {
      if (typeof rerunLastSearch === 'function') rerunLastSearch();
  }

  // ================== 阶段切换（搜索卡片 ↔ 结果页） ==================
  function motionLevel() {
      var level = document.documentElement.getAttribute('data-motion');
      return (level === 'none' || level === 'lite' || level === 'more') ? level : 'full';
  }

  // 退场要等多久才换内容：无档直接切，其余按档位节奏走
  function stageDelay(kind) {
      var level = motionLevel();
      if (level === 'lite') return kind === 'in' ? 110 : 80;
      if (level === 'more') return kind === 'in' ? 300 : 260;
      return kind === 'in' ? 180 : 150;
  }

  // 进场动画本身多长（用于清理 class，必须 >= CSS 里的 animation-duration）
  function stageAnimSpan() {
      var level = motionLevel();
      if (level === 'lite') return 260;
      if (level === 'more') return 760;
      return 480;
  }

  function stageShowResults() {
      var $search = $('#j-validator');
      var $main = $('#j-main');
      if (motionLevel() === 'none') {
          $search.hide();
          $main.show();
          return;
      }
      var delay = stageDelay('in');
      $search.addClass('ms-stage-out');
      setTimeout(function() {
          $search.hide().removeClass('ms-stage-out');
          $main.show().addClass('ms-stage-in');
          setTimeout(function() { $main.removeClass('ms-stage-in'); }, stageAnimSpan());
      }, delay);
  }

  function stageShowSearch() {
      var $search = $('#j-validator');
      var $main = $('#j-main');
      if (motionLevel() === 'none') {
          $main.hide();
          $search.show();
          return;
      }
      var delay = stageDelay('out');
      $main.addClass('ms-stage-out');
      setTimeout(function() {
          $main.hide().removeClass('ms-stage-out');
          $search.show().addClass('ms-stage-in');
          setTimeout(function() { $search.removeClass('ms-stage-in'); }, stageAnimSpan());
      }, delay);
  }
  var nopic = 'static/img/nopic.jpg';
  var qName = q('name'), qId = q('id'), qUrl = q('url'), qType = q('type');
  var siteTitle = document.title;

function getRandomVinyl() {
      // 生成 1 到 10 的随机数
      var randomIndex = Math.floor(Math.random() * 10) + 1;
      return 'static/img/vinyl' + randomIndex + '.jpg'; 
      // 如果你下载的是 png，记得把 .jpg 改成 .png
  }
  // ================== 画廊封面墙 ==================
  function syncGalleryActive() {
    var grid = document.getElementById('ms-gallery-grid');
    if (!grid) return;
    var cards = grid.querySelectorAll('.ms-gallery-card');
    var active = player && typeof player.playIndex === 'number' ? player.playIndex : -1;
    for (var i = 0; i < cards.length; i++) {
      if (i === active) cards[i].setAttribute('aria-current', 'true');
      else cards[i].removeAttribute('aria-current');
    }
  }

  function renderGalleryGrid() {
    var grid = document.getElementById('ms-gallery-grid');
    if (!grid) return;
    grid.innerHTML = '';
    if (!playerList.length) return;

    var frag = document.createDocumentFragment();
    playerList.forEach(function(song, idx) {
      var card = document.createElement('button');
      card.type = 'button';
      card.className = 'ms-gallery-card';
      card.setAttribute('aria-label', (song.title || L('common.unknownSong', '未知歌曲')) + ' - ' + (song.author || ''));
      if (!isSongPlayable(song)) card.classList.add('ms-gallery-card--dead');

      var img = document.createElement('img');
      img.loading = idx < 12 ? 'eager' : 'lazy';
      img.decoding = 'async';
      img.alt = '';
      img.src = song.pic || nopic;
      img.onerror = function() { this.onerror = null; this.src = getRandomVinyl(); };
      card.appendChild(img);

      var index = document.createElement('span');
      index.className = 'ms-gallery-card-index';
      index.textContent = String(idx + 1).padStart(2, '0');
      card.appendChild(index);

      var meta = document.createElement('span');
      meta.className = 'ms-gallery-card-meta';
      var title = document.createElement('b');
      title.textContent = song.title || L('common.unknownSong', '未知歌曲');
      var author = document.createElement('small');
      author.textContent = song.author || '';
      meta.appendChild(title);
      meta.appendChild(author);
      card.appendChild(meta);

      card.addEventListener('click', function() {
        var li = document.querySelectorAll('.aplayer-list li')[idx];
        if (li) {
          li.click();
          setTimeout(syncGalleryActive, 180);
          return;
        }
        if (player && typeof player.setMusic === 'function') {
          player.setMusic(idx);
          player.play();
          setTimeout(syncGalleryActive, 180);
        }
      });

      frag.appendChild(card);
    });
    grid.appendChild(frag);
    syncGalleryActive();
  }

  // ================== 播放容错（付费/版权受限歌曲） ==================
  var playButtonHTML = '';

  // 试听片段：服务端用 freeTrialInfo 打了 trial 标记；没有标记时按阈值兜底
  function isTrialSong(song) {
      if (!song) return false;
      if (song.trial === true) return true;
      var play = Number(song.play_duration || 0);
      var full = Number(song.duration || 0);
      if (play > 0 && full > 0 && play < settings.trialThreshold) return true;
      return false;
  }

  // 按“显示无法播放 / 显示试听”过滤结果，返回被隐藏的数量用于提示
  function filterSongs(list) {
      var hiddenUnplayable = 0;
      var hiddenTrial = 0;
      var songs = [];
      (list || []).forEach(function(song) {
          if (!song) return;
          if (song.unplayable === true && !settings.showUnplayable) { hiddenUnplayable++; return; }
          if (isTrialSong(song) && !settings.showTrial) { hiddenTrial++; return; }
          songs.push(song);
      });
      return { songs: songs, hiddenUnplayable: hiddenUnplayable, hiddenTrial: hiddenTrial };
  }

  // 网易云 CDN 直链（m701 / 20261212…）带日期和签名，过期就 403；
  // 128k 优先用永不过期的传统 outer/url，CDN 直链只在需要时现取。
  function isNeteaseItem(item) {
      return !!item && item.type === 'netease' && /^\d+$/.test(String(item.songid == null ? '' : item.songid));
  }

  function legacy128Link(item) {
      return 'https://music.163.com/song/media/outer/url?id=' + (item && item.songid ? item.songid : '') + '.mp3';
  }

  // 320k 链接有时效性：保留 128k 原件，失败时可回退
  function normalizeSong(song) {
      if (!song) return song;
      if (isNeteaseItem(song) && song.url_legacy) song.__url128 = song.url_legacy;
      else if (song.url && !song.__url128) song.__url128 = song.url;
      if (isNeteaseItem(song)) song.__cdn128 = song.url_cdn || song.url;
      return song;
  }

  function applyPlayUrl(song) {
      if (!song) return song;
      normalizeSong(song);
      // 老逻辑：只要接口给了 320k 就用它，不再预探测、不再降级
      if (settings.play320 && song.url_320) song.url = song.url_320;
      else if (song.__url128) song.url = song.__url128;
      return song;
  }

  function prepareSongs(list) {
      (list || []).forEach(applyPlayUrl);
      return list;
  }

  function hiddenNoticeText(hidden) {
      var parts = [];
      if (hidden.hiddenUnplayable) parts.push(hidden.hiddenUnplayable + ' ' + L('list.hiddenDead', '首无法播放'));
      if (hidden.hiddenTrial) parts.push(hidden.hiddenTrial + ' ' + L('list.hiddenTrial', '首仅试听'));
      if (!parts.length) return '';
      return L('list.hiddenPrefix', '已隐藏') + ' ' + parts.join(L('list.hiddenJoin', '、')) + L('list.hiddenSuffix', '（设置里可以打开）');
  }

  function isSongPlayable(song) {
    return !!(song && song.url && song.unplayable !== true);
  }

  function firstPlayableIndex() {
    for (var i = 0; i < playerList.length; i++) {
      if (isSongPlayable(playerList[i])) return i;
    }
    return -1;
  }

  function nextPlayableIndex(from) {
    for (var i = from + 1; i < playerList.length; i++) {
      if (isSongPlayable(playerList[i])) return i;
    }
    for (var j = 0; j < from; j++) {
      if (isSongPlayable(playerList[j])) return j;
    }
    return -1;
  }

  function resetPlayButton() {
    var btn = document.querySelector('#j-player .aplayer-button');
    if (!btn) return;
    if (playButtonHTML) btn.innerHTML = playButtonHTML;
    btn.classList.remove('aplayer-pause');
    btn.classList.add('aplayer-play');
  }

  function markSongDead(idx) {
    if (playerList[idx]) {
      playerList[idx].unplayable = true;
      playerList[idx].__dead = true;
    }
    var li = document.querySelectorAll('#j-player .aplayer-list li')[idx];
    if (li) li.classList.add('ms-song-dead');
  }

  // 单个音源加载失败：标记、复位按钮、跳到下一首可播的
  function handlePlayFailure() {
    if (!player) return;
    var idx = typeof player.playIndex === 'number' ? player.playIndex : 0;
    var dead = playerList[idx];

    // 320k 链接有过期时间，先回退到 128k 再试一次，不要直接把整首歌判死
    if (dead && dead.__url128 && dead.url !== dead.__url128) {
      dead.url = dead.__url128;
      try { if (player.audio && !player.audio.paused) player.audio.pause(); } catch (e) {}
      try { if (player.audios) delete player.audios[idx]; } catch (e) {}
      resetPlayButton();
      try { player.setMusic(idx); player.play(); } catch (e) {}
      showToast(L('alert.fallback128', '320k 链接已失效，已切回 128k 播放'));
      return;
    }

    // 传统直链也可能拿不到（版权/vip），这时现取一条新的 128k CDN 直链再试
    if (dead && isNeteaseItem(dead) && !dead.__fresh128Tried) {
      dead.__fresh128Tried = true;
      getFresh128Url(dead).then(function (fresh) {
        dead.url = fresh;
        dead.__cdn128 = fresh;
        if (activeSong && String(activeSong.songid) === String(dead.songid)) {
          $('#j-src').val(fresh);
        }
        try { if (player.audios) delete player.audios[idx]; } catch (e) {}
        resetPlayButton();
        try { player.setMusic(idx); player.play(); } catch (e) {}
      }).catch(function () {
        handlePlayFailure();
      });
      return;
    }

    markSongDead(idx);
    try { if (player.audio && !player.audio.paused) player.audio.pause(); } catch (e) {}
    resetPlayButton();

    // APlayer 出错时会把歌手位置改成 "Error happens"，这里还原成正常信息
    var authorEl = document.querySelector('#j-player .aplayer-author');
    if (authorEl) authorEl.innerHTML = ' - ' + ((dead && dead.author) || '');

    var next = nextPlayableIndex(idx);
    if (next > -1) {
      showToast(L('alert.skipDead', '《{title}》无法播放，已跳过').replace('{title}', (dead && dead.title) || L('common.thisSong', '该歌曲')));
      try {
        player.setMusic(next);
        player.play();
      } catch (e) {}
      syncGalleryActive();
      renderGalleryGrid();
      return;
    }

    showToast(L('alert.noPlayable', '这些结果都没有可播放的音源（可能需要会员或已下架）'));
    renderGalleryGrid();
  }

  // 把不可播的曲目标灰，避免用户反复点
  function syncDeadSongs() {
    var lis = document.querySelectorAll('#j-player .aplayer-list li');
    for (var i = 0; i < lis.length; i++) {
      if (isSongPlayable(playerList[i])) lis[i].classList.remove('ms-song-dead');
      else lis[i].classList.add('ms-song-dead');
    }
  }

  // APlayer 自己的 error 事件从来没有被触发过，只能直接盯 audio 元素
  function guardAudio() {
    var audio = player && player.audio;
    if (!audio || audio.__msGuarded) return;
    audio.__msGuarded = true;
    audio.addEventListener('error', function() {
      // 只处理当前正在用的那个 audio，旧元素迟到的错误忽略
      if (player && player.audio === audio) handlePlayFailure();
    });
  }

  // ================== 下载列表管理 ==================
  var downloadList = [];
  var dlState = { running: false, done: 0 };
  if (settings.isPersist) {
      try { downloadList = JSON.parse(configValue('mc_download_list', '[]')) || []; }
      catch (e) { downloadList = []; }
  }
  // 首屏渲染失败不能连累后面的绑定：一次异常会让整个页面按钮全失效
  try { updateDownloadUI(); } catch (e) { if (window.console) console.error(e); }

  function saveListToLocal() {
      if (settings.isPersist) configStore('mc_download_list', JSON.stringify(downloadList));
  }

  function escHtml(s) {
      return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
          return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
      });
  }

  function coverOf(item) {
      if (!item || !item.pic) return '';
      return getProxyDownloadUrl(item.pic, 'cover.jpg');
  }

  function rowQuality(item) {
      if (item.url_320 && item.__quality === '320') return '320';
      return '128';
  }

  function setRowBar(idx, pct, isErr) {
      var $row = $('#j-download-list-ul .ms-dl-row[data-idx="' + idx + '"]');
      if (!$row.length) return;
      $row.find('.ms-dl-row-bar').val(pct);
      $row.find('.ms-dl-row-pct').text((isErr ? '!' : Math.floor(pct)) + (isErr ? '' : '%'));
      $row.toggleClass('is-error', !!isErr).toggleClass('is-done', pct >= 100 && !isErr);
      if (isErr) $row.find('.ms-dl-row-pct').attr('title', isErr === true ? '' : isErr);
  }

  function setOverall(done, runningPct, label) {
      var total = downloadList.length || 1;
      var pct = Math.round(((done + Math.max(0, Math.min(100, runningPct || 0)) / 100) / total) * 100);
      pct = Math.max(0, Math.min(100, pct));
      $('#j-dl-overall').val(pct);
      $('#j-dl-overall-pct').text(pct + '%');
      if (label !== undefined) $('#j-dl-now').text(label);
  }

  function updateDownloadUI() {
      var count = downloadList.length;
      if (count > 0) $('#j-fab-badge').text(count).show(); else $('#j-fab-badge').hide();

      var $ul = $('#j-download-list-ul');
      if (count === 0) {
          $ul.html('<li class="ms-dl-empty">' + L('list.empty', '暂无任务') + '</li>');
          $('#j-download-all-128, #j-download-all-320, #j-transcode-all, #j-dl-start').hide();
          setOverall(0, 0, L('download.idle', '空闲'));
          return;
      }
      $('#j-download-all-128, #j-transcode-all, #j-dl-start').show();

      var html = '';
      downloadList.forEach(function (item, idx) {
          var q = rowQuality(item);
          var err = item.__err;
          html += '<li class="ms-dl-row' + (err ? ' is-error' : '') + '" data-idx="' + idx + '">' +
                      '<span class="ms-dl-grip" title="' + escHtml(L('download.dragHint', '拖动调整顺序')) + '" aria-hidden="true"></span>' +
                      (coverOf(item) ? '<img class="ms-dl-thumb" src="' + escHtml(coverOf(item)) + '" alt="" loading="lazy" onerror="this.classList.add(\'is-empty\');this.removeAttribute(\'src\')">' : '<span class="ms-dl-thumb is-empty"></span>') +
                      '<div class="ms-dl-meta">' +
                          '<b title="' + escHtml(item.title) + '">' + escHtml(item.title) + '</b>' +
                          '<span>' + escHtml(item.author) + '</span>' +
                          '<div class="ms-dl-pills">' +
                              '<button type="button" class="ms-dl-pill' + (q === '128' ? ' is-on' : '') + '" data-q="128" data-idx="' + idx + '">128k</button>' +
                              (item.url_320 ? '<button type="button" class="ms-dl-pill' + (q === '320' ? ' is-on' : '') + '" data-q="320" data-idx="' + idx + '">320k</button>' : '') +
                          '</div>' +
                      '</div>' +
                      '<div class="ms-dl-track">' +
                          '<progress class="ms-dl-row-bar" max="100" value="' + (item.__pct || 0) + '"></progress>' +
                          '<span class="ms-dl-row-pct">' + (err ? '!' : Math.floor(item.__pct || 0) + '%') + '</span>' +
                      '</div>' +
                      '<button type="button" class="ms-dl-remove" data-idx="' + idx + '" title="' + escHtml(L('download.remove', '移除')) + '">×</button>' +
                  '</li>';
      });
      $ul.html(html);

      if (downloadList.some(function (i) { return !!i.url_320; })) $('#j-download-all-320').show();
      else $('#j-download-all-320').hide();

      var doneCount = downloadList.filter(function (i) { return (i.__pct || 0) >= 100; }).length;
      setOverall(doneCount, 0, dlState.running ? $('#j-dl-now').text() : L('download.idle', '空闲'));
  }

  function generateFileName(item, suffix) {
      var str = $('#j-name-format').val() || settings.nameFormat;
      var fname = str.replace(/{title}/g, item.title)
                     .replace(/{author}/g, item.author)
                     .replace(/{songid}/g, item.songid)
                     .replace(/{quality}/g, suffix || '')
                     .replace(/{random}/g, Math.floor(Math.random() * 2147483647));
      return fname.replace(/[\\/:*?"<>|]/g, '') || item.title;
  }

  function getProxyDownloadUrl(url, filename) {
      if(!url || url.indexOf('data:audio') === 0) return '';
      return getUrl('download.php') + '?url=' + encodeURIComponent(url) + '&filename=' + encodeURIComponent(filename);
  }

    // 核心底层：下载并支持自动重试
  function fetchBlob(url, onProgress, retryCount) {
      retryCount = retryCount || 0;
      return new Promise(function(resolve, reject) {
          var proxyUrl = getProxyDownloadUrl(url, 'temp');
          var xhr = new XMLHttpRequest();
          xhr.open('GET', proxyUrl, true);
          xhr.responseType = 'blob';
          xhr.timeout = 30000;

          xhr.onprogress = function(e) {
              if (onProgress) {
                  var mb = (e.loaded / 1024 / 1024).toFixed(1);
                  if (e.lengthComputable) {
                      var percent = (e.loaded / e.total) * 100;
                      onProgress(percent, mb + 'MB / ' + (e.total/1024/1024).toFixed(1) + 'MB');
                  } else {
                      onProgress(Math.min(99, mb * 10), mb + 'MB ...');
                  }
              }
          };
          
          xhr.onload = function() { 
              if (this.status === 200) {
                  var size = this.response.size;
                  // 【精准拦截】：小于 150KB 判定为异常文件
                  if (size < 153600) { 
                      if (retryCount < 3) {
                          console.log('文件过小 (' + size + ' 字节)，正在重试第 ' + (retryCount + 1) + ' 次...');
                          setTimeout(function() {
                              fetchBlob(url, onProgress, retryCount + 1).then(resolve).catch(reject);
                          }, 500);
                      } else {
                          reject(new Error(L('alert.badFile', '文件异常：体积过小，可能受版权限制或网络错误')));
                      }
                  } else {
                      resolve(this.response);
                  }
              } else {
                  if (retryCount < 3) {
                      setTimeout(function() { fetchBlob(url, onProgress, retryCount + 1).then(resolve).catch(reject); }, 500);
                  } else {
                      reject(new Error(L('alert.netFail', '网络请求失败') + ' (' + this.status + ')')); 
                  }
              }
          };
          
          xhr.onerror = function() { 
              if (retryCount < 3) {
                  setTimeout(function() { fetchBlob(url, onProgress, retryCount + 1).then(resolve).catch(reject); }, 500);
              } else {
                  reject(new Error(L('alert.netError', '网络错误'))); 
              }
          };
          
          xhr.ontimeout = function() { 
              if (retryCount < 3) {
                  setTimeout(function() { fetchBlob(url, onProgress, retryCount + 1).then(resolve).catch(reject); }, 500);
              } else {
                  reject(new Error(L('alert.timeout', '链接超时'))); 
              }
          };
          xhr.send();
      });
  }

  function saveBlobAsFile(blob, filename) {
      var blobUrl = window.URL.createObjectURL(blob);
      var a = document.createElement('a');
      a.href = blobUrl; a.download = filename;
      document.body.appendChild(a); a.click(); document.body.removeChild(a);
      window.URL.revokeObjectURL(blobUrl);
  }

  // ===== 下载时写入 ID3v2.3 元数据（标题 / 歌手 / 专辑 / 封面）=====
  function msBytesConcat(parts) {
      var total = 0, i;
      for (i = 0; i < parts.length; i++) total += parts[i].length;
      var out = new Uint8Array(total), off = 0;
      for (i = 0; i < parts.length; i++) { out.set(parts[i], off); off += parts[i].length; }
      return out;
  }

  function msU16(str) {
      str = String(str == null ? '' : str);
      var out = new Uint8Array(2 + str.length * 2);
      out[0] = 0xFF; out[1] = 0xFE;                 // UTF-16LE BOM
      for (var i = 0; i < str.length; i++) {
          var c = str.charCodeAt(i);
          out[2 + i * 2] = c & 0xFF;
          out[3 + i * 2] = (c >> 8) & 0xFF;
      }
      return out;
  }

  function msFrame(id, body) {
      var head = new Uint8Array(10);
      for (var i = 0; i < 4; i++) head[i] = id.charCodeAt(i);
      var n = body.length;
      head[4] = (n >>> 24) & 0xFF; head[5] = (n >>> 16) & 0xFF;
      head[6] = (n >>> 8) & 0xFF;  head[7] = n & 0xFF;
      return msBytesConcat([head, body]);
  }

  function msTextFrame(id, value) {
      if (!value) return new Uint8Array(0);
      return msFrame(id, msBytesConcat([new Uint8Array([0x01]), msU16(value)]));
  }

  // Latin-1 编码帧（编码器名、语言码这类纯 ASCII 内容）
  function msLatin1(str) {
      str = String(str == null ? '' : str);
      var out = new Uint8Array(str.length);
      for (var i = 0; i < str.length; i++) out[i] = str.charCodeAt(i) & 0xFF;
      return out;
  }

  function msTextFrameLatin(id, value) {
      if (!value) return new Uint8Array(0);
      return msFrame(id, msBytesConcat([new Uint8Array([0x00]), msLatin1(value)]));
  }

  // USLT / COMM：编码字节 + 3 字节语言 + 描述（UTF-16，空描述只有 0x00 0x00）+ 正文
  function msLangFrame(id, lang, desc, text) {
      if (!text) return new Uint8Array(0);
      return msFrame(id, msBytesConcat([
          new Uint8Array([0x01]),
          msLatin1((lang || 'und').slice(0, 3)),
          desc ? msBytesConcat([msU16(desc), new Uint8Array([0x00, 0x00])]) : new Uint8Array([0x00, 0x00]),
          msU16(text)
      ]));
  }

  // TXXX：编码字节 + 描述（UTF-16 带结束符）+ 值（UTF-16）
  function msTxxxFrame(desc, value) {
      if (!desc || value == null || value === '') return new Uint8Array(0);
      return msFrame('TXXX', msBytesConcat([
          new Uint8Array([0x01]),
          msU16(desc),
          new Uint8Array([0x00, 0x00]),
          msU16(value)
      ]));
  }

  function msAlbumName(song) {
      if (!song) return '';
      if (typeof song.album === 'string') return song.album;
      if (song.album && song.album.name) return song.album.name;
      return song.albumName || '';
  }

  // 元数据写入项开关：settings.metaFields 里没提到的帧就不写
  var MS_META_FIELDS = ['title', 'artist', 'album_artist', 'album', 'year', 'track', 'length', 'lyrics', 'comment', 'encoder', 'source', 'cover'];
  function metaOn(name) {
      var list = (settings && settings.metaFields) || MS_META_FIELDS;
      return list.indexOf(name) !== -1;
  }

  // COMM 正文：版本 + 音源 + 码率，所有容器格式共用同一份文案
  function msMetaComment(song, quality) {
      var source = (song && (song.type || song.site)) || '';
      var q = quality || (song && song.__quality) || '';
      return 'Downloaded with Music-Searcher ' + (window.MC_VERSION || '') +
          (source ? ' · source: ' + source : '') +
          (q ? ' · quality: ' + q + 'k' : '');
  }

  // LRC -> 纯文本（去掉时间轴与 [ar:] 这类元信息标签）
  function msLrcToPlain(lrc) {
      if (!lrc) return '';
      return String(lrc)
          .split(/\r?\n/)
          .map(function (line) {
              return line.replace(/\[[^\]]*\]/g, '').trim();
          })
          .filter(function (line) { return line !== ''; })
          .join('\n');
  }

  function msApicFrame(bytes, mime) {
      if (!bytes || !bytes.length) return new Uint8Array(0);
      var mimeBytes = [];
      mime = mime || 'image/jpeg';
      for (var i = 0; i < mime.length; i++) mimeBytes.push(mime.charCodeAt(i) & 0xFF);
      var pre = new Uint8Array([0x00].concat(mimeBytes, [0x00, 0x03, 0x00]));
      return msFrame('APIC', msBytesConcat([pre, bytes]));
  }

  function msStripId3(buffer) {
      var v = new Uint8Array(buffer);
      if (v.length > 10 && v[0] === 0x49 && v[1] === 0x44 && v[2] === 0x33) {
          var size = ((v[6] & 0x7F) << 21) | ((v[7] & 0x7F) << 14) | ((v[8] & 0x7F) << 7) | (v[9] & 0x7F);
          var end = 10 + size + ((v[5] & 0x10) ? 10 : 0);
          if (end < v.length) return v.subarray(end);
      }
      return v;
  }

  function msBuildId3(song, coverBytes, coverMime, quality) {
      var title = song.title || song.name || '';
      var artist = song.author || '';
      var album = msAlbumName(song);
      var year = song.year || '';
      var track = song.track_no || '';
      var source = song.type || song.site || '';
      var quality = quality || song.__quality || (song.url && song.url_320 && song.url === song.url_320 ? '320' : '128');
      var plainLrc = msLrcToPlain(song.lrc);
      var seconds = parseInt(song.duration || song.play_duration || 0, 10) || 0;
      var comment = msMetaComment(song, quality);
      var on = metaOn;
      var frames = [
          on('title') ? msTextFrame('TIT2', title) : null,
          on('artist') ? msTextFrame('TPE1', artist) : null,
          on('album_artist') ? msTextFrame('TPE2', artist) : null,
          on('album') ? msTextFrame('TALB', album) : null,
          on('year') ? msTextFrame('TYER', year ? String(year) : '') : null,
          on('track') ? msTextFrame('TRCK', track ? String(track) : '') : null,
          on('length') && seconds > 0 ? msTextFrameLatin('TLEN', String(seconds * 1000)) : null,
          on('encoder') ? msTextFrameLatin('TSSE', 'Music-Searcher') : null,
          on('lyrics') ? msLangFrame('USLT', 'und', '', plainLrc) : null,
          on('comment') ? msLangFrame('COMM', 'und', 'Music-Searcher', comment) : null,
          on('source') ? msTxxxFrame('Music-Searcher-Source', source) : null,
          on('source') ? msTxxxFrame('Music-Searcher-SongID', song.songid || '') : null,
          on('source') ? msTxxxFrame('Music-Searcher-Quality', quality ? quality + 'k' : '') : null,
          on('source') ? msTxxxFrame('Music-Searcher-Page', song.link || '') : null,
          on('cover') ? msApicFrame(coverBytes, coverMime) : null
      ].filter(function (f) { return !!f && f.length; });
      var body = msBytesConcat(frames);
      var n = body.length;
      var head = new Uint8Array([
          0x49, 0x44, 0x33, 0x03, 0x00, 0x00,
          (n >>> 21) & 0x7F, (n >>> 14) & 0x7F, (n >>> 7) & 0x7F, n & 0x7F
      ]);
      return msBytesConcat([head, body]);
  }

  function msFetchCover(url) {
      return new Promise(function (resolve) {
          if (!url) return resolve(null);
          var xhr = new XMLHttpRequest();
          xhr.open('GET', getProxyDownloadUrl(url, 'cover.jpg'), true);
          xhr.responseType = 'arraybuffer';
          xhr.timeout = 8000;
          xhr.onload = function () {
              if (xhr.status !== 200 || !xhr.response || xhr.response.byteLength < 512) return resolve(null);
              var mime = (xhr.getResponseHeader('Content-Type') || 'image/jpeg').split(';')[0];
              resolve({ bytes: new Uint8Array(xhr.response), mime: mime });
          };
          xhr.onerror = xhr.ontimeout = function () { resolve(null); };
          xhr.send();
      });
  }

  // 封面按歌曲缓存：一次下载里转码 + 写标签只取一次代理请求
  function msGetCover(song) {
      if (!song) return Promise.resolve(null);
      if (song.__cover !== undefined) return Promise.resolve(song.__cover);
      if (!metaOn('cover')) { song.__cover = null; return Promise.resolve(null); }
      return msFetchCover(song.pic).catch(function () { return null; }).then(function (cover) {
          song.__cover = cover || null;
          return song.__cover;
      });
  }

  // Vorbis Comment（Ogg / Opus / FLAC）：字段名固定，标签值必须是字符串
  function msVorbisTags(song, quality, cover) {
      var tags = {};
      var title = song.title || song.name || '';
      var artist = song.author || '';
      var album = msAlbumName(song);
      if (metaOn('title') && title) tags.title = String(title);
      if (metaOn('artist') && artist) tags.artist = String(artist);
      if (metaOn('album_artist') && artist) tags.albumArtist = String(artist);
      if (metaOn('album') && album) tags.album = String(album);
      if (metaOn('year')) {
          var year = parseInt(song.year, 10);
          if (year > 1000 && year < 3000) tags.date = new Date(Date.UTC(year, 0, 1));
      }
      if (metaOn('track')) {
          var track = parseInt(song.track_no, 10);
          if (track > 0) tags.trackNumber = track;
      }
      if (metaOn('lyrics')) {
          var plain = msLrcToPlain(song.lrc);
          if (plain) tags.lyrics = plain;
      }
      if (metaOn('comment')) tags.comment = msMetaComment(song, quality);
      if (metaOn('cover') && cover && cover.bytes && cover.bytes.length) {
          tags.images = [{ data: cover.bytes, mimeType: cover.mime || 'image/jpeg', kind: 'coverFront', description: 'Cover' }];
      }
      var raw = {};
      if (metaOn('encoder')) raw['ENCODER'] = 'Music-Searcher';
      if (metaOn('source')) {
          raw['MUSIC-SEARCHER-SOURCE'] = String(song.type || song.site || '');
          raw['MUSIC-SEARCHER-SONGID'] = String(song.songid || '');
          raw['MUSIC-SEARCHER-QUALITY'] = quality ? quality + 'k' : '';
          raw['MUSIC-SEARCHER-PAGE'] = String(song.link || '');
      }
      var last = {};
      Object.keys(raw).forEach(function (key) { if (raw[key]) last[key] = raw[key]; });
      if (Object.keys(last).length) tags.raw = last;
      return tags;
  }

  // WAV：在 data 块前插一个 'id3 ' 块，音频字节原样搬运
  function msWavPutId3(blob, song, quality) {
      if (!settings.writeMeta || !blob || !song || !blob.arrayBuffer) return Promise.resolve(blob);
      return msGetCover(song).then(function (cover) {
          return blob.arrayBuffer().then(function (buffer) {
              var src = new Uint8Array(buffer);
              if (src.length < 44) return blob;
              var view = new DataView(buffer);
              var pos = 12, dataPos = -1;
              while (pos + 8 <= src.length) {
                  var id = String.fromCharCode(src[pos], src[pos + 1], src[pos + 2], src[pos + 3]);
                  var size = view.getUint32(pos + 4, true);
                  if (id === 'data') { dataPos = pos; break; }
                  pos += 8 + size + (size & 1);
              }
              if (dataPos < 0) return blob;
              var id3 = msBuildId3(song, cover ? cover.bytes : null, cover ? cover.mime : null, quality);
              var pad = id3.length & 1;
              var chunk = 8 + id3.length + pad;
              var out = new Uint8Array(src.length + chunk);
              out.set(src.subarray(0, dataPos), 0);
              out[dataPos] = 0x69; out[dataPos + 1] = 0x64; out[dataPos + 2] = 0x33; out[dataPos + 3] = 0x20;
              var oview = new DataView(out.buffer);
              oview.setUint32(dataPos + 4, id3.length + pad, true);
              out.set(id3, dataPos + 8);
              out.set(src.subarray(dataPos), dataPos + 8 + id3.length + pad);
              oview.setUint32(4, out.length - 8, true);
              return new Blob([out], { type: 'audio/wav' });
          });
      }).catch(function () { return blob; });
  }

  // 只在 mp3 上动手；flac / ogg / wav 保持原样
  // 任何一步出错都必须回退成原始 blob：写标签失败不能连累下载本身
  function writeMetadata(blob, song, quality) {
      if (!settings.writeMeta || !blob || !song) return Promise.resolve(blob);
      if (/\.(flac|ogg|wav)(\?|$)/i.test(song.url || '')) return Promise.resolve(blob);
      if (!blob.arrayBuffer) return Promise.resolve(blob);
      var coverPromise = msGetCover(song);
      return coverPromise.then(function (cover) {
          return blob.arrayBuffer().then(function (buffer) {
              var tag = msBuildId3(song, cover ? cover.bytes : null, cover ? cover.mime : null, quality);
              var audio = msStripId3(buffer);
              return new Blob([tag, audio], { type: blob.type || 'audio/mpeg' });
          });
      }).catch(function () { return blob; });
  }

  async function decodeAudioToPCM(blob) {
      var arrayBuffer = await blob.arrayBuffer();
      var audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      var audioBuffer = await audioCtx.decodeAudioData(arrayBuffer);
      audioCtx.close();
      return audioBuffer;
  }

  function encodeWAV(audioBuffer, sampleRate, channels, depth, onProgress) {
      var numChannels = Math.min(channels, audioBuffer.numberOfChannels);
      var length = audioBuffer.length;
      var bytesPerSample = 2; 
      if (depth === 's24le') bytesPerSample = 3;
      if (depth === 's32le' || depth === 'f32le') bytesPerSample = 4;
      if (depth === 'u8') bytesPerSample = 1;

      var dataSize = length * numChannels * bytesPerSample;
      var buffer = new ArrayBuffer(44 + dataSize);
      var view = new DataView(buffer);

      writeString(view, 0, 'RIFF');
      view.setUint32(4, 36 + dataSize, true);
      writeString(view, 8, 'WAVE');
      writeString(view, 12, 'fmt ');
      view.setUint32(16, 16, true);
      
      var formatCode = (depth === 'f32le') ? 3 : 1; 
      view.setUint16(20, formatCode, true);
      view.setUint16(22, numChannels, true);
      view.setUint32(24, sampleRate, true);
      view.setUint32(28, sampleRate * numChannels * bytesPerSample, true);
      view.setUint16(32, numChannels * bytesPerSample, true);
      view.setUint16(34, bytesPerSample * 8, true);
      writeString(view, 36, 'data');
      view.setUint32(40, dataSize, true);

      var offset = 44;
      var channelData = [];
      for (var i = 0; i < numChannels; i++) channelData.push(audioBuffer.getChannelData(i));

      for (var i = 0; i < length; i++) {
          for (var c = 0; c < numChannels; c++) {
              var sample = channelData[c][i];
              if (depth === 's16le') {
                  sample = Math.max(-1, Math.min(1, sample));
                  view.setInt16(offset, sample < 0 ? sample * 0x8000 : sample * 0x7FFF, true);
                  offset += 2;
              } else if (depth === 's24le') {
                  sample = Math.max(-1, Math.min(1, sample));
                  var s24 = Math.floor(sample < 0 ? sample * 0x800000 : sample * 0x7FFFFF);
                  view.setUint8(offset, s24 & 0xFF);
                  view.setUint8(offset + 1, (s24 >> 8) & 0xFF);
                  view.setUint8(offset + 2, (s24 >> 16) & 0xFF);
                  offset += 3;
              } else if (depth === 's32le') {
                  sample = Math.max(-1, Math.min(1, sample));
                  view.setInt32(offset, sample < 0 ? sample * 0x80000000 : sample * 0x7FFFFFFF, true);
                  offset += 4;
              } else if (depth === 'f32le') {
                  view.setFloat32(offset, sample, true);
                  offset += 4;
              } else if (depth === 'u8') {
                  sample = Math.max(-1, Math.min(1, sample));
                  view.setUint8(offset, (sample + 1) * 127.5);
                  offset += 1;
              }
          }
          if (onProgress && i % 4096 === 0) onProgress((i / length) * 100);
      }
      return new Blob([buffer], { type: 'audio/wav' });
  }

  function writeString(view, offset, string) {
      for (var i = 0; i < string.length; i++) {
          view.setUint8(offset + i, string.charCodeAt(i));
      }
  }

function audioBufferToWavBlob(audioBuffer, sampleRate, numChannels, bitDepth) {
    var length = audioBuffer.length;
    var bytesPerSample = bitDepth / 8;
    var dataSize = length * numChannels * bytesPerSample;
    var buffer = new ArrayBuffer(44 + dataSize);
    var view = new DataView(buffer);

    function writeString(view, offset, string) {
        for (var i = 0; i < string.length; i++) {
            view.setUint8(offset + i, string.charCodeAt(i));
        }
    }

    writeString(view, 0, 'RIFF');
    view.setUint32(4, 36 + dataSize, true);
    writeString(view, 8, 'WAVE');
    writeString(view, 12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true); // PCM
    view.setUint16(22, numChannels, true);
    view.setUint32(24, sampleRate, true);
    view.setUint32(28, sampleRate * numChannels * bytesPerSample, true);
    view.setUint16(32, numChannels * bytesPerSample, true);
    view.setUint16(34, bitDepth, true);
    writeString(view, 36, 'data');
    view.setUint32(40, dataSize, true);

    var offset = 44;
    var channelData = [];
    for (var c = 0; c < numChannels; c++) channelData.push(audioBuffer.getChannelData(c));

    var maxVal = (1 << (bitDepth - 1)) - 1;
    var negMaxVal = (1 << (bitDepth - 1));

    for (var i = 0; i < length; i++) {
        for (var c = 0; c < numChannels; c++) {
            var sample = Math.max(-1, Math.min(1, channelData[c][i]));
            var intSample = Math.floor(sample < 0 ? sample * negMaxVal : sample * maxVal);

            if (bitDepth === 16) {
                view.setInt16(offset, intSample, true);
                offset += 2;
            } else if (bitDepth === 24) {
                view.setUint8(offset, intSample & 0xFF);
                view.setUint8(offset + 1, (intSample >> 8) & 0xFF);
                view.setUint8(offset + 2, (intSample >> 16) & 0xFF);
                offset += 3;
            }
        }
    }
    return new Blob([buffer], { type: 'audio/wav' });
}

async function encodeFLAC(audioBuffer, sampleRate, channels, depth, onProgress, tags) {
    if (typeof Mediabunny === 'undefined') throw new Error('Mediabunny 未加载');
    if (typeof MediabunnyFlacEncoder === 'undefined') throw new Error('FLAC 扩展未加载');
    MediabunnyFlacEncoder.registerFlacEncoder();
    var numChannels = Math.min(channels, audioBuffer.numberOfChannels);
    var bitDepth = (depth === 's24le') ? 24 : 16;
    var wavBlob = audioBufferToWavBlob(audioBuffer, sampleRate, numChannels, bitDepth);
    var { Input, Output, Conversion, BlobSource, ALL_FORMATS, FlacOutputFormat, BufferTarget } = Mediabunny;
    var input = new Input({ source: new BlobSource(wavBlob), formats: ALL_FORMATS });
    var output = new Output({ format: new FlacOutputFormat(), target: new BufferTarget() });
    var conversion = await Conversion.init({ input, output, audio: { codec: 'flac', sampleRate: sampleRate, numberOfChannels: numChannels, bitDepth: bitDepth } });
    if (!conversion.isValid) throw new Error('不支持 FLAC 编码');
    // Conversion.init 要求 output 是“干净”的，标签必须在 init 之后、execute 之前设
    if (tags && Object.keys(tags).length) output.setMetadataTags(tags);
    conversion.onProgress = function(progress) { if (onProgress) onProgress(progress * 100); };
    await conversion.execute();
    return new Blob([output.target.buffer], { type: 'audio/flac' });
}

  async function transcodeToOpus(sourceUrl, sampleRate, bitrate, channels, onPull, onTrans, tags) {
      var sourceBlob = await fetchBlob(sourceUrl, onPull);
      if (onTrans) onTrans(0, '初始化编码器...');
      const { Input, Output, Conversion, ALL_FORMATS, BlobSource, OggOutputFormat, BufferTarget } = window.Mediabunny;
      const input = new Input({ source: new BlobSource(sourceBlob), formats: ALL_FORMATS });
      const output = new Output({ format: new OggOutputFormat(), target: new BufferTarget() });
      var audioConfig = { codec: 'opus', sampleRate: sampleRate, numberOfChannels: parseInt(channels, 10) || 2 };
      if (bitrate > 0) { audioConfig.bitrate = bitrate * 1000; audioConfig.bitrateMode = 'constant'; } else { audioConfig.bitrateMode = 'variable'; }
      const conversion = await Conversion.init({ input, output, audio: audioConfig });
      if (!conversion.isValid) throw new Error('不支持 Opus');
      if (tags && Object.keys(tags).length) output.setMetadataTags(tags);
      conversion.onProgress = function(progress) { if (onTrans) onTrans(Math.floor(progress * 100), '转码中 ' + (progress * 100).toFixed(1) + '%'); };
      await conversion.execute();
      return new Blob([output.target.buffer], { type: 'audio/ogg' });
  }

  async function transcodeToMp3(sourceUrl, sampleRate, bitrate, channels, onPull, onTrans) {
      var sourceBlob = await fetchBlob(sourceUrl, onPull);
      if (onTrans) onTrans(0, '初始化 MP3 编码器...');
      const { Input, Output, Conversion, ALL_FORMATS, BlobSource, Mp3OutputFormat, BufferTarget } = window.Mediabunny;
      const input = new Input({ source: new BlobSource(sourceBlob), formats: ALL_FORMATS });
      const output = new Output({ format: new Mp3OutputFormat(), target: new BufferTarget() });
      var audioConfig = { codec: 'mp3', sampleRate: sampleRate, numberOfChannels: parseInt(channels, 10) || 2, bitrate: (parseInt(bitrate, 10) || 128) * 1000 };
      const conversion = await Conversion.init({ input, output, audio: audioConfig });
      if (!conversion.isValid) throw new Error('不支持 MP3');
      conversion.onProgress = function(progress) { if (onTrans) onTrans(Math.floor(progress * 100), '转码中 ' + (progress * 100).toFixed(1) + '%'); };
      await conversion.execute();
      return new Blob([output.target.buffer], { type: 'audio/mpeg' });
  }

  async function processSingle(item, baseName, progressCallbacks) {
      var use320 = !!(settings.use320ForTranscode && item.url_320);
      var sourceUrl;
      if (use320) {
          // 320k 直链会过期，转码前现取一条
          sourceUrl = isNeteaseItem(item)
              ? await getFresh320Url(item).catch(function () { return item.url_320; })
              : item.url_320;
      } else if (isNeteaseItem(item)) {
          // 128k 同理：优先传统直链，拿不到再取新鲜的 CDN 直链
          sourceUrl = await resolve128Url(item);
      } else {
          sourceUrl = item.url;
      }
      var qualityUsed = use320 ? '320' : '128';
      var ext = settings.fmt;
      var finalBlob = null;
      var sampleRate = parseInt(settings.sr, 10) || 48000;
      var bitrate = parseInt(settings.br, 10) || 0;
      var channels = parseInt(settings.ch, 10) || 2;
      var tags = null;
      if (settings.writeMeta) {
          tags = msVorbisTags(item, qualityUsed, await msGetCover(item));
      }

      if (ext === 'opus') {
          finalBlob = await transcodeToOpus(sourceUrl, sampleRate, bitrate, channels, progressCallbacks.onPull, progressCallbacks.onTrans, tags);
      } else if (ext === 'mp3') {
          finalBlob = await transcodeToMp3(sourceUrl, sampleRate, bitrate, channels, progressCallbacks.onPull, progressCallbacks.onTrans);
          finalBlob = await writeMetadata(finalBlob, item, qualityUsed);
      } else {
          var rawBlob = await fetchBlob(sourceUrl, progressCallbacks.onPull);
          progressCallbacks.onTrans(0, '正在解码 PCM...');
          var audioBuffer = await decodeAudioToPCM(rawBlob);
          if (ext === 'wav') {
              finalBlob = encodeWAV(audioBuffer, sampleRate, channels, settings.depth, function(p) { progressCallbacks.onTrans(p, '编码 WAV 中 ' + Math.floor(p) + '%'); });
              finalBlob = await msWavPutId3(finalBlob, item, qualityUsed);
          } else if (ext === 'flac') {
              finalBlob = await encodeFLAC(audioBuffer, sampleRate, channels, settings.depth, function(p) { progressCallbacks.onTrans(p, '编码 FLAC 中 ' + Math.floor(p) + '%'); }, tags);
          }
      }
      saveBlobAsFile(finalBlob, baseName + '.' + ext);
  }

    function getFresh320Url(item, retryCount) {
      retryCount = retryCount || 0;
      return new Promise(function(resolve, reject) {
          if(!item.songid) return reject('缺少歌曲 ID');
          $.ajax({
              type: 'POST', url: getUrl(), timeout: 10000,
              data: { input: item.songid, filter: 'id', type: item.type || 'netease' },
              dataType: 'json',
              success: function(res) {
                  if (res.code === 200 && res.data && res.data.length > 0 && res.data[0].url_320) {
                      var link = res.data[0].url_320;
                      
                      // 【核心修复】：如果链接包含 try 标识，判定为试听残次品，自动重试
                      if (link.indexOf('try') > -1 || link.indexOf('freeTrial') > -1) {
                          if (retryCount < 2) {
                              setTimeout(function() { getFresh320Url(item, retryCount + 1).then(resolve).catch(reject); }, 500);
                          } else {
                              reject('该歌曲为 VIP 专属，暂无完整 320k 链接');
                          }
                      } else {
                          resolve(link);
                      }
                  } else {
                      // 没拿到链接，重试
                      if (retryCount < 2) {
                          setTimeout(function() { getFresh320Url(item, retryCount + 1).then(resolve).catch(reject); }, 500);
                      } else {
                          reject('暂无 320k 版权');
                      }
                  }
              },
              error: function() { 
                  if (retryCount < 2) {
                      setTimeout(function() { getFresh320Url(item, retryCount + 1).then(resolve).catch(reject); }, 500);
                  } else {
                      reject('获取 320k 失败'); 
                  }
              }
          });
      });
  }

  // 128k 的 CDN 直链和 320k 一样带时效，链接里的日期段一过就 403，每次用之前现取
  function getFresh128Url(item, retryCount) {
      retryCount = retryCount || 0;
      return new Promise(function(resolve, reject) {
          if (!item.songid) return reject('缺少歌曲 ID');
          $.ajax({
              type: 'POST', url: getUrl(), timeout: 10000,
              data: { input: item.songid, filter: 'id', type: item.type || 'netease' },
              dataType: 'json',
              success: function(res) {
                  var row = (res && res.code === 200 && res.data && res.data.length) ? res.data[0] : null;
                  var link = row ? (row.url_cdn || row.url || '') : '';
                  if (link && link.indexOf('try') < 0 && link.indexOf('freeTrial') < 0) return resolve(link);
                  if (retryCount < 2) {
                      setTimeout(function() { getFresh128Url(item, retryCount + 1).then(resolve).catch(reject); }, 400);
                  } else {
                      reject('暂无 128k 链接');
                  }
              },
              error: function() {
                  if (retryCount < 2) {
                      setTimeout(function() { getFresh128Url(item, retryCount + 1).then(resolve).catch(reject); }, 400);
                  } else {
                      reject('获取 128k 失败');
                  }
              }
          });
      });
  }

  // 下载用：网易云先走传统直链，拿不到再现取 CDN 直链，最后退回搜索时那条
  function fetch128(item, onProgress) {
      if (!isNeteaseItem(item)) return fetchBlob(item.url, onProgress);
      var legacy = item.url_legacy || legacy128Link(item);
      var tried = [];
      function attempt(url) {
          if (!url || tried.indexOf(url) > -1) return Promise.reject(new Error('没有可用的 128k 链接'));
          tried.push(url);
          return fetchBlob(url, onProgress);
      }
      return attempt(legacy).catch(function() {
          return getFresh128Url(item).then(function(fresh) {
              item.__cdn128 = fresh;
              if (activeSong && String(activeSong.songid) === String(item.songid)) $('#j-src').val(fresh);
              return attempt(fresh);
          });
      }).catch(function() {
          return attempt(item.__cdn128 || item.url);
      });
  }

  // 转码要一条此刻能用的 URL
  function resolve128Url(item) {
      if (!isNeteaseItem(item)) return Promise.resolve(item.url);
      return getFresh128Url(item).catch(function() {
          return item.url_legacy || legacy128Link(item) || item.url;
      });
  }

  // 弹窗统一入口：进出动画 + 兜底清理。之前 MSModalFx 从未定义，
// 关闭是硬切，动画被打断时 show/ms-closing 会留在页面上，遮罩把整页点击锁死。
  window.MSModalFx = {
      duration: function () {
          var motion = document.documentElement.getAttribute('data-motion') || 'full';
          return motion === 'none' ? 0 : 240;
      },
      hide: function (el) {
          var node = el && el.jquery ? el[0] : el;
          if (!node) return;
          if (!node.classList.contains('show') || !window.MSModalFx.duration()) {
              node.classList.remove('show', 'ms-closing');
              return;
          }
          var done = false;
          var finish = function () {
              if (done) return;
              done = true;
              node.classList.remove('show', 'ms-closing');
              node.removeEventListener('animationend', onEnd);
          };
          var onEnd = function (e) { if (e.target === node) finish(); };
          node.classList.add('ms-closing');
          node.addEventListener('animationend', onEnd);
          setTimeout(finish, window.MSModalFx.duration() + 80);
      }
  };

  // 同一时间只留一个面板；残留遮罩在打开前先清掉
  function openModal(id) {
      $('.custom-modal.show').each(function () {
          if (this.id && '#' + this.id !== id) $(this).removeClass('show ms-closing');
      });
      $('#j-modal-overlay').removeClass('ms-closing').addClass('show');
      $(id).removeClass('ms-closing').addClass('show');
      document.body.classList.add('ms-modal-open');
  }
  function togglePanel(id) {
      if ($(id).hasClass('show')) closeModals();
      else openModal(id);
  }
  function closeModals() {
      var dur = window.MSModalFx.duration();
      $('.custom-modal.show').each(function () { window.MSModalFx.hide(this); });
      var overlay = document.getElementById('j-modal-overlay');
      if (overlay) window.MSModalFx.hide(overlay);
      setTimeout(function () {
          document.body.classList.remove('ms-modal-open');
          $('.custom-modal').removeClass('ms-closing');
          var ov = document.getElementById('j-modal-overlay');
          if (ov && !document.querySelector('.custom-modal.show')) ov.classList.remove('show', 'ms-closing');
      }, dur + 100);
  }
  $('#j-fab').on('click', function () { togglePanel('#j-download-panel'); });
  $('#j-settings-fab').on('click', function () { togglePanel('#j-settings-panel'); });
  $('#j-panel-close, #j-settings-close').on('click', closeModals);
  $('#j-modal-overlay').on('click', function (e) { if (e.target === this) closeModals(); });
  $(document).on('keydown', function (e) {
      if (e.key !== 'Escape' && e.keyCode !== 27) return;
      if (!document.querySelector('.custom-modal.show')) return;
      closeModals();
  });
  // 页面从 bfcache 恢复或动画被打断时，别让遮罩继续挡着导航
  window.addEventListener('pageshow', function () {
      if (!document.querySelector('.custom-modal.show')) {
          var ov = document.getElementById('j-modal-overlay');
          if (ov) ov.classList.remove('show', 'ms-closing');
          document.body.classList.remove('ms-modal-open');
      }
  });

  $('#j-name-format').on('input change', function() { settings.nameFormat = $(this).val(); configStore('mc_name_format', settings.nameFormat); });
  $('#j-record-query-toggle').on('change', function() { settings.recordQuery = $(this).prop('checked'); configStore('mc_record_query', settings.recordQuery); });
  $('#j-record-search-toggle').on('change', function() { settings.recordSearch = $(this).prop('checked'); configStore('mc_record_search', settings.recordSearch); });
  $('#j-record-play-toggle').on('change', function() { settings.recordPlay = $(this).prop('checked'); configStore('mc_record_play', settings.recordPlay); });
  $('#j-record-download-toggle').on('change', function() { settings.recordDownload = $(this).prop('checked'); configStore('mc_record_download', settings.recordDownload); });
  $('#j-volume').on('input change', function() { settings.volume = parseFloat($(this).val()) || 0; $('#j-volume-value').text(Math.round(settings.volume * 100) + '%'); configStore('mc_volume', settings.volume); });
  $('#j-default-type').on('change', function() { settings.defaultType = $(this).val() || 'netease'; configStore('mc_default_type', settings.defaultType); });
  $('#j-show-lrc-toggle').on('change', function() { settings.showLrc = $(this).prop('checked'); configStore('mc_show_lyrics', settings.showLrc); });
  if (!q('type') && settings.defaultType) {
      $('input[name="music_type"]').prop('checked', false);
      $('input[name="music_type"][value="' + settings.defaultType + '"]').prop('checked', true);
  }
  $('#j-persist-toggle').on('change', function() {
      settings.isPersist = $(this).prop('checked'); configStore('mc_persist_list', settings.isPersist);
      if (settings.isPersist) { configStore('mc_download_list', JSON.stringify(downloadList)); showToast(L('alert.persistOn', '已开启持久化')); }
      else { configStore('mc_download_list', '[]'); showToast(L('alert.persistOff', '已关闭持久化')); }
  });
  $('#j-use-320-toggle').on('change', function() { settings.use320ForTranscode = $(this).prop('checked'); configStore('mc_use_320_transcode', settings.use320ForTranscode); });
  $('#j-autoplay-toggle').on('change', function() { settings.autoplay = $(this).prop('checked'); configStore('mc_autoplay', settings.autoplay); });
  $('#j-page-size').on('input change', function() { settings.pageSize = parseInt($(this).val(), 10) || 10; configStore('mc_page_size', settings.pageSize); });

  $('#j-play-320-toggle').on('change', function() {
      settings.play320 = $(this).prop('checked');
      configStore('mc_play_320', settings.play320);
      if (!player) return;
      // 立刻按新设置重排当前歌单的播放链接；正在播的那首不打断
      var playing = typeof player.playIndex === 'number' ? player.playIndex : -1;
      playerList.forEach(function(song, idx) {
          if (idx === playing) return;
          if (settings.play320 && song.url_320) song.url = song.url_320;
          else if (song.__url128) song.url = song.__url128;
      });
      if (player.audios) { try { player.audios = {}; } catch (e) {} }
  });
  $('#j-show-unplayable-toggle').on('change', function() { settings.showUnplayable = $(this).prop('checked'); configStore('mc_show_unplayable', settings.showUnplayable); rerenderWithFilter(); });
  $('#j-show-trial-toggle').on('change', function() { settings.showTrial = $(this).prop('checked'); configStore('mc_show_trial', settings.showTrial); rerenderWithFilter(); });
  $('#j-show-320-hint-toggle').on('change', function() {
      settings.show320Hint = $(this).prop('checked');
      configStore('mc_show_320_hint', settings.show320Hint);
      if (activeSong) sync320Label(activeSong);
  });
  $('#j-write-meta-toggle').on('change', function() {
      settings.writeMeta = $(this).prop('checked');
      configStore('mc_write_meta', settings.writeMeta);
      $('#j-meta-fields').toggleClass('is-off', !settings.writeMeta);
  });
  $('#j-meta-fields').on('change', 'input[data-meta]', function() {
      var list = [];
      $('#j-meta-fields input[data-meta]').each(function() { if (this.checked) list.push(this.getAttribute('data-meta')); });
      settings.metaFields = list;
      configStore('mc_meta_fields', list.join(','));
  });
  $('#j-trial-threshold').on('input change', function() {
      var value = parseInt($(this).val(), 10);
      if (!value || value < 5) return;
      settings.trialThreshold = value;
      configStore('mc_trial_threshold', value);
  });
  $('#j-motion').on('change', function() {
      settings.motion = $(this).val();
      configStore('mc_motion', settings.motion);
      document.documentElement.setAttribute('data-motion', settings.motion);
  });
  $('#j-language').on('change', function() {
      settings.lang = $(this).val();
      configStore('ms_lang', settings.lang);
      showToast(L('alert.switchingLang', '正在切换语言...'));
      setTimeout(function() { window.location.reload(); }, 420);
  });

  $('#j-transcode-btn').on('click', function() {
      var currentData = playerList[player.playIndex];
      if (!currentData || !currentData.url) return showToast(L('alert.needSong', '请先解析并播放该歌曲'));
      // 转码源在 processSingle 里按码率现取（320k / 128k 直链都会过期），这里不再复用缓存链接
      currentData = $.extend({}, currentData);
      var suffix = (settings.fmt === 'opus' || settings.fmt === 'mp3') ? ((settings.br == 0) ? 'VBR' : settings.br + 'k') : settings.sr + 'Hz_' + settings.depth;
      var baseName = generateFileName(currentData, suffix);
      var $btn = $(this).prop('disabled', true);
      $('#j-single-progress').show();
      $('#j-pull-bar').val(0); $('#j-pull-text').html('准备拉取源文件...'); $('#j-pull-percent').text('0%');
      $('#j-trans-bar').val(0); $('#j-trans-text').html('等待处理...'); $('#j-trans-percent').text('0%');

      processSingle(currentData, baseName, {
          onPull: function(percent, text) { $('#j-pull-bar').val(percent); $('#j-pull-text').html('拉取: ' + text); $('#j-pull-percent').text(Math.floor(percent) + '%'); },
          onTrans: function(percent, text) { $('#j-trans-bar').val(percent); $('#j-trans-text').html(text); $('#j-trans-percent').text(Math.floor(percent) + '%'); }
      }).then(function() {
          recordHistory('download', currentData, { quality: 'transcode:' + settings.fmt + '/' + suffix });
          showToast(L('alert.exportOk', '导出成功！'));
          setTimeout(function() { $('#j-single-progress').fadeOut(); $btn.prop('disabled', false); }, 1500);
      }).catch(function(err) {
          showToast(L('alert.failed', '失败') + ': ' + err.message);
          $('#j-single-progress').fadeOut(); $btn.prop('disabled', false);
      });
  });

  $('#j-add-to-list').on('click', function() {
      var data = playerList[player.playIndex];
      if(!data || !data.url) return showToast(L('alert.needSong', '请先解析并播放该歌曲'));
      if (downloadList.some(function(i){ return i.songid === data.songid; })) return showToast(L('download.inList', '已在列表中'));
      downloadList.push({ songid: data.songid, title: data.title, author: data.author, type: data.type, url: (data.__url128 || data.url), url_320: data.url_320 || '', lrc: data.lrc, link: data.link || '', pic: data.pic || '', album: data.album || '', year: data.year || '', track_no: data.track_no || '' });
      updateDownloadUI(); saveListToLocal(); showToast(L('download.added', '已加入下载列表！'));
  });

  $(document).on('click', '.ms-dl-remove', function () {
      if (dlState.running) return showToast(L('download.busy', '队列正在运行，先让它跑完'));
      downloadList.splice(+$(this).data('idx'), 1);
      updateDownloadUI(); saveListToLocal();
  });

  $(document).on('click', '.ms-dl-pill', function () {
      var idx = +$(this).data('idx'); var q = String($(this).data('q'));
      if (!downloadList[idx]) return;
      downloadList[idx].__quality = q;
      updateDownloadUI(); saveListToLocal();
  });

  function moveDownloadItem(from, to) {
      if (from < 0 || to < 0 || from === to || !downloadList[from]) return;
      var moved = downloadList.splice(from, 1)[0];
      downloadList.splice(to, 0, moved);
      updateDownloadUI(); saveListToLocal();
  }

  // 列表拖拽排序：用 Pointer 事件自己做，比 HTML5 DnD 稳（后者在部分环境里拖不动）
  var dlDrag = null;
  $(document).on('pointerdown', '#j-download-list-ul .ms-dl-grip', function (e) {
      if (dlState.running) return;
      var row = $(this).closest('.ms-dl-row')[0];
      if (!row) return;
      dlDrag = { row: row, idx: +row.getAttribute('data-idx'), startY: e.clientY, moved: false, target: null };
      e.preventDefault();
  });
  $(document).on('pointermove', function (e) {
      if (!dlDrag) return;
      if (!dlDrag.moved && Math.abs(e.clientY - dlDrag.startY) < 4) return;
      dlDrag.moved = true;
      $(dlDrag.row).addClass('is-dragging');
      var rows = Array.prototype.slice.call(document.querySelectorAll('#j-download-list-ul .ms-dl-row'));
      var target = null;
      rows.forEach(function (r) {
          var box = r.getBoundingClientRect();
          if (!target && e.clientY < box.top + box.height / 2) target = r;
      });
      if (!target) target = rows[rows.length - 1];
      rows.forEach(function (r) { r.classList.toggle('is-over', r === target && r !== dlDrag.row); });
      dlDrag.target = target;
  });
  $(document).on('pointerup pointercancel', function () {
      if (!dlDrag) return;
      var from = dlDrag.idx;
      var to = dlDrag.target ? +dlDrag.target.getAttribute('data-idx') : from;
      $('.ms-dl-row').removeClass('is-dragging is-over');
      var moved = dlDrag.moved;
      dlDrag = null;
      if (moved) moveDownloadItem(from, to);
  });

  function startQueue(qualityOverride) {
      if (dlState.running) return showToast(L('download.busy', '队列正在运行，先让它跑完'));
      if (!downloadList.length) return;
      dlState.running = true;
      $('#j-dl-start, #j-download-all-128, #j-download-all-320, #j-transcode-all').prop('disabled', true);
      downloadList.forEach(function (it) { it.__pct = 0; it.__err = ''; });
      updateDownloadUI();

      var total = downloadList.length; var i = 0;

      function next() {
          if (i >= total) {
              dlState.running = false;
              $('#j-dl-start, #j-download-all-128, #j-download-all-320, #j-transcode-all').prop('disabled', false);
              setOverall(total, 0, L('download.allDone', '全部完成'));
              showToast(L('download.allDone', '全部完成'));
              saveListToLocal();
              return;
          }
          var idx = i; var item = downloadList[idx];
          var q = qualityOverride || rowQuality(item);
          var label = '[' + (idx + 1) + '/' + total + '] ' + item.title;
          setRowBar(idx, 0); setOverall(idx, 0, label);

          var urlPromise = (q === '320')
              ? getFresh320Url(item).catch(function () { item.__quality = '128'; return item.url; })
              : (isNeteaseItem(item) ? Promise.resolve('') : Promise.resolve(item.url));

          var blobPromise;
          if (q === '320') {
              blobPromise = urlPromise.then(function (url) { return fetchBlob(url, function (p) { item.__pct = p; setRowBar(idx, p); setOverall(idx, p, label); }); })
                  .catch(function () {
                      // 320k 拿不到就按 128k 下，128k 每次现取
                      item.__quality = '128';
                      return fetch128(item, function (p) { item.__pct = p; setRowBar(idx, p); setOverall(idx, p, label); });
                  });
          } else if (isNeteaseItem(item)) {
              blobPromise = fetch128(item, function (p) { item.__pct = p; setRowBar(idx, p); setOverall(idx, p, label); });
          } else {
              blobPromise = urlPromise.then(function (url) { return fetchBlob(url, function (p) { item.__pct = p; setRowBar(idx, p); setOverall(idx, p, label); }); });
          }

          blobPromise
          .then(function (blob) {
              return writeMetadata(blob, item, q);
          }).then(function (blob) {
              saveBlobAsFile(blob, generateFileName(item, q) + '.mp3');
              recordHistory('download', item, { quality: q });
              item.__pct = 100; item.__err = '';
              setRowBar(idx, 100);
              i++; setOverall(i, 0, '');
              next();
          }).catch(function (err) {
              item.__err = (err && err.message) || L('alert.failed', '失败');
              setRowBar(idx, item.__pct || 0, item.__err);
              i++; setOverall(i, 0, '');
              next();
          });
      }
      next();
  }

  $('#j-dl-start').on('click', function () { startQueue(null); });
  $('#j-download-all-128').on('click', function () { startQueue('128'); });
  $('#j-download-all-320').on('click', function () { startQueue('320'); });

  $('#j-transcode-all').on('click', function() {
      if (downloadList.length === 0 || dlState.running) return;
      var total = downloadList.length; var current = 0;
      var $progress = $('#j-download-progress'); var $btn = $(this);
      dlState.running = true;
      $btn.prop('disabled', true).text('处理队列执行中...');
      $('#j-dl-start, #j-download-all-128, #j-download-all-320').prop('disabled', true);
      $progress.show().text(L('download.preparing', '准备中...'));
      downloadList.forEach(function (it) { it.__pct = 0; it.__err = ''; });
      setRowBar(0, 0); setOverall(0, 0, L('download.preparing', '准备中...'));

      // 拉取占 0-50%，编码占 50-100%，行内与总进度同步推进
      function markRow(pct, label) {
          downloadList[current].__pct = pct;
          setRowBar(current, pct);
          setOverall(current, pct, label);
      }

      function processNext() {
          if (current >= total) {
              dlState.running = false;
              $progress.text('全部处理完成！');
              setTimeout(function() { $progress.fadeOut(); }, 2000);
              $btn.prop('disabled', false).html('<i class="am-icon-cogs"></i> 批量转码列表中所有');
              $('#j-dl-start, #j-download-all-128, #j-download-all-320').prop('disabled', false);
              setOverall(total, 0, L('download.allDone', '全部完成'));
              saveListToLocal();
              return;
          }
          var item = downloadList[current];
          var suffix = (settings.fmt === 'opus' || settings.fmt === 'mp3') ? ((settings.br == 0) ? 'VBR' : settings.br + 'k') : settings.sr + 'Hz_' + settings.depth;
          var filename = generateFileName(item, suffix);
          var rowLabel = '[' + (current + 1) + '/' + total + '] ' + item.title;
          markRow(0, rowLabel);
          $progress.text('[' + (current + 1) + '/' + total + '] 准备处理: ' + item.title);

          processSingle(item, filename, {
              onPull: function(p, txt) {
                  markRow(Math.min(50, (p || 0) * 0.5), rowLabel + ' · ' + (txt || ''));
                  $progress.text('[' + (current + 1) + '/' + total + '] ' + (txt || ''));
              },
              onTrans: function(p, txt) {
                  markRow(50 + Math.min(50, (p || 0) * 0.5), rowLabel + ' · ' + (txt || ''));
                  $progress.text('[' + (current + 1) + '/' + total + '] ' + (txt || ''));
              }
          }).then(function() {
              recordHistory('download', item, { quality: 'transcode:' + settings.fmt + '/' + suffix });
              item.__pct = 100;
              setRowBar(current, 100);
              current++; setOverall(current, 0, ''); processNext();
          })
          .catch(function(err) {
              console.error(item.title, err);
              item.__err = (err && err.message) || '转码失败';
              setRowBar(current, item.__pct || 0, item.__err);
              current++; setOverall(current, 0, ''); processNext();
          });
      }
      processNext();
  });



  var clearPending = false; var clearTimer = null;
  $('#j-clear-list').on('click', function() {
      var clearLabel = L('download.clear', '清空列表');
      if (!clearPending) {
          clearPending = true; showToast(L('alert.confirmClear', '再次点击确认清空列表'));
          $(this).text(L('common.confirm', '确定') + ' ?').addClass('is-danger');
          clearTimer = setTimeout(function() {
              clearPending = false; $('#j-clear-list').text(clearLabel).removeClass('is-danger');
          }, 3000);
      } else {
          clearTimeout(clearTimer); clearPending = false; downloadList = [];
          updateDownloadUI(); saveListToLocal(); showToast(L('alert.cleared', '列表已清空'));
          $(this).text(clearLabel).removeClass('is-danger');
      }
  });

  if ((qName || qId) && qType) {
    setTimeout(function() {
      $('#j-input').val(qName || qId); $('#j-type input[value="' + qType + '"]').prop('checked', true);
      if (qName) $('#j-nav [data-filter="name"]').trigger('click');
      if (qId) $('#j-nav [data-filter="id"]').trigger('click');
      $('#j-validator').trigger('submit');
    }, 0);
  }
  if (qUrl) {
    setTimeout(function() {
      $('#j-type').addClass('ms-hidden'); $('#j-input').val(qUrl); $('#j-nav [data-filter="url"]').trigger('click'); $('#j-validator').trigger('submit');
    }, 0);
  }

  $('#j-nav').on('click', 'li', function() {
    var holder = {
      name: L('placeholder.name', '例如: 不要说话 陈奕迅'), id: L('placeholder.id', '例如: 25906124'), url: L('placeholder.url', '例如: http://music.163.com/#/song?id=25906124'),
      pattern_name: '^.+$', pattern_id: '^[\\w\\/\\|]+$', pattern_url: '^https?:\\/\\/\\S+$'
    };
    var filter = $(this).data('filter');
    $(this).addClass('am-active').siblings('li').removeClass('am-active');
    $('#j-input').data('filter', filter).attr({ placeholder: holder[filter], pattern: holder['pattern_' + filter] })
      .removeClass('am-field-valid am-field-error am-active').closest('.am-form-group')
      .removeClass('am-form-success am-form-error').find('.am-alert').hide();
    if (filter === 'url') $('#j-type').addClass('ms-hidden'); else $('#j-type').removeClass('ms-hidden');
  });

  // ================== 修复问题一：拦截复制按钮表单提交 ==================
  $(document).on('click', '.j-copy-btn', function(e) {
      e.preventDefault(); // 阻止表单提交导致页面刷新
      var targetId = $(this).data('clipboard-target');
      var $target = $(targetId);
      if ($target.length > 0) {
          $target.select();
          document.execCommand('copy');
          showToast(L('common.copied', '已复制'));
      }
  });

  $('#j-validator').validator({
    onValid: function onValid(v) { $(v.field).closest('.am-form-group').find('.am-alert').hide(); },
    onInValid: function onInValid(v) {
      var $field = $(v.field); var $group = $field.closest('.am-form-group');
      var msgs = {
        name: L('alert.validName', '将 名称 和 作者 一起输入可提高匹配度'),
        id: L('alert.validInput', '输入错误，请查看下面的帮助'),
        url: L('alert.validInput', '输入错误，请查看下面的帮助')
      };
      var $alert = $group.find('.am-alert'); var msg = msgs[$field.data('filter')] || this.getValidationMessage(v);
      if (!$alert.length) $alert = $('<div class="am-alert am-alert-danger am-animation-shake"></div>').hide().appendTo($group);
      $alert.html(msg).show();
    },
    submit: function submit(v) {
      v.preventDefault();
      if (this.isFormValid()) {
        var input = $.trim($('#j-input').val()); var filter = $('#j-input').data('filter');
        var type = filter === 'url' ? '_' : $('input[name="music_type"]:checked').val(); var page = 1;
        if (settings.recordQuery && window.TMSearchHistory && window.TMSearchHistory.recordSearchQuery) {
          try { window.TMSearchHistory.recordSearchQuery(input, filter, type, page); } catch (e) {}
        }
        var $more = $('<button type="button" class="aplayer-more">载入更多</button>'); var isload = false;
        
        var ajax = function ajax(input, filter, type, page) {
          $.ajax({
            type: 'POST', url: searchUrl(), timeout: 30000,
            data: { input: input, filter: filter, type: type, page: page, limit: settings.pageSize }, dataType: 'json',
            beforeSend: function beforeSend() {
              isload = true; var title = document.title;
              switch (filter) {
                case 'name': pushState(title, getUrl('?name=' + input + '&type=' + type)); break;
                case 'id': pushState(title, getUrl('?id=' + input + '&type=' + type)); break;
                case 'url': pushState(title, getUrl('?url=' + encodeURIComponent(input))); break;
              }
              if (page === 1) { $('#j-input').attr('disabled', true); $('#j-submit').button('loading'); }
              else { $more.text(L('list.loading', '请稍后...')); }
            },
            success: function success(result, status, xhr) {
              var musicMode = '';
              try { musicMode = xhr && xhr.getResponseHeader ? (xhr.getResponseHeader('X-Music-Mode') || '') : ''; } catch (e) { musicMode = ''; }
              if (page === 1) {
                $('#j-netease-notice').toggle(type === 'netease' && musicMode === 'netease-legacy');
              }
              if (result.code === 200 && result.data) {
                result.data.map(function(v) {
                  if (!v.title) v.title = L('common.none', '暂无'); if (!v.author) v.author = L('common.none', '暂无');
                  if (!v.pic || v.pic === nopic || v.pic.indexOf('nopic') > -1) {
                      v.pic = getRandomVinyl();
                  }
 // APlayer 的歌词解析器只认 [mm:ss.xx] / [mm:ss.xxx]，解析不到任何一行会在构造时抛异常，
                // 导致播放器初始化失败（按钮卡住、不自动播放）。这里提前兜底成合法占位歌词。
                if (!v.lrc || !/\[\d{2}:\d{2}\.\d{2,3}\]/.test(v.lrc)) v.lrc = '[00:00.00] 暂无歌词';
                });

                try {
                  if (settings.recordSearch && window.TMSearchHistory) {
                    window.TMSearchHistory.recordSearch(input, filter, type, result.data, page);
                  }
                } catch (e) {}

                var setValue = function setValue(data) {
                  normalizeSong(data);
                  activeSong = data;

                  var songid = String(data.songid == null ? '' : data.songid);
                  var isNeteaseSong = data.type === 'netease' && /^\d+$/.test(songid);
                  // 网易云 128k 有两条来源：传统 outer/url 跳转链，以及 CDN 直链（m701 之类）
                  var legacyUrl = data.url_legacy || (isNeteaseSong ? 'https://music.163.com/song/media/outer/url?id=' + songid + '.mp3' : '');
                  var newUrl = data.url_cdn || (isNeteaseSong ? '' : (data.__url128 || data.url || ''));
                  var url320 = data.url_320 || '';

                  $('#j-link').val(data.link); $('#j-link-btn').attr('href', data.link);
                  $('#j-src').val(newUrl);
                  $('#j-src320').val(url320);
                  $('#j-src-legacy').val(legacyUrl);
                  $('#j-src-new-label').text(isNeteaseSong ? L('track.link128New', '128k 新版直链（CDN）') : L('track.link128', '128k 直链'));
                  sync320Label(data);
                  $('#j-src320-wrapper').toggle(!!url320);
                  $('#j-src-legacy-wrapper').toggle(!!legacyUrl);
                  $('#j-src-wrapper').toggle(!!newUrl || !isNeteaseSong);
                  fitSourceFields();

                  // CDN 直链会过期：选中歌曲后静默换一条新的，播放器/下载都拿得到可用链接
                  if (isNeteaseItem(data)) {
                      getFresh128Url(data).then(function (fresh) {
                          if (activeSong !== data) return;
                          data.__cdn128 = fresh;
                          $('#j-src').val(fresh);
                          fitSourceFields();
                      }).catch(function () {});
                  }

                  $('#j-lrc').val(data.lrc); $('#j-lrc-btn').attr('href', 'data:application/octet-stream;base64,' + btoa(unescape(encodeURIComponent(data.lrc))));
                  $('#j-lrc-btn-icon').attr('class', 'am-icon-download');
                  $('#j-songid').val(data.songid); $('#j-name').val(data.title); $('#j-author').val(data.author);

                  var dlName128 = generateFileName(data, '128'); var dlName320 = generateFileName(data, '320');

                  var bindDownload = function (btnSel, barSel, fetcher, quality) {
                      $(btnSel).off('click').on('click', function (e) {
                          e.preventDefault();
                          $(barSel).val(0).show();
                          var onProgress = function (percent) { $(barSel).val(percent); };
                          Promise.resolve()
                              .then(function () { return fetcher(onProgress); })
                              .then(function (blob) {
                                  return writeMetadata(blob, data, quality);
                              })
                              .then(function (blob) {
                                  saveBlobAsFile(blob, generateFileName(data, quality) + '.mp3');
                                  recordHistory('download', data, { quality: quality });
                                  setTimeout(function () { $(barSel).fadeOut(); }, 1000);
                              })
                              .catch(function () { $(barSel).fadeOut(); });
                      });
                  };

                  // 新版直链（m701 这类 CDN）：链接带日期，过期即 403，点一次现取一次
                  bindDownload('#j-src-btn', '#j-progress-128', function (onProgress) {
                      if (!isNeteaseItem(data)) return fetchBlob(newUrl, onProgress);
                      return getFresh128Url(data).then(function (fresh) {
                          data.__cdn128 = fresh;
                          $('#j-src').val(fresh);
                          return fetchBlob(fresh, onProgress);
                      }).catch(function () { return fetchBlob(newUrl, onProgress); });
                  }, '128');
                  // 传统直链：永不过期，优先走它；拿不到再取 CDN
                  bindDownload('#j-src-legacy-btn', '#j-progress-legacy', function (onProgress) {
                      return fetch128(data, onProgress);
                  }, '128');
                  $('#j-src320-btn').off('click').on('click', function (e) {
                      e.preventDefault();
                      if (!url320) return showToast(L('alert.no320', '暂无 320k 链接'));
                      $('#j-progress-320').val(0).show();
                      fetchBlob(url320, function (percent) { $('#j-progress-320').val(percent); })
                          .then(function (blob) {
                              return writeMetadata(blob, data, '320');
                          })
                          .then(function (blob) {
                              saveBlobAsFile(blob, dlName320 + '.mp3');
                              recordHistory('download', data, { quality: '320' });
                              setTimeout(function () { $('#j-progress-320').fadeOut(); }, 1000);
                          })
                          .catch(function () { $('#j-progress-320').fadeOut(); });
                  });
                  $('#j-lrc-btn').attr('download', data.title + '-' + data.author + '.lrc');
                };

                if (page === 1) {
                  if (player) {
                    try { player.destroy(); } catch (e) {}
                    player = null;
                  }

                  var filtered = filterSongs(result.data);
                  if (!filtered.songs.length && result.data.length) {
                    // 全被过滤掉了，至少留一首，免得用户对着空面板发愣
                    filtered.songs = [result.data[0]];
                  }
                  prepareSongs(filtered.songs);

                  playerList = filtered.songs;
                  $('#ms-empty-state').addClass('ms-hidden');
                  $('.ms-hero').addClass('ms-hidden');
                  stageShowResults();
                  var hiddenTip = hiddenNoticeText(filtered);
                  if (hiddenTip) showToast(hiddenTip);

                  try {
                    player = new APlayer({
                      element: $('#j-player')[0], autoplay: false, narrow: false, showlrc: settings.showLrc ? 1 : 0, mutex: false, mode: 'circulation', preload: 'metadata', volume: settings.volume, theme: (window.MS_ACCENT || '#6f8cff'), music: filtered.songs
                    });
                  } catch (err) {
                    player = null;
                  }
                  if (!player) {
                    // 极端情况下别让整个结果页跟着挂掉
                    showToast(L('alert.playerInitFailed', '播放器初始化失败，仅展示歌曲信息'));
                    setValue(playerList[0]);
                    renderGalleryGrid();
                    return;
                  }

                  // 记住“播放”图标，出错时用于复位按钮
                  var $playBtn = $('#j-player .aplayer-button');
                  playButtonHTML = $playBtn.length ? $playBtn.html() : '';

                  // 每次切歌都会新建 audio 元素，包一层确保错误监听不掉
                  var rawSetMusic = player.setMusic.bind(player);
                  player.setMusic = function(index) { rawSetMusic(index); guardAudio(); };
                  guardAudio();

                  // 事件只在新建播放器时挂一次；旧代码在“载入更多”时重复挂，导致多次抢播
                  player.on('play', function() {
                    var data = playerList[player.playIndex];
                    if (!data) return;
                    try {
                      if (settings.recordPlay && window.TMSearchHistory) {
                        window.TMSearchHistory.recordPlay(data, { query: input, filter: filter, page: page });
                      }
                    } catch (e) {}
                    if (data.pic) {
                      var img = new Image(); img.src = data.pic; img.onerror = function() {
                          var randomCover = getRandomVinyl();
                          $('.aplayer-pic').css('background-image', 'url(' + randomCover + ')');
                      };
                    }
                    document.title = L('title.playing', '正在播放: {title} - {author}').replace('{title}', data.title).replace('{author}', data.author);
                    setValue(data);
                    syncGalleryActive();
                  });
                  player.on('ended', function() { document.title = siteTitle; });

                  // 首曲不可播就自动从第一首可播的开始
                  var startIndex = firstPlayableIndex();
                  if (startIndex > 0) {
                    try { player.setMusic(startIndex); } catch (e) {}
                    syncGalleryActive();
                  }
                  setValue(startIndex > -1 ? playerList[startIndex] : playerList[0]);

                  if (document.documentElement.getAttribute('data-skin') === 'gallery') {
                    $('#j-show').append($more);
                  } else {
                    $('#j-player').append($more);
                  }
                  renderGalleryGrid();
                  syncDeadSongs();

                  if (settings.autoplay) {
                    if (startIndex > -1) {
                      setTimeout(function() { try { player.play(); } catch (e) {} }, 80);
                    } else {
                      showToast(L('alert.noPlayable', '这些结果都没有可播放的音源（可能需要会员或已下架）'));
                    }
                  }

                  $more.on('click', function() { if (isload) return; page++; ajax(input, filter, type, page); });
                } else {
                  var moreFiltered = filterSongs(result.data);
                  if (moreFiltered.songs.length) {
                    prepareSongs(moreFiltered.songs);
                    player.addMusic(moreFiltered.songs); playerList = playerList.concat(moreFiltered.songs);
                  }
                  renderGalleryGrid();
                  syncDeadSongs();
                  var moreTip = hiddenNoticeText(moreFiltered);
                  if (moreTip) showToast(moreTip);
                }

                if (result.data.length < settings.pageSize) $more.hide(); else $more.text(L('list.more', '载入更多')).show();
              } else {
                if (page === 1) { $('#j-input').closest('.am-form-group').find('.am-alert').html(result.error || L('alert.serverDown', '(°ー°〃) 服务器好像罢工了')).show(); }
                else { $more.text(L('list.noMore', '没有了')); setTimeout(function() { if (motionLevel() === 'none') $more.hide(); else $more.slideUp(); }, 1000); }
              }
            },
            error: function error(e, t) {
              if (page === 1) {
                var err = L('alert.requestFail', '(°ー°〃) 出了点小问题，请重试'); if (t === 'timeout') err = L('alert.requestTimeout', '(°ー°〃) 请求超时了，请稍后重试');
                $('#j-input').closest('.am-form-group').find('.am-alert').html(err).show();
              } else { $more.text(L('list.retry', '(°ー°〃) 加载失败了，点击重试')); }
            },
            complete: function complete() {
              isload = false; if (page === 1) { $('#j-input').attr('disabled', false); $('#j-submit').button('reset').removeAttr('disabled');}
            }
          });
        };
        // “显示不可播 / 显示试听”切换后重跑第 1 页，直接复用当前搜索条件
        rerunLastSearch = function() { isload = false; ajax(input, filter, type, 1); };
        ajax(input, filter, type, page);
      }
    }
  });

  $('#j-main input').focus(function() { $(this).select(); });
  $('#j-more').on('click', function() { $(this).hide(); $('#j-quote').removeClass('music-overflow'); });
  $('#j-back').on('click', function() {
    if (player) {
      try { player.destroy(); } catch (e) {}
      player = null;
    }
    playerList = [];
    $('#ms-gallery-grid').empty();
    stageShowSearch(); $('#j-main input').val('');
    $('.ms-hero').removeClass('ms-hidden');
    $('#ms-empty-state').removeClass('ms-hidden');
    document.title = siteTitle; pushState(siteTitle, getUrl());
  });
});