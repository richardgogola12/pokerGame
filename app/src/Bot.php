<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Počítačový hráč. Pozná iba svoje karty a spoločné karty na stole. */
final class Bot
{
    /**
     * @param array{call:int,check:bool,raise:bool,min:int,max:int} $legal
     * @return array{0:string,1:int}
     */
    public static function decide(array $hole, array $board, int $opponents, array $legal, int $pot, int $bigBlind, int $currentBet): array
    {
        $eq = self::equity($hole, $board, min($opponents, 4), 90);
        $eq += random_int(-50, 50) / 1000;           // drobná nepresnosť, aby bot nebol čitateľný
        $fair = 1 / (min($opponents, 4) + 1);
        $call = $legal['call'];
        $odds = $call > 0 ? $call / ($pot + $call) : 0.0;
        $roll = random_int(1, 100);

        $strong = $eq > $fair + (1 - $fair) * 0.42;
        $good = $eq > $fair + (1 - $fair) * 0.18;
        $bluff = $roll <= 6 && $call <= $bigBlind * 2;

        if ($legal['raise'] && (($strong && $roll <= 80) || ($good && $call === 0 && $roll <= 55) || $bluff)) {
            $size = $strong ? random_int(55, 100) / 100 : random_int(40, 65) / 100;
            $to = $currentBet + (int)round(($pot + $call) * $size);
            $to = max($legal['min'], intdiv($to, max(1, $bigBlind)) * $bigBlind);
            // Celý stack ide do stredu iba s naozaj silnou kombináciou.
            if ($to >= $legal['max'] * 0.7) {
                $to = $eq > 0.72 ? $legal['max'] : 0;
            }
            if ($to > 0 && $to <= $legal['max']) {
                return ['raise', $to];
            }
        }
        if ($legal['check']) {
            return ['check', 0];
        }
        // Lacné dorovnanie pred flopom sa oplatí aj so slabšími kartami, bank ešte narastie.
        if (!$board && $call <= $bigBlind * 3) {
            $odds *= 0.5;
        }
        $margin = $call > $pot * 0.8 && $board ? 0.06 : 0.01;
        return $eq >= $odds + $margin ? ['call', 0] : ['fold', 0];
    }

    /** Odhad šance na výhru náhodným dohraním. */
    public static function equity(array $hole, array $board, int $opponents, int $rounds): float
    {
        $known = array_flip([...$hole, ...$board]);
        $rest = [];
        for ($c = 0; $c < 52; $c++) {
            if (!isset($known[$c])) {
                $rest[] = $c;
            }
        }
        $need = 5 - count($board);
        $draw = $need + 2 * $opponents;
        $last = count($rest) - 1;
        $win = 0.0;
        for ($i = 0; $i < $rounds; $i++) {
            for ($k = 0; $k < $draw; $k++) {
                $j = mt_rand($k, $last);
                [$rest[$k], $rest[$j]] = [$rest[$j], $rest[$k]];
            }
            $full = [...$board, ...array_slice($rest, 0, $need)];
            $mine = Cards::score([...$hole, ...$full]);
            $ties = 1;
            for ($o = 0; $o < $opponents; $o++) {
                $his = Cards::score([$rest[$need + 2 * $o], $rest[$need + 2 * $o + 1], ...$full]);
                if ($his > $mine) {
                    continue 2;
                }
                $ties += $his === $mine ? 1 : 0;
            }
            $win += 1 / $ties;
        }
        return $win / $rounds;
    }
}
