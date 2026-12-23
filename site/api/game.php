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
 */
declare(strict_types=1);

use Game\Level;
use Game\Progress;
use Game\Sandbox;

require __DIR__ . '/db.php';
foreach (['JavaHash', 'JavaHashMap', 'HashMapLevel', 'Sandbox', 'Level', 'Progress'] as $class) {
    require __DIR__ . "/game/$class.php";
}

function reply(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Прогресс из базы или null, если базы, настроек или таблиц нет. */
function progress(): ?Progress
{
    try {
        $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (app_config()['ip_salt'] ?? ''));
        return new Progress(db(), $ip, (int) (app_config()['rate_limit_10min'] ?? 30));
    } catch (Throwable $e) {
        error_log('java game: ' . $e->getMessage());
        return null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $topic = $_GET['topic'] ?? null;
    if ($topic === null) {
        $progress = progress();
        $saved = null;
        try {
            $saved = $progress ? (object) $progress->all() : null;
        } catch (PDOException $e) {
            error_log('java game: ' . $e->getMessage());
        }
        reply(200, ['topics' => Level::index(), 'progress' => $saved]);
    }
    $view = is_string($topic) && Level::exists($topic) ? Level::view($topic, (int) ($_GET['step'] ?? 0)) : null;
    $view ? reply(200, ['view' => $view]) : reply(404, ['error' => 'Такого шага нет.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['error' => 'Метод не поддерживается.']);
}
// Обычная форма с чужого сайта не может отправить JSON с таким заголовком.
if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    reply(415, ['error' => 'Нужен JSON.']);
}
$in = json_decode((string) file_get_contents('php://input', false, null, 0, 16384), true);
if (!is_array($in)) {
    reply(400, ['error' => 'Некорректный JSON.']);
}
$action = $in['action'] ?? '';

if ($action === 'sandbox') {
    try {
        reply(200, Sandbox::run(is_array($in['ops'] ?? null) ? $in['ops'] : []));
    } catch (InvalidArgumentException $e) {
        reply(422, ['error' => $e->getMessage()]);
    }
}

$topic = $in['topic'] ?? null;
if (!is_string($topic) || !Level::exists($topic)) {
    reply(404, ['error' => 'Такой темы нет.']);
}

if ($action === 'restart') {
    $saved = false;
    try {
        $progress = progress();
        $saved = $progress && $progress->save($topic, 0, 0, false);
    } catch (PDOException $e) {
        error_log('java game: ' . $e->getMessage());
    }
    reply(200, ['saved' => $saved]);
}

if ($action === 'answer') {
    $step = $in['step'] ?? null;
    $value = $in['value'] ?? null;
    $mistakes = $in['mistakes'] ?? 0;
    $view = is_int($step) ? Level::view($topic, $step) : null;
    if ($view === null || !Level::accepts($view, $value) || !is_int($mistakes) || $mistakes < 0 || $mistakes > 9999) {
        reply(400, ['error' => 'Такого ответа на этом шаге нет.']);
    }
    $result = Level::check($topic, $step, $value);
    $correct = $result['correct'];
    $next = $correct ? $step + 1 : $step;
    $mistakes += $correct ? 0 : 1;

    $saved = false;
    try {
        $progress = progress();
        if ($progress) {
            $saved = $progress->save($topic, $next, $mistakes, $next === Level::total($topic));
            if ($saved) {
                $progress->count($topic, $step, $correct);
            }
        }
    } catch (PDOException $e) {
        error_log('java game: ' . $e->getMessage());
    }
    reply(200, $result + ['step' => $next, 'mistakes' => $mistakes, 'saved' => $saved]);
}
reply(400, ['error' => 'Неизвестное действие.']);
