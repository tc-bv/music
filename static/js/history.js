/**
 * 搜索 / 播放 / 下载历史。
 *
 * 记录的是“可重建地址” —— 歌曲页面 link，而不是 url / url_320 直链。
 * 网易云 320k 直链有时效性，这里永远不存它。
 */
(function () {
  'use strict';

  var API = 'history.php';
  var currentKind = 'search';
  var currentQuery = '';
  var currentOffset = 0;
  var limit = 40;
  var loading = false;
  var loadToken = 0;
  var enabled = !!(window.MS_BOOTSTRAP && window.MS_BOOTSTRAP.user);

  var KIND_LABELS = {
    search: '搜索',
    query: '关键词',
    play: '播放',
    download: '下载',
    all: '全部'
  };

  function $(id) {
    return document.getElementById(id);
  }

  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function request(action, options) {
    options = options || {};
    var url = API + '?action=' + encodeURIComponent(action);
    if (options.query) {
      Object.keys(options.query).forEach(function (key) {
        url += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(options.query[key]);
      });
    }
    var init = { method: options.method || 'GET', credentials: 'same-origin' };
    if (init.method === 'POST') {
      init.headers = { 'Content-Type': 'application/json' };
      init.body = JSON.stringify(options.body || {});
    }
    return fetch(url, init).then(function (res) {
      return res.json().catch(function () {
        throw new Error('历史接口返回异常');
      }).then(function (json) {
        if (!res.ok || !json.ok) {
          throw new Error(json && json.error ? json.error : '历史接口请求失败');
        }
        return json;
      });
    });
  }

  function normalize(item, extra) {
    item = item || {};
    extra = extra || {};
    return {
      kind: extra.kind,
      query: extra.query || '',
      filter: extra.filter || '',
      page: extra.page || 0,
      source: item.type || item.source || '',
      songid: item.songid || item.id || '',
      title: item.title || item.name || '',
      artist: item.author || item.artist || '',
      lyrics: item.lrc || item.lyrics || '',
      cover: item.pic || item.cover || '',
      // 只提交页面地址 link；服务端仍会再次过滤直链。
      link: item.link || '',
      quality: extra.quality || ''
    };
  }

  function postRecords(rows) {
    if (!enabled || !rows || !rows.length) return Promise.resolve();
    return request('record', { method: 'POST', body: { records: rows } })
      .then(function (json) {
        if (json.stats) updateStats(json.stats);
        return json;
      })
      .catch(function (err) {
        if (window.console) console.warn('[history]', err.message);
      });
  }

  var api = {
    enabled: enabled,
    recordSearch: function (query, filter, type, items, page) {
      var rows = (items || []).map(function (item) {
        return normalize(item, { kind: 'search', query: query, filter: filter, page: page || 1 });
      });
      return postRecords(rows);
    },
    recordSearchQuery: function (query, filter, type, page) {
      if (!enabled || !query) return Promise.resolve();
      return request('query', {
        method: 'POST',
        body: { query: query, filter: filter || '', type: type || '', page: page || 1 }
      }).then(function (json) {
        if (json.stats) updateStats(json.stats);
        return json;
      }).catch(function (err) {
        if (window.console) console.warn('[history]', err.message);
      });
    },
    recordPlay: function (item, context) {
      context = context || {};
      return postRecords([normalize(item, {
        kind: 'play',
        query: context.query || '',
        filter: context.filter || '',
        page: context.page || 0
      })]);
    },
    recordDownload: function (item, quality) {
      return postRecords([normalize(item, { kind: 'download', quality: quality || '' })]);
    },
    record: function (kind, item, extra) {
      extra = extra || {};
      extra.kind = kind;
      return postRecords([normalize(item, extra)]);
    },
    open: openHistory,
    cleanLyrics: function () {
      if (!enabled) return Promise.reject(new Error('请先登录'));
      return request('clean-lyrics', { method: 'POST', body: {} }).then(function (json) {
        return json.data || {};
      });
    },
    refreshStats: function () {
      if (!enabled) return Promise.resolve(null);
      return request('stats').then(function (json) {
        updateStats(json.data);
        return json.data;
      }).catch(function () {});
    }
  };

  window.TMSearchHistory = api;

  function updateStats(stats) {
    if (!stats) return;
    var count = $('ms-history-count');
    if (count) count.textContent = String(stats.all || 0);
    ['search', 'query', 'play', 'download', 'all'].forEach(function (kind) {
      var el = document.querySelector('[data-history-count="' + kind + '"]');
      if (el) el.textContent = String(stats[kind] || 0);
    });
  }

  function formatTime(ts) {
    var d = new Date((Number(ts) || 0) * 1000);
    if (!d || isNaN(d.getTime())) return '';
    function pad(n) { return n < 10 ? '0' + n : String(n); }
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
      ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  function renderRows(rows, append) {
    var list = $('ms-history-list');
    if (!list) return;
    if (!rows || !rows.length) {
      if (append) return;
      list.innerHTML = '<div class="ms-history-empty">这里还没有记录。<br><span>搜索、播放或下载后会自动写入。</span></div>';
      return;
    }

    var html = rows.map(function (row) {
      if (row.kind === 'query') {
        var qText = String(row.query || '').trim() || '（空关键词）';
        var qSource = row.source_name || row.source || '';
        return '<article class="ms-history-row ms-history-row--query" data-history-id="' + esc(row.id) + '" data-history-kind="query">' +
          '<div class="ms-history-query-mark">⌕</div>' +
          '<div class="ms-history-main">' +
            '<div class="ms-history-title">“' + esc(qText) + '”</div>' +
            '<div class="ms-history-sub">搜索关键词' + (qSource ? ' · ' + esc(qSource) : '') + '</div>' +
            '<div class="ms-history-meta">' + formatTime(row.created_at) +
              ' <span class="ms-history-badge ms-history-badge--kind">关键词</span>' +
            '</div>' +
          '</div>' +
        '</article>';
      }

      var cover = row.cover ? '<img class="ms-history-cover" src="' + esc(row.cover) + '" alt="" loading="lazy">' : '<div class="ms-history-cover ms-history-cover--empty">♪</div>';
      var address = row.address
        ? '<a class="ms-history-link" href="' + esc(row.address) + '" target="_blank" rel="noopener noreferrer">打开歌曲页</a>'
        : '<span class="ms-history-link ms-history-link--off">无页面地址</span>';
      var lyricButton = row.has_lyrics
        ? '<button type="button" class="ms-history-detail-btn" data-history-detail="' + esc(row.id) + '">歌词</button>'
        : '';
      var queryLine = row.kind === 'search'
        ? '<div class="ms-history-query">搜索关键词：<b>' + (row.query ? '“' + esc(row.query) + '”' : '未记录') + '</b></div>'
        : '';
      return '<article class="ms-history-row" data-history-id="' + esc(row.id) + '" data-history-kind="' + esc(row.kind) + '">' +
        cover +
        '<div class="ms-history-main">' +
          '<div class="ms-history-title">' + esc(row.title) + '</div>' +
          '<div class="ms-history-sub">' + esc(row.artist || '未知歌手') +
            ' <span class="ms-history-dot">·</span> ' + esc(row.source_name || row.source || '未知来源') +
          '</div>' +
          queryLine +
          '<div class="ms-history-meta">' + formatTime(row.created_at) +
            (row.quality ? ' <span class="ms-history-badge">' + esc(row.quality) + '</span>' : '') +
            ' <span class="ms-history-badge ms-history-badge--kind">' + esc(KIND_LABELS[row.kind] || row.kind) + '</span>' +
          '</div>' +
        '</div>' +
        '<div class="ms-history-actions">' + lyricButton + address + '</div>' +
        '<div class="ms-history-lyrics" hidden></div>' +
      '</article>';
    }).join('');

    if (append) {
      list.insertAdjacentHTML('beforeend', html);
    } else {
      list.innerHTML = html;
    }
  }

  function setMoreVisible(visible) {
    var more = $('ms-history-more');
    if (more) more.hidden = !visible;
  }

  function updateMeta(loaded, stats) {
    var meta = $('ms-history-meta');
    if (!meta) return;
    var parts = ['按时间倒序'];
    if (currentQuery) parts.push('搜索“' + currentQuery + '”');
    if (!currentQuery && stats && typeof stats[currentKind] !== 'undefined') {
      parts.push('共 ' + stats[currentKind] + ' 条');
    }
    parts.push('已加载 ' + loaded + ' 条');
    meta.textContent = parts.join(' · ');
  }

  function load(append) {
    var token = ++loadToken;
    loading = true;
    var list = $('ms-history-list');
    if (list && !append) list.innerHTML = '<div class="ms-history-empty">读取中…</div>';
    request('list', {
      query: { kind: currentKind, q: currentQuery, limit: limit, offset: currentOffset }
    }).then(function (json) {
      if (token !== loadToken) return;
      var rows = json.data || [];
      renderRows(rows, !!append);
      currentOffset += rows.length;
      updateStats(json.stats);
      updateMeta(currentOffset, json.stats);
      setMoreVisible(rows.length >= limit);
    }).catch(function (err) {
      if (token !== loadToken) return;
      if (append) {
        if (window.MSNotify) window.MSNotify(err.message || '加载更多失败', 'error');
      } else if (list) {
        list.innerHTML = '<div class="ms-history-empty">' + esc(err.message || '读取失败') + '</div>';
      }
      setMoreVisible(false);
    }).then(function () {
      if (token === loadToken) loading = false;
    });
  }

  function setKind(kind) {
    currentKind = kind;
    currentOffset = 0;
    document.querySelectorAll('[data-history-kind]').forEach(function (el) {
      el.classList.toggle('is-active', el.getAttribute('data-history-kind') === kind);
    });
    load();
  }

  function openHistory() {
    var modal = $('ms-history-modal');
    var overlay = $('j-modal-overlay');
    if (modal) { modal.classList.remove('ms-closing'); modal.classList.add('show'); }
    if (overlay) { overlay.classList.remove('ms-closing'); overlay.classList.add('show'); }
    document.body.classList.add('ms-modal-open');
    setKind(currentKind || 'search');
  }

  function closeHistory() {
    var modal = $('ms-history-modal');
    var dur = window.MSModalFx ? MSModalFx.duration() : 200;
    if (modal) {
      if (window.MSModalFx) MSModalFx.hide(modal); else modal.classList.remove('show');
    }
    setTimeout(function () {
      if (document.querySelector('.custom-modal.show:not(.ms-closing)')) return;
      var overlay = $('j-modal-overlay');
      if (overlay) {
        if (window.MSModalFx) MSModalFx.hide(overlay); else overlay.classList.remove('show');
      }
      document.body.classList.remove('ms-modal-open');
    }, dur);
  }

  function showDetail(id, rowEl) {
    var box = rowEl.querySelector('.ms-history-lyrics');
    if (!box) return;
    if (!box.hidden) {
      box.hidden = true;
      return;
    }
    box.hidden = false;
    box.textContent = '读取歌词…';
    var kind = rowEl.getAttribute('data-history-kind') || '';
    request('detail', { query: { id: id, kind: kind } }).then(function (json) {
      var row = json.data || {};
      box.textContent = row.lyrics || '这条记录没有歌词正文。';
    }).catch(function (err) {
      box.textContent = err.message || '读取失败';
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var openBtn = $('ms-history-open');
    if (openBtn) openBtn.addEventListener('click', openHistory);
    var closeBtn = $('ms-history-close');
    if (closeBtn) closeBtn.addEventListener('click', closeHistory);
    var overlay = $('j-modal-overlay');
    if (overlay) overlay.addEventListener('click', closeHistory);

    document.querySelectorAll('[data-history-kind]').forEach(function (el) {
      el.addEventListener('click', function () {
        setKind(el.getAttribute('data-history-kind'));
      });
    });

    var search = $('ms-history-search');
    var timer = null;
    if (search) {
      search.addEventListener('input', function () {
        currentQuery = search.value.trim();
        currentOffset = 0;
        clearTimeout(timer);
        timer = setTimeout(function () { load(false); }, 220);
      });
      search.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          currentQuery = search.value.trim();
          currentOffset = 0;
          load(false);
        }
      });
    }

    var moreBtn = $('ms-history-more');
    if (moreBtn) {
      moreBtn.addEventListener('click', function () {
        load(true);
      });
    }

    var clearBtn = $('ms-history-clear');
    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        var message = '确定清空“' + (KIND_LABELS[currentKind] || currentKind) + '”历史？此操作不可撤销。';
        var run = function () {
          clearBtn.disabled = true;
          request('clear', { method: 'POST', body: { kind: currentKind } })
            .then(function (json) {
              updateStats(json.stats);
              currentOffset = 0;
              load(false);
            })
            .catch(function (err) {
              if (window.MSNotify) window.MSNotify(err.message || '清空失败', 'error');
            })
            .then(function () { clearBtn.disabled = false; });
        };
        if (window.MSDialog && window.MSDialog.confirm) window.MSDialog.confirm(message, run);
        else run();
      });
    }

    var clearAll = $('ms-history-clear-all');
    if (clearAll) {
      clearAll.addEventListener('click', function () {
        var run = function () {
          clearAll.disabled = true;
          request('clear', { method: 'POST', body: { kind: 'all' } })
            .then(function (json) {
              updateStats(json.stats);
              currentOffset = 0;
              load(false);
            })
            .catch(function (err) {
              if (window.MSNotify) window.MSNotify(err.message || '清空失败', 'error');
            })
            .then(function () { clearAll.disabled = false; });
        };
        if (window.MSDialog && window.MSDialog.confirm) {
          window.MSDialog.confirm('确定清空全部历史？此操作不可撤销。', run);
        } else {
          run();
        }
      });
    }

    var list = $('ms-history-list');
    if (list) {
      list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-history-detail]');
        if (btn) {
          e.preventDefault();
          showDetail(btn.getAttribute('data-history-detail'), btn.closest('.ms-history-row'));
        }
      });
    }

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeHistory();
    });

    api.refreshStats();
  });
})();
