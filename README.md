# 音乐搜索器 / Music Searcher

多站合一音乐搜索方案，基于 [麦葱](https://github.com/maicong/music/releases) 原版二次开发：多用户账号、21 套外观、内置 10 种语言、服务端历史与配置。

A multi-site music search tool forked from [maicong/music](https://github.com/maicong/music/releases): multi-user accounts, 21 skins, 10 built-in languages, server-side history and settings.

---

## 中文

### 说明

支持搜索试听 [网易云音乐](http://music.163.com)、[QQ音乐](http://y.qq.com)、[酷狗音乐](http://www.kugou.com)、[酷我音乐](http://www.kuwo.cn)、[千千音乐](http://music.taihe.com)、[一听音乐](http://www.1ting.com)、[咪咕音乐](http://music.migu.cn)、[荔枝FM](http://www.lizhi.fm)、[蜻蜓FM](http://www.qingting.fm)、[喜马拉雅FM](http://www.ximalaya.com)、[5sing原创](http://5sing.kugou.com/yc)、[5sing翻唱](http://5sing.kugou.com/fc)。

数据来自各站非官方接口，随时可能失效，代码仅供学习参考。

### 运行

```bash
php -S 127.0.0.1:8099 router.php
```

- 入口是 `router.php`：`/store`、`/core`、`/template` 一律 403，`/static/` 只放行白名单扩展名且拒绝“用浏览器直接打开”的请求，`/languages/*.lng` 只放行真实存在的语言文件。
- 登录态存在 Cookie 里，用户信息、配置和历史都在 `store/`：

| 路径 | 内容 |
| --- | --- |
| `store/users.db` | 已注册用户、密码哈希（用户名带索引） |
| `store/<用户名>/favicon.*` | 头像，不上传则随机生成 SVG |
| `store/<用户名>/user-data.db` | 该用户的搜索/播放/下载历史与配置 |
| `store/lyric/<sha256>.lrc` | 全局去重歌词，用户库只存 hash |
| `store/lyric-refs.db` | 歌词引用计数，用于清理死歌词 |

- 退出登录只清除 Cookie 登录态，不删数据；未登录时只能进经典界面或登录页。

### 网易云双通道

- **增强通道（推荐）**：接入 `@neteasecloudmusicapienhanced/api@4.41.1`，可取 320k 极高音质。

```bash
npx @neteasecloudmusicapienhanced/api@4.41.1
```

- **回退通道**：没启动上面的服务也能搜。程序探测 `http://localhost:3000`，不可用时改用 `music.163.com` 公开接口，只能试听/下载 128k，结果页底部会给出提示。

### 多语言

- 语言包在 `languages/*.lng`，纯文本 `key = value`，`#` 为注释；`meta.name` 是语言自称，`meta.html_lang` 写入 `<html lang>`。
- 内置：简体中文、繁體中文、English、日本語、한국어、Español、Français、Deutsch、Русский、Português (BR)。
- 设置里的“语言”可选“跟随系统”，新账号默认按浏览器语言自动选择。
- 加载顺序是「简体中文 → English → 目标语言」，所以只翻了一部分也不会露出空白；缺的条目会回退英文。
- **欢迎提供翻译**：复制 `languages/en-US.lng`，改名成你的语言代码（如 `it-IT.lng`），改掉 `meta.name` / `meta.html_lang` 后提交 PR 即可，不必一次翻完。

### 界面与体验

- 21 套可扩展外观（`appearance/`），每套版式不同；“画廊”外观的搜索结果以封面墙展示。
- 界面动效四档：**无 / 轻量 / 全量（默认）/ 更多**，动效对象是弹窗本体与遮罩，四档差异一眼可辨。
  - 无：所有过渡、悬停、弹窗动画关闭。
  - 轻量：只做 0.13s 淡入，弹窗不位移、不缩放。
  - 全量：弹窗以正中心为原点 0.94 → 1 缩放淡入，0.36s，片断错峰淡入，无位移。
  - 更多：弹窗 0.86 → 1.012 → 1 回弹缩放 + 模糊消散 + 边缘柔光环扩散，0.6s，卡片/侧栏悬停上浮、环境光缓慢流动。
- 设置里可直接切换**主题**（跟随系统 / 亮色 / 暗色），与顶栏按钮、外观弹窗三处状态同步。
- 刻意不用 `backdrop-filter`：Chromium 下 `fixed` 弹窗叠背景模糊会丢掉整块合成（表现为“只画出一条标题栏”），模糊交给遮罩的实色渐变，弹窗本体用实底保证内容一定可见。
- 经典界面（`?classic=1`）同样接入语言包，切换语言后标题、帮助、免责声明、全局设置一起变。
- 新增播放相关设置：有 320k 时用 320k 播放（默认开，链接有时效，失效自动回退 128k）、显示无法播放的歌曲（默认关）、显示试听歌曲（默认关）、试听阈值（默认 30 秒）、显示 320k 同源提示（默认关，开启后 320k 段会标注“与 128k 指向同一文件”）、下载时写入歌曲元数据（默认开）。元数据可逐项勾选，写入项为标题 `TIT2` / 歌手 `TPE1` / 专辑歌手 `TPE2` / 专辑 `TALB` / 年份 `TYER` / 音轨号 `TRCK` / 时长 `TLEN` / 歌词 `USLT` / 来源注释 `COMM` / 编码器 `TSSE` / 音源信息 `TXXX`（音源、歌曲 ID、码率、页面）/ 封面 `APIC`，关掉的项不会写入，关掉封面也不再请求封面代理；转码输出同样写入（mp3 / wav 用 ID3v2.3，opus / flac 用 Vorbis Comment 与内嵌封面）。
- 网易云搜索请求开启 gzip 与连接复用；结果不落盘，`store/` 下只保留 `users.db`、各用户库、共享歌词与 `lyric-refs.db`。
- “新搜索”不再是硬切，改为与新界面一致的平滑过渡。
- 历史弹窗支持在历史里搜索；清空历史时顺带清理引用计数归零的歌词。
- 设置里的“清理死歌词”只遍历 `store/lyric-refs.db`；引用计数与历史增删同事务提交，首次清理会按各用户库里的真实引用重建一次计数，之后不再扫描用户库。
- 下载队列是独立弹窗：顶部总进度（含当前曲名与百分比）、每条任务带封面/单曲进度/失败态，左侧把手可拖拽排序，单曲可切换 128k / 320k，队列严格串行。
- 音源直链区分三段显示：`320k 直链` → `128k 传统直链（music.163.com 的 outer/url 跳转链）` → `128k 新版直链（m701/m801 这类 CDN 直链）`，每段都能单独复制、单独下载。两段 128k 都带时效或跳转：播放与下载优先用永不过期的传统直链，CDN 直链在选中歌曲、点击下载、转码前各现取一次，不会拿搜索时那条过期链接硬用。打开“显示 320k 同源提示”后，若两段指向同一份文件（网易云会把同一份文件挂到多个镜像域名，按去掉域名与日期段后的文件名判定），320k 段会额外标注。320k 链路回到最初的朴素逻辑：接口的 `exhigh` 返回 320k 就用 320k，返回 128k 就当 128k 用，不做预探测、不做码率过滤，也就不会出现“有 320k 却整块不显示”。
- 音源直链区整行铺开：等宽字体、自动换行、高度随内容自适应（最高 168px），并带一键复制，长链接不用再手动框选。
- 弹窗打开与关闭都是中心缩放，不再有白色扫光条；关闭时长跟动效档位联动（无 / 0.12s / 0.24s / 0.38s），退场全程保持居中。
- 每套外观的 `appearance.css` 都带四档背景渲染，不再写死在 `app.css`：无 = 纯色，轻量 = 单层角落柔光，全量 = 双层光晕 + 底部辉光，更多 = 三层模糊光斑缓慢漂移。
- 站点图标换成唱片 + 声波标（`favicon.ico` 含 16–256 共 7 个尺寸，另附 `favicon.png`）；外观数量改为从 `appearance/config` 目录实时统计，不再写死“21”。

### 常见问题

**数据获取失败**：改 `index.php` 的 `MC_PROXY`；把 `core/music.php` 里相关 URL 的 `'proxy' => false` 改为 `true`；调大 `core/music.php` 的 `setTimeout` 与 `static/js/music.js` 的 `timeout`；确认 PHP 有 `curl` 扩展。

**播放器报错**：链接为空多为付费/版权/下架/地区限制，或本地增强服务未启动；链接非空则可能是地区限制或浏览器不支持的编码。

**下载被拦**：浏览器若拦截“多文件下载”，需在地址栏右侧放行；批量下载走串行队列 + `download.php` 代理，避免风控。

### 免责声明

1. 音频文件来自各网站接口，本项目不修改任何音频。
2. 版权归各网站所有，本项目只提供数据查询，不存储、不贩卖音频。
3. 仅供编程学习与技术交流，请勿商用，请支持正版。

### 协议

The MIT License (MIT)

---

## English

### About

Searches and previews music from NetEase Cloud Music, QQ Music, Kugou, Kuwo, Qianqian, 1ting, Migu, Lizhi FM, Qingting FM, Ximalaya, 5sing (originals and covers).

All data comes from unofficial endpoints of those sites, so breakage is expected; the code is for study only.

### Running

```bash
php -S 127.0.0.1:8099 router.php
```

- The entry point is `router.php`: `/store`, `/core` and `/template` return 403, `/static/` only serves whitelisted extensions and rejects direct-navigation requests, `/languages/*.lng` only serves files that really exist.
- The session lives in a cookie; user data, settings and history stay under `store/`:

| Path | Contents |
| --- | --- |
| `store/users.db` | Accounts and password hashes (indexed by username) |
| `store/<username>/favicon.*` | Avatar; a random SVG is generated when none is uploaded |
| `store/<username>/user-data.db` | That user's search/play/download history and settings |
| `store/lyric/<sha256>.lrc` | Globally de-duplicated lyrics; user DBs only store the hash |
| `store/lyric-refs.db` | Lyric reference counters, used to purge unused lyrics |

- Signing out only clears the cookie. Without signing in you get the classic UI or the login page, and no history is written.

### NetEase channels

- **Enhanced (recommended)**: run `npx @neteasecloudmusicapienhanced/api@4.41.1` to get 320k sources.
- **Fallback**: with no local service the app probes `http://localhost:3000` and falls back to the public `music.163.com` endpoints — 128k only, with a notice at the bottom of the results.

### Languages

- Language packs are `languages/*.lng`, plain `key = value`, `#` for comments; `meta.name` is the endonym, `meta.html_lang` feeds `<html lang>`.
- Built in: 简体中文, 繁體中文, English, 日本語, 한국어, Español, Français, Deutsch, Русский, Português (BR).
- “Language” in settings can follow the system; new accounts pick the browser language automatically.
- Loading order is “Simplified Chinese → English → target”, so a partial translation never shows blanks — missing keys fall back to English.
- **Translations are welcome**: copy `languages/en-US.lng`, rename it to your language code (e.g. `it-IT.lng`), change `meta.name` / `meta.html_lang`, open a PR. You do not have to translate everything at once.

### Interface

- 21 extensible skins in `appearance/`, each with its own layout; the “gallery” skin renders results as a cover wall.
- Four motion levels: **none / lite / full (default) / more**; the animation targets the modal box and its overlay, so the levels are visibly different.
  - none: all transitions, hovers and modal animations off.
  - lite: 0.13s fade only; the modal neither moves nor scales.
  - full: modal rises 22px and settles to scale 1 over 0.36s, parts fade in staggered.
  - more: the modal springs 0.86 → 1.012 → 1 with a blur dissolve and a soft edge ring over 0.6s; hover lift on cards and sidebar, slow ambient glow.
- The theme (system / light / dark) can be switched right inside Settings and stays in sync with the top-bar button and the appearance dialog.
- `backdrop-filter` is deliberately avoided: in Chromium a `fixed` modal over a blurred backdrop loses its compositing layer (symptom: only the title bar gets painted). Blur lives on the overlay's solid gradient, and the modal itself uses a solid surface so its content always renders.
- The classic interface (`?classic=1`) is localised too: titles, help, disclaimer and global settings follow the language setting.
- Playback settings: prefer 320k when available (on by default, link is time-limited and falls back to 128k), show unplayable tracks (off), show trial previews (off), trial threshold (30s by default), show the “same file as 128k” hint for 320k links (off), write song metadata on download (on by default). Every field can be toggled individually: title `TIT2`, artist `TPE1`, album artist `TPE2`, album `TALB`, year `TYER`, track `TRCK`, length `TLEN`, lyrics `USLT`, source comment `COMM`, encoder `TSSE`, source info `TXXX` (source, song ID, bitrate, page), cover `APIC`. Disabled fields are skipped, and turning off the cover also skips the cover proxy request. Transcoded output is tagged too (ID3v2.3 for mp3 / wav, Vorbis comments plus embedded cover for opus / flac).
- NetEase search requests use gzip and connection reuse; results are not cached on disk, so `store/` only holds `users.db`, per-user databases, shared lyrics and `lyric-refs.db`.
- “New search” now transitions smoothly instead of hard-switching.
- The history dialog supports searching inside history; clearing history also purges lyrics whose refcount hit zero.
- “Clean unused lyrics” walks `store/lyric-refs.db` only; refcounts are committed in the same transaction as history inserts and deletes, and the first clean rebuilds them once from the real references found in each user database.
- The download queue is its own dialog: an overall progress bar (current track + percentage) on top, one row per track with cover, per-track progress and error state, drag handle to reorder, a 128k / 320k switch per track, and a strictly serial runner.
- Source links are shown in three sections: `320k direct link` → `128k classic link (music.163.com outer/url redirect)` → `128k new link (CDN hosts such as m701/m801)`. Each section has its own copy and download action. Both 128k links are short-lived or redirected: playback and downloads prefer the permanent classic link, while the CDN link is re-fetched when a track is selected, when a download starts and before transcoding, so an expired URL from the search response is never reused. With the “same file as 128k” hint enabled, the 320k section also notes when both point at the same file (NetEase mirrors one file across several hosts, so files are compared by the trailing filename after dropping the host and date segment). The 320k path is back to the original plain logic: whatever `exhigh` returns is used as-is (320k when the source has it, 128k otherwise) — no pre-flight probe, no bitrate filtering, so a song that does have 320k can never lose its section.
- Source links are full-width rows: monospace, wrapped, auto-growing up to 168px, with a one-click copy button.
- Both opening and closing are centre-anchored scale animations with no white sweep bar; closing time follows the motion level (none / 0.12s / 0.24s / 0.38s) and stays centred all the way out.
- Every skin's `appearance.css` now carries its own four-tier background rendering instead of hardcoding it in `app.css`: none = flat colour, lite = single corner glow, full = two glows plus a bottom bloom, more = three blurred blobs drifting slowly.
- The site icon is a new vinyl + waveform mark (`favicon.ico` ships 7 sizes from 16 to 256, plus `favicon.png`); the skin count is read live from `appearance/config` instead of a hardcoded “21”.

### FAQ

**Fetch failures**: edit `MC_PROXY` in `index.php`, switch the relevant `'proxy' => false` to `true` in `core/music.php`, raise `setTimeout` there and `timeout` in `static/js/music.js`, and make sure PHP has the `curl` extension.

**Player errors**: an empty URL usually means paywall, takedown, region lock or a missing local enhanced service; a non-empty URL that fails is usually region lock or an unsupported codec.

**Blocked downloads**: allow “multiple downloads” in the browser. Batches run through a serial queue and the `download.php` proxy to avoid rate limits.

### Disclaimer

1. Audio files come from third-party endpoints; nothing is modified here.
2. Copyright belongs to the original sites. This project only queries data and never stores or sells audio.
3. For study and technical exchange only. Support the artists.

### License

The MIT License (MIT)