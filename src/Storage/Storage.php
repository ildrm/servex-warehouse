<?php

namespace Warehouse\Storage;

use PDO;
use PDOException;
use Servex\Core\Cache\CacheManager;
use Servex\Core\CircuitBreaker;

class Storage implements StorageInterface
{
    private ?PDO $mysqlConnection = null;
    private ?PDO $postgresqlConnection = null;
    private ?object $mongodbConnection = null;
    private ?CircuitBreaker $mysqlBreaker = null;
    private ?CircuitBreaker $pgBreaker = null;

    public function __construct(array $config, ?CacheManager $cache = null)
    {
        if ($cache !== null) {
            $this->mysqlBreaker = new CircuitBreaker($cache);
            $this->pgBreaker = new CircuitBreaker($cache);
        }

        if (!empty($config['mysql'])) {
            try {
                $this->mysqlConnection = $this->connectMySQL($config['mysql']);
            } catch (\RuntimeException) {
                // Connection optional — fail at query time
            }
        }

        if (!empty($config['postgresql'])) {
            try {
                $this->postgresqlConnection = $this->connectPostgreSQL($config['postgresql']);
            } catch (\RuntimeException) {
                // Connection optional — fail at query time
            }
        }

        if (!empty($config['mongodb'])) {
            try {
                $this->mongodbConnection = $this->connectMongoDB($config['mongodb']);
            } catch (\RuntimeException) {
                // Connection optional — fail at query time
            }
        }
    }

    private function connectMySQL(array $config): PDO
    {
        $dsn = "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4";
        try {
            return new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException("MySQL connection failed: " . $e->getMessage(), 0, $e);
        }
    }

    private function connectPostgreSQL(array $config): PDO
    {
        $dsn = "pgsql:host={$config['host']};dbname={$config['database']}";
        try {
            return new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException("PostgreSQL connection failed: " . $e->getMessage(), 0, $e);
        }
    }

    private function connectMongoDB(array $config): object
    {
        if (!class_exists('\MongoDB\Client')) {
            throw new \RuntimeException("MongoDB driver not installed. Run: composer require mongodb/mongodb");
        }
        $user = rawurlencode($config['username']);
        $pass = rawurlencode($config['password']);
        $host = $config['host'];
        $db = $config['database'];
        $uri = ($user !== '' || $pass !== '')
            ? "mongodb://{$user}:{$pass}@{$host}/{$db}"
            : "mongodb://{$host}/{$db}";
        try {
            return new \MongoDB\Client($uri);
        } catch (\Throwable $e) {
            throw new \RuntimeException("MongoDB connection failed: " . $e->getMessage(), 0, $e);
        }
    }

    public function query(string $query, string $driver = 'mysql'): array
    {
        $breaker = $driver === 'mysql' ? $this->mysqlBreaker : $this->pgBreaker;

        if ($breaker !== null) {
            return $breaker->call($driver, fn() => $this->doQuery($query, $driver));
        }

        return $this->doQuery($query, $driver);
    }

    private function doQuery(string $query, string $driver): array
    {
        $conn = match ($driver) {
            'mysql' => $this->mysqlConnection,
            'postgresql' => $this->postgresqlConnection,
            default => throw new \InvalidArgumentException("Unsupported driver: {$driver}"),
        };

        if ($conn === null) {
            throw new \RuntimeException("No {$driver} connection available");
        }

        $stmt = $conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $databaseName, string $collectionName, array $query): array
    {
        if ($this->mongodbConnection === null) {
            throw new \RuntimeException("No MongoDB connection available");
        }
        $collection = $this->mongodbConnection->selectDatabase($databaseName)->selectCollection($collectionName);
        return iterator_to_array($collection->find($query));
    }

    public function insert(string $tableName, array $data, string $driver = 'mysql'): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $tableName)) {
            throw new \InvalidArgumentException("Invalid table name: {$tableName}");
        }

        if (empty($data)) {
            return;
        }

        $doInsert = function () use ($tableName, $data, $driver): void {
            $conn = match ($driver) {
                'mysql' => $this->mysqlConnection,
                'postgresql' => $this->postgresqlConnection,
                default => throw new \InvalidArgumentException("Unsupported driver: {$driver}"),
            };

            if ($conn === null) {
                throw new \RuntimeException("No {$driver} connection available");
            }

            $columns = array_keys($data[0]);
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $colList = implode(', ', array_map(fn($c) => "`{$c}`", $columns));
            $sql = "INSERT INTO `{$tableName}` ({$colList}) VALUES ({$placeholders})";
            $stmt = $conn->prepare($sql);

            foreach ($data as $row) {
                $stmt->execute(array_values($row));
            }
        };

        $breaker = $driver === 'mysql' ? $this->mysqlBreaker : $this->pgBreaker;

        if ($breaker !== null) {
            $breaker->call($driver, $doInsert);
        } else {
            $doInsert();
        }
    }
}
