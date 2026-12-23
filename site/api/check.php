<?php
/**
 * Самодиагностика API рекордов. Откройте в браузере: /api/check.php
 * Пароли не показывает. После настройки УДАЛИТЕ этот файл с хостинга.
 */
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

function line(bool $ok, string $text): void { echo ($ok ? '[OK]   ' : '[FAIL] ') . $text . "\n"; }

echo "Проверка API рекордов yermek-lab\n================================\n\n";

line(PHP_VERSION_ID >= 70100, 'PHP ' . PHP_VERSION . ' (нужен 7.1 или новее)');
line(extension_loaded('pdo_mysql'), 'расширение pdo_mysql' . (extension_loaded('pdo_mysql') ? '' : ' — включите его в настройках PHP на хостинге'));
line(extension_loaded('json'), 'расширение json');
echo (extension_loaded('mbstring') ? '[OK]   ' : '[--]   ') . "расширение mbstring (не обязательно)\n";

$paths = [dirname(__DIR__, 2) . '/portfolio-config.php' => 'вне публичной папки: portfolio-config.php', __DIR__ . '/config.php' => 'api/config.php'];
$cfg = null;
foreach ($paths as $file => $label) {
    if (@is_file($file)) /* @: при open_basedir PHP печатает предупреждение */ { $cfg = require $file; line(is_array($cfg), "файл настроек найден ($label)"); break; }
}
if (!$cfg) { line(false, 'файл настроек не найден: скопируйте api/config.sample.php в api/config.php'); exit; }
if (!is_array($cfg) || !isset($cfg['db'])) { line(false, 'файл настроек должен возвращать массив с ключом db (как в config.sample.php)'); exit; }
$c = $cfg['db'];
echo "       база: {$c['name']} · пользователь: {$c['user']} · хост: {$c['host']}:{$c['port']}\n";
if (strpos((string)$c['pass'], 'ЗАМЕНИТЕ') !== false) line(false, 'в config.php остался пароль-заглушка');
if (strpos((string)($cfg['ip_salt'] ?? ''), 'ЗАМЕНИТЕ') !== false) echo "[--]   ip_salt ещё заглушка — замените на случайную строку\n";
if (!extension_loaded('pdo_mysql')) exit;

try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int)$c['port'], $c['name'], $c['charset'] ?? 'utf8mb4'),
        $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    line(true, 'подключение к базе');
} catch (PDOException $e) {
    $num = $e->errorInfo[1] ?? (preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) ? (int)$m[1] : 0);
    $why = [1045 => 'неверный пользователь или пароль', 1044 => 'у пользователя нет доступа к этой базе', 1049 => 'базы с таким именем нет (часто нужен префикс, например user_portfolio)', 2002 => 'сервер базы недоступен — проверьте host', 2003 => 'сервер базы недоступен — проверьте host и port'];
    line(false, 'подключение к базе: ' . ($why[$num] ?? 'код ' . $num));
    exit;
}

$ver = $pdo->query('SELECT VERSION()')->fetchColumn();
echo "[OK]   сервер базы: $ver\n";

try {
    $cols = $pdo->query('SHOW COLUMNS FROM typing_scores')->fetchAll(PDO::FETCH_COLUMN);
    $need = ['id','game','player_name','cpm','accuracy','duration_sec','mistakes','lang','topic','bot_level','place','racers','level','ip_hash','created_at'];
    $missing = array_diff($need, $cols);
    line(!$missing, 'таблица typing_scores' . ($missing ? ' — не хватает колонок: ' . implode(', ', $missing) . ' (пересоздайте из schema.sql)' : ''));
    $n = $pdo->query('SELECT COUNT(*) FROM typing_scores')->fetchColumn();
    echo "       записей: $n\n";
} catch (PDOException $e) {
    line(false, 'таблица typing_scores не найдена — импортируйте schema.sql в базу ' . $c['name']);
    exit;
}

try {
    $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    $all = strtoupper(implode(' ', $grants));
    $okGrants = (strpos($all, 'ALL PRIVILEGES') !== false) || (strpos($all, 'SELECT') !== false && strpos($all, 'INSERT') !== false);
    line($okGrants, 'права пользователя на SELECT и INSERT');
} catch (PDOException $e) {
    echo "[--]   права проверить не удалось (это не страшно)\n";
}

echo "\nИгра «Java изнутри»\n";
$missing = array_filter(['game.php', 'game/main.php', 'game/Level.php', 'game/topics/core.php'], function ($f) { return !is_file(__DIR__ . '/' . $f); });
line(!$missing, 'файлы игры' . ($missing ? ' — не загружены: ' . implode(', ', $missing) : ''));
foreach (['game_players', 'game_progress', 'game_step_stats'] as $table) {
    try {
        $pdo->query("SELECT 1 FROM $table LIMIT 1");
        line(true, "таблица $table");
    } catch (PDOException $e) {
        line(false, "таблица $table не найдена — импортируйте sql/game.sql");
    }
}

echo "\nЕсли всё [OK], откройте /api/scores.php?game=race — должно прийти {\"ok\":true,...}\n";
echo "После проверки удалите check.php с хостинга.\n";
