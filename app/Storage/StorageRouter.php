<?php

declare(strict_types=1);

namespace App\Storage;

use App\Contracts\StorageInterface;

final class StorageRouter implements StorageInterface
{
    /** @param array<string, StorageInterface> $routes */
    public function __construct(private StorageInterface $default, private array $routes)
    {
    }

    private function storage(string $collection): StorageInterface
    {
        return $this->routes[$collection] ?? $this->default;
    }

    public function all(string $collection): array { return $this->storage($collection)->all($collection); }
    public function find(string $collection, string $id): ?array { return $this->storage($collection)->find($collection, $id); }
    public function where(string $collection, array $criteria): array { return $this->storage($collection)->where($collection, $criteria); }
    public function create(string $collection, array $data): array { return $this->storage($collection)->create($collection, $data); }
    public function update(string $collection, string $id, array $data): ?array { return $this->storage($collection)->update($collection, $id, $data); }
    public function updateBatch(string $collection, array $ids, callable $updater): void { $this->storage($collection)->updateBatch($collection, $ids, $updater); }
    public function delete(string $collection, string $id): bool { return $this->storage($collection)->delete($collection, $id); }
    public function exists(string $collection, string $id): bool { return $this->storage($collection)->exists($collection, $id); }
    public function replace(string $collection, array $records): void { $this->storage($collection)->replace($collection, $records); }

    /** @param list<string|int> $ids @return array<string,list<array<string,mixed>>>|null */
    public function findManyById(string $collection, array $ids): ?array
    {
        $storage = $this->storage($collection);
        return method_exists($storage, 'findManyById') ? $storage->findManyById($collection, $ids) : null;
    }

    /** @param list<string|int> $values @return array<string,list<array<string,mixed>>>|null */
    public function findManyByField(string $collection, string $field, array $values): ?array
    {
        $storage = $this->storage($collection);
        return method_exists($storage, 'findManyByField') ? $storage->findManyByField($collection, $field, $values) : null;
    }

    /** @return \Generator<int,array<string,mixed>> */
    public function iterate(string $collection): \Generator
    {
        $storage = $this->storage($collection);
        if (method_exists($storage, 'iterate')) {
            yield from $storage->iterate($collection);
            return;
        }
        foreach ($storage->all($collection) as $record) if (is_array($record)) yield $record;
    }

    /** @param list<array<string,mixed>> $records */
    public function upsertMany(string $collection, array $records): void
    {
        $storage = $this->storage($collection);
        if (method_exists($storage, 'upsertMany')) {
            $storage->upsertMany($collection, $records);
            return;
        }
        foreach ($records as $record) {
            $id = trim((string) ($record['id'] ?? ''));
            if ($id === '') throw new \RuntimeException('BATCH_UPSERT_ID_REQUIRED');
            if ($storage->find($collection, $id) === null) $storage->create($collection, $record);
            else $storage->update($collection, $id, $record);
        }
    }

    /** @return array<string,array<string,int|float>> */
    public function operationMetrics(): array
    {
        $metrics = [];
        $stores = [$this->default, ...array_values($this->routes)];
        foreach ($stores as $storage) {
            $objectId = spl_object_id($storage);
            if (isset($metrics[$objectId]) || !method_exists($storage, 'operationMetrics')) continue;
            $metrics[$objectId] = $storage->operationMetrics();
        }
        $out = [];
        $classCounts = [];
        foreach ($stores as $storage) {
            $name = $storage::class;
            if (!isset($metrics[spl_object_id($storage)])) continue;
            $classCounts[$name] = ($classCounts[$name] ?? 0) + 1;
            $suffix = $classCounts[$name] > 1 ? '#' . $classCounts[$name] : '';
            $out[$name . $suffix] = $metrics[spl_object_id($storage)];
        }
        return $out;
    }
}
