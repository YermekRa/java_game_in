<?php

declare(strict_types=1);

namespace Game;

/**
 * Модель java.util.HashMap<String, Integer>: та же раскладка по бакетам,
 * тот же порядок в цепочках и те же моменты расширения таблицы.
 * Превращение длинной цепочки в дерево не моделируется (в Java оно
 * возможно только при таблице от 64 бакетов).
 */
final class JavaHashMap
{
    private const TREEIFY_THRESHOLD = 8;
    private const MIN_TREEIFY_CAPACITY = 64;

    /** @var list<list<array{key: string, value: int, hash: int}>> */
    private $table;
    /** @var int */
    private $size = 0;

    /** @param int $capacity степень двойки */
    public function __construct(int $capacity = 16)
    {
        $this->table = array_fill(0, $capacity, []);
    }

    public function capacity(): int
    {
        return count($this->table);
    }

    public function threshold(): int
    {
        return intdiv($this->capacity() * 3, 4);
    }

    public function indexOf(string $key): int
    {
        return JavaHash::spread(JavaHash::hashCode($key)) & ($this->capacity() - 1);
    }

    /**
     * @param bool $autoResize false оставляет переполненную таблицу как есть,
     *                         чтобы показать игроку момент перед расширением
     * @return array{old: ?int, bucket: int, compared: list<string>, resized: bool}
     */
    public function put(string $key, int $value, bool $autoResize = true): array
    {
        $i = $this->indexOf($key);
        $compared = [];
        foreach ($this->table[$i] as $n => $node) {
            $compared[] = $node['key'];
            if ($node['key'] === $key) {
                $this->table[$i][$n]['value'] = $value;
                return ['old' => $node['value'], 'bucket' => $i, 'compared' => $compared, 'resized' => false];
            }
        }

        $before = $this->capacity();
        $chain = count($this->table[$i]);
        $this->table[$i][] = [
            'key' => $key,
            'value' => $value,
            'hash' => JavaHash::spread(JavaHash::hashCode($key)),
        ];
        $this->size++;
        if ($autoResize) {
            // Слишком длинная цепочка в маленькой таблице тоже приводит к расширению.
            if ($chain >= self::TREEIFY_THRESHOLD && $before < self::MIN_TREEIFY_CAPACITY) {
                $this->resize();
            }
            if ($this->size > $this->threshold()) {
                $this->resize();
            }
        }
        return ['old' => null, 'bucket' => $i, 'compared' => $compared, 'resized' => $this->capacity() !== $before];
    }

    /** @return array{value: ?int, bucket: int, compared: list<string>} */
    public function get(string $key): array
    {
        $i = $this->indexOf($key);
        $compared = [];
        foreach ($this->table[$i] as $node) {
            $compared[] = $node['key'];
            if ($node['key'] === $key) {
                return ['value' => $node['value'], 'bucket' => $i, 'compared' => $compared];
            }
        }
        return ['value' => null, 'bucket' => $i, 'compared' => $compared];
    }

    /** @return array{value: ?int, bucket: int, compared: list<string>} */
    public function remove(string $key): array
    {
        $found = $this->get($key);
        if ($found['value'] !== null) {
            $i = $found['bucket'];
            array_splice($this->table[$i], count($found['compared']) - 1, 1);
            $this->size--;
        }
        return $found;
    }

    /** Удваивает таблицу и раскладывает узлы заново, сохраняя их порядок. */
    public function resize(): void
    {
        $old = $this->table;
        $this->table = array_fill(0, count($old) * 2, []);
        $mask = $this->capacity() - 1;
        foreach ($old as $chain) {
            foreach ($chain as $node) {
                $this->table[$node['hash'] & $mask][] = $node;
            }
        }
    }

    /**
     * Таблица в общем формате доски (см. Level::board).
     * @param list<string> $pending ключи, которые ещё «в пути» и не показаны
     */
    public function board(array $pending = []): array
    {
        $lanes = [];
        foreach ($this->table as $i => $chain) {
            $cards = [];
            foreach ($chain as $node) {
                if (!in_array($node['key'], $pending, true)) {
                    $cards[] = ['id' => $node['key'], 'value' => (string) $node['value'], 'state' => ''];
                }
            }
            $lanes[] = ['name' => (string) $i, 'cards' => $cards];
        }
        return [
            'lanes' => $lanes,
            'linked' => true,
            'stats' => [
                ['Бакетов', $this->capacity(), false],
                ['Пар', $this->size, $this->size > $this->threshold()],
                ['Порог', $this->threshold(), false],
            ],
        ];
    }
}
