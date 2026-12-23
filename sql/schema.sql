CREATE TABLE IF NOT EXISTS players (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS level_progress (
    player_id     INT UNSIGNED NOT NULL,
    level         VARCHAR(40)  NOT NULL,
    step          INT UNSIGNED NOT NULL DEFAULT 0,
    mistakes      INT UNSIGNED NOT NULL DEFAULT 0,
    best_mistakes INT UNSIGNED NULL,
    completed_at  DATETIME     NULL,
    PRIMARY KEY (player_id, level),
    FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Все ответы игроков: по ним видно, на каких шагах чаще ошибаются.
CREATE TABLE IF NOT EXISTS answers (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    player_id  INT UNSIGNED NOT NULL,
    level      VARCHAR(40)  NOT NULL,
    step       INT UNSIGNED NOT NULL,
    answer     INT          NOT NULL,
    is_correct TINYINT(1)   NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY by_step (level, step, is_correct),
    FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
