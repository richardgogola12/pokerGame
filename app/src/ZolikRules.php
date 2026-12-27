<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Pravidlá žolíka. Karta je číslo 0–107: do 103 dva balíčky po 52 kariet (rovnaké poradie ako v Cards), od 104 žolíky.
 * Kombinácia je buď postupka {t: run, s: farba, from: hodnota prvej karty, c: karty po poradí}, alebo skupina {t: set, r: hodnota, c}.
 * Eso má v postupke hodnotu 1 (pred dvojkou) alebo 14 (za kráľom).
 */
final class ZolikRules
{
    public const OPEN = 42;                // toľko bodov treba na prvé vyloženie
    public const JOKER = 25;               // trestné body za žolíka v ruke

    public static function deck(): array
    {
        $d = range(0, 107);
        self::shuffle($d);
        return $d;
    }

    public static function shuffle(array &$d): void
    {
        $d = array_values($d);
        for ($i = count($d) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$d[$i], $d[$j]] = [$d[$j], $d[$i]];
        }
    }

    public static function joker(int $c): bool
    {
        return $c >= 104;
    }

    public static function rank(int $c): int
    {
        return $c % 52 % 13 + 2;
    }

    public static function suit(int $c): int
    {
        return intdiv($c % 52, 13);
    }

    public static function code(int $c): string
    {
        return self::joker($c) ? 'X' : Cards::toString([$c % 52]);
    }

    public static function value(int $rank): int
    {
        return $rank === 1 ? 1 : ($rank === 14 ? 11 : min(10, $rank));
    }

    /** Trestné body za karty, ktoré ostali v ruke. */
    public static function cost(array $hand): int
    {
        return array_sum(array_map(static fn($c) => self::joker($c) ? self::JOKER : self::value(self::rank($c)), $hand));
    }

    /** Zloží karty do kombinácie, alebo vráti null. Žolíky najprv vyplnia medzery a potom predĺžia postupku nahor. */
    public static function build(array $cards): ?array
    {
        $jokers = array_values(array_filter($cards, self::joker(...)));
        $real = array_values(array_filter($cards, static fn($c) => !self::joker($c)));
        if (count($cards) < 3 || count($real) < 2) {
            return null;
        }
        $suits = array_map(self::suit(...), $real);
        $ranks = array_map(self::rank(...), $real);
        if (count(array_unique($ranks)) === 1) {
            return count(array_unique($suits)) === count($real) && count($cards) <= 4 ? ['t' => 'set', 'r' => $ranks[0], 'c' => [...$real, ...$jokers]] : null;
        }
        if (count(array_unique($suits)) > 1 || count(array_unique($ranks)) < count($ranks) || count($cards) > 13) {
            return null;
        }
        $best = null;
        foreach (in_array(14, $ranks, true) ? [14, 1] : [0] as $ace) {
            $at = [];
            foreach ($real as $i => $c) {
                $at[$ranks[$i] === 14 ? $ace : $ranks[$i]] = $c;
            }
            $from = min(array_keys($at));
            $to = max(array_keys($at));
            $free = count($jokers) - ($to - $from + 1 - count($real));
            if ($free < 0) {
                continue;
            }
            $up = min($free, 14 - $to);
            $to += $up;
            $from -= $free - $up;
            if ($from < 1) {
                continue;
            }
            $left = $jokers;
            $c = [];
            for ($r = $from; $r <= $to; $r++) {
                $c[] = $at[$r] ?? array_shift($left);
            }
            $m = ['t' => 'run', 's' => $suits[0], 'from' => $from, 'c' => $c];
            if (!$best || self::points($m) > self::points($best)) {
                $best = $m;
            }
        }
        return $best;
    }

    /** Žolík má hodnotu karty, ktorú nahrádza. */
    public static function points(array $m): int
    {
        if ($m['t'] === 'set') {
            return count($m['c']) * self::value($m['r']);
        }
        $sum = 0;
        foreach (array_keys($m['c']) as $i) {
            $sum += self::value($m['from'] + $i);
        }
        return $sum;
    }

    public static function pure(array $m): bool
    {
        return $m['t'] === 'run' && !array_filter($m['c'], self::joker(...));
    }

    /** Stačí to na prvé vyloženie? */
    public static function opens(array $melds): bool
    {
        return array_sum(array_map(self::points(...), $melds)) >= self::OPEN && (bool)array_filter($melds, self::pure(...));
    }

    /** Priloží karty ku kombinácii, všetky, alebo žiadnu (null). */
    public static function add(array $m, array $cards): ?array
    {
        $jokers = array_values(array_filter($cards, self::joker(...)));
        $real = array_values(array_filter($cards, static fn($c) => !self::joker($c)));
        if ($m['t'] === 'set') {
            $have = array_map(self::suit(...), array_filter($m['c'], static fn($c) => !self::joker($c)));
            foreach ($real as $c) {
                if (self::rank($c) !== $m['r'] || in_array(self::suit($c), $have, true)) {
                    return null;
                }
                $have[] = self::suit($c);
            }
            $m['c'] = [...$m['c'], ...$cards];
            return count($m['c']) <= 4 ? $m : null;
        }
        foreach ($real as $c) {
            if (self::suit($c) !== $m['s']) {
                return null;
            }
        }
        while ($real || $jokers) {
            $to = $m['from'] + count($m['c']);
            foreach ($real as $i => $c) {
                $r = self::rank($c);
                if ($r === $to && $to <= 14) {
                    $m['c'][] = $c;
                } elseif ($r === $m['from'] - 1 || ($r === 14 && $m['from'] === 2)) {
                    array_unshift($m['c'], $c);
                    $m['from']--;
                } else {
                    continue;
                }
                unset($real[$i]);
                continue 2;
            }
            if (!$jokers) {
                return null;
            }
            // Žolík vyplní medzeru k ďalšej karte, inak ide na vyšší koniec.
            $higher = array_filter($real, static fn($c) => self::rank($c) > $to);
            if ($to <= 14 && ($higher || !$real || $m['from'] === 1)) {
                $m['c'][] = array_pop($jokers);
            } elseif ($m['from'] > 1) {
                array_unshift($m['c'], array_pop($jokers));
                $m['from']--;
            } else {
                return null;
            }
        }
        return count($m['c']) <= 14 ? $m : null;
    }

    /** Karta nahradí žolíka na jej mieste. @return array{0: array, 1: int}|null kombinácia a uvoľnený žolík */
    public static function swap(array $m, int $card): ?array
    {
        if (self::joker($card)) {
            return null;
        }
        $r = self::rank($card);
        if ($m['t'] === 'set') {
            $have = array_map(self::suit(...), array_filter($m['c'], static fn($c) => !self::joker($c)));
            if ($r !== $m['r'] || in_array(self::suit($card), $have, true)) {
                return null;
            }
        } elseif (self::suit($card) !== $m['s']) {
            return null;
        }
        foreach ($m['c'] as $i => $c) {
            if (self::joker($c) && ($m['t'] === 'set' || $m['from'] + $i === $r || ($r === 14 && $m['from'] + $i === 1))) {
                $m['c'][$i] = $card;
                return [$m, $c];
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ hľadanie kombinácií pre botov

    /** Všetky rozumné kombinácie z ruky, najviac s jedným žolíkom. */
    private static function candidates(array $hand): array
    {
        $by = [];                          // farba => hodnota => karta, dvojičky netreba
        foreach ($hand as $c) {
            if (!self::joker($c)) {
                $by[self::suit($c)][self::rank($c)] ??= $c;
            }
        }
        $jokers = array_values(array_filter($hand, self::joker(...)));
        $out = [];
        foreach ($by as $ranks) {
            if (isset($ranks[14])) {
                $ranks[1] = $ranks[14];
            }
            for ($from = 1; $from <= 12; $from++) {
                $c = [];
                $gap = false;
                for ($r = $from; $r <= 14; $r++) {
                    if (isset($ranks[$r])) {
                        $c[] = $ranks[$r];
                    } elseif (!$gap && $jokers) {
                        $c[] = $jokers[0];
                        $gap = true;
                    } else {
                        break;
                    }
                    if (count($c) >= 3 && count(array_unique($c)) === count($c)) {
                        $m = self::build($c);
                        if ($m) {
                            $out[implode(',', $m['c'])] = $m;
                        }
                    }
                }
            }
        }
        for ($r = 2; $r <= 14; $r++) {
            $same = array_values(array_filter(array_map(static fn($s) => $by[$s][$r] ?? null, [0, 1, 2, 3]), 'is_int'));
            $n = count($same);
            for ($mask = 1; $mask < 1 << $n; $mask++) {
                $c = array_values(array_filter($same, static fn($k) => (bool)($mask >> $k & 1), ARRAY_FILTER_USE_KEY));
                foreach ($jokers ? [$c, [...$c, $jokers[0]]] : [$c] as $try) {
                    if ($m = self::build($try)) {
                        $out[implode(',', $m['c'])] = $m;
                    }
                }
            }
        }
        return array_values($out);
    }

    /**
     * Kombinácie, ktorými sa z ruky dá vyložiť najviac bodov. Aspoň jedna karta vždy ostane na odhodenie.
     * @param bool $opening má to stačiť na prvé vyloženie
     */
    public static function best(array $hand, bool $opening, ?int $with = null): array
    {
        $best = [];
        $top = 0;
        $nodes = 0;
        $dive = static function (array $hand, array $taken, int $sum) use (&$dive, &$best, &$top, &$nodes, $opening, $with): void {
            if ($sum > $top && (!$opening || self::opens($taken)) && ($with === null || !in_array($with, $hand, true))) {
                $best = $taken;
                $top = $sum;
            }
            if (count($taken) >= 5 || $nodes > 1500) {
                return;
            }
            $all = self::candidates($hand);
            usort($all, static fn($a, $b) => self::points($b) <=> self::points($a));
            foreach (array_slice($all, 0, [14, 8, 5, 3, 2][count($taken)]) as $m) {
                $nodes++;
                $left = array_values(array_diff($hand, $m['c']));
                if ($left) {
                    $dive($left, [...$taken, $m], $sum + self::cost($m['c']));
                }
            }
        };
        $dive(array_values($hand), [], 0);
        return $best;
    }

    /** Ktorú kartu odhodiť: takú, čo sa k ostatným najmenej hodí a stojí najviac bodov. */
    public static function worst(array $hand, array $melds, int $stars): int
    {
        $pick = $hand[0];
        $top = -INF;
        foreach ($hand as $c) {
            if (self::joker($c)) {
                $score = -1000;
            } else {
                $r = self::rank($c);
                $s = self::suit($c);
                $score = self::value($r) + ($stars === 1 ? random_int(0, 14) : random_int(0, 2));
                $friends = 0;
                foreach ($hand as $o) {
                    if ($o === $c || self::joker($o)) {
                        continue;
                    }
                    $gap = min(abs(self::rank($o) - $r), $r === 14 ? self::rank($o) - 1 : 99, self::rank($o) === 14 ? $r - 1 : 99);
                    if (self::suit($o) === $s && $gap > 0 && $gap <= 2) {
                        $friends += $gap === 1 ? 9 : 5;
                    } elseif (self::rank($o) === $r && self::suit($o) !== $s) {
                        $friends += 7;
                    }
                }
                $score -= $friends;
                if ($stars === 3 && array_filter($melds, static fn($m) => self::add($m, [$c]) !== null)) {
                    $score -= 6; // súper by si ju hneď priložil
                }
            }
            if ($score > $top) {
                $top = $score;
                $pick = $c;
            }
        }
        return $pick;
    }
}
