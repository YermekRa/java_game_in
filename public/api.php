<?php

declare(strict_types=1);

use Game\Db;
use Game\HashMapLevel;
use Game\Progress;
use Game\Sandbox;

require __DIR__ . '/../src/bootstrap.php';

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function state(Progress $progress): array
{
    $p = $progress->load(HashMapLevel::SLUG);
    return [
        'step' => $p['step'],
        'total' => count(HashMapLevel::steps()),
        'mistakes' => $p['mistakes'],
        'best' => $p['best_mistakes'],
        'view' => HashMapLevel::view($p['step']),
    ];
}

$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Обычная HTML-форма с чужого сайта такой заголовок отправить не может.
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        respond(['error' => 'Нужен JSON.'], 415);
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        respond(['error' => 'Некорректный JSON.'], 400);
    }
}
$action = $input['action'] ?? 'state';

try {
    if ($action === 'sandbox') {
        $ops = $input['ops'] ?? null;
        respond(Sandbox::run(is_array($ops) ? $ops : []));
    }

    $progress = Progress::forCurrentPlayer(Db::connect());

    if ($action === 'answer') {
        $step = $input['step'] ?? null;
        $value = $input['value'] ?? null;
        if (!is_int($step) || !is_int($value) || HashMapLevel::view($step) === null || !HashMapLevel::accepts($step, $value)) {
            respond(['error' => 'Такого ответа на этом шаге нет.'], 400);
        }
        $progress->load(HashMapLevel::SLUG);
        $result = HashMapLevel::check($step, $value);
        if (!$progress->answer(HashMapLevel::SLUG, $step, $value, $result['correct'], count(HashMapLevel::steps()))) {
            respond(['stale' => true, 'state' => state($progress)], 409);
        }
        respond($result + ['state' => state($progress)]);
    }

    if ($action === 'restart') {
        $progress->restart(HashMapLevel::SLUG);
    } elseif ($action !== 'state') {
        respond(['error' => 'Неизвестное действие.'], 400);
    }
    respond(state($progress));
} catch (InvalidArgumentException $e) {
    respond(['error' => $e->getMessage()], 422);
} catch (PDOException $e) {
    error_log((string) $e);
    respond(['error' => 'База данных недоступна. Проверьте, что MariaDB запущена и таблицы созданы.'], 503);
}
