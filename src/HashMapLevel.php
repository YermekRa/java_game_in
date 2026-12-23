<?php

declare(strict_types=1);

namespace Game;

/**
 * Сценарий уровня «HashMap изнутри».
 *
 * Шаг: что видит игрок (view), правильный ответ (answer), реакции на ошибки
 * (wrong) и на верный ответ (right), и как после него выглядит таблица (after).
 */
final class HashMapLevel
{
    public const SLUG = 'hashmap';

    private const PROGRAM = [
        'Map<String, Integer> zoo = new HashMap<>(4);',
        'zoo.put("ant", 120);',
        'zoo.put("cat", 4);',
        'zoo.put("cow", 2);',
        'zoo.put("ant", 150);',
        'zoo.put("fox", 5);',
        'zoo.get("fox");',
        'zoo.get("pig");',
    ];

    private const PUT = [
        'int h = key.hashCode();',
        'int hash = h ^ (h >>> 16);',
        'int i = (table.length - 1) & hash;',
        'if (table[i] == null)',
        '    table[i] = new Node(hash, key, value);',
        'else if (в цепочке есть узел с таким key)',
        '    node.value = value;',
        'else',
        '    last.next = new Node(hash, key, value);',
        'if (++size > threshold)',
        '    resize();',
    ];

    private const RESIZE = [
        'Node[] bigger = new Node[table.length * 2];',
        'for (Node node : все узлы старой таблицы) {',
        '    int i = (bigger.length - 1) & node.hash;',
        '    добавить node в конец bigger[i];',
        '}',
    ];

    private const GET = [
        'int i = (table.length - 1) & hash(key);',
        'for (Node e = table[i]; e != null; e = e.next)',
        '    if (e.hash == hash && e.key.equals(key))',
        '        return e.value;',
        'return null;',
    ];

    /** @return list<array<string, mixed>> */
    public static function steps(): array
    {
        static $steps = null;
        return $steps ??= self::build();
    }

    /** То, что можно отдать в браузер: без правильного ответа. */
    public static function view(int $step): ?array
    {
        return self::steps()[$step]['view'] ?? null;
    }

    /** @return array{correct: bool, feedback: string, after: ?array} */
    public static function check(int $step, int $value): array
    {
        $s = self::steps()[$step];
        if ($value === $s['answer']) {
            return ['correct' => true, 'feedback' => $s['right'], 'after' => $s['after']];
        }
        $wrong = $s['wrong'];
        return [
            'correct' => false,
            'feedback' => is_array($wrong) ? $wrong[$value] : $wrong,
            'after' => null,
        ];
    }

    /** Допустим ли такой ответ на этом шаге вообще. */
    public static function accepts(int $step, int $value): bool
    {
        $view = self::view($step);
        $count = $view['kind'] === 'bucket' ? $view['map']['capacity'] : count($view['options']);
        return $value >= 0 && $value < $count;
    }

