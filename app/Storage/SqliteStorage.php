<?php

declare(strict_types=1);

namespace App\Storage;

use App\Contracts\StorageInterface;
use App\Exceptions\StorageException;
use JsonException;
use PDO;

final class SqliteStorage implements StorageInterface
{
    /** @var array<string, array{version:string, records:list<array<string,mixed>>}> */
    private array $allCache = [];
    private ?bool $jsonFunctionsAvailable = null;
    /** @var array<string,int|float> */
    private array $operationMetrics = [
        'cache_hits' => 0, 'cache_invalidations' => 0, 'reads' => 0, 'query_ms' => 0.0, 'json_decode_ms' => 0.0,
        'writes' => 0, 'write_rows' => 0, 'json_encode_ms' => 0.0,
        'encoded_bytes' => 0, 'transactions' => 0, 'transaction_ms' => 0.0,
    ];

    public function __construct(private PDO $connection, private string $primaryKey = 'id')
    {
    }

    private function id(array $data): string
    {
        $value = $data[$this->primaryKey] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new StorageException("Primary key '{$this->primaryKey}' must be a string or integer.");
        }
        $id = trim((string) $value);
        if ($id === '') {
            throw new StorageException("Primary key '{$this->primaryKey}' cannot be empty.");
        }
        return $id;
    }

    private function encode(array $data): string
    {
        $startedAt = hrtime(true);
        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $this->operationMetrics['json_encode_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
            $this->operationMetrics['encoded_bytes'] += strlen($encoded);
            return $encoded;
        } catch (JsonException $exception) {
            $this->operationMetrics['json_encode_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
            throw new StorageException('Unable to encode SQLite record.', 0, $exception);
        }
    }

    private function decode(string $payload): array
    {
        $startedAt = hrtime(true);
        try {
            $record = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->operationMetrics['json_decode_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
            throw new StorageException('SQLite record contains malformed JSON.', 0, $exception);
        }
        $this->operationMetrics['json_decode_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
        if (!is_array($record)) {
            throw new StorageException('SQLite record payload must be an object.');
        }
        return $record;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $collection): array
    {
        $version = $this->dataVersion();
        if (isset($this->allCache[$collection]) && $this->allCache[$collection]['version'] === $version) {
            $this->operationMetrics['cache_hits']++;
            return $this->allCache[$collection]['records'];
        }
        $startedAt = hrtime(true);
        $statement = $this->connection->prepare(
            'SELECT payload FROM storage_records WHERE collection = ? ORDER BY rowid'
        );
        $statement->execute([$collection]);
        $records = array_map(fn (string $payload): array => $this->decode($payload), $statement->fetchAll(PDO::FETCH_COLUMN));
        $this->operationMetrics['reads']++;
        $this->operationMetrics['query_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
        $versionAfterRead = $this->dataVersion();
        if ($versionAfterRead === $version) $this->allCache[$collection] = ['version' => $version, 'records' => $records];
        return $records;
    }

    private function dataVersion(): string
    {
        return (string) $this->connection->query('PRAGMA data_version')->fetchColumn();
    }

    private function invalidate(string $collection): void
    {
        unset($this->allCache[$collection]);
        $this->operationMetrics['cache_invalidations']++;
    }

    public function find(string $collection, string $id): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT payload FROM storage_records WHERE collection = ? AND record_id = ? LIMIT 1'
        );
        $statement->execute([$collection, $id]);
        $payload = $statement->fetchColumn();
        return $payload === false ? null : $this->decode((string) $payload);
    }

    /** @param list<string|int> $ids @return array<string,list<array<string,mixed>>>|null */
    public function findManyById(string $collection, array $ids): ?array
    {
        return $this->findManyByField($collection, $this->primaryKey, $ids);
    }

    /** @param list<string|int> $values @return array<string,list<array<string,mixed>>>|null */
    public function findManyByField(string $collection, string $field, array $values): ?array
    {
        $allowed = [$this->primaryKey, 'audit_record_id', 'question_key', 'duplicate_group'];
        if (!in_array($field, $allowed, true)) return null;
        $values = array_values(array_unique(array_map('strval', $values)));
        if ($values === []) return [];
        if ($field !== $this->primaryKey && !$this->hasJsonFunctions()) {
            $wanted = array_fill_keys($values, true);
            $out = [];
            foreach ($this->iterate($collection) as $record) {
                $value = is_scalar($record[$field] ?? null) ? (string) $record[$field] : '';
                if ($value !== '' && isset($wanted[$value])) $out[$value][] = $record;
            }
            return $out;
        }
        $out = [];
        foreach (array_chunk($values, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $predicate = $field === $this->primaryKey
                ? 'record_id'
                : "json_extract(payload, '$." . $field . "')";
            $statement = $this->connection->prepare(
                'SELECT record_id, payload FROM storage_records WHERE collection = ? AND ' . $predicate . ' IN (' . $marks . ') ORDER BY rowid'
            );
            $startedAt = hrtime(true);
            $statement->execute([$collection, ...$chunk]);
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $record = $this->decode((string) ($row['payload'] ?? ''));
                $key = $field === $this->primaryKey
                    ? (string) ($row['record_id'] ?? '')
                    : (is_scalar($record[$field] ?? null) ? (string) $record[$field] : '');
                if ($key === '') continue;
                $out[$key][] = $record;
            }
            $this->operationMetrics['reads']++;
            $this->operationMetrics['query_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
        }
        return $out;
    }

    /** @return \Generator<int,array<string,mixed>> */
    public function iterate(string $collection): \Generator
    {
        $startedAt = hrtime(true);
        $count = 0;
        try {
            $statement = $this->connection->prepare('SELECT payload FROM storage_records WHERE collection = ? ORDER BY rowid');
            $statement->execute([$collection]);
            while (($payload = $statement->fetchColumn()) !== false) {
                $count++;
                yield $this->decode((string) $payload);
            }
        } finally {
            $this->operationMetrics['reads']++;
            $this->operationMetrics['query_ms'] += (hrtime(true) - $startedAt) / 1_000_000;
        }
    }

    public function where(string $collection, array $criteria): array
    {
        if (count($criteria) === 1) {
            $field = (string) array_key_first($criteria);
            $expected = $criteria[$field];
            if (is_scalar($expected)) {
                if ($field === $this->primaryKey) {
                    $statement = $this->connection->prepare('SELECT payload FROM storage_records WHERE collection = ? AND record_id = ? ORDER BY rowid');
                    $statement->execute([$collection, (string) $expected]);
                    return array_map(fn(string $payload): array => $this->decode($payload), $statement->fetchAll(PDO::FETCH_COLUMN));
                }
                if ($collection === 'question-audit-findings' && in_array($field, ['question_key', 'duplicate_group'], true) && $this->hasJsonFunctions()) {
                    try {
                        $statement = $this->connection->prepare("SELECT payload FROM storage_records WHERE collection = ? AND json_extract(payload, '$." . $field . "') = ? ORDER BY rowid");
                        $statement->execute([$collection, (string) $expected]);
                        return array_map(fn(string $payload): array => $this->decode($payload), $statement->fetchAll(PDO::FETCH_COLUMN));
                    } catch (\PDOException) {
                        // Older shared-host SQLite builds may lack JSON functions.
                    }
                }
            }
        }
        return array_values(array_filter($this->all($collection), static function (array $record) use ($criteria): bool {
            foreach ($criteria as $key => $expected) {
                if (($record[$key] ?? null) !== $expected) {
                    return false;
                }
            }
            return true;
        }));
    }

    private function hasJsonFunctions(): bool
    {
        if ($this->jsonFunctionsAvailable !== null) return $this->jsonFunctionsAvailable;
        try {
            $this->jsonFunctionsAvailable = (int) $this->connection->query("SELECT json_extract('{\"ok\":1}', '$.ok')")->fetchColumn() === 1;
        } catch (\Throwable) {
            $this->jsonFunctionsAvailable = false;
        }
        return $this->jsonFunctionsAvailable;
    }

    public function create(string $collection, array $data): array
    {
        $id = $this->id($data);
        $now = gmdate('c');
        try {
            $statement = $this->connection->prepare(
                'INSERT INTO storage_records (collection, record_id, payload, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
            );
            $statement->execute([$collection, $id, $this->encode($data), $now, $now]);
        } catch (\PDOException $exception) {
            throw new StorageException("Unable to create record '{$id}'.", 0, $exception);
        }
        $this->invalidate($collection);
        return $data;
    }

    public function update(string $collection, string $id, array $data): ?array
    {
        $existing = $this->find($collection, $id);
        if ($existing === null) {
            return null;
        }
        if (array_key_exists($this->primaryKey, $data) && $this->id($data) !== $id) {
            throw new StorageException("Primary key '{$this->primaryKey}' cannot be changed during update.");
        }
        $updated = array_merge($existing, $data);
        $statement = $this->connection->prepare(
            'UPDATE storage_records SET payload = ?, updated_at = ? WHERE collection = ? AND record_id = ?'
        );
        $statement->execute([$this->encode($updated), gmdate('c'), $collection, $id]);
        $this->invalidate($collection);
        return $updated;
    }

    public function updateBatch(string $collection, array $ids, callable $updater): void
    {
        if ($ids === []) {
            return;
        }
        $started = !$this->connection->inTransaction();
        if ($started) {
            $this->connection->beginTransaction();
        }
        try {
            foreach ($ids as $id) {
                $record = $this->find($collection, (string) $id);
                if ($record !== null) {
                    $this->update($collection, (string) $id, $updater($record));
                }
            }
            if ($started) {
                $this->connection->commit();
            }
        } catch (\Throwable $exception) {
            if ($started && $this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }

    public function delete(string $collection, string $id): bool
    {
        $statement = $this->connection->prepare(
            'DELETE FROM storage_records WHERE collection = ? AND record_id = ?'
        );
        $statement->execute([$collection, $id]);
        $this->invalidate($collection);
        return $statement->rowCount() > 0;
    }

    public function exists(string $collection, string $id): bool
    {
        return $this->find($collection, $id) !== null;
    }

    public function replace(string $collection, array $records): void
    {
        $validated = [];
        $seen = [];
        foreach ($records as $record) {
            if (!is_array($record)) {
                throw new StorageException("Collection '{$collection}' replacement requires record arrays.");
            }
            $id = $this->id($record);
            if (isset($seen[$id])) {
                throw new StorageException("Duplicate primary key '{$id}' in collection replacement.");
            }
            $seen[$id] = true;
            $validated[] = [$id, $record];
        }
        $started = !$this->connection->inTransaction();
        $transactionStartedAt = hrtime(true);
        if ($started) {
            $this->connection->beginTransaction();
        }
        try {
            $delete = $this->connection->prepare('DELETE FROM storage_records WHERE collection = ?');
            $delete->execute([$collection]);
            foreach ($validated as [$id, $record]) {
                $now = gmdate('c');
                $insert = $this->connection->prepare(
                    'INSERT INTO storage_records (collection, record_id, payload, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
                );
                $insert->execute([$collection, $id, $this->encode($record), $now, $now]);
            }
            if ($started) {
                $this->connection->commit();
                $this->operationMetrics['transactions']++;
            }
            $this->operationMetrics['transaction_ms'] += (hrtime(true) - $transactionStartedAt) / 1_000_000;
            $this->operationMetrics['writes']++;
            $this->operationMetrics['write_rows'] += count($validated);
            $this->invalidate($collection);
        } catch (\Throwable $exception) {
            if ($started && $this->connection->inTransaction()) {
                $this->connection->rollBack();
                $this->operationMetrics['transactions']++;
            }
            $this->operationMetrics['transaction_ms'] += (hrtime(true) - $transactionStartedAt) / 1_000_000;
            throw $exception;
        }
    }

    /** @param list<array<string,mixed>> $records */
    public function upsertMany(string $collection, array $records): void
    {
        if ($records === []) return;
        $validated = [];
        $seen = [];
        foreach ($records as $record) {
            if (!is_array($record)) throw new StorageException("Collection '{$collection}' upsert requires record arrays.");
            $id = $this->id($record);
            if (isset($seen[$id])) throw new StorageException("Duplicate primary key '{$id}' in collection upsert.");
            $seen[$id] = true;
            $validated[] = [$id, $record];
        }
        $started = !$this->connection->inTransaction();
        $transactionStartedAt = hrtime(true);
        if ($started) $this->connection->beginTransaction();
        try {
            $statement = $this->connection->prepare(
                'INSERT INTO storage_records (collection, record_id, payload, created_at, updated_at) VALUES (?, ?, ?, ?, ?) '
                . 'ON CONFLICT(collection, record_id) DO UPDATE SET payload = excluded.payload, updated_at = excluded.updated_at'
            );
            $now = gmdate('c');
            foreach ($validated as [$id, $record]) $statement->execute([$collection, $id, $this->encode($record), $now, $now]);
            if ($started) {
                $this->connection->commit();
                $this->operationMetrics['transactions']++;
            }
            $this->operationMetrics['transaction_ms'] += (hrtime(true) - $transactionStartedAt) / 1_000_000;
            $this->operationMetrics['writes']++;
            $this->operationMetrics['write_rows'] += count($validated);
            $this->invalidate($collection);
        } catch (\Throwable $exception) {
            if ($started && $this->connection->inTransaction()) {
                $this->connection->rollBack();
                $this->operationMetrics['transactions']++;
            }
            $this->operationMetrics['transaction_ms'] += (hrtime(true) - $transactionStartedAt) / 1_000_000;
            throw $exception;
        }
    }

    /** @return array<string,int|float> */
    public function operationMetrics(): array
    {
        return $this->operationMetrics;
    }

    public function transaction(callable $callback): mixed
    {
        $started = !$this->connection->inTransaction();
        if ($started) {
            $this->connection->beginTransaction();
        }
        try {
            $result = $callback($this);
            if ($started) {
                $this->connection->commit();
            }
            return $result;
        } catch (\Throwable $exception) {
            if ($started && $this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }
}
