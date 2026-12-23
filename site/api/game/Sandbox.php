<?php

declare(strict_types=1);

namespace Game;

/** Свободный режим: проигрывает список операций игрока на модели HashMap. */
final class Sandbox
{
    public const MAX_OPS = 60;
    public const MAX_KEY = 20;

    /** @return array{board: array, message: string, calc: ?array, mark: ?int} */
    public static function run(array $ops): array
    {
        if (count($ops) > self::MAX_OPS) {
            throw new \InvalidArgumentException('Песочница вмещает ' . self::MAX_OPS . ' операций. Очисти её, чтобы продолжить.');
        }
        $map = new JavaHashMap(4);
        $message = 'Таблица пуста. Положи первую пару.';
        $calc = null;
        $mark = null;

        foreach ($ops as $op) {
            $type = is_array($op) ? ($op['op'] ?? null) : null;
            $key = is_array($op) ? ($op['key'] ?? null) : null;
            if (!is_string($key) || $key === '' || !preg_match('/^.{1,' . self::MAX_KEY . '}$/us', $key)) {
                throw new \InvalidArgumentException('Ключ должен быть строкой от 1 до ' . self::MAX_KEY . ' символов.');
            }
            $calc = HashMapLevel::calc($key, $map->capacity());

            if ($type === 'put') {
                $value = $op['value'] ?? null;
                if (!is_int($value) || $value < -2147483648 || $value > 2147483647) {
                    throw new \InvalidArgumentException('Значение должно быть целым числом, которое помещается в int.');
                }
                $r = $map->put($key, $value);
                if ($r['old'] !== null) {
                    $message = "Ключ `$key` уже был в бакете {$r['bucket']}. Значение {$r['old']} заменено на $value.";
                } elseif ($r['compared'] !== []) {
                    $message = "Коллизия в бакете {$r['bucket']}: `$key` встал в конец цепочки.";
                } else {
                    $message = "Бакет {$r['bucket']} был пуст, `$key` занял его.";
                }
                if ($r['resized']) {
                    $message .= " После этого таблица выросла до {$map->capacity()} бакетов, и пары разложены заново: `$key` теперь в бакете {$map->indexOf($key)}.";
                }
            } elseif ($type === 'get' || $type === 'remove') {
                $r = $type === 'get' ? $map->get($key) : $map->remove($key);
                $seen = $r['compared'] === []
                    ? "Бакет {$r['bucket']} пуст."
                    : "В бакете {$r['bucket']} проверены узлы: `" . implode('`, `', $r['compared']) . '`.';
                $result = $r['value'] ?? 'null';
                $message = "$seen `$type(\"$key\")` вернул $result.";
            } else {
                throw new \InvalidArgumentException('Неизвестная операция.');
            }
            $mark = $map->indexOf($key);
        }
        return ['board' => $map->board(), 'message' => $message, 'calc' => $calc, 'mark' => $mark];
    }
}
