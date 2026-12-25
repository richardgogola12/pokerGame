<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Úrovne hráča. Body sú za odohrané hry, nie za žetóny, takže sa kúpiť ani prehrať nedajú. */
final class Level
{
    public const HAND = 10;
    public const WIN = 10;
    public const BOMB = 15;
    public const SEVEN = 40;
    public const JACKPOT = 200;
    public const TOUR = 20;       // za každého súpera, ktorý v turnaji skončil za hráčom
    public const REWARD = 500;    // žetónov krát číslo novej úrovne

    /** Body potrebné na dosiahnutie úrovne: 0, 100, 300, 600, 1000, … */
    public static function need(int $level): int
    {
        return 50 * $level * ($level - 1);
    }

    public static function of(int $xp): int
    {
        $level = 1;
        while ($xp >= self::need($level + 1)) {
            $level++;
        }
        return $level;
    }

    /** Pripíše body a za každú novú úroveň aj žetóny na účet. Volať iba v transakcii. */
    public static function grant(int $userId, int $xp, ?int $tableId = null): void
    {
        if ($xp <= 0) {
            return;
        }
        Db::run('UPDATE poker_game_users SET xp=xp+? WHERE id=?', [$xp, $userId]);
        $now = (int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$userId]);
        for ($level = self::of($now - $xp) + 1; $level <= self::of($now); $level++) {
            Wallet::add($userId, self::REWARD * $level, 'level', $tableId);
        }
    }

    /** @return array{level:int,xp:int,from:int,to:int} */
    public static function info(int $xp): array
    {
        $level = self::of($xp);
        return ['level' => $level, 'xp' => $xp, 'from' => self::need($level), 'to' => self::need($level + 1)];
    }

    /** Čo sa na ktorej úrovni odomkne, ako text do vety v 4. páde. */
    public static function unlocks(): array
    {
        $out = [];
        foreach (Looks::CASINO_LEVEL as $id => $level) {
            $out[$level][] = 'kasíno ' . Looks::OPTIONS['casino'][$id];
        }
        foreach (Engine::ITEMS as $item => [$name, $level]) {
            $out[$level][] = "$item $name na hádzanie";
        }
        unset($out[1]);
        ksort($out);
        return array_map(static fn($x) => implode(' a ', $x), $out);
    }

    /** Pás s postupom do ďalšej úrovne. */
    public static function bar(array $user): void
    {
        $i = self::info($user['xp']);
        $next = array_filter(self::unlocks(), static fn($k) => $k > $i['level'], ARRAY_FILTER_USE_KEY);
        $at = array_key_first($next);
        echo '<div class="level"><b>Úroveň ' . $i['level'] . '</b><progress max="' . ($i['to'] - $i['from']) . '" value="' . ($i['xp'] - $i['from']) . '" aria-label="Postup do ďalšej úrovne"></progress>'
            . '<span>' . chips($i['to'] - $i['xp']) . ' bodov do úrovne ' . ($i['level'] + 1) . ($at ? ". Na úrovni $at získate " . e($next[$at]) . '.' : '') . '</span></div>';
    }
}
