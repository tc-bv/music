<?php

namespace history;

/**
 * 搜索 / 播放 / 下载历史存储。
 *
 * 三类记录分表保存，避免单表无限膨胀；地址只保存歌曲页面 link，
 * 不保存带时效的 url / url_320 音频直链。历史库是普通 SQLite（WAL），
 * 位于当前用户的 store/<用户名>/user-data.db。
 * 歌词正文统一按内容 sha256 存放在所有用户共用的 store/lyric/<hash>.lrc，
 * 用户数据库 lyrics 字段只保存 64 位 hash。
 */
class Store
{
    /** @var \SQLite3 */
    private $db;
    private $path;
    private $lyricDir;
    /** @var \SQLite3|null */
    private $refDb = null;
    private $lastInsertedLyricsHash = '';

    private const KINDS = array('search', 'play', 'download');

    private const TABLES = array(
        'search' => 'search_results',
        'play' => 'play_history',
        'download' => 'download_history',
    );

    private const QUERY_TABLE = 'search_queries';

    private const SOURCE_NAMES = array(
        'netease'   => '网易云',
        'qq'        => 'QQ音乐',
        'kugou'     => '酷狗',
        'kuwo'      => '酷我',
        'baidu'     => '千千',
        '1ting'     => '一听',
        'migu'      => '咪咕',
        'lizhi'     => '荔枝',
        'qingting'  => '蜻蜓',
        'ximalaya'  => '喜马拉雅',
        '5singyc'   => '5sing原创',
        '5singfc'   => '5sing翻唱',
        'kg'        => '全民K歌',
    );

    public function __construct($path, $lyricDir = null)
    {
        $this->path = $path;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // 所有用户共用 store/lyric/<sha256>.lrc；用户库里只保存 hash。
        $this->lyricDir = $lyricDir !== null && $lyricDir !== ''
            ? rtrim((string) $lyricDir, DIRECTORY_SEPARATOR)
            : dirname(dirname($path)) . DIRECTORY_SEPARATOR . 'lyric';
        if (!is_dir($this->lyricDir)) {
            @mkdir($this->lyricDir, 0775, true);
        }

        $this->db = new \SQLite3($path);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(8000);
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->db->exec('PRAGMA synchronous = NORMAL');
        $this->db->exec('PRAGMA foreign_keys = ON');
        foreach (array(
            'PRAGMA cache_size = -16384',
            'PRAGMA mmap_size = 67108864',
            'PRAGMA temp_store = FILE',
            'PRAGMA journal_size_limit = 33554432',
            'PRAGMA wal_autocheckpoint = 1000',
            'PRAGMA cache_spill = ON',
        ) as $pragma) {
            try { $this->db->exec($pragma); } catch (\Throwable $e) {}
        }
        $this->migrate();
    }

