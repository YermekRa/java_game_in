<?php
declare(strict_types=1);

namespace Game;

/**
 * Разворачивает темы из topics/*.php в шаги для браузера.
 *
 * Поля шага: t — заголовок, x — текст, code — код Java, hl — выделенные строки (с нуля),
 * board — доска «дорожка => карточки», hand — карточка в руках, linked — карточки связаны стрелками,
 * after — доска после верного ответа. code и board переходят из прошлого шага, false их убирает.
 * Карточки пишутся через «;»: «id», «id|значение»; «!» в конце — плохое состояние, «*» — хорошее.
 *
 * Вопрос — одно из полей:
 *   choice => [верный ответ => пояснение, неверный => пояснение, ...]
 *   lane   => имя дорожки            (пояснения в ok и no)
 *   line   => номер строки кода      (пояснения в ok и no)
 *   order  => [шаги в верном порядке] (пояснения в ok и no)
 */
final class Level
{
    const GROUPS = [
        'core' => 'Java Core',
        'jvm' => 'JVM',
        'concurrency' => 'Многопоточность',
        'spring' => 'Spring',
        'data' => 'Данные',
        'distributed' => 'Kafka и распределённые системы',
        'architecture' => 'Архитектура',
        'production' => 'Тесты и production',
    ];

    /** Все темы по порядку: slug => описание с ключом group. */
    public static function topics(): array
    {
        static $topics = null;
        if ($topics === null) {
            $topics = [];
            foreach (array_keys(self::GROUPS) as $group) {
                foreach (require __DIR__ . "/topics/$group.php" as $slug => $topic) {
                    $topics[$slug] = $topic + ['group' => $group];
                }
            }
        }
        return $topics;
    }

    /** Список для карты тем, без вопросов и ответов. */
    public static function index(): array
    {
        $out = [];
        foreach (self::topics() as $slug => $t) {
            $out[] = [
                'slug' => $slug,
                'group' => self::GROUPS[$t['group']],
                'title' => $t['title'],
                'about' => $t['about'],
                'summary' => $t['summary'],
                'total' => self::total($slug),
            ];
        }
        return $out;
    }

    public static function exists(string $slug): bool
    {
        return isset(self::topics()[$slug]);
    }

    public static function total(string $slug): int
    {
        $steps = self::topics()[$slug]['steps'];
        return count($steps === 'hashmap' ? HashMapLevel::build() : $steps);
    }

    /** Развёрнутые шаги темы: view, answer, right, wrong, after. */
    public static function steps(string $slug): array
    {
        static $cache = [];
        if (!isset($cache[$slug])) {
            $raw = self::topics()[$slug]['steps'];
            $cache[$slug] = $raw === 'hashmap' ? HashMapLevel::build() : self::expand($slug, $raw);
        }
        return $cache[$slug];
    }

    /** То, что можно отдать в браузер: без правильного ответа. */
    public static function view(string $slug, int $step): ?array
    {
        return self::steps($slug)[$step]['view'] ?? null;
    }

    /** Допустим ли такой ответ на этом шаге вообще. */
    public static function accepts(array $view, $value): bool
    {
        if ($view['kind'] === 'order') {
            if (!is_array($value) || count($value) !== count($view['options'])) {
                return false;
            }
            $sorted = array_values($value);
            sort($sorted);
            return $sorted === range(0, count($view['options']) - 1);
        }
        $counts = [
            'lane' => count($view['board']['lanes'] ?? []),
            'line' => count($view['code'][0]['lines'] ?? []),
            'choice' => count($view['options'] ?? []),
        ];
        return is_int($value) && $value >= 0 && $value < $counts[$view['kind']];
    }

    /** @return array{correct: bool, feedback: string, after: ?array} */
    public static function check(string $slug, int $step, $value): array
    {
        $s = self::steps($slug)[$step];
        if ($value === $s['answer']) {
            return ['correct' => true, 'feedback' => $s['right'], 'after' => $s['after']];
        }
        $feedback = is_array($s['wrong']) ? $s['wrong'][$value] : $s['wrong'];
        if ($s['view']['kind'] === 'order') {
            $i = 0;
            while ($value[$i] === $s['answer'][$i]) {
                $i++;
            }
            $feedback = ($i === 0 ? 'Ошибка уже в первом шаге. ' : "Верно до шага $i, дальше порядок другой. ") . $feedback;
        }
        return ['correct' => false, 'feedback' => $feedback, 'after' => null];
    }

