<?php
/**
 * API таблицы рекордов тренажёров печати.
 *
 *   GET  api/scores.php?game=race|compiler[&player=Имя][&limit=10]
 *        → лучшие результаты (по одному на игрока; в компиляторе — на игрока и уровень)
 *          и, если передан player, его личные рекорды.
 *   POST api/scores.php   (JSON) → сохраняет результат, возвращает прошлый рекорд и место.
 */
declare(strict_types=1);

require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const GAMES        = ['race', 'compiler'];
const MAX_CPM      = 1200;   // быстрее не печатает даже чемпион мира
const MAX_CHARS    = 400;    // самый длинный текст/код короче
const LEVELS_COUNT = 8;

// Если на хостинге нет расширения mbstring — простые замены
function u_len(string $s): int { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : (int)preg_match_all('/./us', $s); }
function u_lower(string $s): string { return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s); }

function reply(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $status, string $message): void
{
    reply($status, ['ok' => false, 'error' => $message]);
}

/** Имя: 2–20 символов, буквы/цифры/пробел/._- , начинается с буквы или цифры. */
function clean_name($raw): ?string
{
    if (!is_string($raw)) {
        return null;
    }
    $name = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    $len = u_len($name);
    if ($len < 2 || $len > 20 || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*$/u', $name)) {
        return null;
    }
    return $name;
}

function int_in($value, int $min, int $max): ?int
{
    if (is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value)) || (is_float($value) && floor($value) === $value)) {
        $v = (int)$value;
        return ($v >= $min && $v <= $max) ? $v : null;
    }
    return null;
}

function client_ip_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return hash('sha256', $ip . '|' . (app_config()['ip_salt'] ?? ''));
}

/** Запросы с чужих сайтов не принимаем (Origin, если он есть, должен совпадать с хостом). */
function check_origin(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '' || $origin === 'null') {
        return;
    }
    $originHost = parse_url($origin, PHP_URL_HOST);
    $host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    if (!$originHost || strcasecmp($originHost, $host) !== 0) {
        fail(403, 'Запрос с другого сайта отклонён');
    }
}

