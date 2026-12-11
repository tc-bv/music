<?php
/**
 * PHP 内置服务器路由规则：
 * - /store/、/core/、/template/ 属于服务端数据或内部模板，浏览器一律 403；
 * - router.php、start-php.cmd/.ps1 以及根目录隐藏文件不允许直接访问；
 * - /static/ 只放行真实存在的静态资源文件，禁止目录访问和非资源扩展名；
 * - /languages/ 只放行真实存在的 .lng 语言包；
 * - 静态资源仅允许页面子资源方式加载；浏览器地址栏直接打开/下载 static 文件返回 403。
 */
$path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
if (!is_string($path)) {
    return false;
}

$path = rawurldecode($path);

$deny = preg_match('#^/(?:store|core|template)(?:/|$)#i', $path)
    || preg_match('#^/(?:router\.php|start-php\.cmd|start-php\.ps1)$#i', $path)
    || preg_match('#^/\.#', $path);
if ($deny) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    exit;
}

if (preg_match('#^/languages(?:/|$)#i', $path)) {
    // 语言包是纯文本静态资源，只放行真实存在的 <code>.lng，其他一律 404
    if (!preg_match('#^/languages/[A-Za-z0-9_-]+\.lng$#', $path)
        || !is_file(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $path))) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
        exit;
    }
    return false;
}

if (preg_match('#^/static(?:/|$)#i', $path)) {
    $root = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'static');
    $relative = substr($path, strlen('/static'));
    $file = $root !== false ? realpath($root . str_replace('/', DIRECTORY_SEPARATOR, $relative)) : false;

    if ($root === false || $file === false || !is_file($file)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
        exit;
    }

    // 必须仍然位于 static/ 内，避免 ../ 或符号链接越界。
    if (strncasecmp($file, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) !== 0) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden';
        exit;
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $allowedExtensions = array(
        'css', 'js', 'cjs', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'ico',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
    );
    if (!in_array($ext, $allowedExtensions, true)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden';
        exit;
    }

    // 浏览器地址栏/下载链接通常是 navigate/document；页面里的 script/style/image/font
    // 仍然是子资源请求。这样既不影响页面，又阻止用户把 static 文件直接打开下载。
    $destination = isset($_SERVER['HTTP_SEC_FETCH_DEST'])
        ? strtolower((string) $_SERVER['HTTP_SEC_FETCH_DEST'])
        : '';
    $mode = isset($_SERVER['HTTP_SEC_FETCH_MODE'])
        ? strtolower((string) $_SERVER['HTTP_SEC_FETCH_MODE'])
        : '';
    if (in_array($destination, array('document', 'iframe', 'embed', 'object'), true)
        || $mode === 'navigate') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden';
        exit;
    }
}

return false;
