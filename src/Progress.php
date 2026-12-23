<?php

declare(strict_types=1);

namespace Game;

use PDO;

/** Прогресс анонимного игрока. Игрока узнаём по случайному токену в cookie. */
final class Progress
{
    private const COOKIE = 'player';

    private function __construct(private PDO $db, private int $playerId)
    {
    }

    public static function forCurrentPlayer(PDO $db): self
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token)) {
            $q = $db->prepare('SELECT id FROM players WHERE token_hash = ?');
            $q->execute([hash('sha256', $token)]);
            $id = $q->fetchColumn();
            if ($id !== false) {
                return new self($db, (int) $id);
            }
        }

        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO players (token_hash) VALUES (?)')->execute([hash('sha256', $token)]);
        setcookie(self::COOKIE, $token, [
            'expires' => time() + 365 * 86400,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        return new self($db, (int) $db->lastInsertId());
    }

    /** @return array{step: int, mistakes: int, best_mistakes: ?int} */
    public function load(string $level): array
    {
        $this->db->prepare('INSERT IGNORE INTO level_progress (player_id, level) VALUES (?, ?)')
            ->execute([$this->playerId, $level]);
        $q = $this->db->prepare('SELECT step, mistakes, best_mistakes FROM level_progress WHERE player_id = ? AND level = ?');
        $q->execute([$this->playerId, $level]);
        return $q->fetch();
    }

    /**
     * Записывает ответ и двигает прогресс. Возвращает false, если игрок уже
     * не на этом шаге (например, ответил в другой вкладке).
     */
    public function answer(string $level, int $step, int $value, bool $correct, int $totalSteps): bool
    {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare(
                $correct
                    ? 'UPDATE level_progress SET step = step + 1 WHERE player_id = ? AND level = ? AND step = ?'
                    : 'UPDATE level_progress SET mistakes = mistakes + 1 WHERE player_id = ? AND level = ? AND step = ?'
            );
            $q->execute([$this->playerId, $level, $step]);
            if ($q->rowCount() === 0) {
                $this->db->rollBack();
                return false;
            }
            $this->db->prepare('INSERT INTO answers (player_id, level, step, answer, is_correct) VALUES (?, ?, ?, ?, ?)')
                ->execute([$this->playerId, $level, $step, $value, (int) $correct]);
            if ($correct && $step + 1 === $totalSteps) {
                $this->db->prepare(
                    'UPDATE level_progress SET completed_at = NOW(), best_mistakes = LEAST(COALESCE(best_mistakes, mistakes), mistakes)
                     WHERE player_id = ? AND level = ?'
                )->execute([$this->playerId, $level]);
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function restart(string $level): void
    {
        $this->db->prepare('UPDATE level_progress SET step = 0, mistakes = 0 WHERE player_id = ? AND level = ?')
            ->execute([$this->playerId, $level]);
    }
}