    private static function build(): array
    {
        $m = new JavaHashMap(4);
        $steps = [];

        // 0. Первый put
        $before = $m->snapshot();
        $answer = $m->indexOf('ant');
        $m->put('ant', 120);
        $steps[] = [
            'view' => self::bucketView(
                'Куда положить первую пару?',
                "HashMap хранит пары «ключ и значение» в массиве. Ячейка этого массива называется **бакетом**. Сейчас их четыре, и все пустые.\n\n"
                . "Номер бакета HashMap не ищет, а вычисляет из ключа. Он берёт хеш и оставляет последние биты. Для четырёх бакетов хватает двух бит: `00` это 0, `01` это 1, `10` это 2, `11` это 3.\n\n"
                . 'Посмотрите на выделенные биты и нажмите на нужный бакет.',
                $before, 'ant', 120, 4, 1, self::PUT, 'put', [0, 1, 2]
            ),
            'answer' => $answer,
            'right' => 'Верно: биты `10` это бакет 2. Он был пуст, поэтому новый узел просто встал туда. Перебирать остальные бакеты не понадобилось.',
            'wrong' => 'Не сюда. Смотрите только на два последних бита, левый стоит 2, правый стоит 1. Сложите те, где единица.',
            'after' => self::after($m->snapshot(), [3, 4]),
        ];

        // 1. Второй put
        $before = $m->snapshot();
        $answer = $m->indexOf('cat');
        $m->put('cat', 4);
        $steps[] = [
            'view' => self::bucketView(
                'Теперь кладём cat',
                'Ключ другой, значит, и хеш другой. Порядок вставки ни на что не влияет: место определяют только биты хеша.',
                $before, 'cat', 4, 4, 2, self::PUT, 'put', [0, 1, 2]
            ),
            'answer' => $answer,
            'right' => 'Да, `11` это 3. Поэтому HashMap не хранит порядок добавления: пары лежат там, куда указал хеш.',
            'wrong' => 'Не этот бакет. Важны только выделенные биты: левый даёт 2, правый даёт 1.',
            'after' => self::after($m->snapshot(), [3, 4]),
        ];

        // 2. Третий ключ попадает в занятый бакет
        $before = $m->snapshot();
        $steps[] = [
            'view' => self::bucketView(
                'На очереди cow',
                'Правило то же самое. Найдите бакет, даже если результат покажется странным.',
                $before, 'cow', 2, 4, 3, self::PUT, 'put', [0, 1, 2]
            ),
            'answer' => $m->indexOf('cow'),
            'right' => 'Верно, это снова бакет 2, а там уже лежит `ant`. Разные ключи попали в один бакет. Это называется **коллизией**.',
            'wrong' => 'Считайте по битам, а не по свободному месту. HashMap не ищет пустой бакет.',
            'after' => self::after($before, [5], hand: true),
        ];

        // 3. Что делать с коллизией
        $m->put('cow', 2);
        $steps[] = [
            'view' => self::choiceView(
                'Бакет 2 занят. Что сделает HashMap?',
                'В бакете лежит `ant`, а мы принесли `cow`. HashMap сравнил ключи: они разные.',
                $before, 3, self::PUT, 'put', [5],
                [
                    'Заменит ant на cow',
                    'Положит cow в соседний пустой бакет',
                    'Прицепит cow к ant в том же бакете',
                ],
                hand: self::hand('cow', 2),
                mark: 2,
            ),
            'answer' => 2,
            'right' => 'Да. Каждый узел хранит ссылку `next` на следующий, и в бакете получается цепочка. Обе пары на месте, ничего не потерялось.',
            'wrong' => [
                'Тогда данные про `ant` пропали бы, хотя ключи разные. Значение заменяется, только когда совпал сам ключ.',
                'Так устроены некоторые другие хеш-таблицы, но не HashMap. Он потом не нашёл бы `cow`: биты ведут в бакет 2.',
            ],
            'after' => self::after($m->snapshot(), [7, 8]),
        ];

        // 4. Повторный ключ
        $before = $m->snapshot();
        $m->put('ant', 150);
        $steps[] = [
            'view' => self::choiceView(
                'Ключ ant приходит второй раз',
                'Биты снова ведут в бакет 2. HashMap идёт по цепочке и сразу встречает узел с ключом `ant`. Что будет дальше?',
                $before, 4, self::PUT, 'put', [5],
                [
                    'Значение 120 станет 150, узлов останется столько же',
                    'Появится второй узел ant со значением 150',
                    'Java выбросит исключение: ключ уже есть',
                ],
                hand: self::hand('ant', 150),
                mark: 2,
            ),
            'answer' => 0,
            'right' => 'Точно. Ключи в HashMap уникальны. Метод `put` заменил значение и вернул старое, 120. Размер не изменился.',
            'wrong' => [
                1 => 'Двух одинаковых ключей в HashMap не бывает: иначе непонятно, что вернёт `get("ant")`.',
                2 => 'Исключения не будет. Повторный `put` считается обычным обновлением.',
            ],
            'after' => self::after($m->snapshot(), [5, 6]),
        ];

        // 5. Четвёртый ключ переполняет таблицу
        $before = $m->snapshot();
        $answer = $m->indexOf('fox');
        $m->put('fox', 5, autoResize: false);
        $steps[] = [
            'view' => self::bucketView(
                'Четвёртый ключ: fox',
                'Обратите внимание на счётчик над таблицей. Порог равен 3: это три четверти от числа бакетов.',
                $before, 'fox', 5, 4, 5, self::PUT, 'put', [0, 1, 2]
            ),
            'answer' => $answer,
            'right' => 'Да, опять бакет 2. Цепочка выросла до трёх узлов, а пар стало четыре. Это больше порога.',
            'wrong' => 'Не этот. Вспомните: `10` это 2, `11` это 3.',
            'after' => self::after($m->snapshot(), [8, 9]),
        ];

        // 6. Расширение
        $before = $m->snapshot();
        $m->resize();
        $steps[] = [
            'view' => self::choiceView(
                'Порог превышен',
                'Пар 4, порог 3. Если продолжать так же, цепочки станут длинными, и поиск замедлится. Что сделает HashMap?',
                $before, 5, self::PUT, 'put', [9, 10],
                [
                    'Откажется принимать новые пары',
                    'Создаст таблицу на 8 бакетов и разложит пары заново',
                    'Добавит один бакет в конец',
                ],
            ),
            'answer' => 1,
            'right' => 'Верно, таблица всегда удваивается. Теперь бакетов 8, и для номера нужны уже **три** последних бита. `cat` переехал в бакет 7, остальные ждут вас.',
            'wrong' => [
                0 => 'HashMap растёт сам, об этом не нужно заботиться.',
                2 => 'Размер таблицы всегда степень двойки: 4, 8, 16. Иначе приём с последними битами не сработает.',
            ],
            'after' => self::after($m->snapshot(['ant', 'cow', 'fox']), [0], self::RESIZE, 'resize', ['ant', 'cow', 'fox']),
        ];

        // 7–8. Переезд
        $steps[] = [
            'view' => self::bucketView(
                'Куда переедет ant?',
                'Хеш ключа не изменился, но теперь читаем три бита. Левый стоит 4, средний 2, правый 1.',
                $m->snapshot(['ant', 'cow', 'fox']), 'ant', 150, 8, 5, self::RESIZE, 'resize', [1, 2],
                ['ant', 'cow', 'fox']
            ),
            'answer' => $m->indexOf('ant'),
            'right' => 'Да, `110` это 6. Новый бит оказался единицей, поэтому узел сдвинулся ровно на 4, на старый размер таблицы.',
            'wrong' => 'Не сюда. Сложите веса битов, где стоит единица: 4, 2, 1.',
            'after' => self::after($m->snapshot(['cow', 'fox']), [3], self::RESIZE, 'resize', ['cow', 'fox']),
        ];
        $steps[] = [
            'view' => self::bucketView(
                'А куда попадёт cow?',
                'Раньше `cow` стоял в одной цепочке с `ant`. Проверьте, останутся ли они вместе.',
                $m->snapshot(['cow', 'fox']), 'cow', 2, 8, 5, self::RESIZE, 'resize', [1, 2],
                ['cow', 'fox']
            ),
            'answer' => $m->indexOf('cow'),
            'right' => 'Верно, `010` это 2: `cow` остался на месте. У `fox` биты `110`, он встал за `ant`. Длинная цепочка разделилась на две короткие, ради этого таблица и растёт.',
            'wrong' => 'Не сюда. Новый левый бит у `cow` не такой, как у `ant`.',
            'after' => self::after($m->snapshot(), [3], self::RESIZE, 'resize'),
        ];

        // 9–10. Поиск
        $map = $m->snapshot();
        $steps[] = [
            'view' => self::bucketView(
                'Найдите fox',
                'Поиск начинается так же, как вставка: с вычисления номера бакета. В какой бакет заглянет HashMap?',
                $map, 'fox', null, 8, 6, self::GET, 'get', [0]
            ),
            'answer' => $m->indexOf('fox'),
            'right' => 'Да, сразу бакет 6. Остальные семь HashMap даже не открывает, поэтому `get` работает быстро и в больших таблицах.',
            'wrong' => 'Глазами видно и так, но HashMap не видит таблицу целиком. Прочитайте три бита.',
            'after' => self::after($map, [1]),
        ];
        $steps[] = [
            'view' => self::choiceView(
                'В бакете 6 два узла. Как найти нужный?',
                'Цепочка выглядит так: сначала `ant`, потом `fox`. Мы ищем `fox`.',
                $map, 6, self::GET, 'get', [1, 2],
                [
                    'Взять первый узел, раз бакет совпал',
                    'Идти по цепочке и сравнивать ключ каждого узла',
                    'Вернуть оба значения',
                ],
                mark: 6,
            ),
            'answer' => 1,
            'right' => 'Верно. Сначала сравниваются хеши, а если они равны, ключи проверяет `equals`. `ant` не подошёл, `fox` подошёл, ответ 5. Поэтому в своих классах `hashCode` и `equals` переопределяют вместе.',
            'wrong' => [
                0 => 'Тогда мы получили бы 150 от `ant`. Один бакет ещё не значит один ключ.',
                2 => '`get` возвращает одно значение: у ключа оно всегда одно.',
            ],
            'after' => self::after($map, [2, 3]),
        ];

        // 11. Ключа нет
        $steps[] = [
            'view' => self::choiceView(
                'Последний вопрос: get("pig")',
                'Биты `pig` ведут в бакет 7. Там лежит только `cat`. Что вернёт HashMap?',
                $map, 7, self::GET, 'get', [1, 2],
                ['Значение cat, то есть 4', 'Исключение', 'null'],
                mark: 7,
            ),
            'answer' => 2,
            'right' => 'Да, цепочка закончилась, а ключ не встретился, значит, `null`. Осторожно: `int n = zoo.get("pig")` упадёт с NullPointerException. Для таких случаев есть `getOrDefault("pig", 0)`.',
            'wrong' => [
                0 => 'Бакет совпал, но ключ другой. HashMap обязательно сравнивает ключи.',
                1 => 'Сам `get` исключения не бросает, отсутствие ключа для него обычное дело.',
            ],
            'after' => self::after($map, [4]),
        ];

        return $steps;
    }

