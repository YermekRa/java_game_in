<?php
declare(strict_types=1);

namespace Game;

use PDO;

/** Прогресс анонимного игрока в MariaDB. Игрока узнаём по случайному токену в cookie. */
final class Progress
{
    const COOKIE = 'java_game_player';

    /** @var PDO */
    private $db;
    /** @var string */
    private $ipHash;
    /** @var int */
    private $limit;
    /** @var ?int */
    private $playerId = null;

    /** @param int $limit сколько новых игроков можно завести с одного IP за 10 минут */
    public function __construct(PDO $db, string $ipHash, int $limit)
    {
        $this->db = $db;
        $this->ipHash = $ipHash;
        $this->limit = $limit;

        $token = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token)) {
            $q = $db->prepare('SELECT id FROM game_players WHERE token_hash = ?');
            $q->execute([hash('sha256', $token)]);
            $id = $q->fetchColumn();
            $this->playerId = $id === false ? null : (int) $id;
        }
    }

    /** slug => [step, mistakes, best] */
    public function all(): array
    {
        if ($this->playerId === null) {
            return [];
        }
        $q = $this->db->prepare('SELECT topic, step, mistakes, best_mistakes FROM game_progress WHERE player_id = ?');
        $q->execute([$this->playerId]);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $out[$r['topic']] = [
                'step' => (int) $r['step'],
                'mistakes' => (int) $r['mistakes'],
                'best' => $r['best_mistakes'] === null ? null : (int) $r['best_mistakes'],
            ];
        }
        return $out;
    }

    /** Записывает состояние темы после ответа. false — превышен лимит новых игроков. */
    public function save(string $topic, int $step, int $mistakes, bool $finished): bool
    {
        if (!$this->ensurePlayer()) {
            return false;
        }
        $this->db->prepare(
            'INSERT INTO game_progress (player_id, topic, step, mistakes, best_mistakes)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                step = VALUES(step),
                mistakes = VALUES(mistakes),
                best_mistakes = IF(VALUES(best_mistakes) IS NULL, best_mistakes,
                                   LEAST(COALESCE(best_mistakes, VALUES(best_mistakes)), VALUES(best_mistakes)))'
        )->execute([$this->playerId, $topic, $step, $mistakes, $finished ? $mistakes : null]);
        return true;
    }

    /** Общий счётчик ответов: по нему видно, на каких шагах чаще ошибаются. */
    public function count(string $topic, int $step, bool $correct): void
    {
        $this->db->prepare(
            'INSERT INTO game_step_stats (topic, step, right_count, wrong_count) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE right_count = right_count + VALUES(right_count),
                                     wrong_count = wrong_count + VALUES(wrong_count)'
        )->execute([$topic, $step, (int) $correct, (int) !$correct]);
    }

    /** Игрок появляется в базе только после первого ответа. */
    private function ensurePlayer(): bool
    {
        if ($this->playerId !== null) {
            return true;
        }
        $q = $this->db->prepare('SELECT COUNT(*) FROM game_players WHERE ip_hash = ? AND created_at > NOW() - INTERVAL 10 MINUTE');
        $q->execute([$this->ipHash]);
        if ((int) $q->fetchColumn() >= $this->limit) {
            return false;
        }
        $token = bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO game_players (token_hash, ip_hash) VALUES (?, ?)')
            ->execute([hash('sha256', $token), $this->ipHash]);
        $this->playerId = (int) $this->db->lastInsertId();
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        // Заголовок собран вручную: setcookie() понимает SameSite только с PHP 7.3
        header(
            'Set-Cookie: ' . self::COOKIE . "=$token; Max-Age=31536000; Path=/; HttpOnly; SameSite=Lax" . ($secure ? '; Secure' : ''),
            false
        );
        return true;
    }
}
