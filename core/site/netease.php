<?php

namespace site;

/**
 * 网易云音乐接口
 *
 * 两条通道：
 *  - enhanced：本地 NeteaseCloudMusicApi Enhanced（http://localhost:3000），可取 320k 直链
 *  - legacy  ：music.163.com 公开 Web 接口（cloudsearch/pc + enhance/player/url + lyric），不提供 320k
 *
 * 启动时用一次极短的探测决定走哪条；enhanced 不可用或返回空结果时自动回退，
 * 并通过 self::$mode 让上层（index.php）回写响应头，由前端提示用户。
 */
class netease
{
    private static $apiBase = 'http://localhost:3000';
    private static $cookie = 'os=pc;';
    private static $webCookie = 'os=pc; appver=1.5.0.75771;';
    private static $webReferer = 'https://music.163.com/';
    private static $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';

    /** 本次请求实际使用的通道：enhanced / legacy */
    public static $mode = 'enhanced';

    /** enhanced 探测结果缓存（同一次请求内只探一次） */
    private static $apiReady = null;

    public static function search($query, $page, $limit = 10)
    {
        if (empty($query)) return;

        $limit = (int)$limit;
        if ($limit <= 0) $limit = 10;

        $offset = ($page - 1) * $limit;

        self::$mode = 'enhanced';
        if (self::apiReady()) {
            $songs = self::searchEnhanced($query, $limit, $offset);
            if (!empty($songs)) return $songs;
        }

        self::$mode = 'legacy';
        $songs = self::searchLegacy($query, $limit, $offset);
        if (!empty($songs)) return $songs;

        // 空结果不是“回退”，避免前端误报警告
        if (self::apiReady()) self::$mode = 'enhanced';
        return;
    }

    public static function getSong($songid, $multi = false)
    {
        if (empty($songid)) return;
        if ($multi) {
            if (!is_array($songid)) return;
            $ids = array_map('strval', $songid);
        } else {
            $ids = array_map('trim', explode(',', (string)$songid));
        }
        $ids = array_values(array_filter($ids, function ($v) { return $v !== ''; }));
        if (empty($ids)) return;

        self::$mode = 'enhanced';
        if (self::apiReady()) {
            $songs = self::getSongEnhanced($ids);
            if (!empty($songs)) return $songs;
        }

        self::$mode = 'legacy';
        $songs = self::getSongLegacy($ids);
        if (!empty($songs)) return $songs;

        if (self::apiReady()) self::$mode = 'enhanced';
        return;
    }

    // ==================== enhanced 通道 ====================

    private static function searchEnhanced($query, $limit, $offset)
    {
        $url = self::$apiBase . '/search?keywords=' . urlencode($query) . '&limit=' . $limit . '&offset=' . $offset . '&type=1';
        $data = json_decode((string)self::curl_get($url), true);

        if (empty($data['result']['songs'])) return;

        $items = [];
        foreach ($data['result']['songs'] as $value) {
            if (empty($value['id'])) continue;
            $items[] = self::normalize($value);
        }
        return self::hydrateEnhanced($items);
    }

    private static function getSongEnhanced(array $ids)
    {
        $data = json_decode((string)self::curl_get(self::$apiBase . '/song/detail?ids=' . implode(',', $ids)), true);
        if (empty($data['songs'])) return;

        $items = [];
        foreach ($data['songs'] as $value) {
            if (empty($value['id'])) continue;
            $items[] = self::normalize($value);
        }
        return self::hydrateEnhanced($items);
    }

