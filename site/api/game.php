<?php
/**
 * API игры «Java изнутри».
 *
 * GET  game.php                      — список тем и прогресс игрока
 * GET  game.php?topic=gc&step=0      — один шаг темы
 * POST {action: "answer", topic, step, value, mistakes} — проверить ответ
 * POST {action: "restart", topic}    — пройти тему заново
 * POST {action: "sandbox", ops}      — песочница HashMap
 *
 * Без базы игра работает: progress приходит как null, и браузер хранит его у себя.
 *
 * Этот файл написан так, чтобы его понял и старый PHP: он проверяет сервер и при любой
 * поломке отвечает понятным JSON. Сама обработка запросов в game/main.php.
 */

// Предупреждение PHP, напечатанное перед JSON, сломало бы ответ. Ошибки идут в журнал сервера.
ini_set('display_errors', '0');
ob_start();

function java_game_send($status, $data)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header($_SERVER['SERVER_PROTOCOL'] . ' ' . $status, true, $status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    if (function_exists('json_encode')) {
        echo json_encode($data, 256); // 256 = JSON_UNESCAPED_UNICODE
    } else {
        echo '{"error":"На сервере выключено расширение PHP json. Включи его в панели хостинга."}';
    }
    $GLOBALS['java_game_sent'] = true;
    exit;
}

function java_game_shutdown()
{
    if (!empty($GLOBALS['java_game_sent'])) {
        return;
    }
    $e = error_get_last();
    $where = $e ? ' Файл ' . basename($e['file']) . ', строка ' . $e['line'] . '.' : '';
    java_game_send(500, array('error' => 'Ошибка PHP на сервере (' . PHP_VERSION . ').' . $where . ' Подробности в журнале ошибок хостинга.'));
}
register_shutdown_function('java_game_shutdown');

if (PHP_VERSION_ID < 70100) {
    java_game_send(500, array('error' => 'На сервере PHP ' . PHP_VERSION . ', а игре нужен 7.1 или новее. Версию меняют в панели хостинга.'));
}
foreach (array('db.php', 'game/main.php', 'game/JavaHash.php', 'game/JavaHashMap.php', 'game/HashMapLevel.php', 'game/Sandbox.php', 'game/Level.php', 'game/Progress.php',
    'game/topics/core.php', 'game/topics/jvm.php', 'game/topics/concurrency.php', 'game/topics/spring.php', 'game/topics/data.php',
    'game/topics/distributed.php', 'game/topics/architecture.php', 'game/topics/production.php') as $file) {
    if (!is_file(dirname(__FILE__) . '/' . $file)) {
        java_game_send(500, array('error' => 'На сервер не загружен файл api/' . $file . '. Залей папку api целиком.'));
    }
}
require dirname(__FILE__) . '/game/main.php';
