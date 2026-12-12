<?php

namespace auth;

/**
 * 账号、登录态与每用户数据。
 *
 * 账号中心：store/users.db（用户名、密码哈希、头像、登录令牌）
 * 用户资料：store/<用户名>/favicon.*
 * 用户数据：store/<用户名>/user-data.db（配置、搜索/播放/下载历史）
 *
 * 数据库文件保留在 Web 根内的 store/，普通 SQLite（WAL）。
 * 浏览器侧由 router.php 对整个 /store/ 返回 403，Apache 下由 .htaccess 拒绝。
 * 不再使用 SQLCipher 或自定义加密容器。
 */
class Auth
{
    public const COOKIE = 'ms_auth';
    private const COOKIE_LIFETIME = 315360000; // 10 年，直到用户主动退出
    private const TOKEN_BYTES = 32;

    /** @var array|null */
    private $user = null;

    /** @var string|null */
    private $dataPath = null;

    /** @var string|null */
    private $tokenHash = null;

    public function __construct()
    {
        try {
            $this->ensureUsersDb();
            $this->migrateLegacyUsers();
            $this->resolveCookie();
        } catch (\Throwable $e) {
            $this->user = null;
            $this->dataPath = null;
            $this->tokenHash = null;
        }
    }

    public function check()
    {
        return $this->user !== null;
    }

    public function user()
    {
        return $this->user;
    }

    public function dbPath()
    {
        return $this->dataPath;
    }

    public static function configDefaults()
    {
        return array(
            'ms_theme' => 'auto',
            'ms_skin' => 'aurora',
            'mc_record_query' => 'true',
            'mc_record_search' => 'true',
            'mc_record_play' => 'true',
            'mc_record_download' => 'true',
            'mc_persist_list' => 'false',
            'mc_use_320_transcode' => 'false',
            'mc_autoplay' => 'true',
            'mc_play_320' => 'true',
            'mc_show_unplayable' => 'false',
            'mc_show_trial' => 'false',
            'mc_show_320_hint' => 'false',
        'mc_write_meta' => 'true',
            'mc_meta_fields' => 'title,artist,album_artist,album,year,track,length,lyrics,comment,encoder,source,cover',
            'mc_trial_threshold' => '30',
            'mc_page_size' => '10',
            'mc_volume' => '0.8',
            'mc_default_type' => 'netease',
            'mc_show_lyrics' => 'true',
            'mc_motion' => 'full',
            'ms_lang' => 'auto',
            'mc_name_format' => '{title}',
            'mc_trans_fmt' => 'opus',
            'mc_trans_sr' => '48000',
            'mc_trans_br' => '128',
            'mc_trans_ch' => '2',
            'mc_trans_depth' => 's16le',
            'mc_download_list' => '[]',
        );
    }

    /**
     * 首次登录自动创建账号；已存在则校验密码。
     *
     * @return array
     */
    public function login($username, $password)
    {
        $username = trim((string) $username);
        $password = (string) $password;

        if (!$this->validUsername($username)) {
            throw new \InvalidArgumentException('用户名需为 1-32 个中文、字母、数字、下划线、点或短横线');
        }
        if (strlen($password) < 6 || strlen($password) > 128) {
            throw new \InvalidArgumentException('密码长度需为 6-128 位');
        }

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);

        $account = $this->findUserByName($db, $username);
        if ($account) {
            if (!password_verify($password, (string) $account['password_hash'])) {
                $db->close();
                throw new \RuntimeException('用户名或密码不正确');
            }
            if (password_needs_rehash((string) $account['password_hash'], PASSWORD_DEFAULT)) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare('UPDATE users SET password_hash = :hash, updated_at = :now WHERE id = :id');
                $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
                $stmt->bindValue(':now', time(), SQLITE3_INTEGER);
                $stmt->bindValue(':id', (int) $account['id'], SQLITE3_INTEGER);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $now = time();
            $stmt = $db->prepare(
                'INSERT INTO users (username, password_hash, avatar, created_at, updated_at)
                 VALUES (:name, :hash, :avatar, :created, :updated)'
            );
            $stmt->bindValue(':name', $username, SQLITE3_TEXT);
            $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
            $stmt->bindValue(':avatar', '', SQLITE3_TEXT);
            $stmt->bindValue(':created', $now, SQLITE3_INTEGER);
            $stmt->bindValue(':updated', $now, SQLITE3_INTEGER);
            $stmt->execute();
            $stmt->close();
            $account = $this->findUserByName($db, $username);
        }

