<?php

return [
    'database' => [
        'mysql' => [
            'host' => $_ENV['MYSQL_HOST'] ?? 'localhost',
            'database' => $_ENV['MYSQL_DB'] ?? 'servex_warehouse',
            'username' => $_ENV['MYSQL_USER'] ?? 'root',
            'password' => $_ENV['MYSQL_PASS'] ?? '',
        ],
        'postgresql' => [
            'host' => $_ENV['PG_HOST'] ?? '',
            'database' => $_ENV['PG_DB'] ?? 'servex_warehouse',
            'username' => $_ENV['PG_USER'] ?? '',
            'password' => $_ENV['PG_PASS'] ?? '',
        ],
        'mongodb' => [
            'host' => $_ENV['MONGO_HOST'] ?? '',
            'database' => $_ENV['MONGO_DB'] ?? 'servex_warehouse',
            'username' => $_ENV['MONGO_USER'] ?? '',
            'password' => $_ENV['MONGO_PASS'] ?? '',
        ],
    ],
];