    /** 统一成内部结构，兼容新旧两种歌曲字段（ar/al 与 artists/album） */
    private static function normalize(array $value)
    {
        $arList = isset($value['ar']) ? $value['ar'] : (isset($value['artists']) ? $value['artists'] : []);
        $authors = [];
        foreach ($arList as $ar) {
            if (isset($ar['name'])) $authors[] = $ar['name'];
        }

        $al = isset($value['al']) ? $value['al'] : (isset($value['album']) ? $value['album'] : []);

        return [
            'id'      => (string)$value['id'],
            'title'   => isset($value['name']) ? $value['name'] : '',
            'authors' => $authors,
            'album'   => isset($al['name']) ? $al['name'] : '',
            'albumId' => isset($al['id']) ? $al['id'] : '',
            'pic'     => isset($al['picUrl']) ? $al['picUrl'] : '',
            // 写进 ID3 的年与音轨号（没有就是空，前端跳过对应帧）
            'year'    => self::pickYear($value, $al),
            'trackNo' => isset($value['no']) ? (int)$value['no'] : 0,
            // 完整时长（秒）：search 用 dt，detail 用 duration，都是毫秒
            'duration' => self::toSeconds(
                isset($value['dt']) ? $value['dt'] : (isset($value['duration']) ? $value['duration'] : 0)
            ),
        ];
    }

    private static function pickYear(array $value, array $al)
    {
        foreach (array($al, $value) as $node) {
            if (!empty($node['publishTime'])) {
                $ts = (int)$node['publishTime'];
                if ($ts > 1000000000000) $ts = (int)($ts / 1000);
                if ($ts > 0) return (int)date('Y', $ts);
            }
        }
        return 0;
    }

    private static function toSeconds($ms)
    {
        $ms = (int)$ms;
        return $ms > 0 ? (int)round($ms / 1000) : 0;
    }

    private static function hydrateEnhanced(array $items)
    {
        $urls = [];
        foreach ($items as $item) {
            $id = $item['id'];
            $urls["std_$id"] = self::$apiBase . '/song/url/v1?id=' . $id . '&level=standard';
            $urls["url_320_$id"] = self::$apiBase . '/song/url/v1?id=' . $id . '&level=exhigh';
            $urls["lrc_$id"] = self::$apiBase . '/lyric?id=' . $id;
            if (empty($item['pic']) && !empty($item['albumId'])) {
                $urls["pic_$id"] = self::$apiBase . '/album?id=' . $item['albumId'];
            }
        }

        $responses = self::curl_multi_get($urls);

        $songs = [];
        foreach ($items as $item) {
            $id = $item['id'];

            $pic = $item['pic'];
            if (empty($pic) && !empty($responses["pic_$id"])) {
                $albumData = json_decode((string)$responses["pic_$id"], true);
                if (!empty($albumData['album']['picUrl'])) $pic = $albumData['album']['picUrl'];
            }
            $pic = self::fixPic($pic);

            $lrc = '';
            if (!empty($responses["lrc_$id"])) {
                $lrcData = json_decode((string)$responses["lrc_$id"], true);
                if (!empty($lrcData['lrc']['lyric'])) $lrc = $lrcData['lrc']['lyric'];
            }

            $url320 = '';
            $url320Info = null;
            if (!empty($responses["url_320_$id"])) {
                $urlData = json_decode((string)$responses["url_320_$id"], true);
                if (isset($urlData['data'][0])) $url320Info = $urlData['data'][0];
                if (!empty($url320Info['url'])) $url320 = $url320Info['url'];
            }

            $stdInfo = null;
            if (!empty($responses["std_$id"])) {
                $stdData = json_decode((string)$responses["std_$id"], true);
                if (isset($stdData['data'][0])) $stdInfo = $stdData['data'][0];
            }

            $stdUrl = $stdInfo && !empty($stdInfo['url']) ? $stdInfo['url'] : '';
            $unplayable = false;

            if ($stdInfo !== null && empty($stdUrl) && empty($url320)) {
                // 只信接口明确的“拿不到”错误码；偶发的空响应不判死，交给播放时的错误兜底
                $code = isset($stdInfo['code']) ? (int)$stdInfo['code'] : 0;
                if (in_array($code, array(404, 403, -110), true)) $unplayable = true;
            }

            $url = $stdUrl;
            if (empty($url) && empty($unplayable)) {
                $url = 'https://music.163.com/song/media/outer/url?id=' . $id . '.mp3';
            }
            if (empty($url) && !empty($url320)) $url = $url320;
            if ($unplayable) $url = '';

            // 实际能播多长 / 是否只是试听片段（网易云对 VIP 曲会返回 30s、45s 的片段）
            $clip = 0;
            $trial = false;
            $playInfo = ($stdInfo && !empty($stdUrl)) ? $stdInfo : $url320Info;
            if ($playInfo) {
                if (!empty($playInfo['time'])) $clip = self::toSeconds($playInfo['time']);
                if (!empty($playInfo['freeTrialInfo'])) $trial = true;
            }

            $songs[] = self::pack($item, $pic, $lrc, $url, $url320, $unplayable, $clip, $trial, $stdUrl);
        }
        return $songs;
    }