    private static function expand(string $slug, array $raw): array
    {
        $steps = [];
        $board = null;
        $code = null;
        foreach ($raw as $n => $s) {
            if (array_key_exists('board', $s)) {
                $board = $s['board'] === false ? null : self::board($s['board'], !empty($s['linked']));
            }
            if (array_key_exists('code', $s)) {
                $code = $s['code'] === false ? null : explode("\n", $s['code']);
            }
            $view = [
                'title' => $s['t'],
                'text' => $s['x'],
                'board' => $board,
                'hand' => isset($s['hand']) ? self::card($s['hand']) : null,
                'code' => $code === null ? [] : [['title' => 'Код', 'lines' => $code, 'active' => $s['hl'] ?? []]],
            ];
            $right = $s['ok'] ?? '';
            $wrong = $s['no'] ?? '';
            $mark = null;
            $active = $s['hl'] ?? [];

            if (isset($s['choice'])) {
                $kind = 'choice';
                $texts = array_map('strval', array_keys($s['choice']));
                $notes = array_values($s['choice']);
                $perm = self::shuffle(count($texts), "$slug/$n");
                $answer = array_search(0, $perm, true);
                $right = $notes[0];
                $wrong = [];
                foreach ($perm as $shown => $source) {
                    $view['options'][] = $texts[$source];
                    $wrong[$shown] = $notes[$source];
                }
            } elseif (isset($s['order'])) {
                $kind = 'order';
                $perm = self::shuffle(count($s['order']), "$slug/$n");
                if ($perm === range(0, count($perm) - 1)) {
                    $perm = array_reverse($perm);
                }
                foreach ($perm as $source) {
                    $view['options'][] = $s['order'][$source];
                }
                $answer = array_flip($perm);
                ksort($answer);
                $answer = array_values($answer);
            } elseif (isset($s['line'])) {
                $kind = 'line';
                $answer = $s['line'];
                $active = [$answer];
            } else {
                $kind = 'lane';
                $answer = array_search((string) $s['lane'], array_column($board['lanes'], 'name'), true);
                $mark = $answer;
            }

            $view['kind'] = $kind;
            if (isset($s['after'])) {
                $board = self::board($s['after'], $board['linked'] ?? false);
            }
            $steps[] = [
                'view' => $view,
                'answer' => $answer,
                'right' => $right,
                'wrong' => $wrong,
                'after' => [
                    'board' => $board,
                    'active' => $active,
                    'inner' => null,
                    'waiting' => [],
                    'keepHand' => !isset($s['after']),
                    'mark' => $mark,
                ],
            ];
        }
        return $steps;
    }

    /** Перестановка, одинаковая при каждом запросе: ответ проверяется без состояния на сервере. */
    private static function shuffle(int $count, string $seed): array
    {
        $order = range(0, $count - 1);
        usort($order, static function (int $a, int $b) use ($seed): int {
            return strcmp(md5("$seed/$a"), md5("$seed/$b"));
        });
        return $order;
    }

    private static function board(array $lanes, bool $linked): array
    {
        $out = [];
        foreach ($lanes as $name => $cards) {
            $list = array_filter(array_map('trim', explode(';', $cards)), 'strlen');
            $out[] = ['name' => (string) $name, 'cards' => array_values(array_map([self::class, 'card'], $list))];
        }
        return ['lanes' => $out, 'linked' => $linked, 'stats' => []];
    }

    private static function card(string $text): array
    {
        $state = ['!' => 'bad', '*' => 'good'][substr($text, -1)] ?? '';
        $parts = explode('|', $state === '' ? $text : substr($text, 0, -1), 2);
        return ['id' => trim($parts[0]), 'value' => isset($parts[1]) ? trim($parts[1]) : null, 'state' => $state];
    }
}
