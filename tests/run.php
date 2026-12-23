<?php

declare(strict_types=1);

use Game\HashMapLevel;
use Game\JavaHashMap;

require __DIR__ . '/../src/bootstrap.php';

function check(bool $ok, string $what): void
{
    if (!$ok) {
        fwrite(STDERR, "ОШИБКА: $what\n");
        exit(1);
    }
}

function dump(JavaHashMap $map): string
{
    $s = $map->snapshot();
    $out = (string) $s['capacity'];
    foreach ($s['table'] as $i => $chain) {
        foreach ($chain as $node) {
            $out .= " $i:{$node['key']}={$node['value']}";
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
    if (str_starts_with($line, 'put ')) {
        [, $key, $value, $old, $expected] = explode(' ', $line, 5);
        $actual = $map->put($key, (int) $value)['old'];
    } else {
        [, $key, $old, $expected] = explode(' ', $line, 4);
        $actual = $map->remove($key)['value'];
    }
    check(($actual ?? 'null') == $old, 'строка ' . ($n + 1) . ": вернулось не то значение для $key");
    check(dump($map) === $expected, 'строка ' . ($n + 1) . ": раскладка\nJava: $expected\nPHP:  " . dump($map));
    $count++;
}
check($count > 0, 'нет эталонных данных');

// 2. На каждом шаге уровня есть один верный ответ и пояснение к каждому неверному.
foreach (HashMapLevel::steps() as $i => $step) {
    $right = 0;
    for ($v = 0; HashMapLevel::accepts($i, $v); $v++) {
        $r = HashMapLevel::check($i, $v);
        check($r['feedback'] !== '', "шаг $i, ответ $v: нет пояснения");
        $right += (int) $r['correct'];
    }
    check($right === 1, "шаг $i: верных ответов $right");
    check(!isset($step['view']['answer']), "шаг $i: ответ виден в браузере");
}

// 3. Тексты уровня называют конкретные бакеты, проверяем, что они не разошлись с моделью.
$answers = array_column(HashMapLevel::steps(), 'answer');
check($answers === [2, 3, 2, 2, 0, 2, 1, 6, 2, 6, 1, 2], 'ответы уровня изменились: ' . implode(',', $answers));

echo "OK: $count операций совпали с Java, шагов в уровне: " . count($answers) . "\n";
