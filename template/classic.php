<?php
/**
 *
 * 音乐搜索器 - 模版文件
 *
 * @author  MaiCong <i@maicong.me>
 * @link    https://github.com/maicong/music
 * @since   1.5.10
 *
 */

if (!defined('MC_CORE')) {
    header("Location: /");
    exit();
}
if (!defined('MC_AUTH_OK') && !defined('MC_GUEST_OK')) {
    header("Location: ../");
    exit();
}

$ms_auth = isset($ms_auth) ? $ms_auth : new \auth\Auth();
$ms_user = $ms_auth->user();
$ms_guest = !$ms_auth->check();
$ms_config = $ms_guest
    ? \auth\Auth::configDefaults()
    : $ms_auth->configAll();
$ms_theme_mode = isset($ms_config['ms_theme']) ? (string) $ms_config['ms_theme'] : 'auto';
$ms_motion = isset($ms_config['mc_motion']) ? (string) $ms_config['mc_motion'] : 'full';
if (!in_array($ms_motion, array('more', 'full', 'lite', 'none'), true)) {
    $ms_motion = 'full';
}
?><!DOCTYPE html>
<html data-motion="<?php echo $ms_motion; ?>">
<head>
    <meta charset="UTF-8">
    <title><?php echo ms_t('app.title'); ?> · Music Searcher</title>
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta http-equiv="Cache-Control" content="no-transform">
    <meta http-equiv="Cache-Control" content="no-siteapp">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
    <meta name="keywords" content="音乐搜索,音乐搜索器,音乐试听,音乐在线听,网易云音乐,QQ音乐,酷狗音乐,酷我音乐,虾米音乐、百度音乐、一听音乐、咪咕音乐、荔枝FM、蜻蜓FM、喜马拉雅FM、全民K歌、5sing原创翻唱音乐">
    <meta name="description" content="麦葱特制多站合一音乐搜索解决方案，可搜索试听网易云音乐、QQ音乐、酷狗音乐、酷我音乐、虾米音乐、百度音乐、一听音乐、咪咕音乐、荔枝FM、蜻蜓FM、喜马拉雅FM、全民K歌、5sing原创翻唱音乐。">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="apple-mobile-web-app-title" content="音乐搜索器">
    <meta name="application-name" content="音乐搜索器">
    <meta name="format-detection" content="telephone=no">
    <link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" href="favicon.png" sizes="256x256">
    <link rel="preload" href="static/fonts/fontawesome-webfont.woff?v=4.3.0" as="font" type="font/woff" crossorigin>
    <link rel="apple-touch-icon" href="static/img/apple-touch-icon.png">
    <link rel="stylesheet" href="static/css/amazeui.min.css?v=2.7.0">
    <link rel="stylesheet" href="static/css/style.css?v<?php echo MC_VERSION; ?>">
    <style>
        /* 顶部 Toast 提示 */
        .toast-msg {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0, 0, 0, 0.8);
            color: #fff;
            padding: 10px 20px;
            border-radius: 5px;
            z-index: 10000;
            display: none;
            font-size: 14px;
        }

        /* 弹窗遮罩 */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9998;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.25s ease-out;
        }
        .modal-overlay.show {
            opacity: 1;
            pointer-events: auto;
        }

        /* 通用弹窗样式 */
        .custom-modal {
            position: fixed;
            inset: 0;
            margin: auto;
            width: 80%;
            height: 95%;
            max-width: 600px;
            max-height: 800px;
            background: #fff;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            border-radius: 8px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            opacity: 0;
            pointer-events: none;
            transform: scale(0.95);
            transition: all 0.25s ease-out;
        }
        .custom-modal.show {
            opacity: 1;
            pointer-events: auto;
            transform: scale(1);
        }
        .custom-modal-header {
            padding: 15px 20px;
            background: #0e90d2;
            color: #fff;
            border-radius: 8px 8px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: bold;
            font-size: 16px;
        }
        .custom-modal-header .close-btn {
            cursor: pointer;
            font-size: 20px;
            line-height: 1;
        }
        .custom-modal-body {
            padding: 20px;
            overflow-y: auto;
            flex: 1;
        }
        .custom-modal-footer {
            padding: 15px 20px;
            border-top: 1px solid #eee;
            background: #fafafa;
            border-radius: 0 0 8px 8px;
        }

        /* 悬浮球组 */
        .fab-group {
            position: fixed;
            top: 50px;
            right: 30px;
            display: flex;
            flex-direction: column;
            gap: 15px;
            /* 与弹窗同层、晚于遮罩绘制：面板打开时这两个按钮仍然可点，用来直接切换 */
            z-index: 9999;
        }
        .download-fab {
            width: 50px;
            height: 50px;
            background: #0e90d2;
            color: #fff;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            cursor: pointer;
            position: relative;
            transition: transform 0.2s;
        }
        .download-fab:hover {
            transform: scale(1.1);
        }
        .download-fab.settings {
            background: #555;
        }
        .download-fab .badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #dd514c;
            color: #fff;
            font-size: 12px;
            padding: 2px 6px;
            border-radius: 10px;
            display: none;
        }

        .download-list {
            list-style: none;
            padding: 0;
            margin: 0 0 10px 0;
        }
        .download-list li {
            padding: 10px 0;
            border-bottom: 1px dashed #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
        }
        .download-list li:last-child {
            border-bottom: none;
        }
        .download-list li .info {
            flex: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .download-list li .actions a {
            margin-left: 15px;
            color: #f37b1d;
            cursor: pointer;
        }

        /* 极简进度条原生样式优化 */
        progress {
            -webkit-appearance: none;
            appearance: none;
            border: none;
            border-radius: 3px;
            background: #eee;
        }
        progress::-webkit-progress-bar {
            background: #eee;
            border-radius: 3px;
        }
        progress::-webkit-progress-value {
            background: #0e90d2;
            border-radius: 3px;
        }

        .action-row {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: nowrap;
        }
        .action-row .am-btn {
            height: 38px;
            line-height: 24px;
            display: flex;
            align-items: center;
            margin: 0;
            flex-shrink: 0;
        }
        
        details > summary {
            list-style: none;
            cursor: pointer;
            display: inline-block;
            padding: 5px 10px;
            background: #e8f4ff;
            color: #0e90d2;
            border-radius: 3px;
            font-size: 13px;
        }
        details > summary::-webkit-details-marker {
            display: none;
        }

        /* 设置表单美化 */
        .settings-form-group {
            margin-bottom: 15px;
        }
        .settings-form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            font-size: 13px;
            color: #333;
        }

        /* 游客经典界面：不显示列表入口与设置入口，也不写历史 */
        .ms-classic-guest #j-fab,
        .ms-classic-guest #j-settings-fab,
        .ms-classic-guest #j-add-to-list {
            display: none !important;
        }
        .ms-classic-guest .ms-guest-note {
            color: #999;
            font-size: 12px;
        }
    </style>
