<?php
declare(strict_types=1);

use Game\HashMapLevel;
use Game\JavaHashMap;
use Game\Level;

foreach (['JavaHash', 'JavaHashMap', 'HashMapLevel', 'Sandbox', 'Level'] as $class) {
    require __DIR__ . "/../site/api/game/$class.php";
}
set_error_handler(static function (int $no, string $text, string $file, int $line): bool {
    throw new ErrorException($text, 0, $no, $file, $line);
});

$errors = [];
function check(bool $ok, string $what): void
{
    global $errors;
    if (!$ok) {
        $errors[] = $what;
    }
}

function dump(JavaHashMap $map): string
{
    $out = (string) $map->capacity();
    foreach ($map->board()['lanes'] as $lane) {
        foreach ($lane['cards'] as $card) {
            $out .= " {$lane['name']}:{$card['id']}={$card['value']}";
        }
    }
    return $out;
}

// 1. Модель совпадает с настоящим java.util.HashMap после каждой операции.
$count = 0;
$map = null;
foreach (file(__DIR__ . '/reference.txt', FILE_IGNORE_NEW_LINES) as $n => $line) {
    if ($line === 'map') {
        $map = new JavaHashMap(4);
        continue;
    }
    if (strpos($line, 'put ') === 0) {
        list(, $key, $value, $old, $expected) = explode(' ', $line, 5);
        $actual = $map->put($key, (int) $value)['old'];
    } else {
        list(, $key, $old, $expected) = explode(' ', $line, 4);
        $actual = $map->remove($key)['value'];
    }
    check((string) ($actual ?? 'null') === $old, "reference.txt:" . ($n + 1) . " вернулось не то значение для $key");
    check(dump($map) === $expected, "reference.txt:" . ($n + 1) . "\n  Java: $expected\n  PHP:  " . dump($map));
    $count++;
}
check($count > 0, 'нет эталонных данных');

// 2. Тексты уровня HashMap называют конкретные бакеты: ответы не должны разойтись с моделью.
check(array_column(HashMapLevel::build(), 'answer') === [2, 3, 2, 2, 0, 2, 1, 6, 2, 6, 1, 2], 'ответы уровня HashMap изменились');

// 3. Каждый шаг каждой темы можно пройти, и на каждый ответ есть пояснение.
$steps = 0;
$kinds = [];
foreach (Level::topics() as $slug => $topic) {
    check(count($topic['summary']) >= 3, "$slug: мало выводов");
    foreach (Level::steps($slug) as $i => $step) {
        $steps++;
        $view = $step['view'];
        $kinds[$view['kind']] = ($kinds[$view['kind']] ?? 0) + 1;
        $where = "$slug, шаг " . ($i + 1);
        check(Level::accepts($view, $step['answer']), "$where: верный ответ недопустим");
        check(Level::check($slug, $i, $step['answer'])['correct'], "$where: верный ответ не принят");
        check($step['right'] !== '', "$where: нет пояснения к верному ответу");
        if ($view['kind'] === 'order') {
            $wrong = array_reverse($step['answer']);
            check(!Level::check($slug, $i, $wrong)['correct'] && $step['wrong'] !== '', "$where: нет пояснения к ошибке");
            check($step['answer'] !== range(0, count($step['answer']) - 1), "$where: варианты уже стоят по порядку");
        } else {
            for ($v = 0; Level::accepts($view, $v); $v++) {
                check(Level::check($slug, $i, $v)['feedback'] !== '', "$where: нет пояснения к ответу $v");
            }
            check($v > 1, "$where: не из чего выбирать");
        }
        foreach ($view['code'] as $code) {
            foreach ($code['active'] as $line) {
                check(isset($code['lines'][$line]), "$where: выделена несуществующая строка");
            }
        }
        // Текст с нечётным числом ` или ** покажется с мусором.
        foreach (array_merge([$view['text'], $step['right']], (array) $step['wrong'], $topic['summary']) as $text) {
            check(substr_count($text, '`') % 2 === 0 && substr_count($text, '**') % 2 === 0, "$where: разметка: $text");
        }
    }
}

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\nОшибок: " . count($errors) . "\n");
    exit(1);
}
echo "OK: $count операций совпали с Java; тем: " . count(Level::topics()) . ", шагов: $steps (" . json_encode($kinds) . ")\n";
