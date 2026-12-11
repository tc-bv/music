<?php
/**
 *
 * 音乐搜索器 - 入口
 *
 * @author  MaiCong <i@maicong.me>
 * @link    https://github.com/maicong/music
 * @since   1.6.2
 *
 */

// 定义核心
define('MC_CORE', true);
// 定义版本
define('MC_VERSION', '2.4.0');

// 核心文件目录
define('MC_CORE_DIR', __DIR__ . '/core');

// 模版文件目录
define('MC_TEMP_DIR', __DIR__ . '/template');

// 调试模式，0为关闭，-1为打开
define('MC_DEBUG', E_ERROR | E_PARSE);

// Curl 代理地址，例如：define('MC_PROXY', 'someproxy.com:9999')
define('MC_PROXY', false);

// Curl 代理用户名和密码，例如：define('MC_PROXYUSERPWD', 'username:password')
define('MC_PROXYUSERPWD', false);

// 服务器是否在国内
define('MC_INTERNAL', 1);

// PHP 版本判断
if (version_compare(phpversion(), '5.4', '<')) {
    header('Content-type:text/html;charset=utf-8');
    echo sprintf(
        '<h3>程序运行失败：</h3><blockquote>您的 PHP 版本低于最低要求 5.4，当前版本为 %s</blockquote>',
        phpversion()
    );
    exit;
}

// 服务器数据/内部模板只允许 PHP 内部 include，绝不允许被当成网页文件下载。
// PHP 内置服务器由 router.php 负责拦截；这里是 Apache/rewrite 前端控制器兜底。
$msRequestPath = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
if (is_string($msRequestPath) && preg_match('#^/(?:store|core|template)(?:/|$)#i', rawurldecode($msRequestPath))) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    exit;
}

include_once MC_CORE_DIR . '/music.php';

// 支持的网站
$music_type_list = array(
    'netease'    => '网易',
    'qq'         => 'ＱＱ',
    'kugou'      => '酷狗',
    'kuwo'       => '酷我',
    'baidu'      => '千千',
    '1ting'      => '一听',
    'migu'       => '咪咕',
    'lizhi'      => '荔枝',
    'qingting'   => '蜻蜓',
    'ximalaya'   => '喜马拉雅',
    '5singyc'    => '5sing原创',
    '5singfc'    => '5sing翻唱',
    'kg'         => '全民K歌'
);

// 账号门禁：
// - 未登录访问主页时显示登录页；
// - ?login=1 也显示登录页；
// - ?classic=1 才进入经典界面（未登录时为游客模式，不写历史、不显示列表和设置）。
$ms_auth = new \auth\Auth();
$ms_is_ajax = server('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest';
$ms_is_classic = !empty($_GET['classic']);

// 语言：登录后跟随账号配置，未登录按浏览器 Accept-Language 猜
include_once MC_CORE_DIR . '/i18n.php';
$ms_lang_pref = 'auto';
if ($ms_auth->check()) {
    $ms_lang_config = $ms_auth->configAll();
    if (isset($ms_lang_config['ms_lang']) && $ms_lang_config['ms_lang'] !== '') {
        $ms_lang_pref = (string) $ms_lang_config['ms_lang'];
    }
}
$ms_lang = i18n::boot($ms_lang_pref);

if (!$ms_auth->check()) {
    if ($ms_is_ajax) {
        // 游客经典界面的搜索请求也走这个入口；不写历史，不返回主界面。
        if (!$ms_is_classic) {
            http_response_code(401);
            response('', 401, '请先登录');
        }
    } elseif ($ms_is_classic) {
        define('MC_GUEST_OK', true);
        include_once MC_TEMP_DIR . '/classic.php';
        exit;
    } else {
        include_once MC_TEMP_DIR . '/login.php';
        exit;
    }
}
define('MC_AUTH_OK', true);


if (server('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') {
    $music_input          = trim(post('input'));
    $music_filter         = post('filter');
    $music_type           = post('type');
    $music_page           = (int) post('page');
    $music_valid_patterns = array(
        'name' => '/^.+$/i',
        'id' => '/^[\w\/\|]+$/i',
        'url' => '/^https?:\/\/\S+$/i'
    );

    if (!$music_input || !$music_filter || !$music_type) {
        response('', 403, '(°ー°〃) 传入的数据不对啊');
    }

    if ($music_filter !== 'url' && !in_array($music_type, array_keys($music_type_list), true)) {
        response('', 403, '(°ー°〃) 目前还不支持这个网站');
    }

    if (!preg_match($music_valid_patterns[$music_filter], $music_input)) {
        response('', 403, '(・-・*) 请检查您的输入是否正确');
    }

    switch ($music_filter) {
        case 'name':
            if (!$music_page) {
                $music_page = 1;
            }
            $music_response = mc_get_song_by_name($music_input, $music_type, $music_page);
            break;
        case 'id':
            $music_response = mc_get_song_by_id($music_input, $music_type);
            break;
        case 'url':
            $music_response = mc_get_song_by_url($music_input);
            break;
    }

    if (empty($music_response)) {
        response('', 404, 'ㄟ( ▔, ▔ )ㄏ 没有找到相关信息');
    }

    if ($music_response['error']) {
        response('', $music_response['code'], '(°ー°〃) ' . $music_response['error']);
    }

    // 网易云走了公开接口回退（无本地 Enhanced API）：告知前端，结果页底部提示“无 320k”
    $music_is_netease = ($music_type === 'netease');
    if (!$music_is_netease && is_array($music_response) && isset($music_response[0]['type'])) {
        $music_is_netease = ($music_response[0]['type'] === 'netease');
    }
    if ($music_is_netease && \site\netease::$mode === 'legacy') {
        header('X-Music-Mode: netease-legacy');
    }

    response($music_response, 200, '');
}

// 新版 / 经典版界面切换：?classic=1 走完整保留的旧版模板
$music_template = (!empty($_GET['classic'])) ? 'classic' : 'index';
include_once(MC_TEMP_DIR . '/' . $music_template . '.php');