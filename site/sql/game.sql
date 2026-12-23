-- Таблицы игры «Java изнутри». Выполните в той же базе, где лежат рекорды тренажёров.
CREATE TABLE IF NOT EXISTS game_players (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    ip_hash    CHAR(64) CHARACTER SET ascii NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY by_ip (ip_hash, created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS game_progress (
    player_id     INT UNSIGNED NOT NULL,
    topic         VARCHAR(40)  NOT NULL,
    step          INT UNSIGNED NOT NULL,
    mistakes      INT UNSIGNED NOT NULL,
    best_mistakes INT UNSIGNED NULL,
    PRIMARY KEY (player_id, topic),
    FOREIGN KEY (player_id) REFERENCES game_players (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS game_step_stats (
    topic       VARCHAR(40)  NOT NULL,
    step        INT UNSIGNED NOT NULL,
    right_count INT UNSIGNED NOT NULL DEFAULT 0,
    wrong_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (topic, step)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
