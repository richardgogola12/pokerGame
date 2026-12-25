ALTER TABLE poker_game_users ADD COLUMN xp INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE poker_game_users ADD COLUMN casino VARCHAR(12) NOT NULL DEFAULT 'klub';
UPDATE poker_game_users SET xp=(hands_played+hands_won)*10 WHERE is_bot=0 AND xp=0;
