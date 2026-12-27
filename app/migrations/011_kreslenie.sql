CREATE TABLE IF NOT EXISTS poker_game_strokes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  table_id INT UNSIGNED NOT NULL,
  hand_id BIGINT UNSIGNED NOT NULL,
  data TEXT NOT NULL,
  created_at INT UNSIGNED NOT NULL,
  KEY ix_hand (table_id, hand_id, id),
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
