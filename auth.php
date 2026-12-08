<?php
/**
 * 登录 / 注销 / 每用户配置 API。
 */

define('MC_CORE', true);
define('MC_CORE_DIR', __DIR__ . '/core');

require_once MC_CORE_DIR . '/autoloader.php';
Autoloader::register();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function auth_json($payload, $status = 200)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function auth_body()
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return $_POST;
}

function auth_require_post()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        auth_json(array('ok' => false, 'error' => '只接受 POST'), 405);
    }
}

try {
    $auth = new \auth\Auth();
    $action = isset($_GET['action']) ? (string) $_GET['action'] : '';

    if ($action === 'login') {
        auth_require_post();
        $body = auth_body();
        $username = isset($body['username']) ? (string) $body['username'] : '';
        $password = isset($body['password']) ? (string) $body['password'] : '';
        $user = $auth->login($username, $password);
        auth_json(array('ok' => true, 'user' => $user));
    }

    if ($action === 'logout') {
        auth_require_post();
        $auth->logout();
        auth_json(array('ok' => true));
    }

    if ($action === 'login-users') {
        // 登录页只需要用户名和头像，用于展示“已有账号”列表；
        // 不返回密码哈希、令牌或任何用户数据。
        auth_json(array('ok' => true, 'data' => $auth->usersList()));
    }

    if ($action === 'users') {
        if (!$auth->check()) {
            auth_json(array('ok' => false, 'error' => '请先登录'), 401);
        }
        auth_json(array('ok' => true, 'data' => $auth->usersList()));
    }

    if ($action === 'avatar') {
        auth_require_post();
        if (!$auth->check()) {
            auth_json(array('ok' => false, 'error' => '请先登录'), 401);
        }
        if (!isset($_FILES['avatar'])) {
            auth_json(array('ok' => false, 'error' => '没有收到头像文件'), 422);
        }
        $url = $auth->setAvatar($_FILES['avatar']);
        auth_json(array('ok' => true, 'avatar_url' => $url, 'user' => $auth->user()));
    }

    if ($action === 'delete') {
        auth_require_post();
        if (!$auth->check()) {
            auth_json(array('ok' => false, 'error' => '请先登录'), 401);
        }
        $auth->deleteAccount();
        auth_json(array('ok' => true));
    }

    if ($action === 'config') {
        auth_require_post();
        if (!$auth->check()) {
            auth_json(array('ok' => false, 'error' => '请先登录'), 401);
        }
        $body = auth_body();
        $items = isset($body['items']) && is_array($body['items']) ? $body['items'] : array();
        if (isset($body['key'])) {
            $items[(string) $body['key']] = isset($body['value']) ? $body['value'] : '';
        }
        $auth->configSet($items);
        auth_json(array('ok' => true, 'config' => $auth->configAll()));
    }

    if ($action === 'state') {
        if (!$auth->check()) {
            auth_json(array('ok' => false, 'error' => '未登录'), 401);
        }
        auth_json(array('ok' => true, 'user' => $auth->user(), 'config' => $auth->configAll()));
    }

    auth_json(array('ok' => false, 'error' => '未知操作'), 400);
} catch (\InvalidArgumentException $e) {
    auth_json(array('ok' => false, 'error' => $e->getMessage()), 422);
} catch (\RuntimeException $e) {
    auth_json(array('ok' => false, 'error' => $e->getMessage()), 401);
} catch (\Throwable $e) {
    error_log('[auth] ' . $e->getMessage());
    auth_json(array('ok' => false, 'error' => '账号服务暂不可用'), 500);
}
