<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Core\App;

/** Private, source-signature keyed cache for derived repository summaries. */
final class RepositorySnapshotCache
{
    private static string $lastLoadStatus = 'NOT_RUN';

    public static function lastLoadStatus(): string
    {
        return self::$lastLoadStatus;
    }

    /** @param list<string> $sourcePaths @return array<string,mixed>|null */
    public static function load(string $name, array $sourcePaths, string $version): ?array
    {
        $path = self::cachePath($name);
        if ($path === null) {
            self::$lastLoadStatus = 'CACHE_UNAVAILABLE';
            return null;
        }
        if (!is_file($path)) {
            self::$lastLoadStatus = 'CACHE_MISSING';
            return null;
        }
        try {
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                self::$lastLoadStatus = 'CACHE_INVALID';
                return null;
            }
            if (($payload['version'] ?? '') !== $version) {
                self::$lastLoadStatus = 'VERSION_MISMATCH';
                return null;
            }
            if (($payload['source_signature'] ?? '') !== self::signature($sourcePaths)) {
                self::$lastLoadStatus = 'SOURCE_SIGNATURE_MISMATCH';
                return null;
            }
            if (!is_array($payload['data'] ?? null)) {
                self::$lastLoadStatus = 'CACHE_INVALID';
                return null;
            }
            self::$lastLoadStatus = 'CACHE_HIT';
            return $payload['data'];
        } catch (\Throwable) {
            self::$lastLoadStatus = 'CACHE_READ_ERROR';
            return null;
        }
    }

    /** @param list<string> $sourcePaths @param array<string,mixed> $data */
    public static function store(string $name, array $sourcePaths, string $version, array $data, string $prunePrefix = ''): void
    {
        $path = self::cachePath($name, true);
        if ($path === null) return;
        try {
            $payload = json_encode([
                'version' => $version,
                'source_signature' => self::signature($sourcePaths),
                'created_at' => gmdate(DATE_ATOM),
                'data' => $data,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $temporary = tempnam(dirname($path), '.snapshot-');
            if ($temporary === false) return;
            try {
                if (file_put_contents($temporary, $payload, LOCK_EX) !== strlen($payload)) return;
                @chmod($temporary, 0600);
                if (!@rename($temporary, $path)) return;
                @chmod($path, 0600);
            } finally {
                if (is_file($temporary)) @unlink($temporary);
            }
            if ($prunePrefix !== '') self::prune($prunePrefix, 60);
        } catch (\Throwable) {
            // A derived cache is optional; the authoritative calculation remains available.
        }
    }

    /** @param list<string> $paths */
    public static function sourcePathsForCollections(array $paths): array
    {
        $config = (array) App::config('database', []);
        $root = rtrim((string) ($config['path'] ?? ''), DIRECTORY_SEPARATOR);
        $sources = [];
        foreach ($paths as $collection) {
            if ($root !== '') $sources[] = $root . DIRECTORY_SEPARATOR . $collection . '.json';
        }
        if (in_array((string) ($config['driver'] ?? 'json'), ['sqlite'], true)) {
            $sqlitePath = (string) ($config['sqlite_path'] ?? '');
            if ($sqlitePath !== '') foreach ([$sqlitePath, $sqlitePath . '-wal', $sqlitePath . '-shm'] as $path) $sources[] = $path;
        }
        return array_values(array_unique($sources));
    }

    private static function cachePath(string $name, bool $create = false): ?string
    {
        if (preg_match('/\A[a-zA-Z0-9._-]{1,120}\z/', $name) !== 1) return null;
        $config = (array) App::config('database', []);
        $root = rtrim((string) ($config['path'] ?? ''), DIRECTORY_SEPARATOR);
        if ($root === '') return null;
        if (!is_dir($root) && $create && !@mkdir($root, 0700, true) && !is_dir($root)) return null;
        $realRoot = realpath($root);
        $public = realpath(dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public');
        if (!is_string($realRoot) || (is_string($public) && ($realRoot === $public || str_starts_with($realRoot, $public . DIRECTORY_SEPARATOR)))) return null;
        $directory = $realRoot . DIRECTORY_SEPARATOR . '.boardprep-cache';
        if (!is_dir($directory) && $create && !@mkdir($directory, 0700, true) && !is_dir($directory)) return null;
        if (!is_dir($directory)) return null;
        @chmod($directory, 0700);
        return $directory . DIRECTORY_SEPARATOR . $name . '.json';
    }

    /** @param list<string> $paths */
    private static function signature(array $paths): string
    {
        $parts = [];
        sort($paths, SORT_STRING);
        foreach ($paths as $path) {
            clearstatcache(true, $path);
            $stat = @stat($path);
            $parts[$path] = is_array($stat)
                ? [(string) ($stat['dev'] ?? ''), (string) ($stat['ino'] ?? ''), (string) ($stat['size'] ?? ''), (string) ($stat['mtime'] ?? ''), (string) ($stat['ctime'] ?? '')]
                : null;
        }
        return hash('sha256', json_encode($parts, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function prune(string $prefix, int $limit): void
    {
        $path = self::cachePath('prune-marker');
        if ($path === null) return;
        $directory = dirname($path);
        $files = glob($directory . DIRECTORY_SEPARATOR . $prefix . '*.json') ?: [];
        if (count($files) <= $limit) return;
        usort($files, static fn(string $a, string $b): int => (filemtime($a) ?: 0) <=> (filemtime($b) ?: 0));
        foreach (array_slice($files, 0, count($files) - $limit) as $file) @unlink($file);
    }
}
