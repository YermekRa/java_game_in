<?php
// Настройки для локального запуска через docker compose. На хостинге используется свой api/config.php.
return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => 3306,
        'name' => 'portfolio',
        'user' => 'java_game',
        'pass' => 'java_game',
        'charset' => 'utf8mb4',
    ],
    'ip_salt' => 'local',
    'rate_limit_10min' => 30,
    'debug' => true,
];
