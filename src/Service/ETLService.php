<?php

namespace Warehouse\Service;

use Warehouse\Storage\StorageInterface;
use Servex\Core\Cache\CacheManager;
use Servex\Core\EventBus;

class ETLService implements ServiceInterface
{
    private StorageInterface $storage;
    private ?CacheManager $cache;
    private ?EventBus $eventBus;

    public function __construct(StorageInterface $storage, ?CacheManager $cache = null, ?EventBus $eventBus = null)
    {
        $this->storage = $storage;
        $this->cache = $cache;
        $this->eventBus = $eventBus;
    }

    public function extractData(string $source, string $query, ?string $databaseName = null, ?string $collectionName = null): array
    {
        $cacheKey = 'etl_extract_' . md5($source . ':' . $query . ':' . $databaseName . ':' . $collectionName);

        if ($this->cache && ($cached = $this->cache->get($cacheKey)) !== null) {
            return $cached;
        }

        $data = match ($source) {
            'mysql' => $this->storage->query($query, 'mysql'),
            'postgresql' => $this->storage->query($query, 'postgresql'),
            'mongodb' => $this->storage->find((string)$databaseName, (string)$collectionName, json_decode($query, true) ?? []),
            default => throw new \InvalidArgumentException("Unsupported source: {$source}"),
        };

        $this->cache?->set($cacheKey, $data, 300);

        return $data;
    }

    public function transformData(array $data): array
    {
        foreach ($data as &$item) {
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['date']) && is_string($item['date'])) {
                $ts = strtotime($item['date']);
                if ($ts !== false) {
                    $item['date'] = date('Y-m-d', $ts);
                }
            }
            foreach ($item as $key => &$value) {
                if (is_string($value)) {
                    $value = trim($value);
                }
                if ($value === '' || $value === null) {
                    unset($item[$key]);
                }
            }
            unset($value);
        }
        unset($item);
        return $data;
    }

    public function loadData(array $data, string $target, string $driver = 'mysql'): void
    {
        $this->storage->insert($target, $data, $driver);
        $this->eventBus?->emit('etl.loaded', ['table' => $target, 'rows' => count($data), 'driver' => $driver]);
    }
}