    private function migrate()
    {
        foreach (self::TABLES as $table) {
            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS ' . $table . ' (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    query TEXT NOT NULL DEFAULT \'\',
                    filter TEXT NOT NULL DEFAULT \'\',
                    source TEXT NOT NULL DEFAULT \'\',
                    source_name TEXT NOT NULL DEFAULT \'\',
                    songid TEXT NOT NULL DEFAULT \'\',
                    title TEXT NOT NULL DEFAULT \'\',
                    artist TEXT NOT NULL DEFAULT \'\',
                    lyrics TEXT NOT NULL DEFAULT \'\',
                    cover TEXT NOT NULL DEFAULT \'\',
                    address TEXT NOT NULL DEFAULT \'\',
                    quality TEXT NOT NULL DEFAULT \'\',
                    page INTEGER NOT NULL DEFAULT 0,
                    created_at INTEGER NOT NULL DEFAULT 0
                )'
            );
            $this->db->exec('CREATE INDEX IF NOT EXISTS idx_' . $table . '_title ON ' . $table . '(title)');
            $this->db->exec('CREATE INDEX IF NOT EXISTS idx_' . $table . '_artist ON ' . $table . '(artist)');
            $this->db->exec('CREATE INDEX IF NOT EXISTS idx_' . $table . '_created ON ' . $table . '(created_at DESC, id DESC)');
        }

        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::QUERY_TABLE . ' (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                query TEXT NOT NULL DEFAULT \'\',
                filter TEXT NOT NULL DEFAULT \'\',
                source TEXT NOT NULL DEFAULT \'\',
                source_name TEXT NOT NULL DEFAULT \'\',
                page INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL DEFAULT 0
            )'
        );

        $this->db->exec('CREATE INDEX IF NOT EXISTS idx_' . self::QUERY_TABLE . '_created ON ' . self::QUERY_TABLE . '(created_at DESC, id DESC)');

        $this->migrateLegacyTable();
        $this->migrateLyricsToSharedFiles();
    }

    private function migrateLegacyTable()
    {
        $exists = $this->db->querySingle(
            "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'records'"
        );
        if (!$exists) {
            return;
        }

        $this->db->exec('BEGIN IMMEDIATE');
        try {
            foreach (self::TABLES as $kind => $table) {
                $stmt = $this->db->prepare(
                    'INSERT INTO ' . $table . '
                     (query, filter, source, source_name, songid, title, artist, lyrics,
                      cover, address, quality, page, created_at)
                     SELECT query, filter, source, source_name, songid, title, artist, lyrics,
                            cover, address, quality, page, created_at
                     FROM records WHERE kind = :kind'
                );
                $stmt->bindValue(':kind', $kind, SQLITE3_TEXT);
                $stmt->execute();
                $stmt->close();
            }
            $this->db->exec('DROP TABLE records');
            $this->db->exec('COMMIT');
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public static function kinds()
    {
        return self::KINDS;
    }

    public static function sourceNames()
    {
        return self::SOURCE_NAMES;
    }

    public function recordMany(array $rows)
    {
        $count = 0;
        $hashes = array();
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            foreach ($rows as $row) {
                if ($this->insertOne($row)) {
                    $count++;
                    if ($this->lastInsertedLyricsHash !== '') {
                        $hashes[] = $this->lastInsertedLyricsHash;
                    }
                }
            }
            $this->db->exec('COMMIT');
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
        if ($hashes) {
            $this->adjustRefs(array_count_values($hashes), 1);
        }
        return $count;
    }

    /**
     * 记录每次搜索框提交的关键词；与结果行分开存，历史面板可单独查看。
     */
    public function recordQuery($query, $filter = '', $source = '', $page = 0)
    {
        $query = $this->text($query, 500);
        if ($query === '') {
            return false;
        }
        $filter = $this->text($filter, 16);
        $source = $this->text($source, 32);
        $sourceName = $this->text(self::SOURCE_NAMES[$source] ?? $source, 64);
        $page = max(0, (int) $page);

        $stmt = $this->db->prepare(
            'INSERT INTO ' . self::QUERY_TABLE . '
             (query, filter, source, source_name, page, created_at)
             VALUES (:query, :filter, :source, :source_name, :page, :created_at)'
        );
        $stmt->bindValue(':query', $query, SQLITE3_TEXT);
        $stmt->bindValue(':filter', $filter, SQLITE3_TEXT);
        $stmt->bindValue(':source', $source, SQLITE3_TEXT);
        $stmt->bindValue(':source_name', $sourceName, SQLITE3_TEXT);
        $stmt->bindValue(':page', $page, SQLITE3_INTEGER);
        $stmt->bindValue(':created_at', time(), SQLITE3_INTEGER);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool) $ok;
    }

    private function migrateLyricsToSharedFiles()
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_meta (
                meta_key TEXT PRIMARY KEY,
                meta_value TEXT NOT NULL DEFAULT \'\'
            )'
        );
        $done = $this->db->querySingle("SELECT 1 FROM schema_meta WHERE meta_key = 'lyrics_shared_v1'");
        if ($done) {
            return;
        }

        foreach (self::TABLES as $table) {
            $this->db->exec('BEGIN IMMEDIATE');
            try {
                $result = $this->db->query('SELECT id, lyrics FROM ' . $table . ' WHERE length(lyrics) > 0');
                while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                    $value = (string) $row['lyrics'];
                    if (preg_match('/^[a-f0-9]{64}$/', $value)) {
                        continue;
                    }
                    $hash = $this->saveLyrics($value);
                    if ($hash === '') {
                        continue;
                    }
                    $stmt = $this->db->prepare('UPDATE ' . $table . ' SET lyrics = :hash WHERE id = :id');
                    $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
                    $stmt->bindValue(':id', (int) $row['id'], SQLITE3_INTEGER);
                    $stmt->execute();
                    $stmt->close();
                }
                $result->finalize();
                $this->db->exec('COMMIT');
            } catch (\Throwable $e) {
                $this->db->exec('ROLLBACK');
                throw $e;
            }
        }

        $stmt = $this->db->prepare('INSERT OR REPLACE INTO schema_meta (meta_key, meta_value) VALUES (:k, :v)');
        $stmt->bindValue(':k', 'lyrics_shared_v1', SQLITE3_TEXT);
        $stmt->bindValue(':v', (string) time(), SQLITE3_TEXT);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * 把歌词正文存入所有用户共用的 store/lyric/<sha256>.lrc，并返回 hash。
     * 已经存在的 hash 不重复写文件；用户数据库只保存这 64 位 hash。
     */
    private function saveLyrics($value)
    {
        $value = $this->normalizeLyricText($value);
        if ($value === '') {
            return '';
        }

        $hash = hash('sha256', $value);
        $path = $this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc';
        if (is_file($path)) {
            return $hash;
        }

        if (!is_dir($this->lyricDir)) {
            @mkdir($this->lyricDir, 0775, true);
        }
        $tmp = @tempnam($this->lyricDir, '.lrc-');
        if ($tmp === false) {
            return '';
        }
        $ok = @file_put_contents($tmp, $value);
        if ($ok === false) {
            @unlink($tmp);
            return '';
        }
        @chmod($tmp, 0644);
        if (!@rename($tmp, $path)) {
            // 另一个请求可能刚好写入了同名文件，只要文件存在就算成功。
            @unlink($tmp);
            if (!is_file($path)) {
                return '';
            }
        }
        return $hash;
    }

    private function readLyrics($hash)
    {
        $hash = (string) $hash;
        if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
            return '';
        }
        $path = $this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc';
        if (!is_file($path)) {
            return '';
        }
        $value = @file_get_contents($path);
        return is_string($value) ? $value : '';
    }

    private function normalizeLyricText($value)
    {
        $value = is_scalar($value) ? (string) $value : '';
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
        $value = str_replace(array("\r\n", "\r"), "\n", $value);
        return trim($value);
    }

    private function hashFromRow(array $row)
    {
        $value = $row['lyrics'] ?? $row['lrc'] ?? $row['lyrics_hash'] ?? '';
        $value = is_scalar($value) ? (string) $value : '';
        if ($value === '') {
            return '';
        }

        // 前端可以只提交 hash；只有文件确实存在时才落库。
        if (preg_match('/^[a-f0-9]{64}$/', trim($value))) {
            $hash = trim($value);
            return is_file($this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc') ? $hash : '';
        }
        return $this->saveLyrics($value);
    }

    private function lyricRefDb()
    {
        if ($this->refDb instanceof \SQLite3) {
            return $this->refDb;
        }
        $root = dirname($this->lyricDir);
        $path = $root . DIRECTORY_SEPARATOR . 'lyric-refs.db';
        if (!is_dir($root)) {
            @mkdir($root, 0775, true);
        }
        try {
            $db = new \SQLite3($path);
            $db->enableExceptions(true);
            $db->busyTimeout(8000);
            $db->exec('PRAGMA journal_mode = WAL');
            $db->exec('PRAGMA synchronous = NORMAL');
            $db->exec(
                'CREATE TABLE IF NOT EXISTS refs (
                    hash TEXT PRIMARY KEY,
                    refs INTEGER NOT NULL DEFAULT 0,
                    bytes INTEGER NOT NULL DEFAULT 0,
                    updated_at INTEGER NOT NULL DEFAULT 0
                )'
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_refs_refs ON refs(refs)');
            $this->refDb = $db;
            return $this->refDb;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array $counts hash => 对应记录数量
     * @param int $delta +1 或 -1
     */
    private function adjustRefs(array $counts, $delta)
    {
        if (!$counts || $delta === 0) {
            return;
        }
        $db = $this->lyricRefDb();
        if (!$db) {
            return;
        }

        try {
            $db->exec('BEGIN IMMEDIATE');
            $stmt = $db->prepare(
                'UPDATE refs
                 SET refs = MAX(0, refs + :delta),
                     bytes = CASE WHEN :bytes > 0 THEN :bytes ELSE bytes END,
                     updated_at = :updated
                 WHERE hash = :hash'
            );
            $insert = $db->prepare(
                'INSERT OR IGNORE INTO refs (hash, refs, bytes, updated_at)
                 VALUES (:hash, :refs, :bytes, :updated)'
            );
            $peek = $db->prepare('SELECT refs FROM refs WHERE hash = :hash');
            $now = time();
            $dead = array();
            foreach ($counts as $hash => $count) {
                $hash = (string) $hash;
                $count = (int) $count;
                if ($count <= 0 || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                    continue;
                }
                $change = $delta * $count;
                $bytes = 0;
                $file = $this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc';
                if ($delta > 0 && is_file($file)) {
                    $bytes = (int) @filesize($file);
                }
                $stmt->bindValue(':delta', $change, SQLITE3_INTEGER);
                $stmt->bindValue(':bytes', $bytes, SQLITE3_INTEGER);
                $stmt->bindValue(':updated', $now, SQLITE3_INTEGER);
                $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
                $stmt->execute();
                $changed = $db->changes();
                $stmt->reset();
                if ($changed === 0 && $change > 0) {
                    $insert->bindValue(':hash', $hash, SQLITE3_TEXT);
                    $insert->bindValue(':refs', $change, SQLITE3_INTEGER);
                    $insert->bindValue(':bytes', $bytes, SQLITE3_INTEGER);
                    $insert->bindValue(':updated', $now, SQLITE3_INTEGER);
                    $insert->execute();
                    $insert->reset();
                } elseif ($delta < 0 && $changed > 0) {
                    $peek->bindValue(':hash', $hash, SQLITE3_TEXT);
                    $row = $peek->execute()->fetchArray(SQLITE3_ASSOC);
                    $peek->reset();
                    if (!$row || (int) $row['refs'] <= 0) {
                        $dead[] = $hash;
                    }
                }
            }
            $stmt->close();
            $insert->close();
            $peek->close();
            $db->exec('COMMIT');
            foreach ($dead as $hash) {
                $this->dropDeadLyric($hash);
            }
        } catch (\Throwable $e) {
            try { $db->exec('ROLLBACK'); } catch (\Throwable $e2) {}
        }
    }

    /**
     * 引用数归零后删除 refs 条目和共享歌词文件；文件删不掉时保留 0 条目，
     * 让“清理死歌词”可以重试，不会产生无条目的孤儿文件。
     */
    private function dropDeadLyric($hash)
    {
        $hash = (string) $hash;
        if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
            return false;
        }
        $file = $this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc';
        if (is_file($file) && !@unlink($file)) {
            return false;
        }
        $db = $this->lyricRefDb();
        if (!$db) {
            return false;
        }
        $stmt = $db->prepare('DELETE FROM refs WHERE hash = :hash');
        $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    private function collectLyricCounts($kind)
    {
        $tables = array();
        if ($kind === 'all' || $kind === '') {
            $tables = array_values(self::TABLES);
        } elseif (isset(self::TABLES[$kind])) {
            $tables = array(self::TABLES[$kind]);
        }

        $counts = array();
        foreach ($tables as $table) {
            $result = $this->db->query(
                'SELECT lyrics, COUNT(*) AS c FROM ' . $table . " WHERE length(lyrics) = 64 GROUP BY lyrics"
            );
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $hash = (string) $row['lyrics'];
                if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
                    continue;
                }
                $counts[$hash] = ($counts[$hash] ?? 0) + (int) $row['c'];
            }
            $result->finalize();
        }
        return $counts;
    }

    /**
     * 注销用户前释放该用户所有歌词引用。
     */
    public function releaseAllReferences()
    {
        $counts = $this->collectLyricCounts('all');
        $this->adjustRefs($counts, -1);
    }

    /**
     * 只依赖全局 refs 表清理：删除引用计数 <= 0 的条目及其歌词文件。
     * 不扫描用户历史库；正常记录/清空历史时计数已经维护好。
     */
    public function cleanLyrics()
    {
        @set_time_limit(0);
        $db = $this->lyricRefDb();
        if (!$db) {
            throw new \RuntimeException('歌词引用库不可用');
        }

        $hashes = array();
        $result = $db->query('SELECT hash FROM refs WHERE refs <= 0');
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $hash = (string) $row['hash'];
            if (preg_match('/^[a-f0-9]{64}$/', $hash)) {
                $hashes[] = $hash;
            }
        }
        $result->finalize();

        $removed = 0;
        $bytes = 0;
        foreach ($hashes as $hash) {
            $file = $this->lyricDir . DIRECTORY_SEPARATOR . $hash . '.lrc';
            $size = is_file($file) ? (int) @filesize($file) : 0;
            if ($this->dropDeadLyric($hash) && $size > 0) {
                $removed++;
                $bytes += $size;
            }
        }

        $remaining = (int) $db->querySingle('SELECT COUNT(*) FROM refs WHERE refs > 0');
        return array('removed' => $removed, 'bytes' => $bytes, 'remaining' => $remaining);
    }

    private function insertOne(array $row)
    {
        $this->lastInsertedLyricsHash = '';
        $kind = isset($row['kind']) ? (string) $row['kind'] : '';
        if (!isset(self::TABLES[$kind])) {
            return false;
        }

        $title = $this->text($row['title'] ?? '', 500);
        if ($title === '') {
            return false;
        }

        $source = $this->text($row['source'] ?? $row['type'] ?? '', 32);
        $sourceName = $this->text(
            $row['source_name'] ?? (self::SOURCE_NAMES[$source] ?? $source),
            64
        );
        $songid = $this->text($row['songid'] ?? '', 191);
        $artist = $this->text($row['artist'] ?? $row['author'] ?? '', 500);
        $lyricsHash = $this->hashFromRow($row);
        $cover = $this->text($row['cover'] ?? $row['pic'] ?? '', 2048);
        $address = $this->pageAddress($row);
        $quality = $this->text($row['quality'] ?? '', 64);
        $query = $this->text($row['query'] ?? '', 500);
        $filter = $this->text($row['filter'] ?? '', 16);
        $page = max(0, (int) ($row['page'] ?? 0));
        $createdAt = time();
        $table = self::TABLES[$kind];

        $stmt = $this->db->prepare(
            'INSERT INTO ' . $table . '
             (query, filter, source, source_name, songid, title, artist, lyrics,
              cover, address, quality, page, created_at)
             VALUES
             (:query, :filter, :source, :source_name, :songid, :title, :artist, :lyrics,
              :cover, :address, :quality, :page, :created_at)'
        );
        $stmt->bindValue(':query', $query, SQLITE3_TEXT);
        $stmt->bindValue(':filter', $filter, SQLITE3_TEXT);
        $stmt->bindValue(':source', $source, SQLITE3_TEXT);
        $stmt->bindValue(':source_name', $sourceName, SQLITE3_TEXT);
        $stmt->bindValue(':songid', $songid, SQLITE3_TEXT);
        $stmt->bindValue(':title', $title, SQLITE3_TEXT);
        $stmt->bindValue(':artist', $artist, SQLITE3_TEXT);
        $stmt->bindValue(':lyrics', $lyricsHash, SQLITE3_TEXT);
        $stmt->bindValue(':cover', $cover, SQLITE3_TEXT);
        $stmt->bindValue(':address', $address, SQLITE3_TEXT);
        $stmt->bindValue(':quality', $quality, SQLITE3_TEXT);
        $stmt->bindValue(':page', $page, SQLITE3_INTEGER);
        $stmt->bindValue(':created_at', $createdAt, SQLITE3_INTEGER);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            $this->lastInsertedLyricsHash = $lyricsHash;
        }
        return (bool) $ok;
    }

    private function pageAddress(array $row)
    {
        $candidate = (string) ($row['link'] ?? $row['address'] ?? '');
        if ($candidate === '' || !preg_match('#^https?://#i', $candidate)) {
            return '';
        }

        $lower = strtolower($candidate);
        $directMarkers = array(
            '/song/media/outer/',
            'music.163.com/song/media',
            'music.126.net',
            'stream.qqmusic.qq.com',
            'isure.stream.qqmusic.qq.com',
            'ws.stream.qqmusic.qq.com',
            'kuwo.cn/url',
            '.mp3',
            '.m4a',
            '.flac',
            '.wav',
            '.ogg',
            '.aac',
            '.ape',
            '.wma',
        );
        foreach ($directMarkers as $marker) {
            if (strpos($lower, $marker) !== false) {
                return '';
            }
        }
        return $this->text($candidate, 2048);
    }

    private function text($value, $max)
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = trim($value);
        if (function_exists('mb_substr')) {
            $value = mb_substr($value, 0, $max, 'UTF-8');
        } else {
            $value = substr($value, 0, $max);
        }
        return $value;
    }

    public function listRecords($kind, $q, $limit, $offset)
    {
        $kind = ($kind === 'query' || isset(self::TABLES[$kind])) ? $kind : '';
        $q = $this->text($q, 200);
        $limit = max(1, min(100, (int) $limit));
        $offset = max(0, (int) $offset);

        $songWhere = '';
        $queryWhere = '';
        $params = array();
        if ($q !== '') {
            $songWhere = ' WHERE title LIKE :q OR artist LIKE :q OR query LIKE :q OR songid LIKE :q OR source_name LIKE :q';
            $queryWhere = ' WHERE query LIKE :q OR source_name LIKE :q OR filter LIKE :q';
            $params[':q'] = '%' . $q . '%';
        }

        $songSelect = function ($kindName, $table) {
            return 'SELECT id, \'' . $kindName . '\' AS kind, query, filter, source, source_name, songid,
                       title, artist, cover, address, quality, page, created_at,
                       CASE WHEN length(lyrics) > 0 THEN 1 ELSE 0 END AS has_lyrics,
                       lyrics AS lyrics_hash, \'\' AS lyrics_preview
                FROM ' . $table;
        };

        $querySelect = 'SELECT id, \'query\' AS kind, query, filter, source, source_name,
                               \'\' AS songid, \'\' AS title, \'\' AS artist, \'\' AS cover,
                               \'\' AS address, \'\' AS quality, page, created_at,
                               0 AS has_lyrics, \'\' AS lyrics_hash, \'\' AS lyrics_preview
                        FROM ' . self::QUERY_TABLE;

        if ($kind !== '') {
            if ($kind === 'query') {
                $sql = $querySelect . $queryWhere;
            } else {
                $sql = $songSelect($kind, self::TABLES[$kind]) . $songWhere;
            }
            $stmt = $this->db->prepare(
                $sql . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, SQLITE3_TEXT);
            }
            $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
            $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);
            $result = $stmt->execute();
            $rows = array();
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = $row;
            }
            $result->finalize();
            $stmt->close();
            return $rows;
        }

        // “全部”不把四张表 UNION 成完整结果再排序：每张表只取前 limit+offset 条，
        // 在 PHP 中归并后再切片。几万条历史时不会一次性物化全部行。
        $fetch = max($limit, $limit + $offset);
        $rows = array();
        $sources = array(array('query', self::QUERY_TABLE));
        foreach (self::TABLES as $kindName => $table) {
            $sources[] = array($kindName, $table);
        }

        foreach ($sources as $source) {
            list($kindName, $table) = $source;
            $sql = ($kindName === 'query' ? $querySelect : $songSelect($kindName, $table));
            $where = ($kindName === 'query' ? $queryWhere : $songWhere);
            $stmt = $this->db->prepare(
                $sql . $where . ' ORDER BY created_at DESC, id DESC LIMIT :fetch'
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, SQLITE3_TEXT);
            }
            $stmt->bindValue(':fetch', $fetch, SQLITE3_INTEGER);
            $result = $stmt->execute();
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = $row;
            }
            $result->finalize();
            $stmt->close();
        }

        usort($rows, function ($a, $b) {
            $ta = (int) ($a['created_at'] ?? 0);
            $tb = (int) ($b['created_at'] ?? 0);
            if ($ta === $tb) {
                return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
            }
            return $tb <=> $ta;
        });

        return array_slice($rows, $offset, $limit);
    }


    public function detail($id, $kind = '')
    {
        $id = (int) $id;
        $kind = isset(self::TABLES[$kind]) ? $kind : '';
        $kinds = $kind !== '' ? array($kind) : self::KINDS;

        foreach ($kinds as $kindName) {
            $table = self::TABLES[$kindName];
            $stmt = $this->db->prepare(
                'SELECT *, \'' . $kindName . '\' AS kind FROM ' . $table . ' WHERE id = :id'
            );
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
            $row = $result->fetchArray(SQLITE3_ASSOC);
            $result->finalize();
            $stmt->close();
            if ($row) {
                $row['lyrics_hash'] = isset($row['lyrics']) ? (string) $row['lyrics'] : '';
                $row['lyrics'] = $this->readLyrics($row['lyrics_hash']);
                $row['has_lyrics'] = $row['lyrics'] !== '' ? 1 : 0;
                return $row;
            }
        }
        return null;
    }

    public function clear($kind)
    {
        if ($kind === 'all' || $kind === '') {
            $counts = $this->collectLyricCounts('all');
            $deleted = 0;
            foreach (self::TABLES as $table) {
                $this->db->exec('DELETE FROM ' . $table);
                $deleted += $this->db->changes();
            }
            $this->db->exec('DELETE FROM ' . self::QUERY_TABLE);
            $deleted += $this->db->changes();
            $this->adjustRefs($counts, -1);
            return $deleted;
        }
        if ($kind === 'query') {
            $this->db->exec('DELETE FROM ' . self::QUERY_TABLE);
            return $this->db->changes();
        }
        if (!isset(self::TABLES[$kind])) {
            throw new \InvalidArgumentException('未知的历史类型');
        }
        $counts = $this->collectLyricCounts($kind);
        $this->db->exec('DELETE FROM ' . self::TABLES[$kind]);
        $deleted = $this->db->changes();
        $this->adjustRefs($counts, -1);
        return $deleted;
    }

    public function stats()
    {
        $stats = array('search' => 0, 'query' => 0, 'play' => 0, 'download' => 0, 'all' => 0);
        foreach (self::TABLES as $kind => $table) {
            $total = (int) $this->db->querySingle('SELECT COUNT(*) FROM ' . $table);
            $stats[$kind] = $total;
            $stats['all'] += $total;
        }
        $queryTotal = (int) $this->db->querySingle('SELECT COUNT(*) FROM ' . self::QUERY_TABLE);
        $stats['query'] = $queryTotal;
        $stats['all'] += $queryTotal;
        return $stats;
    }

    public function close()
    {
        if ($this->refDb instanceof \SQLite3) {
            $this->refDb->close();
            $this->refDb = null;
        }
        $this->db->close();
    }
}
