<?php
/**
 * 用户头像输出。文件保存在 store/<用户名>/favicon.*，没有上传时生成随机 SVG。
 */
define('MC_CORE', true);
define('MC_CORE_DIR', __DIR__ . '/core');
require_once MC_CORE_DIR . '/autoloader.php';
Autoloader::register();

$username = isset($_GET['u']) ? (string) $_GET['u'] : '';
$auth = new \auth\Auth();
$avatar = $auth->avatarFor($username);

if (!$avatar) {
    http_response_code(404);
    header('Content-Type: image/svg+xml; charset=utf-8');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" rx="24" fill="#202638"/><text x="48" y="60" text-anchor="middle" font-family="sans-serif" font-size="30" fill="#7f8aa8">?</text></svg>';
    exit;
}

$path = $avatar['path'];
$mime = $avatar['mime'];
$mtime = (int) filemtime($path);
$etag = '"' . dechex($mtime) . '-' . dechex((int) filesize($path)) . '"';

header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if (strpos($mime, 'svg') !== false) {
    header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'");
}
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}
readfile($path);
