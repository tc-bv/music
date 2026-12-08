<?php
/**
 * 搜索 / 播放 / 下载历史 API。
 *
 * 该文件只读写当前登录用户自己的数据库，不参与核心搜索逻辑，也不改动
 * core/music.php 与 core/site/*.php。
 */

define('MC_CORE', true);
define('MC_CORE_DIR', __DIR__ . '/core');

require_once MC_CORE_DIR . '/autoloader.php';
Autoloader::register();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function history_json($payload, $status = 200)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function history_body()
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

/**
 * 后端也执行“记录历史”开关，避免前端短路失效时仍然写入。
 */
function history_enabled($config, $kind)
{
    $keyMap = array(
        'query' => 'mc_record_query',
        'search' => 'mc_record_search',
        'play' => 'mc_record_play',
        'download' => 'mc_record_download',
    );
    $key = isset($keyMap[$kind]) ? $keyMap[$kind] : 'mc_record_search';
    if (!array_key_exists($key, $config)) {
        return true;
    }
    $value = strtolower(trim((string) $config[$key]));
    return !in_array($value, array('0', 'false', 'off', 'no', ''), true);
}

try {
    $auth = new \auth\Auth();
    if (!$auth->check()) {
        history_json(array('ok' => false, 'error' => '请先登录'), 401);
    }

    // 先读配置再打开历史库，避免同一请求反复打开同一个 user-data.db。
    $config = $auth->configAll();
    $store = new \history\Store($auth->dbPath());
    $action = isset($_GET['action']) ? (string) $_GET['action'] : 'list';

    if ($action === 'stats') {
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => $stats));
    }

    if ($action === 'list') {
        $kind = isset($_GET['kind']) ? (string) $_GET['kind'] : 'search';
        $q = isset($_GET['q']) ? (string) $_GET['q'] : '';
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 30;
        $offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
        $rows = $store->listRecords($kind, $q, $limit, $offset);
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => $rows, 'stats' => $stats));
    }

    if ($action === 'detail') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $kind = isset($_GET['kind']) ? (string) $_GET['kind'] : '';
        $row = $store->detail($id, $kind);
        $store->close();
        if (!$row) {
            history_json(array('ok' => false, 'error' => '记录不存在'), 404);
        }
        history_json(array('ok' => true, 'data' => $row));
    }

    if ($action === 'query') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            history_json(array('ok' => false, 'error' => '只接受 POST'), 405);
        }
        $body = history_body();
        if (!history_enabled($config, 'query')) {
            $stats = $store->stats();
            $store->close();
            history_json(array('ok' => true, 'data' => array('inserted' => 0, 'skipped' => true), 'stats' => $stats));
        }
        $ok = $store->recordQuery(
            isset($body['query']) ? (string) $body['query'] : '',
            isset($body['filter']) ? (string) $body['filter'] : '',
            isset($body['type']) ? (string) $body['type'] : '',
            isset($body['page']) ? (int) $body['page'] : 0
        );
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => array('inserted' => $ok ? 1 : 0), 'stats' => $stats));
    }

    if ($action === 'record') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            history_json(array('ok' => false, 'error' => '只接受 POST'), 405);
        }
        $body = history_body();
        $rows = array();
        if (isset($body['records']) && is_array($body['records'])) {
            $rows = $body['records'];
        } elseif (isset($body['items']) && is_array($body['items'])) {
            $shared = $body;
            unset($shared['items']);
            foreach ($body['items'] as $item) {
                if (is_array($item)) {
                    $rows[] = array_merge($shared, $item);
                }
            }
        } elseif (isset($body['title'])) {
            $rows = array($body);
        }

        $rows = array_slice($rows, 0, 200);
        $rows = array_values(array_filter($rows, function ($row) use ($config) {
            $kind = isset($row['kind']) ? (string) $row['kind'] : 'search';
            return history_enabled($config, $kind);
        }));
        $count = $store->recordMany($rows);
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => array('inserted' => $count), 'stats' => $stats));
    }

    if ($action === 'clean-lyrics') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            history_json(array('ok' => false, 'error' => '只接受 POST'), 405);
        }
        $result = $store->cleanLyrics();
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => $result, 'stats' => $stats));
    }

    if ($action === 'clear') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            history_json(array('ok' => false, 'error' => '只接受 POST'), 405);
        }
        $body = history_body();
        $kind = isset($body['kind']) ? (string) $body['kind'] : 'all';
        $changes = $store->clear($kind);
        $stats = $store->stats();
        $store->close();
        history_json(array('ok' => true, 'data' => array('deleted' => $changes), 'stats' => $stats));
    }

    $store->close();
    history_json(array('ok' => false, 'error' => '未知操作'), 400);
} catch (\Throwable $e) {
    error_log('[history] ' . $e->getMessage());
    history_json(array('ok' => false, 'error' => '历史库暂不可用'), 500);
}
