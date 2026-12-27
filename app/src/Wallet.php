<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Žetóny mimo stola. Každý pohyb má záznam v poker_game_transactions. Volať iba v transakcii. */
final class Wallet
{
    public const BONUS = 2500;
    public const BONUS_EVERY = 4 * 3600;

    public static function add(int $userId, int $amount, string $kind, ?int $tableId = null): void
    {
        if ($amount <= 0) {
            return;
        }
        Db::run('UPDATE poker_game_users SET chips=chips+? WHERE id=?', [$amount, $userId]);
        self::log($userId, $amount, $kind, $tableId);
    }

    public static function take(int $userId, int $amount, string $kind, ?int $tableId = null): void
    {
        if ($amount <= 0) {
            throw new GameError('Zadajte kladný počet žetónov.');
        }
        $st = Db::run('UPDATE poker_game_users SET chips=chips-? WHERE id=? AND chips>=?', [$amount, $userId, $amount]);
        if ($st->rowCount() !== 1) {
            throw new GameError('Na účte nemáte dosť žetónov.');
        }
        self::log($userId, -$amount, $kind, $tableId);
    }

    public static function bonus(int $userId): int
    {
        return Db::tx(static function () use ($userId): int {
            $now = time();
            $st = Db::run('UPDATE poker_game_users SET bonus_at=? WHERE id=? AND bonus_at<=?', [$now, $userId, $now - self::BONUS_EVERY]);
            if ($st->rowCount() !== 1) {
                throw new GameError('Ďalšie žetóny zadarmo ešte nie sú pripravené.');
            }
            self::add($userId, self::BONUS, 'bonus');
            return self::BONUS;
        });
    }

    private static function log(int $userId, int $amount, string $kind, ?int $tableId): void
    {
        Db::insert('transactions', [
            'user_id' => $userId, 'amount' => $amount,
            'balance' => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$userId]),
            'kind' => $kind, 'table_id' => $tableId, 'created_at' => time(),
        ]);
    }

    public static function label(string $kind): string
    {
        if (preg_match('/^(\w+?)(_win|_back|_bonus)?$/', $kind, $m) && isset(Tables::ROOMS[$m[1]])) {
            return ['' => 'Vklad', '_win' => 'Výplata', '_back' => 'Vrátený vklad', '_bonus' => 'Prémia'][$m[2] ?? ''] . ', ' . mb_strtolower(Tables::GAMES[$m[1]]);
        }
        return [
            'start' => 'Uvítacie žetóny', 'bonus' => 'Žetóny zadarmo', 'buyin' => 'Vklad k stolu',
            'rebuy' => 'Dokúpenie pri stole', 'cashout' => 'Odchod od stola', 'admin' => 'Úprava správcom',
            'entry' => 'Vstup do turnaja', 'prize' => 'Výhra v turnaji', 'jackpot' => 'Jackpot', 'faraon' => 'Vklad do hry faraón', 'faraon_win' => 'Výhra v hre faraón', 'faraon_back' => 'Vrátený vklad z hry faraón', 'sedma' => 'Vklad do krížovej sedmy', 'sedma_win' => 'Výhra v krížovej sedme', 'sedma_back' => 'Vrátený vklad z krížovej sedmy', 'hen' => 'Chytená sliepka', 'level' => 'Odmena za novú úroveň', 'refund' => 'Vrátený vstup do turnaja',
        ][$kind] ?? $kind;
    }
}
