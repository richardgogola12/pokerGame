<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Pravidlá blackjacku bez databázy. Karta je zapísaná ako v pokri, napríklad As alebo Td. */
final class BlackjackRules
{
    public const DECKS = 6;

    public static function deck(): array
    {
        $d = [];
        foreach (range(1, self::DECKS) as $_) {
            array_push($d, ...str_split(Cards::toString(range(0, 51)), 2));
        }
        for ($i = count($d) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$d[$i], $d[$j]] = [$d[$j], $d[$i]];
        }
        return array_slice($d, 0, 104); // viac sa za jedno kolo minúť nedá
    }

    public static function points(string $card): int
    {
        return match ($card[0]) {
            'A' => 11, 'K', 'Q', 'J', 'T' => 10, default => (int)$card[0],
        };
    }

    /** @return array{0:int,1:bool} súčet a či sa v ňom eso ešte ráta za 11 */
    public static function value(array $cards): array
    {
        $sum = array_sum(array_map(self::points(...), $cards));
        $aces = count(array_filter($cards, static fn($c) => $c[0] === 'A'));
        for (; $sum > 21 && $aces; $aces--) {
            $sum -= 10;
        }
        return [$sum, $aces > 0];
    }

    public static function natural(array $cards): bool
    {
        return count($cards) === 2 && self::value($cards)[0] === 21;
    }

    /**
     * Základná stratégia pre stôl, kde krupiér stojí na 17.
     * @return string hit, stand, double alebo split
     */
    public static function advice(array $cards, string $up, bool $double, bool $split): string
    {
        [$sum, $soft] = self::value($cards);
        $d = self::points($up);
        if ($split && self::points($cards[0]) === self::points($cards[1])) {
            $p = self::points($cards[0]);
            $yes = match ($p) {
                11, 8 => true, 10, 5 => false, 9 => $d <= 9 && $d !== 7, 7 => $d <= 7, 6 => $d <= 6, 4 => $d === 5 || $d === 6, default => $d <= 7,
            };
            if ($yes) {
                return 'split';
            }
        }
        if ($soft) {
            if ($double && $d <= 6 && match ($sum) { 13, 14 => $d >= 5, 15, 16 => $d >= 4, 17, 18 => $d >= 3, default => false }) {
                return 'double';
            }
            return $sum >= 19 || ($sum === 18 && $d <= 8) ? 'stand' : 'hit';
        }
        if ($double && (($sum === 11 && $d <= 10) || ($sum === 10 && $d <= 9) || ($sum === 9 && $d >= 3 && $d <= 6))) {
            return 'double';
        }
        return $sum >= 17 || ($sum >= 13 && $d <= 6) || ($sum === 12 && $d >= 4 && $d <= 6) ? 'stand' : 'hit';
    }
}
