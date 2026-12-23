<?php

declare(strict_types=1);

namespace Game;

use PDO;

final class Db
{
    public static function connect(): PDO
    {
        $env = static fn (string $name, string $default): string => getenv($name) !== false ? getenv($name) : $default;
        return new PDO(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $env('DB_HOST', '127.0.0.1'),
                $env('DB_PORT', '3306'),
                $env('DB_NAME', 'java_game'),
            ),
            $env('DB_USER', 'java_game'),
            $env('DB_PASSWORD', 'java_game'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                // Чтобы UPDATE возвращал найденные строки, а не только изменённые.
                PDO::MYSQL_ATTR_FOUND_ROWS => true,
            ],
        );
    }
}