    // ==================== legacy 通道（music.163.com 公开接口） ====================

    private static function searchLegacy($query, $limit, $offset)
    {
        $body = http_build_query([
            's'      => $query,
            'type'   => 1,
            'limit'  => $limit,
            'offset' => $offset,
            'total'  => 'true',
        ]);

        $data = json_decode((string)self::curl_post('https://music.163.com/api/cloudsearch/pc', $body), true);
        if (empty($data['result']['songs'])) return;

        $items = [];
        foreach ($data['result']['songs'] as $value) {
            if (empty($value['id'])) continue;
            $items[] = self::normalize($value);
        }
        return self::hydrateLegacy($items);
    }

    private static function getSongLegacy(array $ids)
    {
        $url = 'https://music.163.com/api/song/detail?ids=' . urlencode(json_encode(array_values($ids)));
        $data = json_decode((string)self::curl_get($url, true), true);
        if (empty($data['songs'])) return;

        $items = [];
        foreach ($data['songs'] as $value) {
            if (empty($value['id'])) continue;
            $items[] = self::normalize($value);
        }
        return self::hydrateLegacy($items);
    }

    private static function hydrateLegacy(array $items)
    {
        $ids = array_column($items, 'id');

        // 一次批量拿到全部歌曲的可播直链
        $urlMap = [];
        if (!empty($ids)) {
            $apiUrl = 'https://music.163.com/api/song/enhance/player/url?ids=' . urlencode(json_encode($ids)) . '&br=128000';
            $urlData = json_decode((string)self::curl_get($apiUrl, true), true);
            if (!empty($urlData['data']) && is_array($urlData['data'])) {
                foreach ($urlData['data'] as $row) {
                    if (isset($row['id'])) $urlMap[(string)$row['id']] = $row;
                }
            }
        }

        $urls = [];
        foreach ($ids as $id) {
            $urls["lrc_$id"] = 'https://music.163.com/api/song/lyric?id=' . $id . '&lv=1&kv=1&tv=-1';
        }
        $responses = self::curl_multi_get($urls, true);

        $songs = [];
        foreach ($items as $item) {
            $id = $item['id'];

            $lrc = '';
            if (!empty($responses["lrc_$id"])) {
                $lrcData = json_decode((string)$responses["lrc_$id"], true);
                if (!empty($lrcData['lrc']['lyric'])) $lrc = $lrcData['lrc']['lyric'];
            }

            $row = isset($urlMap[$id]) ? $urlMap[$id] : null;
            $url = $row && !empty($row['url']) ? $row['url'] : '';
            $unplayable = empty($url);

            $clip = 0;
            $trial = false;
            if ($row) {
                if (!empty($row['time'])) $clip = self::toSeconds($row['time']);
                if (!empty($row['freeTrialInfo'])) $trial = true;
            }

            $songs[] = self::pack($item, self::fixPic($item['pic']), $lrc, $url, '', $unplayable, $clip, $trial);
        }
        return $songs;
    }

    // ==================== 公共 ====================