</head>
<body class="<?php echo $ms_guest ? 'ms-classic-guest' : ''; ?>">

    
    <div class="toast-msg" id="j-toast"></div>

    <section class="am-g about">
        <div class="am-container am-margin-vertical-xl">
            <header class="am-padding-vertical">
                <h2 class="about-title about-color"><?php echo ms_t('app.title'); ?></h2>
                <p class="am-text-center"><?php echo ms_t('app.tagline'); ?></p>
                <p class="am-text-center" style="font-size:12px;color:#999;">
                    <?php if ($ms_guest): ?>
                        <?php echo ms_t('classic.guest'); ?> · <a href="./?login=1"><?php echo ms_t('classic.login'); ?></a>
                        <span class="ms-guest-note"><?php echo ms_t('classic.guestNote'); ?></span>
                    <?php else: ?>
                        <?php echo ms_t('classic.currentUser'); ?><?php echo htmlspecialchars($ms_user ? (string) $ms_user['username'] : '', ENT_QUOTES, 'UTF-8'); ?>
                        · <a href="./"><?php echo ms_t('classic.toNew'); ?></a>
                    <?php endif; ?>
                </p>
            </header>
            <hr>
            <div class="am-u-lg-12 am-padding-vertical">
                <form id="j-validator" class="am-form am-margin-bottom-lg" method="post" novalidate>
                    <div class="am-u-md-12 am-u-sm-centered">
                        <ul id="j-nav" class="am-nav am-nav-pills am-nav-justify am-margin-bottom music-tabs">
                            <li class="am-active" data-filter="name"><a><?php echo ms_t('classic.musicName'); ?></a></li>
                            <li data-filter="id"><a><?php echo ms_t('classic.musicId'); ?></a></li>
                            <li data-filter="url"><a><?php echo ms_t('classic.musicUrl'); ?></a></li>
                        </ul>
                        <div class="am-form-group">
                            <input id="j-input" data-filter="name" class="am-form-field am-input-lg am-text-center am-radius" placeholder="<?php echo ms_t('placeholder.name'); ?>" data-am-loading="{loadingText: ' '}" pattern="^.+$" required>
                            <div class="am-alert am-alert-danger am-animation-shake"></div>
                        </div>
                        <div id="j-type" class="am-form-group am-text-center music-type">
                        <?php foreach ($music_type_list as $key => $val) { ?>
                            <label class="am-radio-inline">
                                <input type="radio" name="music_type" value="<?php echo $key; ?>" data-am-ucheck<?php if ($key === 'netease') echo ' checked'; ?>>
                                <?php echo $val; ?>
                            </label>
                            <?php if ($key === 'migu') echo '<br />'; ?>
                        <?php } ?>
                        </div>
                        <button id="j-submit" type="submit" class="am-btn am-btn-primary am-btn-lg am-btn-block am-radius" data-am-loading="{spinner: 'cog', loadingText: '<?php echo ms_t('classic.searching'); ?>', resetText: 'Get &#x221A;'}">Get &#x221A;</button>
                    </div>
                </form>
                
                <form id="j-main" class="am-form am-u-md-12 am-u-sm-centered music-main">
                    <a type="button" id="j-back" class="am-btn am-btn-success am-btn-lg am-btn-block am-radius am-margin-bottom-lg"><?php echo ms_t('classic.back'); ?> <i class="am-icon-reply am-icon-fw"></i></a>
                    
                    <div class="am-g am-margin-bottom-sm">
                        <div class="am-u-lg-12">
                            <div class="am-input-group am-input-group-sm am-margin-bottom-sm" data-am-popover="{content: '<?php echo ms_t('classic.musicUrl'); ?>', trigger: 'hover'}">
                                <span class="am-input-group-label"><i class="am-icon-link am-icon-fw"></i></span>
                                <input id="j-link" class="am-form-field" readonly>
                                <span class="am-input-group-btn">
                                    <a id="j-link-btn" class="am-btn am-btn-default" target="_blank"><i class="am-icon-external-link"></i></a>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="am-g am-margin-bottom-sm">
                        <div class="am-u-lg-6" id="j-src320-wrapper" style="display:none;">
                            <div class="am-input-group am-input-group-sm am-margin-bottom-sm" data-am-popover="{content: '<?php echo ms_t('track.link320'); ?>', trigger: 'hover'}">
                                <span class="am-input-group-label"><i class="am-icon-music am-icon-fw"></i></span>
                                <input id="j-src320" class="am-form-field" readonly>
                                <span class="am-input-group-btn">
                                    <a id="j-src320-btn" class="am-btn am-btn-default" href="javascript:;"><i id="j-src320-btn-icon" class="am-icon-download"></i></a>
                                </span>
                            </div>
                            <progress id="j-progress-320" value="0" max="100" style="width: 100%; height: 6px; display: none; margin-bottom: 10px;"></progress>
                        </div>
                        
                        <div class="am-u-lg-6">
                            <div class="am-input-group am-input-group-sm am-margin-bottom-sm" data-am-popover="{content: '<?php echo ms_t('track.link128'); ?>', trigger: 'hover'}">
                                <span class="am-input-group-label"><i class="am-icon-music am-icon-fw"></i></span>
                                <input id="j-src" class="am-form-field" readonly>
                                <span class="am-input-group-btn">
                                    <a id="j-src-btn" class="am-btn am-btn-default" href="javascript:;"><i id="j-src-btn-icon" class="am-icon-download"></i></a>
                                </span>
                            </div>
                            <progress id="j-progress-128" value="0" max="100" style="width: 100%; height: 6px; display: none; margin-bottom: 10px;"></progress>
                        </div>
                    </div>

                    <details class="am-margin-bottom-sm">
                        <summary><i class="am-icon-list"></i> <?php echo ms_t('classic.showInfo'); ?></summary>
                        <div class="am-margin-top-sm">
                            <div class="am-g">
                                <div class="am-u-lg-6">
                                    <div class="am-input-group am-input-group-sm am-margin-bottom-sm">
                                        <span class="am-input-group-label"><i class="am-icon-list-ol am-icon-fw"></i></span>
                                        <input id="j-songid" class="am-form-field" readonly>
                                        <span class="am-input-group-btn"><button class="am-btn am-btn-default j-copy-btn" data-clipboard-target="#j-songid" title="<?php echo ms_t('track.copy'); ?>"><i class="am-icon-copy"></i></button></span>
                                    </div>
                                </div>
                                <div class="am-u-lg-6">
                                    <div class="am-input-group am-input-group-sm am-margin-bottom-sm">
                                        <span class="am-input-group-label"><i class="am-icon-file-text-o am-icon-fw"></i></span>
                                        <input id="j-lrc" class="am-form-field" readonly>
                                        <span class="am-input-group-btn">
                                            <a id="j-lrc-btn" class="am-btn am-btn-default" target="_blank"><i id="j-lrc-btn-icon" class="am-icon-download"></i></a>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="am-g">
                                <div class="am-u-lg-6">
                                    <div class="am-input-group am-input-group-sm am-margin-bottom-sm">
                                        <span class="am-input-group-label"><i class="am-icon-tag am-icon-fw"></i></span>
                                        <input id="j-name" class="am-form-field" readonly>
                                        <span class="am-input-group-btn"><button class="am-btn am-btn-default j-copy-btn" data-clipboard-target="#j-name" title="<?php echo ms_t('track.copy'); ?>"><i class="am-icon-copy"></i></button></span>
                                    </div>
                                </div>
                                <div class="am-u-lg-6">
                                    <div class="am-input-group am-input-group-sm am-margin-bottom-sm">
                                        <span class="am-input-group-label"><i class="am-icon-user am-icon-fw"></i></span>
                                        <input id="j-author" class="am-form-field" readonly>
                                        <span class="am-input-group-btn"><button class="am-btn am-btn-default j-copy-btn" data-clipboard-target="#j-author" title="<?php echo ms_t('track.copy'); ?>"><i class="am-icon-copy"></i></button></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="action-row">
                        <button type="button" class="am-btn am-btn-primary am-btn-sm am-radius" id="j-transcode-btn">
                            <i class="am-icon-cogs"></i> <?php echo ms_t('track.transcode'); ?>
                        </button>
                        <button type="button" class="am-btn am-btn-warning am-btn-sm am-radius" id="j-add-to-list">
                            <i class="am-icon-plus"></i> <?php echo ms_t('track.addList'); ?>
                        </button>
                    </div>
                    
                    <div id="j-single-progress" style="display: none; margin-top: -10px; margin-bottom: 20px; width: 100%;">
                        <div style="font-size: 12px; color: #666; margin-bottom: 3px;" id="j-pull-text"><?php echo ms_t('track.pullText'); ?> <span id="j-pull-percent">0%</span></div>
                        <progress id="j-pull-bar" value="0" max="100" style="width: 100%; height: 6px; margin-bottom: 10px;"></progress>
                        
                        <div style="font-size: 12px; color: #666; margin-bottom: 3px;" id="j-trans-text"><?php echo ms_t('track.transText'); ?> <span id="j-trans-percent">0%</span></div>
                        <progress id="j-trans-bar" value="0" max="100" style="width: 100%; height: 6px;"></progress>
                    </div>

                    <div id="j-show" class="am-margin-vertical">
                        <div id="j-player" class="aplayer"></div>
                    </div>
                </form>

                <div class="am-u-md-12 am-u-sm-centered am-margin-vertical music-tips">
                    <h4><?php echo ms_t('help.title'); ?></h4>
                    <p><?php echo ms_t('classic.helpTip'); ?></p>
                    <ul>
                        <li><?php echo ms_t('classic.helpPipe'); ?></li>
                    </ul>
                    <blockquote id="j-quote" class="music-overflow">
                        <p><span><?php echo ms_t('site.netease'); ?>:</span><u>https://music.163.com/#/song?id=<b>25906124</b></u></p>
                        <p><span>ＱＱ：</span><u>https://y.qq.com/n/yqq/song/<b>002B2EAA3brD5b</b>.html</u></p>
                        <p><span><?php echo ms_t('site.kugou'); ?>:</span><u>http://www.kugou.com/song/#hash=<b>08228af3cb404e8a4e7e9871bf543ff6</b></u></p>
                        <p><span><?php echo ms_t('site.kuwo'); ?>:</span><u>https://www.kuwo.cn/play_detail/<b>175264544</b>/</u></p>
                        <p><span><?php echo ms_t('site.baidu'); ?>:</span><u>https://music.taihe.com/song/<b>266069</b></u></p>
                        <p><span><?php echo ms_t('site.1ting'); ?>:</span><u>https://www.1ting.com/player/b6/player_<b>357838</b>.html</u></p>
                        <p><span><?php echo ms_t('site.migu'); ?>:</span><u>https://music.migu.cn/v3/music/song/<b>477803</b></u></p>
                        <p><span><?php echo ms_t('site.lizhi'); ?>:</span><u>https://www.lizhi.fm/1947925/<b>2498707770886461446</b></u></p>
                        <p><span><?php echo ms_t('site.qingting'); ?>:</span><u>https://www.qingting.fm/channels/<b>158696</b>/programs/<b>5266259</b></u></p>
                        <p><span><?php echo ms_t('site.ximalaya'); ?>:</span><u>https://www.ximalaya.com/51701370/sound/<b>24755731</b></u></p>
                        <p><span><?php echo ms_t('site.5singyc'); ?>:</span><u>http://5sing.kugou.com/yc/<b>3082899</b>.html</u></p>
                        <p><span><?php echo ms_t('site.5singfc'); ?>:</span><u>http://5sing.kugou.com/fc/<b>14369766</b>.html</u></p>
                        <p><span><?php echo ms_t('site.kg'); ?>:</span><?php echo ms_t('classic.kgNote'); ?></p>
                    </blockquote>
                    <div id="j-more" class="music-more"><?php echo ms_t('help.more'); ?></div>
                </div>
            </div>
        </div>
    </section>
    <footer class="footer">
        <p class="am-text-sm">v<?php echo MC_VERSION; ?>&nbsp;&copy;&nbsp;<?php echo date('Y'); ?>&nbsp;<a href="javascript:void(0)" data-am-modal="{target: '#copr-info'}"><?php echo ms_t('nav.disclaimer'); ?></a></p>
    </footer>

    <!-- 悬浮球组 -->
    <div class="fab-group">
        <div class="download-fab" id="j-fab">
            <i class="am-icon-download am-icon-lg"></i>
            <span class="badge" id="j-fab-badge">0</span>
        </div>
        <div class="download-fab settings" id="j-settings-fab">
            <i class="am-icon-cogs am-icon-lg"></i>
        </div>
    </div>

    <div class="modal-overlay" id="j-modal-overlay"></div>

    <!-- 下载列表管理弹窗 -->
    <div class="custom-modal" id="j-download-panel">
        <div class="custom-modal-header">
            <span><i class="am-icon-list"></i> <?php echo ms_t('download.title'); ?></span>
            <i class="am-icon-close close-btn" id="j-panel-close"></i>
        </div>
        <div class="custom-modal-body">
            <ul class="download-list" id="j-download-list-ul"></ul>
            <div id="j-download-progress" style="display: none; margin-top: 10px; text-align: center; color: #0e90d2; font-weight: bold; font-size: 14px; white-space: pre-wrap;">
                <?php echo ms_t('download.preparing'); ?>
            </div>
        </div>
        <div class="custom-modal-footer">
            <button class="am-btn am-btn-success am-btn-sm am-btn-block" id="j-download-all-128"><i class="am-icon-download"></i> <?php echo ms_t('download.all128'); ?></button>
            <button class="am-btn am-btn-danger am-btn-sm am-btn-block" id="j-download-all-320" style="margin-top: 5px; display:none;"><i class="am-icon-download"></i> <?php echo ms_t('download.all320'); ?></button>
            <button class="am-btn am-btn-success am-btn-sm am-btn-block" id="j-transcode-all" style="margin-top: 5px;">
                <i class="am-icon-cogs"></i> <?php echo ms_t('download.transcodeAll'); ?>
            </button>
            <button class="am-btn am-btn-default am-btn-sm am-btn-block" id="j-clear-list" style="margin-top: 5px;"><i class="am-icon-trash"></i> <?php echo ms_t('download.clear'); ?></button>
        </div>
    </div>

    <!-- 设置弹窗 -->
    <div class="custom-modal" id="j-settings-panel">
        <div class="custom-modal-header">
            <span><i class="am-icon-cogs"></i> <?php echo ms_t('classic.settings'); ?></span>
            <i class="am-icon-close close-btn" id="j-settings-close"></i>
        </div>
        <div class="custom-modal-body">
            <div class="settings-form-group">
                <label><?php echo ms_t('settings.nameFormat'); ?></label>
                <input type="text" id="j-name-format" class="am-form-field" value="{title}" placeholder="<?php echo ms_t('placeholder.vars'); ?>">
            </div>

            <!-- 统一转码设置 -->
            <div class="settings-form-group" style="margin-top: 20px; border-top: 1px dashed #eee; padding-top: 15px;">
                <label><?php echo ms_t('settings.transcode'); ?></label>
                
                <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                    <select id="j-transcode-fmt" class="am-form-field" style="width: 40%;">
                        <option value="opus">Opus (.ogg)</option>
                        <option value="mp3">MP3 (.mp3)</option>
                        <option value="wav">WAV (.wav)</option>
                        <option value="flac">FLAC (.flac)</option>
                    </select>
                    <input type="number" id="j-transcode-sr" class="am-form-field" value="48000" step="100" placeholder="<?php echo ms_t('transcode.sampleRate'); ?>" style="width: 60%;">
                </div>

                <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                    <select id="j-transcode-ch" class="am-form-field" style="width: 50%;">
                        <option value="1"><?php echo ms_t('transcode.mono'); ?></option>
                        <option value="2"><?php echo ms_t('transcode.stereo'); ?></option>
                    </select>
                    
                    <!-- 码率 (仅 Opus 显示) -->
                    <input type="number" id="j-transcode-br" class="am-form-field" value="128" step="1" placeholder="<?php echo ms_t('transcode.bitrate'); ?>" style="width: 50%;">
                </div>

                <!-- 位深 (仅 WAV/FLAC 显示) -->
                <div id="j-format-depth-wrap" style="display: none; margin-bottom: 10px;">
                    <select id="j-transcode-depth" class="am-form-field" style="width: 100%;">
                        <option value="s16le">16-bit (s16le)</option>
                        <option value="s24le">24-bit (s24le)</option>
                        <option value="s32le">32-bit (s32le)</option>
                        <option value="f32le">32-bit Float (f32le)</option>
                        <option value="u8">8-bit Unsigned (u8)</option>
                    </select>
                </div>
            </div>

            <!-- 其他开关 -->
            <div style="margin-top: 20px; display: flex; flex-direction: column; gap: 10px; border-top: 1px dashed #eee; padding-top: 15px;">
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-record-query-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.recordQuery'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-record-search-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.recordSearch'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-record-play-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.recordPlay'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-record-download-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.recordDownload'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-persist-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.persist'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-use-320-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.use320'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-autoplay-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.autoplay'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-play-320-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.play320'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-show-unplayable-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.showUnplayable'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <input type="checkbox" id="j-show-trial-toggle" style="vertical-align: middle; margin-right: 5px;"> <?php echo ms_t('settings.showTrial'); ?>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <?php echo ms_t('settings.trialThreshold'); ?>: <input type="number" id="j-trial-threshold" value="30" min="5" max="600" step="5" style="width: 70px; padding: 2px; margin-left: 5px;">
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <?php echo ms_t('settings.motion'); ?>:
                    <select id="j-motion" class="am-form-field" style="width: 110px; display: inline-block; margin-left: 5px;">
                        <option value="more"><?php echo ms_t('settings.motionMore'); ?></option>
                        <option value="full"><?php echo ms_t('settings.motionFull'); ?></option>
                        <option value="lite"><?php echo ms_t('settings.motionLite'); ?></option>
                        <option value="none"><?php echo ms_t('settings.motionNone'); ?></option>
                    </select>
                </label>
                <label style="cursor: pointer; font-size: 13px; font-weight: normal;">
                    <?php echo ms_t('settings.pageSize'); ?>: <input type="number" id="j-page-size" value="10" min="1" max="50" style="width: 60px; padding: 2px; margin-left: 5px;">
                </label>
            </div>

            <!-- 帮助说明 -->
            <details style="margin-top: 20px; font-size: 13px; color: #888; border-top: 1px dashed #eee; padding-top: 15px; line-height: 1.8;">
                <summary style="cursor: pointer; font-weight: bold; color: #333;"><?php echo ms_t('classic.helpTitle'); ?></summary>
                <div style="margin-top: 10px;">
                    <?php echo ms_t('classic.varsBody'); ?>
                </div>
                <div style="margin-top: 10px;">
                    <?php echo ms_t('classic.notesBody'); ?>
                </div>
            </details>
        </div>
    </div>

    <div class="am-popup" id="copr-info">
        <div class="am-popup-inner">
            <div class="am-popup-hd">
                <h4 class="am-popup-title"><?php echo ms_t('nav.disclaimer'); ?></h4>
                <span data-am-modal-close class="am-close">&times;</span>
            </div>
            <div class="am-popup-bd">
                <p><?php echo ms_t('disclaimer.text1'); ?></p>
                <p><?php echo ms_t('disclaimer.text2'); ?></p>
            </div>
        </div>
    </div>
    
    <a class="classic-switch" href="?" title="<?php echo ms_t('classic.toNew'); ?>"><?php echo ms_t('classic.toNew'); ?></a>
    <style>
      .classic-switch { position: fixed; right: 14px; bottom: 14px; z-index: 9999; padding: 8px 13px; border-radius: 999px; background: rgba(45,62,80,.92); color: #fff; font-size: 12px; text-decoration: none; box-shadow: 0 8px 24px rgba(0,0,0,.18); }
      .classic-switch:hover { color: #fff; background: #0e90d2; text-decoration: none; }
    </style>
    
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
      if (!window.MSConfig) {
        (function () {
          var config = (window.MS_BOOTSTRAP && window.MS_BOOTSTRAP.config) || {};
          var queue = {};
          var timer = null;
          function flush() {
            if (!Object.keys(queue).length) return;
            var payload = queue;
            queue = {};
            fetch('auth.php?action=config', {
              method: 'POST', credentials: 'same-origin',
              headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
              body: JSON.stringify({items: payload})
            }).catch(function () {});
          }
          window.MSConfig = {
            get: function (key, fallback) { return Object.prototype.hasOwnProperty.call(config, key) ? config[key] : fallback; },
            set: function (key, value) {
              config[key] = value; queue[key] = value;
              clearTimeout(timer); timer = setTimeout(flush, 260);
            },
            all: function () { return config; }
          };
        })();
      }
    </script>
    <script src="static/js/history.js?v=2.8.1"></script>
    <script src="static/js/music.js?v=2.10.8"></script>
</body>
</html>

