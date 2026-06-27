<?php

namespace Warehouse\Storage;

interface StorageInterface
{
    public function query(string $query, string $driver = 'mysql'): array;

    public function find(string $databaseName, string $collectionName, array $query): array;

    public function insert(string $tableName, array $data, string $driver = 'mysql'): void;
}
