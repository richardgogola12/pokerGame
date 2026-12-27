CREATE TABLE IF NOT EXISTS poker_game_consents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consent_id CHAR(32) NOT NULL,
  text_version TINYINT UNSIGNED NOT NULL,
  allowed TINYINT UNSIGNED NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  KEY ix_consent (consent_id),
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