        $db->close();
        if (!$account) {
            throw new \RuntimeException('账号创建失败');
        }

        $this->prepareUserStorage((string) $account['username']);
        $this->issueSession($account);
        return $this->user;
    }

    /**
     * 退出当前登录：只删除当前令牌并清 Cookie，账号和用户数据都保留。
     */
    public function logout()
    {
        if ($this->user !== null && $this->tokenHash !== null) {
            try {
                $db = $this->open(self::usersDbPath());
                $this->ensureUsersSchema($db);
                $stmt = $db->prepare('DELETE FROM auth_tokens WHERE token_hash = :hash');
                $stmt->bindValue(':hash', $this->tokenHash, SQLITE3_TEXT);
                $stmt->execute();
                $stmt->close();
                $db->close();
            } catch (\Throwable $e) {
                // 令牌清理失败也继续退出。
            }
        }

        $this->clearCookie();
        $this->user = null;
        $this->dataPath = null;
        $this->tokenHash = null;
    }

    /**
     * 永久注销当前用户：删除账号、登录令牌、头像和 user-data.db。
     */
    public function deleteAccount()
    {
        if (!$this->check()) {
            throw new \RuntimeException('请先登录');
        }

        $id = (int) $this->user['id'];
        $username = (string) $this->user['username'];
        $dir = self::userDir($username);

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $db->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $db->prepare('DELETE FROM auth_tokens WHERE user_id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
            $stmt->close();
            $stmt = $db->prepare('DELETE FROM users WHERE id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
            $stmt->close();
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');
            $db->close();
            throw $e;
        }
        $db->close();

        // 注销前释放该用户歌词的全局引用计数，避免共享歌词被永久占用。
        $dataFile = (string) ($this->dataPath ?: ($dir . DIRECTORY_SEPARATOR . 'user-data.db'));
        if (is_file($dataFile)) {
            try {
                $store = new \history\Store($dataFile);
                $store->releaseAllReferences();
                $store->close();
            } catch (\Throwable $e) {
            }
        }

        $this->removeDir($dir);
        $this->clearCookie();
        $this->user = null;
        $this->dataPath = null;
        $this->tokenHash = null;
    }

    public function usersList()
    {
        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $rows = $db->query('SELECT id, username, avatar, created_at FROM users ORDER BY created_at ASC, id ASC');
        $list = array();
        while ($row = $rows->fetchArray(SQLITE3_ASSOC)) {
            $list[] = array(
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'avatar_url' => $this->avatarUrl((string) $row['username']),
                'created_at' => (int) $row['created_at'],
                'is_current' => $this->user !== null && (int) $this->user['id'] === (int) $row['id'],
            );
        }
        $rows->finalize();
        $db->close();
        return $list;
    }

    public function avatarUrl($username)
    {
        $username = (string) $username;
        if ($username === '') {
            return '';
        }
        $path = $this->avatarFile($username);
        $version = ($path && is_file($path)) ? (string) filemtime($path) : '0';
        return 'avatar.php?u=' . rawurlencode($username) . '&v=' . $version;
    }

    public function avatarFor($username)
    {
        $username = trim((string) $username);
        if (!$this->validUsername($username)) {
            return null;
        }

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $account = $this->findUserByName($db, $username);
        $db->close();
        if (!$account) {
            return null;
        }

        $path = $this->ensureAvatar($account);
        if (!$path || !is_file($path)) {
            return null;
        }
        return array('path' => $path, 'mime' => $this->mimeForPath($path));
    }

    /**
     * 保存上传头像。支持 svg / ico / png / jpg / jpeg / webp / gif。
     */
    public function setAvatar($file)
    {
        if (!$this->check()) {
            throw new \RuntimeException('请先登录');
        }
        if (!is_array($file) || !isset($file['tmp_name'], $file['error'])) {
            throw new \InvalidArgumentException('没有收到头像文件');
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('头像上传失败');
        }
        if ((int) $file['size'] > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('头像不能超过 2 MB');
        }

        $name = isset($file['name']) ? (string) $file['name'] : '';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!in_array($ext, array('svg', 'ico', 'png', 'jpg', 'webp', 'gif'), true)) {
            throw new \InvalidArgumentException('只支持 svg、ico、png、jpg、jpeg、webp、gif');
        }

        $tmp = (string) $file['tmp_name'];
        $mime = $this->detectMime($tmp, $ext, $name);
        $expected = array(
            'svg' => array('image/svg+xml', 'text/xml', 'application/xml', 'text/plain'),
            'ico' => array('image/x-icon', 'image/vnd.microsoft.icon', 'application/octet-stream'),
            'png' => array('image/png'),
            'jpg' => array('image/jpeg'),
            'webp' => array('image/webp'),
            'gif' => array('image/gif'),
        );
        if (!in_array($mime, $expected[$ext], true)) {
            if ($ext === 'svg') {
                $head = @file_get_contents($tmp, false, null, 0, 512);
                if (!is_string($head) || stripos($head, '<svg') === false) {
                    throw new \InvalidArgumentException('SVG 文件内容不正确');
                }
            } else {
                throw new \InvalidArgumentException('头像文件类型不正确');
            }
        }

        $this->prepareUserStorage((string) $this->user['username']);
        $dir = self::userDir((string) $this->user['username']);
        $target = $dir . DIRECTORY_SEPARATOR . 'favicon.' . $ext;
        if (!move_uploaded_file($tmp, $target)) {
            throw new \RuntimeException('头像保存失败');
        }
        @chmod($target, 0644);

        foreach (glob($dir . DIRECTORY_SEPARATOR . 'favicon.*') ?: array() as $old) {
            if ($old !== $target && is_file($old)) {
                @unlink($old);
            }
        }

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $stmt = $db->prepare('UPDATE users SET avatar = :avatar, updated_at = :now WHERE id = :id');
        $stmt->bindValue(':avatar', 'favicon.' . $ext, SQLITE3_TEXT);
        $stmt->bindValue(':now', time(), SQLITE3_INTEGER);
        $stmt->bindValue(':id', (int) $this->user['id'], SQLITE3_INTEGER);
        $stmt->execute();
        $stmt->close();
        $db->close();

        $this->user['avatar'] = 'favicon.' . $ext;
        $this->user['avatar_url'] = $this->avatarUrl((string) $this->user['username']);
        return $this->user['avatar_url'];
    }

    public function configAll()
    {
        $defaults = self::configDefaults();
        if (!$this->check()) {
            return $defaults;
        }

        try {
            $db = $this->open($this->dataPath);
            $this->ensureDataSchema($db);
            $this->seedConfigDefaults($db);
            $rows = $db->query('SELECT config_key, config_value FROM user_config');
            $values = array();
            while ($row = $rows->fetchArray(SQLITE3_ASSOC)) {
                $values[(string) $row['config_key']] = (string) $row['config_value'];
            }
            $rows->finalize();
            $db->close();
            return array_merge($defaults, $values);
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    public function configSet(array $items)
    {
        if (!$this->check()) {
            throw new \RuntimeException('请先登录');
        }

        $db = $this->open($this->dataPath);
        $this->ensureDataSchema($db);
        $this->seedConfigDefaults($db);

        $allowed = self::configDefaults();
        $stmt = $db->prepare('INSERT OR REPLACE INTO user_config (config_key, config_value) VALUES (:k, :v)');
        $db->exec('BEGIN IMMEDIATE');
        try {
            foreach ($items as $key => $value) {
                $key = (string) $key;
                if (!preg_match('/^[a-z0-9_]{1,64}$/', $key) || !array_key_exists($key, $allowed)) {
                    continue;
                }
                if (is_array($value) || is_object($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } elseif (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                } else {
                    $value = (string) $value;
                }
                if (strlen($value) > 2000000) {
                    continue;
                }
                $stmt->bindValue(':k', $key, SQLITE3_TEXT);
                $stmt->bindValue(':v', $value, SQLITE3_TEXT);
                $stmt->execute();
                $stmt->reset();
            }
            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');
            $db->close();
            throw $e;
        }
        $stmt->close();
        $db->close();
    }

    private function resolveCookie()
    {
        $raw = isset($_COOKIE[self::COOKIE]) ? trim((string) $_COOKIE[self::COOKIE]) : '';
        if ($raw === '') {
            return;
        }

        if (preg_match('/^([a-f0-9]{64})\|([a-f0-9]{64})$/', $raw, $parts)) {
            $this->resolveLegacyCookie($parts[1], $parts[2]);
            return;
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return;
        }

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $tokenHash = hash('sha256', $raw);
        $stmt = $db->prepare(
            'SELECT t.id AS token_id, u.id, u.username, u.avatar, u.created_at
             FROM auth_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = :hash AND t.expires_at > :now
             LIMIT 1'
        );
        $stmt->bindValue(':hash', $tokenHash, SQLITE3_TEXT);
        $stmt->bindValue(':now', time(), SQLITE3_INTEGER);
        $result = $stmt->execute();
        $account = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        $stmt->close();

        if ($account) {
            $stmt = $db->prepare('UPDATE auth_tokens SET last_seen = :seen WHERE id = :id');
            $stmt->bindValue(':seen', time(), SQLITE3_INTEGER);
            $stmt->bindValue(':id', (int) $account['token_id'], SQLITE3_INTEGER);
            $stmt->execute();
            $stmt->close();
            $db->close();
            $this->applyAccount($account, $tokenHash);
        } else {
            $db->close();
            $this->clearCookie();
        }
    }

    /**
     * 兼容旧的 <userKey>|<token> Cookie，并迁移到新的账号中心。
     */
    private function resolveLegacyCookie($key, $token)
    {
        $oldPath = self::legacyUserDbPath($key);
        if (!is_file($oldPath)) {
            return;
        }
        try {
            $old = new \SQLite3($oldPath);
            $old->enableExceptions(true);
            $old->busyTimeout(5000);
            $account = false;
            $exists = $old->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='user_account'");
            if ($exists) {
                $account = $old->querySingle('SELECT username, password_hash, created_at FROM user_account WHERE id = 1', true);
            }
            $tokenHash = hash('sha256', $token);
            $valid = false;
            if ($account && $old->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='auth_token'")) {
                $stmt = $old->prepare('SELECT 1 FROM auth_token WHERE token_hash = :hash');
                $stmt->bindValue(':hash', $tokenHash, SQLITE3_TEXT);
                $result = $stmt->execute();
                $valid = (bool) $result->fetchArray(SQLITE3_ASSOC);
                $result->finalize();
                $stmt->close();
            }
            $old->close();

            if (!$account || !$valid) {
                return;
            }

            $db = $this->open(self::usersDbPath());
            $this->ensureUsersSchema($db);
            $central = $this->findUserByName($db, (string) $account['username']);
            if (!$central) {
                $stmt = $db->prepare(
                    'INSERT INTO users (username, password_hash, avatar, created_at, updated_at)
                     VALUES (:name, :hash, :avatar, :created, :updated)'
                );
                $stmt->bindValue(':name', (string) $account['username'], SQLITE3_TEXT);
                $stmt->bindValue(':hash', (string) $account['password_hash'], SQLITE3_TEXT);
                $stmt->bindValue(':avatar', '', SQLITE3_TEXT);
                $stmt->bindValue(':created', (int) $account['created_at'], SQLITE3_INTEGER);
                $stmt->bindValue(':updated', time(), SQLITE3_INTEGER);
                $stmt->execute();
                $stmt->close();
                $central = $this->findUserByName($db, (string) $account['username']);
            }
            $db->close();
            if (!$central) {
                return;
            }

            $this->prepareUserStorage((string) $central['username']);
            $this->copyLegacyData($oldPath, (string) $central['username']);
            $this->issueSession($central);
        } catch (\Throwable $e) {
            // 旧 Cookie 失效时按未登录处理。
        }
    }

    private function issueSession(array $account)
    {
        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $db->exec('DELETE FROM auth_tokens WHERE expires_at < ' . (time() - 60));

        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $tokenHash = hash('sha256', $token);
        $now = time();
        $stmt = $db->prepare(
            'INSERT INTO auth_tokens (user_id, token_hash, created_at, last_seen, expires_at)
             VALUES (:uid, :hash, :created, :seen, :expires)'
        );
        $stmt->bindValue(':uid', (int) $account['id'], SQLITE3_INTEGER);
        $stmt->bindValue(':hash', $tokenHash, SQLITE3_TEXT);
        $stmt->bindValue(':created', $now, SQLITE3_INTEGER);
        $stmt->bindValue(':seen', $now, SQLITE3_INTEGER);
        $stmt->bindValue(':expires', $now + self::COOKIE_LIFETIME, SQLITE3_INTEGER);
        $stmt->execute();
        $stmt->close();
        $db->close();

        $this->setCookie($token);
        $this->applyAccount($account, $tokenHash);
    }

    private function applyAccount(array $account, $tokenHash)
    {
        $this->tokenHash = $tokenHash;
        $this->user = array(
            'id' => (int) $account['id'],
            'username' => (string) $account['username'],
            'avatar' => isset($account['avatar']) ? (string) $account['avatar'] : '',
            'created_at' => (int) $account['created_at'],
        );
        $this->user['avatar_url'] = $this->avatarUrl($this->user['username']);
        $this->dataPath = $this->prepareUserStorage($this->user['username']);
    }

    private function prepareUserStorage($username)
    {
        $dir = self::userDir($username);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('用户目录创建失败');
        }

        $dataPath = $dir . DIRECTORY_SEPARATOR . 'user-data.db';
        $db = $this->open($dataPath);
        $this->ensureDataSchema($db);
        $db->close();

        $this->ensureAvatar(array(
            'id' => $this->user ? (int) $this->user['id'] : 0,
            'username' => (string) $username,
            'avatar' => $this->user ? (string) ($this->user['avatar'] ?? '') : '',
        ));
        return $dataPath;
    }

    private function ensureUsersDb()
    {
        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $db->close();
    }

    private function ensureUsersSchema($db)
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE COLLATE NOCASE,
                password_hash TEXT NOT NULL,
                avatar TEXT NOT NULL DEFAULT \'\',
                created_at INTEGER NOT NULL,
                updated_at INTEGER NOT NULL DEFAULT 0
            )'
        );
        $db->exec(
            'CREATE TABLE IF NOT EXISTS auth_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                created_at INTEGER NOT NULL,
                last_seen INTEGER NOT NULL DEFAULT 0,
                expires_at INTEGER NOT NULL DEFAULT 0
            )'
        );
        $db->exec('CREATE INDEX IF NOT EXISTS idx_auth_tokens_user ON auth_tokens(user_id)');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_auth_tokens_expires ON auth_tokens(expires_at)');
        $db->exec(
            'CREATE TABLE IF NOT EXISTS schema_meta (
                meta_key TEXT PRIMARY KEY,
                meta_value TEXT NOT NULL DEFAULT \'\'
            )'
        );
    }

    private function ensureDataSchema($db)
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS user_config (
                config_key TEXT PRIMARY KEY,
                config_value TEXT NOT NULL DEFAULT \'\'
            )'
        );
    }

    private function seedConfigDefaults($db)
    {
        $stmt = $db->prepare('INSERT OR IGNORE INTO user_config (config_key, config_value) VALUES (:k, :v)');
        foreach (self::configDefaults() as $key => $value) {
            $stmt->bindValue(':k', $key, SQLITE3_TEXT);
            $stmt->bindValue(':v', $value, SQLITE3_TEXT);
            $stmt->execute();
            $stmt->reset();
        }
        $stmt->close();
    }

    private function findUserByName($db, $username)
    {
        $stmt = $db->prepare(
            'SELECT id, username, password_hash, avatar, created_at
             FROM users WHERE username = :name COLLATE NOCASE LIMIT 1'
        );
        $stmt->bindValue(':name', trim((string) $username), SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        $stmt->close();
        return $row ?: null;
    }

    private function ensureAvatar($account)
    {
        $username = (string) $account['username'];
        $dir = self::userDir($username);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }

        $avatar = isset($account['avatar']) ? trim((string) $account['avatar']) : '';
        if ($avatar !== '' && is_file($dir . DIRECTORY_SEPARATOR . $avatar)) {
            return $dir . DIRECTORY_SEPARATOR . $avatar;
        }

        $target = $dir . DIRECTORY_SEPARATOR . 'favicon.svg';
        if (!is_file($target)) {
            $svg = $this->defaultAvatarSvg($username);
            if (@file_put_contents($target, $svg) === false) {
                return null;
            }
            @chmod($target, 0644);
        }

        if ((int) ($account['id'] ?? 0) > 0) {
            try {
                $db = $this->open(self::usersDbPath());
                $this->ensureUsersSchema($db);
                $stmt = $db->prepare('UPDATE users SET avatar = :avatar, updated_at = :now WHERE id = :id');
                $stmt->bindValue(':avatar', 'favicon.svg', SQLITE3_TEXT);
                $stmt->bindValue(':now', time(), SQLITE3_INTEGER);
                $stmt->bindValue(':id', (int) $account['id'], SQLITE3_INTEGER);
                $stmt->execute();
                $stmt->close();
                $db->close();
            } catch (\Throwable $e) {
                // 头像文件已生成，数据库更新失败不影响显示。
            }
        }
        return $target;
    }

    private function avatarFile($username)
    {
        $dir = self::userDir((string) $username);
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'favicon.*') ?: array() as $file) {
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    private function defaultAvatarSvg($username)
    {
        $palettes = array(
            array('#6f8cff', '#b27bff'),
            array('#ff9f43', '#ff5f94'),
            array('#39c5bb', '#2d8cff'),
            array('#7a5cff', '#ff7ab8'),
            array('#23b26d', '#8ed26a'),
            array('#f25f5c', '#ffd166'),
        );
        $seed = hexdec(substr(hash('sha256', $username), 0, 8));
        $palette = $palettes[$seed % count($palettes)];
        $initial = mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8');
        $initial = htmlspecialchars($initial, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $angle = 15 + ($seed % 70);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96">'
            . '<defs><linearGradient id="g" gradientTransform="rotate(' . $angle . ')">'
            . '<stop offset="0" stop-color="' . $palette[0] . '"/><stop offset="1" stop-color="' . $palette[1] . '"/>'
            . '</linearGradient></defs>'
            . '<rect width="96" height="96" rx="24" fill="url(#g)"/>'
            . '<circle cx="72" cy="24" r="26" fill="#fff" opacity=".10"/>'
            . '<text x="48" y="64" text-anchor="middle" font-family="system-ui, sans-serif" font-size="38" font-weight="700" fill="#fff">' . $initial . '</text>'
            . '</svg>';
        return $svg;
    }

    private function detectMime($path, $ext, $name)
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? (string) finfo_file($finfo, $path) : '';
            if ($mime !== '' && $mime !== 'application/octet-stream') {
                return $mime;
            }
        }
        $map = array(
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        );
        return $map[$ext] ?? '';
    }

    private function mimeForPath($path)
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        $map = array(
            'svg' => 'image/svg+xml; charset=utf-8',
            'ico' => 'image/x-icon',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        );
        return $map[$ext] ?? 'application/octet-stream';
    }

    private function migrateLegacyUsers()
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $db = $this->open(self::usersDbPath());
        $this->ensureUsersSchema($db);
        $migrated = $db->querySingle("SELECT meta_value FROM schema_meta WHERE meta_key = 'legacy_users_v1'");
        if ($migrated !== null && $migrated !== false) {
            $db->close();
            return;
        }

        $legacyDir = self::legacyUsersDir();
        if (is_dir($legacyDir)) {
            foreach (glob($legacyDir . DIRECTORY_SEPARATOR . '*.db') ?: array() as $file) {
                try {
                    $old = new \SQLite3($file);
                    $old->enableExceptions(true);
                    $old->busyTimeout(5000);
                    $has = $old->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='user_account'");
                    if (!$has) {
                        $old->close();
                        continue;
                    }
                    $row = $old->querySingle('SELECT username, password_hash, created_at FROM user_account WHERE id = 1', true);
                    $old->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                    $old->close();
                    if (!$row || empty($row['username'])) {
                        continue;
                    }
                    $username = (string) $row['username'];
                    $existing = $this->findUserByName($db, $username);
                    if (!$existing) {
                        $stmt = $db->prepare(
                            'INSERT INTO users (username, password_hash, avatar, created_at, updated_at)
                             VALUES (:name, :hash, :avatar, :created, :updated)'
                        );
                        $stmt->bindValue(':name', $username, SQLITE3_TEXT);
                        $stmt->bindValue(':hash', (string) $row['password_hash'], SQLITE3_TEXT);
                        $stmt->bindValue(':avatar', '', SQLITE3_TEXT);
                        $stmt->bindValue(':created', (int) $row['created_at'], SQLITE3_INTEGER);
                        $stmt->bindValue(':updated', time(), SQLITE3_INTEGER);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $this->copyLegacyData($file, $username);
                } catch (\Throwable $e) {
                    // 单个旧库失败不影响其它账号。
                }
            }
        }

        $stmt = $db->prepare('INSERT OR REPLACE INTO schema_meta (meta_key, meta_value) VALUES (:k, :v)');
        $stmt->bindValue(':k', 'legacy_users_v1', SQLITE3_TEXT);
        $stmt->bindValue(':v', (string) time(), SQLITE3_TEXT);
        $stmt->execute();
        $stmt->close();
        $db->close();
    }

    private function copyLegacyData($oldPath, $username)
    {
        $dir = self::userDir($username);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $target = $dir . DIRECTORY_SEPARATOR . 'user-data.db';
        if (is_file($target) || !is_file($oldPath)) {
            return;
        }
        @copy($oldPath, $target);
    }

    private function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function setCookie($token)
    {
        $this->writeCookie($token, time() + self::COOKIE_LIFETIME, false);
    }

    private function clearCookie()
    {
        $this->writeCookie('', time() - 86400, true);
    }

    private function writeCookie($value, $expires, $clear)
    {
        if (headers_sent()) {
            return;
        }
        $options = array(
            'expires' => $expires,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        );
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            $options['secure'] = true;
        }
        if ($clear) {
            $options['expires'] = time() - 86400;
        }
        setcookie(self::COOKIE, $value, $options);
    }

    private function validUsername($username)
    {
        $username = trim((string) $username);
        if ($username === '' || mb_strlen($username, 'UTF-8') > 32) {
            return false;
        }
        if ($username === '.' || $username === '..' || strpos($username, "\0") !== false) {
            return false;
        }
        if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $username)) {
            return false;
        }
        if (!preg_match('/^[\p{L}\p{N}_.-]+$/u', $username)) {
            return false;
        }
        return true;
    }

    private static function normalizeUsername($username)
    {
        return mb_strtolower(trim((string) $username), 'UTF-8');
    }

    private static function storeRoot()
    {
        // 文件留在 store/，普通 SQLite；由 router.php / .htaccess 拒绝直接访问。
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'store';
    }

    private static function usersDbPath()
    {
        return self::storeRoot() . DIRECTORY_SEPARATOR . 'users.db';
    }

    private static function userDir($username)
    {
        return self::storeRoot() . DIRECTORY_SEPARATOR . (string) $username;
    }

    private static function legacyUsersDir()
    {
        return self::legacyDataRoot() . DIRECTORY_SEPARATOR . 'users';
    }

    private static function legacyUserDbPath($key)
    {
        return self::legacyUsersDir() . DIRECTORY_SEPARATOR . $key . '.db';
    }

    private static function legacyDataRoot()
    {
        // 旧版迁移目录也收进 store/，不再在 T: 根目录创建 Music-Searcher-data。
        return self::storeRoot() . DIRECTORY_SEPARATOR . 'legacy';
    }

    private function open($path)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('目录创建失败: ' . $dir);
        }
        $db = new \SQLite3($path);
        $db->enableExceptions(true);
        $db->busyTimeout(8000);
        $db->exec('PRAGMA journal_mode = WAL');
        $db->exec('PRAGMA synchronous = NORMAL');
        return $db;
    }
}