    private static function pack(array $item, $pic, $lrc, $url, $url320, $unplayable, $playDuration = 0, $trial = false, $urlCdn = null)
    {
        $duration = isset($item['duration']) ? (int)$item['duration'] : 0;
        $cdn = $urlCdn === null ? $url : $urlCdn;
        $legacy = 'https://music.163.com/song/media/outer/url?id=' . $item['id'] . '.mp3';
        return [
            'type'          => 'netease',
            'link'          => 'https://music.163.com/#/song?id=' . $item['id'],
            'songid'        => $item['id'],
            'title'         => $item['title'],
            'author'        => implode(',', $item['authors']),
            'lrc'           => $lrc,
            'url'           => $url,
            // 直链区三段：320k / 128k 传统（outer/url 跳转）/ 128k 新版（m701 这类 CDN 直链）
            'url_320'       => $url320,
            'url_cdn'       => $cdn,
            'url_legacy'    => $legacy,
            'url_320_same'  => self::sameAudio($cdn, $url320),
            'pic'           => $pic,
            'unplayable'    => (bool)$unplayable,
            'duration'      => $duration,
            'play_duration' => $playDuration > 0 ? $playDuration : $duration,
            'trial'         => (bool)$trial,
            'name'          => $item['title'],
            'artists'       => array_map(function ($name) { return ['name' => $name]; }, $item['authors']),
            'album'         => [
                'picUrl' => $pic,
                'name'   => $item['album'],
            ],
            'year'          => isset($item['year']) ? (int)$item['year'] : 0,
            'track_no'      => isset($item['trackNo']) ? (int)$item['trackNo'] : 0,
        ];
    }

    /**
     * 判断两条直链是否指向同一个音频文件。
     * 网易云 CDN 会把同一份文件挂到 m701 / m702 / m802 等多个镜像域名上，
     * 只有去掉域名和日期段后的文件名相同，才是同一份音频。
     */
    private static function sameAudio($a, $b)
    {
        if (empty($a) || empty($b)) return false;
        $tail = function ($u) {
            $path = parse_url($u, PHP_URL_PATH);
            if (!$path) return (string)$u;
            $segs = array_values(array_filter(explode('/', $path), 'strlen'));
            return (string)end($segs);
        };
        return $tail($a) === $tail($b);
    }

    private static function fixPic($pic)
    {
        if (empty($pic)) return '';
        $pic = str_replace('http://', 'https://', $pic);
        if (strpos($pic, '?param=') === false) $pic .= '?param=300x300';
        return $pic;
    }

    /** enhanced API 是否可用（1s 连接超时，避免拖慢搜索） */
    private static function apiReady()
    {
        if (self::$apiReady !== null) return self::$apiReady;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, self::$apiBase . '/search?keywords=a&type=1&limit=1&offset=0');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['User-Agent: ' . self::$ua]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode((string)$body, true);
        self::$apiReady = ($code === 200 && isset($json['result']));
        return self::$apiReady;
    }

    private static function baseHandle($url, $web = false)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $web ? 8 : 10);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        // 压缩传输 + 连接复用：一批 30 个请求能省下明显的时间
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_TCP_KEEPALIVE, 1);
        curl_setopt($ch, CURLOPT_FORBID_REUSE, false);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, false);

        $headers = ['User-Agent: ' . self::$ua];
        if ($web) {
            $headers[] = 'Referer: ' . self::$webReferer;
            curl_setopt($ch, CURLOPT_COOKIE, self::$webCookie);
        } elseif (!empty(self::$cookie)) {
            curl_setopt($ch, CURLOPT_COOKIE, self::$cookie);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        return $ch;
    }

    private static function curl_get($url, $web = false)
    {
        $ch = self::baseHandle($url, $web);
        $result = curl_exec($ch);
        curl_close($ch);
        return $result;
    }

    private static function curl_post($url, $body)
    {
        $ch = self::baseHandle($url, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $result = curl_exec($ch);
        curl_close($ch);
        return $result;
    }

    private static function curl_multi_get($urls, $web = false)
    {
        if (empty($urls)) return [];

        $mh = curl_multi_init();
        $chs = [];

        foreach ($urls as $key => $url) {
            $ch = self::baseHandle($url, $web);
            curl_multi_add_handle($mh, $ch);
            $chs[$key] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0) {
                // 默认 1s 的阻塞会让一批请求凭空慢好几秒
                if (curl_multi_select($mh, 0.2) === -1) usleep(5000);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $responses = [];
        foreach ($chs as $key => $ch) {
            $responses[$key] = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $responses;
    }
}