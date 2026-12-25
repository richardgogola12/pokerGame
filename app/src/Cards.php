<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Karta je číslo 0–51: hodnota = karta % 13 (0 = dvojka, 12 = eso), farba = karta / 13.
 * V databáze a v JSON je zapísaná dvoma znakmi, napríklad "As" alebo "Td".
 */
final class Cards
{
    public const RANKS = '23456789TJQKA';
    public const SUITS = 'shdc';
    private const NAMES = ['Vysoká karta', 'Pár', 'Dva páry', 'Trojica', 'Postupka', 'Farba', 'Full house', 'Poker', 'Čistá postupka', 'Kráľovská postupka'];
    private const RANK_NAMES = ['2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K', 'A'];

    /** Fisher–Yates s kryptograficky bezpečným generátorom. */
    public static function shuffled(): array
    {
        $d = range(0, 51);
        for ($i = 51; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$d[$i], $d[$j]] = [$d[$j], $d[$i]];
        }
        return $d;
    }

    public static function toString(array $cards): string
    {
        $s = '';
        foreach ($cards as $c) {
            $s .= self::RANKS[$c % 13] . self::SUITS[intdiv($c, 13)];
        }
        return $s;
    }

    public static function parse(string $s): array
    {
        $out = [];
        for ($i = 0, $n = strlen($s); $i + 1 < $n; $i += 2) {
            $out[] = (int)strpos(self::RANKS, $s[$i]) + 13 * (int)strpos(self::SUITS, $s[$i + 1]);
        }
        return $out;
    }

    /** Sila najlepšej päťkartovej kombinácie z 2 až 7 kariet. Vyššie číslo vyhráva, rovnaké delí bank. */
    public static function score(array $cards): int
    {
        $count = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        $suit = [0, 0, 0, 0];
        $n = [0, 0, 0, 0];
        $mask = 0;
        foreach ($cards as $c) {
            $r = $c % 13;
            $s = intdiv($c, 13);
            $count[$r]++;
            $suit[$s] |= 1 << $r;
            $n[$s]++;
            $mask |= 1 << $r;
        }
        $flush = 0;
        for ($s = 0; $s < 4; $s++) {
            if ($n[$s] >= 5) {
                $flush = $suit[$s];
                $top = self::straight($flush);
                if ($top >= 0) {
                    return self::pack(8, [$top]);
                }
            }
        }
        $quads = $trips = $pairs = $singles = [];
        for ($r = 12; $r >= 0; $r--) {
            switch ($count[$r]) {
                case 4: $quads[] = $r; break;
                case 3: $trips[] = $r; break;
                case 2: $pairs[] = $r; break;
                case 1: $singles[] = $r; break;
            }
        }
        if ($quads) {
            $rest = [...array_slice($quads, 1), ...$trips, ...$pairs, ...$singles];
            return self::pack(7, $rest ? [$quads[0], max($rest)] : [$quads[0]]);
        }
        if ($trips && (count($trips) > 1 || $pairs)) {
            return self::pack(6, [$trips[0], max($trips[1] ?? -1, $pairs[0] ?? -1)]);
        }
        if ($flush) {
            $k = [];
            for ($r = 12; $r >= 0 && count($k) < 5; $r--) {
                if ($flush >> $r & 1) {
                    $k[] = $r;
                }
            }
            return self::pack(5, $k);
        }
        $top = self::straight($mask);
        if ($top >= 0) {
            return self::pack(4, [$top]);
        }
        if ($trips) {
            return self::pack(3, [$trips[0], ...array_slice($singles, 0, 2)]);
        }
        if (count($pairs) > 1) {
            $rest = [...array_slice($pairs, 2), ...$singles];
            return self::pack(2, $rest ? [$pairs[0], $pairs[1], max($rest)] : [$pairs[0], $pairs[1]]);
        }
        if ($pairs) {
            return self::pack(1, [$pairs[0], ...array_slice($singles, 0, 3)]);
        }
        return self::pack(0, array_slice($singles, 0, 5));
    }

    /** Najvyššia karta postupky alebo -1. Eso platí aj ako jednotka. */
    private static function straight(int $mask): int
    {
        for ($hi = 12; $hi >= 4; $hi--) {
            if (($mask >> ($hi - 4) & 31) === 31) {
                return $hi;
            }
        }
        return ($mask & 0b1000000001111) === 0b1000000001111 ? 3 : -1;
    }

    private static function pack(int $category, array $ranks): int
    {
        $v = $category;
        for ($i = 0; $i < 5; $i++) {
            $v = $v << 4 | ($ranks[$i] ?? 0);
        }
        return $v;
    }

    public static function name(int $score): string
    {
        $cat = $score >> 20;
        $a = $score >> 16 & 15;
        $b = $score >> 12 & 15;
        $r = self::RANK_NAMES;
        return match ($cat) {
            0 => "Vysoká karta {$r[$a]}",
            1 => "Pár {$r[$a]}",
            2 => "Dva páry {$r[$a]} a {$r[$b]}",
            3 => "Trojica {$r[$a]}",
            4 => "Postupka do {$r[$a]}",
            5 => "Farba do {$r[$a]}",
            6 => "Full house {$r[$a]} a {$r[$b]}",
            7 => "Poker {$r[$a]}",
            default => self::isRoyal($score) ? self::NAMES[9] : "Čistá postupka do {$r[$a]}",
        };
    }

    public static function isRoyal(int $score): bool
    {
        return $score >> 20 === 8 && ($score >> 16 & 15) === 12;
    }

    /** Päť kariet, ktoré tvoria výslednú kombináciu, na zvýraznenie pri vyložení. */
    public static function best(array $cards): array
    {
        $target = self::score($cards);
        $n = count($cards);
        if ($n <= 5) {
            return $cards;
        }
        for ($i = 0; $i < $n; $i++) {
            $less = $cards;
            array_splice($less, $i, 1);
            if (self::score($less) === $target) {
                return self::best($less);
            }
        }
        return $cards;
    }
}
