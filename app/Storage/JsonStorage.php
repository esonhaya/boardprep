<?php

declare(strict_types=1);

namespace App\Storage;

use App\Contracts\StorageInterface;
use App\Exceptions\StorageException;
use JsonException;

class JsonStorage implements StorageInterface
{
    private string $storagePath;
    private string $primaryKey;
    /** @var array<string, array{signature:string, records:list<mixed>}> */
    private array $collectionCache = [];
    /** @var array<string, array{signature:string, fields:array<string,array<string,list<array{0:int,1:int}>>>}> */
    private array $collectionIndexCache = [];

    public function __construct(string $storagePath, string $primaryKey = 'id')
    {
        $this->storagePath = rtrim($storagePath, DIRECTORY_SEPARATOR);
        $this->primaryKey = $primaryKey;
    }

    private function collectionPath(string $collection): string
    {
        $collection = trim(str_replace('\\', '/', $collection), '/');
        if ($collection === '' || str_contains($collection, '../')) {
            throw new StorageException('Invalid storage collection name.');
        }

        return $this->storagePath
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $collection)
            . '.json';
    }

    private function ensureCollectionExists(string $collection): void
    {
        $path = $this->collectionPath($collection);
        $directory = dirname($path);

        if (!is_dir($directory)
            && !@mkdir($directory, 0777, true)
            && !is_dir($directory)) {
            throw new StorageException(
                "Unable to create storage directory: {$directory}"
            );
        }

        if (!file_exists($path)
            && file_put_contents($path, '[]', LOCK_EX) === false) {
            throw new StorageException(
                "Unable to create collection: {$collection}"
            );
        }
    }

    private function readCollection(string $collection): array
    {
        $this->ensureCollectionExists($collection);
        $path = $this->collectionPath($collection);
        $signature = $this->collectionSignature($path);
        if (isset($this->collectionCache[$collection])
            && $this->collectionCache[$collection]['signature'] === $signature) {
            return $this->collectionCache[$collection]['records'];
        }
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new StorageException(
                "Unable to read collection: {$collection}"
            );
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new StorageException(
                "Collection '{$collection}' contains malformed JSON.",
                0,
                $exception
            );
        }

        if (!is_array($data) || !array_is_list($data)) {
            throw new StorageException(
                "Collection '{$collection}' must contain a JSON list."
            );
        }

        $signatureAfterRead = $this->collectionSignature($path);
        if ($signatureAfterRead === $signature) {
            $this->collectionCache[$collection] = ['signature' => $signature, 'records' => $data];
        }

        return $data;
    }

    private function collectionSignature(string $path): string
    {
        clearstatcache(true, $path);
        $stat = @stat($path);
        if (!is_array($stat)) return 'MISSING';
        return implode(':', [
            (string) ($stat['dev'] ?? ''), (string) ($stat['ino'] ?? ''),
            (string) ($stat['size'] ?? ''), (string) ($stat['mtime'] ?? ''),
            (string) ($stat['ctime'] ?? ''),
        ]);
    }

    /** @return list<array{0:int,1:int}>|null Null means this collection/field is not indexed. */
    private function indexedOffsets(string $collection, string $field, string $value): ?array
    {
        $allowed = [$this->primaryKey];
        if ($collection === 'question-audit-findings') $allowed = array_merge($allowed, ['question_key', 'duplicate_group']);
        if (!in_array($field, $allowed, true)) return null;
        $path = $this->collectionPath($collection);
        if (!is_file($path) || (int) @filesize($path) < 1_000_000) return null;
        // Large audit/question collections are much faster and more reliable
        // through PHP's native decoder than rebuilding a byte-offset index by
        // scanning every character inside a shared-hosting request. A matching
        // persisted index is still used when available.
        $allowIndexBuild = !in_array($collection, ['questions', 'question-audit-records', 'question-audit-findings'], true);
        $index = $this->collectionIndex($collection, $allowIndexBuild);
        if (!is_array($index)) return null;
        $offsets = $index['fields'][$field][$value] ?? [];
        return is_array($offsets) ? $offsets : [];
    }

    /** @return array{signature:string,fields:array<string,array<string,list<array{0:int,1:int}>>>}|null */
    private function collectionIndex(string $collection, bool $allowBuild = true): ?array
    {
        $path = $this->collectionPath($collection);
        $signature = $this->collectionSignature($path);
        if (isset($this->collectionIndexCache[$collection]) && $this->collectionIndexCache[$collection]['signature'] === $signature) {
            return $this->collectionIndexCache[$collection];
        }
        $directory = $this->indexDirectory();
        if ($directory === null) return null;
        $indexPath = $directory . DIRECTORY_SEPARATOR . 'json-index-' . hash('sha256', $collection) . '.json';
        if (is_file($indexPath)) {
            try {
                $cached = json_decode((string) file_get_contents($indexPath), true, 512, JSON_THROW_ON_ERROR);
                if (is_array($cached) && ($cached['signature'] ?? '') === $signature && is_array($cached['fields'] ?? null)) {
                    return $this->collectionIndexCache[$collection] = $cached;
                }
            } catch (\Throwable) {
                // Regenerate an unreadable derived index from its source collection.
            }
        }
        if (!$allowBuild) return null;

        $raw = @file_get_contents($path);
        if (!is_string($raw)) return null;
        $fields = [];
        $indexedFields = [$this->primaryKey];
        if ($collection === 'question-audit-findings') $indexedFields = array_merge($indexedFields, ['question_key', 'duplicate_group']);
        if (!str_contains($raw, "\n        \"{$indexedFields[0]}\": ")) {
            // Compact JSON is read through the normal native decoder below;
            // the byte-offset indexer is optimized for this storage writer's
            // pretty-printed records.
            unset($raw);
            return null;
        }
        $length = strlen($raw);
        $position = 0;
        while ($position < $length && ctype_space($raw[$position])) $position++;
        if (($raw[$position] ?? '') !== '[') return null;
        $position++;
        while ($position < $length) {
            while ($position < $length && (ctype_space($raw[$position]) || $raw[$position] === ',')) $position++;
            if ($position >= $length || $raw[$position] === ']') break;
            $start = $position;
            $depth = 0;
            $insideString = false;
            $escaped = false;
            $end = null;
            for (; $position < $length; $position++) {
                $char = $raw[$position];
                if ($insideString) {
                    if ($escaped) $escaped = false;
                    elseif ($char === '\\') $escaped = true;
                    elseif ($char === '"') $insideString = false;
                    continue;
                }
                if ($char === '"') { $insideString = true; continue; }
                if ($char === '{' || $char === '[') $depth++;
                elseif ($char === '}' || $char === ']') $depth--;
                if ($depth === 0) { $end = $position + 1; $position = $end; break; }
            }
            if ($end === null || $end <= $start) break;
            if ($raw[$start] === '{') {
                $recordJson = substr($raw, $start, $end - $start);
                $offset = [$start, $end - $start];
                foreach ($indexedFields as $indexedField) {
                    $indexedValue = $this->indexedScalarFromJson($recordJson, $indexedField);
                    if (is_scalar($indexedValue) && (string) $indexedValue !== '') {
                        $fields[$indexedField][(string) $indexedValue][] = $offset;
                    }
                }
            }
        }
        unset($raw);
        if ($this->collectionSignature($path) !== $signature) return null;
        $index = ['signature' => $signature, 'fields' => $fields];
        $this->collectionIndexCache[$collection] = $index;
        $encoded = json_encode($index, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $temporary = tempnam($directory, '.json-index-');
        if ($temporary !== false) {
            try {
                if (file_put_contents($temporary, $encoded, LOCK_EX) === strlen($encoded)) {
                    @chmod($temporary, 0600);
                    @rename($temporary, $indexPath);
                    @chmod($indexPath, 0600);
                }
            } finally {
                if (is_file($temporary)) @unlink($temporary);
            }
        }
        return $index;
    }

    /**
     * Read an indexed scalar at the record's root level without decoding every
     * complete finding just to build its derived byte-offset index.
     */
    private function indexedScalarFromJson(string $recordJson, string $field): mixed
    {
        $prefix = "\n        \"{$field}\": ";
        $position = strpos($recordJson, $prefix);
        if ($position === false) return null;

        $valueStart = $position + strlen($prefix);
        $length = strlen($recordJson);
        if (($recordJson[$valueStart] ?? '') === '"') {
            $escaped = false;
            for ($end = $valueStart + 1; $end < $length; $end++) {
                $char = $recordJson[$end];
                if ($escaped) $escaped = false;
                elseif ($char === '\\') $escaped = true;
                elseif ($char === '"') {
                    $token = substr($recordJson, $valueStart, $end - $valueStart + 1);
                    try {
                        $value = json_decode($token, true, 512, JSON_THROW_ON_ERROR);
                        return is_scalar($value) ? $value : null;
                    } catch (\Throwable) {
                        return null;
                    }
                }
            }
            return null;
        }

        $valueEnd = $valueStart;
        while ($valueEnd < $length && !in_array($recordJson[$valueEnd], [',', "\n", "\r", '}'], true)) $valueEnd++;
        $token = trim(substr($recordJson, $valueStart, $valueEnd - $valueStart));
        try {
            $value = json_decode($token, true, 512, JSON_THROW_ON_ERROR);
            return is_scalar($value) ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    private function readIndexedRecord(string $collection, array $offset): ?array
    {
        $path = $this->collectionPath($collection);
        $index = $this->collectionIndexCache[$collection] ?? null;
        if (!is_array($index) || ($index['signature'] ?? '') !== $this->collectionSignature($path)) return null;
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) return null;
        try {
            if (fseek($handle, (int) ($offset[0] ?? -1)) !== 0) return null;
            $json = fread($handle, (int) ($offset[1] ?? 0));
            if (!is_string($json)) return null;
            $record = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            return is_array($record) ? $record : null;
        } catch (\Throwable) {
            return null;
        } finally {
            fclose($handle);
        }
    }

    private function indexDirectory(): ?string
    {
        $root = realpath($this->storagePath);
        $public = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public');
        if (!is_string($root) || (is_string($public) && ($root === $public || str_starts_with($root, $public . DIRECTORY_SEPARATOR)))) return null;
        $directory = $root . DIRECTORY_SEPARATOR . '.boardprep-cache';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return null;
        @chmod($directory, 0700);
        return $directory;
    }

    private function writeCollection(string $collection, array $records): void
    {
        $path = $this->collectionPath($collection);
        $this->ensureCollectionExists($collection);

        $temp = tempnam(dirname($path), basename($path) . '.tmp-');
        if ($temp === false) {
            throw new StorageException(
                "Unable to prepare collection write: {$collection}"
            );
        }

        $handle = null;
        try {
            $handle = fopen($temp, 'wb');
            if ($handle === false) throw new StorageException("Unable to open temporary collection: {$collection}");
            $writeChunk = function (string $chunk) use ($handle, $collection): void {
                $written = $this->writeTemporaryChunk($handle, $chunk);
                if ($written !== strlen($chunk)) throw new StorageException("Unable to write complete collection: {$collection}");
            };
            $writeChunk("[\n");
            $first = true;
            foreach ($records as $record) {
                $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $indented = '    ' . str_replace("\n", "\n    ", $json);
                $writeChunk(($first ? '' : ",\n") . $indented);
                $first = false;
            }
            $writeChunk($first ? "]\n" : "\n]\n");
            if (!fflush($handle)) throw new StorageException("Unable to flush collection: {$collection}");
            fclose($handle);
            $handle = null;

            if (!$this->replaceCollectionFile($temp, $path)) {
                throw new StorageException(
                    "Unable to replace collection: {$collection}"
                );
            }
            $signature = $this->collectionSignature($path);
            $cacheRecords = array_is_list($records) ? $records : array_values($records);
            $this->collectionCache[$collection] = ['signature' => $signature, 'records' => $cacheRecords];
        } catch (JsonException $exception) {
            throw new StorageException(
                "Unable to encode collection: {$collection}",
                0,
                $exception
            );
        } finally {
            if (is_resource($handle)) fclose($handle);
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    /** @internal Protected seams let tests inject short writes and rename failures. */
    protected function writeTemporaryFile(string $path, string $contents): int|false
    {
        return file_put_contents($path, $contents, LOCK_EX);
    }

    /** @internal Protected seam allows tests to inject short stream writes. */
    protected function writeTemporaryChunk($handle, string $contents): int|false
    {
        return fwrite($handle, $contents);
    }

    /** @internal */
    protected function replaceCollectionFile(string $temporary, string $path): bool
    {
        return rename($temporary, $path);
    }

    private function withMutationLock(callable $callback): mixed
    {
        if (!is_dir($this->storagePath)
            && !@mkdir($this->storagePath, 0777, true)
            && !is_dir($this->storagePath)) {
            throw new StorageException(
                "Unable to create storage directory: {$this->storagePath}"
            );
        }

        $lockPath = $this->storagePath . DIRECTORY_SEPARATOR . '.storage.lock';
        $handle = fopen($lockPath, 'c');
        if ($handle === false) {
            throw new StorageException('Unable to open storage mutation lock.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new StorageException('Unable to acquire storage mutation lock.');
            }

            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function primaryKeyValue(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new StorageException(
                "Primary key '{$this->primaryKey}' must be a string or integer."
            );
        }

        $id = trim((string) $value);
        if ($id === '') {
            throw new StorageException(
                "Primary key '{$this->primaryKey}' cannot be empty."
            );
        }

        return $id;
    }

    private function value(array $record, string $key): mixed
    {
        if (!str_contains($key, '.')) {
            return $record[$key] ?? null;
        }

        $value = $record;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function all(string $collection): array
    {
        return $this->readCollection($collection);
    }

    public function find(string $collection, string $id): ?array
    {
        $indexed = $this->indexedOffsets($collection, $this->primaryKey, $id);
        if ($indexed === []) return null;
        if ($indexed !== null) {
            $record = $this->readIndexedRecord($collection, $indexed[0]);
            if (is_array($record)) return $record;
        }
        foreach ($this->readCollection($collection) as $record) {
            if (!is_array($record)) {
                continue;
            }

            $value = $record[$this->primaryKey] ?? null;
            if (($value !== null) && is_scalar($value) && (string) $value === $id) {
                return $record;
            }
        }

        return null;
    }

    public function where(string $collection, array $criteria): array
    {
        if (count($criteria) === 1) {
            $field = (string) array_key_first($criteria);
            $expected = $criteria[$field];
            if (is_scalar($expected)) {
                $indexed = $this->indexedOffsets($collection, $field, (string) $expected);
                if ($indexed !== null) {
                    $records = [];
                    $indexInvalidated = false;
                    foreach ($indexed as $offset) {
                        $record = $this->readIndexedRecord($collection, $offset);
                        if (is_array($record)) $records[] = $record;
                        else $indexInvalidated = true;
                    }
                    if (!$indexInvalidated) return $records;
                }
            }
        }
        return array_values(array_filter(
            $this->readCollection($collection),
            function (mixed $record) use ($criteria): bool {
                if (!is_array($record)) {
                    return false;
                }

                foreach ($criteria as $key => $value) {
                    $current = $this->value($record, (string) $key);
                    $matches = (string) $key === $this->primaryKey && is_scalar($current) && is_scalar($value)
                        ? (string) $current === (string) $value
                        : $current === $value;
                    if (!$matches) {
                        return false;
                    }
                }

                return true;
            }
        ));
    }

    public function create(string $collection, array $data): array
    {
        if (!array_key_exists($this->primaryKey, $data)) {
            throw new StorageException(
                "Missing primary key '{$this->primaryKey}'."
            );
        }

        $id = $this->primaryKeyValue($data[$this->primaryKey]);

        return $this->withMutationLock(function () use ($collection, $data, $id): array {
            $records = $this->readCollection($collection);

            foreach ($records as $record) {
                if (!is_array($record)) {
                    continue;
                }

                $existing = $record[$this->primaryKey] ?? null;
                if (is_scalar($existing) && (string) $existing === $id) {
                    throw new StorageException(
                        "Duplicate primary key '{$id}'."
                    );
                }
            }

            $records[] = $data;
            $this->writeCollection($collection, $records);

            return $data;
        });
    }

    public function update(string $collection, string $id, array $data): ?array
    {
        return $this->withMutationLock(function () use ($collection, $id, $data): ?array {
            $records = $this->readCollection($collection);

            foreach ($records as $index => $record) {
                if (!is_array($record)) {
                    continue;
                }

                $existingId = $record[$this->primaryKey] ?? null;
                if (!is_scalar($existingId) || (string) $existingId !== $id) {
                    continue;
                }

                if (array_key_exists($this->primaryKey, $data)) {
                    $requestedId = $this->primaryKeyValue($data[$this->primaryKey]);
                    if ($requestedId !== (string) $existingId) {
                        throw new StorageException(
                            "Primary key '{$this->primaryKey}' cannot be changed during update."
                        );
                    }
                }

                $records[$index] = array_merge($record, $data);
                $records[$index][$this->primaryKey] = $existingId;
                $this->writeCollection($collection, $records);

                return $records[$index];
            }

            return null;
        });
    }

    public function updateBatch(string $collection, array $ids, callable $updater): void
    {
        if ($ids === []) {
            return;
        }

        $this->withMutationLock(function () use ($collection, $ids, $updater): void {
            $records = $this->readCollection($collection);
            $positions = [];

            foreach ($records as $index => $record) {
                $value = is_array($record) ? ($record[$this->primaryKey] ?? null) : null;
                if (is_scalar($value)) {
                    $positions[(string) $value] = $index;
                }
            }

            $changed = false;
            foreach ($ids as $id) {
                $index = $positions[$id] ?? null;
                if ($index === null) {
                    continue;
                }

                $updated = $updater($records[$index]);
                $updated[$this->primaryKey] = $records[$index][$this->primaryKey];
                $records[$index] = $updated;
                $changed = true;
            }

            if ($changed) {
                $this->writeCollection($collection, $records);
            }
        });
    }

    public function delete(string $collection, string $id): bool
    {
        return $this->withMutationLock(function () use ($collection, $id): bool {
            $records = $this->readCollection($collection);

            foreach ($records as $index => $record) {
                if (!is_array($record)) {
                    continue;
                }

                $value = $record[$this->primaryKey] ?? null;
                if (is_scalar($value) && (string) $value === $id) {
                    unset($records[$index]);
                    $this->writeCollection($collection, $records);
                    return true;
                }
            }

            return false;
        });
    }

    public function exists(string $collection, string $id): bool
    {
        return $this->find($collection, $id) !== null;
    }

    public function replace(string $collection, array $records): void
    {
        foreach ($records as $record) {
            if (!is_array($record)) {
                throw new StorageException(
                    "Collection '{$collection}' replacement requires record arrays."
                );
            }

            if (!array_key_exists($this->primaryKey, $record)) {
                throw new StorageException(
                    "Collection '{$collection}' replacement record is missing primary key '{$this->primaryKey}'."
                );
            }

            $this->primaryKeyValue($record[$this->primaryKey]);
        }

        $this->withMutationLock(function () use ($collection, $records): void {
            $seen = [];
            foreach ($records as $record) {
                $id = $this->primaryKeyValue($record[$this->primaryKey]);
                if (isset($seen[$id])) {
                    throw new StorageException(
                        "Duplicate primary key '{$id}' in collection replacement."
                    );
                }
                $seen[$id] = true;
            }

            $this->writeCollection($collection, $records);
        });
    }
}
