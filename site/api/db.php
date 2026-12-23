<?php
declare(strict_types=1);

/** Загружает настройки: сначала ищем config.php уровнем выше публичной папки, затем рядом. */
function app_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $candidates = [
        dirname(__DIR__, 2) . '/portfolio-config.php', // вне публичной папки (рекомендуется)
        __DIR__ . '/config.php',
    ];
    foreach ($candidates as $file) {
        if (@is_file($file)) /* @: при open_basedir PHP печатает предупреждение */ {
            $cfg = require $file;
            return $cfg;
        }
    }
    throw new RuntimeException('config.php not found');
}

/** Одно PDO-подключение на запрос. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = app_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int)$c['port'], $c['name'], $c['charset']);
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}
