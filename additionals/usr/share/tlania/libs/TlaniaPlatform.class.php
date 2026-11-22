<?php
/*
 * Tlania platform layer (T14.1): the service names, paths, users and package names that
 * differ between platforms, read from one data file. There is no OS detection: the installed
 * data file is the platform.
 *
 * Data file: /usr/share/tlania/platform.d/debian13.conf, lines "key=value", "#" comments,
 * blank lines; no quoting, no expansion; key and value are trimmed; a value may contain "=".
 * The file is parsed, never included, sourced or evaluated. The shell twin is
 * /usr/share/tlania/platform.sh and accepts exactly the same files.
 *
 * Location: this canonical copy is root-owned under /usr/share/tlania/libs/; root helpers load
 * it from there only. Web code loads it through the one-line stub
 * /var/www/html/libs/TlaniaPlatform.class.php.
 *
 * Test overrides (no environment variable is read):
 *   $GLOBALS['TLANIA_PLATFORM']      array key => value, wins per key
 *   $GLOBALS['TLANIA_PLATFORM_FILE'] path of another data file
 * When the effective uid is 0 the data file must be owned by root and not writable by group
 * or others, otherwise it is refused.
 */
if (!class_exists('TlaniaPlatform', FALSE)) {

final class TlaniaPlatform
{
    const DEFAULT_FILE = '/usr/share/tlania/platform.d/debian13.conf';
    const KEY_PATTERN = '/^[A-Za-z0-9_.-]+$/';

    /** @var array path => array('sig' => string, 'map' => array) */
    private static $cache = array();

    /**
     * Value of a key. Throws RuntimeException naming the key when it is unknown or empty.
     */
    public static function get($key)
    {
        $key = (string)$key;
        $override = self::overrides();
        if (array_key_exists($key, $override)) {
            $v = (string)$override[$key];
            if ($v === '') throw new RuntimeException("Tlania platform key '$key' is empty (override)");
            return $v;
        }
        try {
            $map = self::fileMap();
        } catch (RuntimeException $e) {
            throw new RuntimeException("Tlania platform key '$key' cannot be read: ".$e->getMessage(), 0, $e);
        }
        if (!array_key_exists($key, $map))
            throw new RuntimeException("Tlania platform key '$key' is unknown (".self::dataFile().")");
        if ($map[$key] === '')
            throw new RuntimeException("Tlania platform key '$key' is empty (".self::dataFile().")");
        return $map[$key];
    }

    /** systemd unit of a logical service: get("unit.$name") plus ".service". */
    public static function unit($name)
    {
        return self::get("unit.$name").'.service';
    }

    /** Package name of a logical package name: pkg.<name> when present, else the name itself. */
    public static function pkg($name)
    {
        return self::has("pkg.$name") ? self::get("pkg.$name") : (string)$name;
    }

    /** TRUE when the key resolves to a non-empty value. */
    public static function has($key)
    {
        try {
            self::get($key);
            return TRUE;
        } catch (RuntimeException $e) {
            return FALSE;
        }
    }

    /** Every key of the data file, with the overrides applied. */
    public static function all()
    {
        $map = self::fileMap();
        foreach (self::overrides() as $k => $v) $map[(string)$k] = (string)$v;
        return $map;
    }

    /**
     * Parse a data file. $euid is the effective uid the ownership rule applies to (NULL = the
     * real one); tests pass 0 to check the root rule without being root.
     * Throws RuntimeException on an unreadable, unsafe or malformed file.
     */
    public static function parseFile($path, $euid = NULL)
    {
        if (is_null($euid)) $euid = self::euid();
        // no "@": callers may run an error handler that turns warnings into exceptions
        if (!is_file($path) || !is_readable($path)) throw new RuntimeException("cannot open platform data file $path");
        $fh = fopen($path, 'rb');
        if ($fh === FALSE) throw new RuntimeException("cannot open platform data file $path");
        try {
            $st = fstat($fh);
            if ($st === FALSE || ($st['mode'] & 0170000) != 0100000)
                throw new RuntimeException("platform data file $path is not a regular file");
            if ((int)$euid === 0) {
                if ($st['mode'] & 0022)
                    throw new RuntimeException("platform data file $path is group- or world-writable");
                if ($st['uid'] != 0)
                    throw new RuntimeException("platform data file $path is not owned by root");
            }
            $text = stream_get_contents($fh);
        } finally {
            fclose($fh);
        }
        if ($text === FALSE) throw new RuntimeException("cannot read platform data file $path");
        return self::parseText($text, $path);
    }

    /** Parse data file text; $source names it in error messages. */
    public static function parseText($text, $source = 'platform data')
    {
        $map = array();
        foreach (preg_split('/\n/', (string)$text) as $i => $line) {
            $line = rtrim($line, "\r");
            $t = trim($line, " \t");
            if ($t === '' || $t[0] === '#') continue;
            $p = strpos($line, '=');
            if ($p === FALSE) throw new RuntimeException("$source:".($i + 1).": malformed line (no '=')");
            $k = trim(substr($line, 0, $p), " \t");
            $v = trim(substr($line, $p + 1), " \t");
            if (!preg_match(self::KEY_PATTERN, $k))
                throw new RuntimeException("$source:".($i + 1).": invalid key '$k'");
            if (array_key_exists($k, $map))
                throw new RuntimeException("$source:".($i + 1).": duplicate key '$k'");
            $map[$k] = $v;
        }
        return $map;
    }

    private static function overrides()
    {
        return (isset($GLOBALS['TLANIA_PLATFORM']) && is_array($GLOBALS['TLANIA_PLATFORM']))
            ? $GLOBALS['TLANIA_PLATFORM'] : array();
    }

    private static function dataFile()
    {
        return (isset($GLOBALS['TLANIA_PLATFORM_FILE']) && is_string($GLOBALS['TLANIA_PLATFORM_FILE'])
            && $GLOBALS['TLANIA_PLATFORM_FILE'] !== '')
            ? $GLOBALS['TLANIA_PLATFORM_FILE'] : self::DEFAULT_FILE;
    }

    private static function euid()
    {
        // without posix the strict (root) rule applies
        return function_exists('posix_geteuid') ? posix_geteuid() : 0;
    }

    private static function fileMap()
    {
        $path = self::dataFile();
        clearstatcache(TRUE, $path);
        $st = is_file($path) ? stat($path) : FALSE;
        $sig = $st ? implode(':', array($st['dev'], $st['ino'], $st['size'], $st['mtime'], $st['mode'], $st['uid'])) : '';
        if ($sig !== '' && isset(self::$cache[$path]) && self::$cache[$path]['sig'] === $sig)
            return self::$cache[$path]['map'];
        $map = self::parseFile($path);
        self::$cache[$path] = array('sig' => $sig, 'map' => $map);
        return $map;
    }
}

}
