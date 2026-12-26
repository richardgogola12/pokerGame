<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Karty a pravidlá faraóna bez databázy.
 *
 * Karta sú dva znaky: hodnota 7 8 9 T D H K A (D dolník, H horník, A eso)
 * a farba c červeň, z zeleň, l žaluď, g guľa. Napríklad "Dz" je zelený dolník.
 *
 * Stav hry, ktorý pravidlá potrebujú: top (vrchná karta), suit (platná farba),
 * take (koľko kariet treba potiahnuť za sedmy), skip (koľko hráčov ešte stojí), any (dá sa položiť čokoľvek),
 * green (na zeleného dolníka ide iba dolník alebo zelená, podľa nastavenia stola).
 */
final class FaraonRules
{
    public const RANKS = '789TDHKA';
    public const SUITS = 'czlg';
    public const HAND = 5;
    public const SEVEN = 3;
    public const PHARAOH = 'Dz';
    public const RED_SEVEN = '7c';
    public const SUIT_NAMES = ['c' => 'červeň', 'z' => 'zeleň', 'l' => 'žaluď', 'g' => 'guľa'];

    public static function deck(): array
    {
        $d = [];
        foreach (str_split(self::SUITS) as $s) {
            foreach (str_split(self::RANKS) as $r) {
                $d[] = $r . $s;
            }
        }
        return self::shuffle($d);
    }

    /** Fisher–Yates s kryptograficky bezpečným generátorom. */
    public static function shuffle(array $d): array
    {
        for ($i = count($d) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$d[$i], $d[$j]] = [$d[$j], $d[$i]];
        }
        return $d;
    }

    /** Karty bez zvláštneho účinku. Iba takou sa môže hra začať. */
    public static function plain(string $c): bool
    {
        return !in_array($c[0], ['7', 'A', 'H'], true) && $c !== self::PHARAOH;
    }

    /** Môže sa touto kartou začať ťah? */
    public static function canLead(string $c, array $g): bool
    {
        if ($g['take'] > 0) {
            return $c[0] === '7' || $c === self::PHARAOH;
        }
        if ($g['skip'] > 0) {
            return $c[0] === 'A';
        }
        if (!empty($g['green'])) {
            return $c[0] === 'D' || $c[1] === 'z';
        }
        return $g['any'] || $c[0] === 'H' || $c === self::PHARAOH || $c[1] === $g['suit'] || $c[0] === $g['top'][0];
    }

    /** @return string[] karty z ruky, ktorými sa dá začať ťah */
    public static function leads(array $hand, array $g): array
    {
        return array_values(array_filter($hand, static fn($c) => self::canLead($c, $g)));
    }

    /**
     * Overí vyložené karty a vráti ich v poradí, v akom pôjdu na kôpku.
     * Viac kariet naraz musí mať rovnakú hodnotu a aspoň jedna z nich musí na kôpku sadnúť.
     */
    public static function order(array $cards, array $hand, array $g): array
    {
        if (!$cards || count(array_unique($cards)) !== count($cards) || array_diff($cards, $hand)) {
            throw new GameError('Tieto karty v ruke nemáte.');
        }
        foreach ($cards as $c) {
            if ($c[0] !== $cards[0][0]) {
                throw new GameError('Naraz sa dajú vyložiť iba karty rovnakej hodnoty.');
            }
        }
        foreach ($cards as $i => $c) {
            if (self::canLead($c, $g)) {
                unset($cards[$i]);
                return [$c, ...array_values($cards)];
            }
        }
        throw new GameError($g['take'] > 0 ? 'Na sedmu môžete dať iba sedmu alebo zeleného dolníka.'
            : ($g['skip'] > 0 ? 'Na eso môžete dať iba eso.' : (!empty($g['green']) ? 'Na zeleného dolníka môžete dať iba dolníka alebo zelenú kartu.' : 'Táto karta sa sem nehodí. Treba rovnakú farbu alebo hodnotu.')));
    }

    /** Farba, ktorej je v ruke najviac. */
    public static function bestSuit(array $hand, string $default = 'c'): string
    {
        $n = array_count_values(array_map(static fn($c) => $c[1], $hand));
        arsort($n);
        return (string)(array_key_first($n) ?? $default);
    }

    /**
     * Ťah bota. Pozná iba svoje karty, kôpku a počty kariet ostatných.
     * @param int $next koľko kariet má hráč po ňom
     * @param bool $rescue niekto už nemá karty a červená sedma ho vráti do hry
     * @return array{0:string[],1:string} karty (prázdne = ťahať alebo stáť) a farba pre horníka
     */
    public static function choose(array $hand, array $g, int $stars, int $next, bool $rescue): array
    {
        $best = [];
        $top = -INF;
        foreach (array_unique(array_map(static fn($c) => $c[0], self::leads($hand, $g))) as $rank) {
            $same = array_values(array_filter($hand, static fn($c) => $c[0] === $rank));
            $rest = array_values(array_diff($hand, $same));
            // Navrch príde karta, ku ktorej ostane v ruke najviac kariet rovnakej farby.
            usort($same, static fn($a, $b) => self::suitCount($rest, $a[1]) <=> self::suitCount($rest, $b[1]));
            foreach (count($same) > 1 ? [$same, [end($same)]] : [$same] as $set) {
                if (!self::leads($set, $g)) {
                    continue;
                }
                $left = count($hand) - count($set);
                $score = 10 * count($set) + 2 * self::suitCount($rest, end($set)[1]);
                $score += $left === 0 ? 500 : 0;
                $score += $rescue && in_array(self::RED_SEVEN, $set, true) && count($set) < 4 ? 1000 : 0;
                if ($stars > 1 && $left > 0) {
                    $score += match (true) {
                        $rank === '7' => $next <= 2 ? 25 : 4,
                        $rank === 'A' => $next <= 2 ? 18 : 3,
                        $rank === 'H' => -14 * count($set),                                  // horníka si šetrí
                        in_array(self::PHARAOH, $set, true) => $g['take'] > 0 ? 6 : -16,     // zeleného dolníka na sedmy
                        default => 0,
                    };
                }
                $score += $stars === 1 ? random_int(-25, 25) : ($stars === 2 ? random_int(-6, 6) : 0);
                if ($score > $top) {
                    [$top, $best] = [$score, $set];
                }
            }
        }
        return [$best, self::bestSuit(array_values(array_diff($hand, $best)))];
    }

    private static function suitCount(array $cards, string $suit): int
    {
        return count(array_filter($cards, static fn($c) => $c[1] === $suit));
    }
}
