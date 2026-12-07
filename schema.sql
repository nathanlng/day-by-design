CREATE TABLE IF NOT EXISTS checks (
  day      DATE        NOT NULL,
  habit_id VARCHAR(40) NOT NULL,
  PRIMARY KEY (day, habit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wins (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  day        DATE         NOT NULL,
  text       VARCHAR(500) NOT NULL,
  created_at DATETIME     NOT NULL,
  KEY idx_wins_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS priorities (
  day  DATE             NOT NULL,
  slot TINYINT UNSIGNED NOT NULL,
  text VARCHAR(200)     NOT NULL,
  done TINYINT(1)       NOT NULL DEFAULT 0,
  PRIMARY KEY (day, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_log (
  day           DATE             NOT NULL PRIMARY KEY,
  mood          TINYINT UNSIGNED NULL,
  sport         TINYINT(1)       NOT NULL DEFAULT 0,
  sport_note    VARCHAR(120)     NOT NULL DEFAULT '',
  fatigue       TINYINT UNSIGNED NULL,
  soreness      TINYINT UNSIGNED NULL,
  sleep_hours   DECIMAL(3,1)     NULL,
  sleep_quality TINYINT UNSIGNED NULL,
  note          VARCHAR(300)     NOT NULL DEFAULT '',
  updated_at    DATETIME         NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
