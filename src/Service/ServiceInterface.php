<?php

namespace Warehouse\Service;

interface ServiceInterface
{
    public function extractData(string $source, string $query, ?string $databaseName = null, ?string $collectionName = null): array;

    public function transformData(array $data): array;

    public function loadData(array $data, string $target, string $driver = 'mysql'): void;
}
