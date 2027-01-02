<?php
namespace Noiiolelo;

/**
 * Bridge between local static source files and web links.
 *
 * Static sources use absolute filesystem paths in sources.link so the parsers
 * can read them. Web views render that field as an href, so map files inside
 * SOURCES_DIR to an endpoint that serves the file as plain text, and resolve
 * requested filenames back to a path strictly inside SOURCES_DIR.
 */
class LocalSourceLink
{
    public const ENDPOINT = 'ops/localtext.php';

    public static function sourcesDir(): string
    {
        $configured = $_ENV['SOURCES_DIR'] ?? getenv('SOURCES_DIR');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }
        return dirname(__DIR__) . '/sources';
    }

    public static function href(string $link): string
    {
        if ($link === '' || preg_match('#^https?://#i', $link)) {
            return $link;
        }
        $dir = realpath(self::sourcesDir());
        $path = realpath($link);
        if ($dir === false || $path === false) {
            return $link;
        }
        $prefix = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $mimeType = (new LocalSourceRegistry())->mimeType($path);
        if (!str_starts_with($path, $prefix) || str_starts_with(basename($path), '.') || $mimeType === null) {
            return $link;
        }
        return self::ENDPOINT . '?file=' . rawurlencode(basename($path));
    }

    public static function resolveFile(string $name): ?string
    {
        if ($name === '' || str_starts_with($name, '.') || str_contains($name, '/') || str_contains($name, '\\')
            || (new LocalSourceRegistry())->mimeType($name) === null) {
            return null;
        }
        $dir = realpath(self::sourcesDir());
        if ($dir === false) {
            return null;
        }
        $path = realpath($dir . DIRECTORY_SEPARATOR . $name);
        if ($path === false || !is_file($path)) {
            return null;
        }
        $prefix = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with($path, $prefix) ? $path : null;
    }
}
