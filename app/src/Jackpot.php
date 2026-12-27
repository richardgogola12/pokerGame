<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Spoločný jackpot všetkých stolov o žetóny. Volať iba v transakcii so zamknutým stolom. */
final class Jackpot
{
    public const START = 10000;
    /** Podiel z jackpotu v percentách. */
    public const SHARE = ['poker' => 25, 'straight' => 50, 'royal' => 100];

    public static function amount(): int
    {
        return (int)Db::value('SELECT amount FROM poker_game_jackpot WHERE id=1');
    }

    public static function feed(int $amount): void
    {
        if ($amount > 0) {
            Db::run('UPDATE poker_game_jackpot SET amount=amount+? WHERE id=1', [$amount]);
        }
    }

    /** Percento, na ktoré má hráč nárok. Kombinácia, ktorá celá leží na stole, sa neráta. */
    public static function share(int $score, array $board): int
    {
        $table = Cards::score($board);
        // Poker zo stola vlastná karta nezmení, postupku vo farbe môže predĺžiť vyššou.
        if ($score >> 20 < 7 || ($table >> 20 >= 7 && ($score >> 20 === 7 || $score <= $table))) {
            return 0;
        }
        return self::SHARE[$score >> 20 === 7 ? 'poker' : (Cards::isRoyal($score) ? 'royal' : 'straight')];
    }

    /** Vyplatí podiel na účet hráča a vráti jeho výšku. */
    public static function pay(int $userId, int $percent, string $handName, int $handId, int $tableId): int
    {
        $pool = (int)Db::value('SELECT amount FROM poker_game_jackpot WHERE id=1 FOR UPDATE');
        $win = intdiv($pool * $percent, 100);
        Db::run('UPDATE poker_game_jackpot SET amount=? WHERE id=1', [max(self::START, $pool - $win)]);
        Wallet::add($userId, $win, 'jackpot', $tableId);
        Db::insert('jackpot_wins', ['user_id' => $userId, 'hand_id' => $handId, 'amount' => $win, 'hand_name' => $handName, 'created_at' => time()]);
        return $win;
    }

    /** Pre zoznam stolov: výška a posledný výherca. */
    public static function info(): array
    {
        $last = Db::one('SELECT u.username AS name, w.amount, w.hand_name AS hand FROM poker_game_jackpot_wins w JOIN poker_game_users u ON u.id=w.user_id ORDER BY w.id DESC LIMIT 1');
        return ['amount' => self::amount(), 'last' => $last];
    }
}