    private static function bucketView(
        string $title, string $text, array $map, string $key, ?int $value, int $capacity,
        int $line, array $inner, string $method, array $active, array $waiting = [],
    ): array {
        return [
            'kind' => 'bucket',
            'title' => $title,
            'text' => $text,
            'map' => $map,
            'hand' => self::hand($key, $value),
            'waiting' => array_values(array_diff($waiting, [$key])),
            'calc' => self::calc($key, $capacity),
            'program' => self::program($line),
            'inner' => ['method' => $method, 'lines' => $inner, 'active' => $active],
        ];
    }

    private static function choiceView(
        string $title, string $text, array $map, int $line, array $inner, string $method,
        array $active, array $options, ?array $hand = null, ?int $mark = null,
    ): array {
        return [
            'kind' => 'choice',
            'title' => $title,
            'text' => $text,
            'map' => $map,
            'hand' => $hand,
            'waiting' => [],
            'calc' => null,
            'options' => $options,
            'mark' => $mark,
            'program' => self::program($line),
            'inner' => ['method' => $method, 'lines' => $inner, 'active' => $active],
        ];
    }

    private static function after(
        array $map, array $active, ?array $lines = null, ?string $method = null,
        array $waiting = [], bool $hand = false,
    ): array {
        return [
            'map' => $map,
            'active' => $active,
            'inner' => $lines === null ? null : ['method' => $method, 'lines' => $lines, 'active' => $active],
            'waiting' => $waiting,
            'keepHand' => $hand,
        ];
    }

    private static function hand(string $key, ?int $value): array
    {
        return ['key' => $key, 'value' => $value];
    }

    private static function program(int $line): array
    {
        return ['lines' => self::PROGRAM, 'active' => [$line]];
    }

    /** Всё, что нужно, чтобы показать путь от ключа до номера бакета. */
    public static function calc(string $key, int $capacity): array
    {
        $h = 0;
        $rows = [];
        foreach (JavaHash::chars($key) as $code) {
            $prev = $h;
            $h = (31 * $h + $code) & 0xFFFFFFFF;
            $rows[] = [
                'char' => mb_convert_encoding(pack('n', $code), 'UTF-8', 'UTF-16BE'),
                'code' => $code,
                'prev' => JavaHash::signed($prev),
                'h' => JavaHash::signed($h),
            ];
        }
        $spread = JavaHash::spread($h);
        return [
            'key' => $key,
            'rows' => $rows,
            'hashCode' => JavaHash::signed($h),
            'hash' => JavaHash::signed($spread),
            'bits' => substr(str_pad(decbin($spread), 32, '0', STR_PAD_LEFT), -8),
            'used' => (int) log($capacity, 2),
            'capacity' => $capacity,
        ];
    }
}