/* ---------------- GET: таблица рекордов ---------------- */
function handle_get(): void
{
    $game = $_GET['game'] ?? '';
    if (!in_array($game, GAMES, true)) {
        fail(400, 'Неизвестная игра');
    }
    $limit = int_in($_GET['limit'] ?? 10, 1, 50) ?? 10;
    $pdo = db();

    // Без оконных функций: работает и на старых MySQL 5.x / MariaDB 10.0–10.1
    $part = $game === 'race' ? 'player_name' : 'player_name, level';
    $join = $game === 'race' ? 's.player_name = b.player_name' : 's.player_name = b.player_name AND s.level = b.level';
    $sql = "SELECT s.player_name, s.cpm, s.accuracy, s.duration_sec, s.mistakes, s.lang, s.place, s.racers, s.level,
                   DATE(s.created_at) AS day
            FROM typing_scores s
            JOIN (SELECT $part, MAX(cpm) AS best FROM typing_scores WHERE game = :g1 GROUP BY $part) b
              ON $join AND s.cpm = b.best
            WHERE s.game = :g2
            ORDER BY s.cpm DESC, s.accuracy DESC, s.id";
    $st = $pdo->prepare($sql);
    $st->execute([':g1' => $game, ':g2' => $game]);

    $top = [];
    $seen = [];
    foreach ($st->fetchAll() as $r) {
        // при одинаковой лучшей скорости у игрока оставляем одну строку
        $key = u_lower($r['player_name']) . ($game === 'compiler' ? '|' . $r['level'] : '');
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $row = [
            'rank'     => count($top) + 1,
            'name'     => $r['player_name'],
            'cpm'      => (int)$r['cpm'],
            'accuracy' => (int)$r['accuracy'],
            'duration' => (int)$r['duration_sec'],
            'mistakes' => (int)$r['mistakes'],
            'date'     => $r['day'],
        ];
        if ($game === 'race') {
            $row += ['lang' => $r['lang'], 'place' => (int)$r['place'], 'racers' => (int)$r['racers']];
        } else {
            $row += ['level' => (int)$r['level']];
        }
        $top[] = $row;
        if (count($top) >= $limit) {
            break;
        }
    }

    $response = ['ok' => true, 'game' => $game, 'top' => $top];

    $player = isset($_GET['player']) ? clean_name($_GET['player']) : null;
    if ($player !== null) {
        $key = $game === 'race' ? 'lang' : 'level';
        $st = $pdo->prepare("SELECT $key AS k, MAX(cpm) AS best FROM typing_scores
                             WHERE game = :g AND player_name = :p GROUP BY $key");
        $st->execute([':g' => $game, ':p' => $player]);
        $best = new stdClass();
        foreach ($st->fetchAll() as $r) {
            $best->{(string)$r['k']} = (int)$r['best'];
        }
        $response['player'] = $player;
        $response['best'] = $best;
    }
    reply(200, $response);
}

/* ---------------- POST: новый результат ---------------- */
function handle_post(): void
{
    check_origin();
    $raw = file_get_contents('php://input', false, null, 0, 4096);
    $in = json_decode($raw ?: '', true);
    if (!is_array($in)) {
        fail(400, 'Ожидался JSON');
    }

    $game = $in['game'] ?? '';
    if (!in_array($game, GAMES, true)) {
        fail(400, 'Неизвестная игра');
    }
    $name = clean_name($in['name'] ?? null);
    if ($name === null) {
        fail(422, 'Имя: от 2 до 20 символов, буквы, цифры, пробел, точка, дефис или _');
    }
    $cpm      = int_in($in['cpm'] ?? null, 1, MAX_CPM);
    $accuracy = int_in($in['accuracy'] ?? null, 0, 100);
    $duration = int_in($in['duration'] ?? null, 3, 1800);
    $mistakes = int_in($in['mistakes'] ?? 0, 0, 1000);
    if ($cpm === null || $accuracy === null || $duration === null || $mistakes === null) {
        fail(422, 'Некорректные показатели результата');
    }
    if ($cpm * $duration / 60 > MAX_CHARS) {
        fail(422, 'Результат не похож на настоящий');
    }

    $row = [
        ':game' => $game, ':name' => $name, ':cpm' => $cpm, ':acc' => $accuracy, ':dur' => $duration, ':mis' => $mistakes,
        ':lang' => null, ':topic' => null, ':bot' => null, ':place' => null, ':racers' => null, ':level' => null,
    ];
    if ($game === 'race') {
        $lang   = in_array($in['lang'] ?? '', ['ru', 'en'], true) ? $in['lang'] : null;
        $topic  = in_array($in['topic'] ?? '', ['java', 'db', 'hw'], true) ? $in['topic'] : null;
        $bot    = in_array((int)($in['bot_level'] ?? 0), [150, 220, 300], true) ? (int)$in['bot_level'] : null;
        $racers = int_in($in['racers'] ?? null, 3, 4);
        $place  = $racers ? int_in($in['place'] ?? null, 1, $racers) : null;
        if (!$lang || !$topic || !$bot || !$racers || !$place) {
            fail(422, 'Некорректные параметры гонки');
        }
        $row = array_merge($row, [':lang' => $lang, ':topic' => $topic, ':bot' => $bot, ':place' => $place, ':racers' => $racers]);
        $bestWhere = 'lang = :k';
        $bestKey = $lang;
    } else {
        $level = int_in($in['level'] ?? null, 1, LEVELS_COUNT);
        if ($level === null) {
            fail(422, 'Некорректный уровень');
        }
        $row[':level'] = $level;
        $bestWhere = 'level = :k';
        $bestKey = $level;
    }

    $pdo = db();
    $ipHash = client_ip_hash();
    $row[':ip'] = $ipHash;

    $st = $pdo->prepare('SELECT COUNT(*) FROM typing_scores WHERE ip_hash = :ip AND created_at > NOW() - INTERVAL 10 MINUTE');
    $st->execute([':ip' => $ipHash]);
    if ((int)$st->fetchColumn() >= (int)(app_config()['rate_limit_10min'] ?? 30)) {
        fail(429, 'Слишком много результатов подряд. Попробуй через несколько минут');
    }

    $st = $pdo->prepare("SELECT MAX(cpm) FROM typing_scores WHERE game = :g AND player_name = :p AND $bestWhere");
    $st->execute([':g' => $game, ':p' => $name, ':k' => $bestKey]);
    $bestBefore = (int)$st->fetchColumn();

    $st = $pdo->prepare('INSERT INTO typing_scores
        (game, player_name, cpm, accuracy, duration_sec, mistakes, lang, topic, bot_level, place, racers, level, ip_hash)
        VALUES (:game, :name, :cpm, :acc, :dur, :mis, :lang, :topic, :bot, :place, :racers, :level, :ip)');
    $st->execute($row);
    $id = (int)$pdo->lastInsertId();

    // Место среди лучших результатов игроков (как в таблице)
    $part = $game === 'race' ? 'player_name' : 'player_name, level';
    $st = $pdo->prepare("SELECT COUNT(*) FROM (SELECT player_name, MAX(cpm) AS best FROM typing_scores
                         WHERE game = :g GROUP BY $part) t WHERE best > :cpm");
    $st->execute([':g' => $game, ':cpm' => $cpm]);
    $rank = (int)$st->fetchColumn() + 1;

    reply(201, ['ok' => true, 'id' => $id, 'name' => $name, 'best_before' => $bestBefore, 'rank' => $rank]);
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        handle_get();
    } elseif ($method === 'POST') {
        handle_post();
    } else {
        header('Allow: GET, POST');
        fail(405, 'Метод не поддерживается');
    }
} catch (Throwable $e) {
    error_log('[scores.php] ' . $e->getMessage());
    $debug = false;
    try { $debug = (bool)(app_config()['debug'] ?? false); } catch (Throwable $ignored) {}
    [$code, $hint] = explain_error($e);
    reply(500, ['ok' => false, 'error' => $hint, 'code' => $code] + ($debug ? ['detail' => $e->getMessage()] : []));
}

/** Понятное объяснение ошибки без паролей и путей. */
function explain_error(Throwable $e): array
{
    $msg = $e->getMessage();
    if (strpos($msg, 'config.php not found') !== false) {
        return ['config_missing', 'Не найден файл настроек: скопируй api/config.sample.php в api/config.php и впиши данные базы'];
    }
    if (stripos($msg, 'could not find driver') !== false) {
        return ['no_pdo_mysql', 'На хостинге не включено расширение PHP pdo_mysql: включи его в настройках PHP'];
    }
    $num = 0;
    if ($e instanceof PDOException && isset($e->errorInfo[1])) {
        $num = (int)$e->errorInfo[1];
    }
    if (!$num && preg_match('/\[(\d{4})\]/', $msg, $m)) {
        $num = (int)$m[1];
    }
    $map = [
        1045 => 'Неверный пользователь или пароль базы в config.php',
        1044 => 'У пользователя базы нет доступа к этой базе: выдай права в панели хостинга',
        1049 => 'База с таким именем не найдена: проверь name в config.php (часто нужен префикс, например user_portfolio)',
        2002 => 'Сервер базы недоступен: проверь host в config.php (обычно localhost)',
        2003 => 'Сервер базы недоступен: проверь host и port в config.php',
        2005 => 'Неизвестный адрес сервера базы: проверь host в config.php',
        1146 => 'Таблица typing_scores не найдена: импортируй schema.sql именно в эту базу',
        1142 => 'У пользователя базы нет прав SELECT/INSERT на таблицу',
        1054 => 'В таблице не хватает колонок: удали таблицу typing_scores и импортируй schema.sql заново',
        1064 => 'Сервер базы не понял запрос: напиши версию MySQL/MariaDB с хостинга',
    ];
    if (isset($map[$num])) {
        return ['db_' . $num, $map[$num]];
    }
    return [$num ? 'db_' . $num : 'server', $num ? 'Ошибка базы данных, код ' . $num : 'Ошибка сервера: включи debug в config.php, чтобы увидеть подробности'];
}
