<?php
/**
 * 极简多语言支持。
 *
 * 语言文件位于 languages/<code>.lng，纯文本，一行一条：
 *   meta.name = 简体中文
 *   nav.history = 历史记录
 * 以 # 开头的行是注释。缺 key 时回退到 zh-CN。
 */
class i18n
{
    private static $available = null;
    private static $parsed = array();
    private static $code = 'zh-CN';
    private static $dict = array();

    public static function dir()
    {
        return dirname(__DIR__) . '/languages';
    }

    /** code => 语言自称（来自 meta.name） */
    public static function available()
    {
        if (self::$available !== null) {
            return self::$available;
        }

        $list = array();
        $files = glob(self::dir() . '/*.lng');
        if ($files) {
            sort($files);
            foreach ($files as $file) {
                $code = basename($file, '.lng');
                if (!preg_match('/^[A-Za-z0-9_-]+$/', $code)) continue;
                $rows = self::parse($file);
                $list[$code] = isset($rows['meta.name']) && $rows['meta.name'] !== ''
                    ? $rows['meta.name']
                    : $code;
            }
        }

        if (empty($list)) {
            $list['zh-CN'] = '简体中文';
        }

        self::$available = $list;
        return $list;
    }

    private static function parse($file)
    {
        if (isset(self::$parsed[$file])) {
            return self::$parsed[$file];
        }

        $rows = array();
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if ($lines) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || $line[0] === '[') continue;
                $pos = strpos($line, '=');
                if ($pos === false) continue;
                $key = trim(substr($line, 0, $pos));
                if ($key === '') continue;
                $rows[$key] = str_replace(array('\\n', '\\t'), array("\n", "\t"), trim(substr($line, $pos + 1)));
            }
        }

        self::$parsed[$file] = $rows;
        return $rows;
    }

    /** auto / 指定 code / 浏览器语言 → 实际使用的 code */
    public static function resolve($pref)
    {
        $list = self::available();
        $pref = trim((string) $pref);

        if ($pref !== '' && $pref !== 'auto' && isset($list[$pref])) {
            return $pref;
        }

        $header = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '';
        if ($header === '') {
            return isset($list['zh-CN']) ? 'zh-CN' : key($list);
        }

        $best = null;
        $bestScore = -1;
        foreach (explode(',', $header) as $index => $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(trim($bits[0]));
            if ($tag === '' || $tag === '*') continue;

            $quality = 1.0;
            if (isset($bits[1]) && stripos($bits[1], 'q=') !== false) {
                $quality = (float) substr($bits[1], stripos($bits[1], 'q=') + 2);
            }
            $primary = explode('-', $tag);
            $primary = $primary[0];

            foreach ($list as $code => $name) {
                $lower = strtolower($code);
                $codePrimary = explode('-', $lower);
                $codePrimary = $codePrimary[0];

                if ($lower !== $tag && $codePrimary !== $primary) continue;

                // 完全一致优先，其次看 q 值，再其次看请求头里的先后顺序
                $score = $quality * 100 + ($lower === $tag ? 10 : 0) - $index * 0.01;
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $code;
                }
            }
        }

        if ($best !== null) {
            return $best;
        }

        return isset($list['zh-CN']) ? 'zh-CN' : key($list);
    }

    /** 载入语言包（zh-CN 作为兜底基底） */
    public static function boot($pref = 'auto')
    {
        self::$code = self::resolve($pref);

        $base = self::parse(self::dir() . '/zh-CN.lng');
        $dict = $base;

        // 第二层兜底：英文。新增语言可以只翻主界面，未翻译的提示语退回英文而不是中文。
        // 注意：zh-CN 是基底，不能再被英文覆盖，否则中文界面会变成英文。
        if (self::$code !== 'zh-CN' && self::$code !== 'en-US' && is_file(self::dir() . '/en-US.lng')) {
            foreach (self::parse(self::dir() . '/en-US.lng') as $key => $value) {
                if ($value !== '') {
                    $dict[$key] = $value;
                }
            }
        }

        if (self::$code !== 'zh-CN') {
            $target = self::parse(self::dir() . '/' . self::$code . '.lng');
            foreach ($target as $key => $value) {
                if ($value !== '') {
                    $dict[$key] = $value;
                }
            }
        }

        self::$dict = $dict;
        return self::$code;
    }

    public static function code()
    {
        return self::$code;
    }

    public static function name()
    {
        $list = self::available();
        return isset($list[self::$code]) ? $list[self::$code] : self::$code;
    }

    public static function dict()
    {
        return self::$dict;
    }

    public static function t($key, $default = '')
    {
        if (isset(self::$dict[$key])) {
            return self::$dict[$key];
        }
        return $default !== '' ? $default : $key;
    }
}

if (!function_exists('ms_t')) {
    function ms_t($key, $default = '')
    {
        return i18n::t($key, $default);
    }
}