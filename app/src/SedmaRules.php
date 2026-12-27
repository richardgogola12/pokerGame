<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Pravidlá krížovej sedmy bez databázy. Karty sa zapisujú rovnako ako vo FaraonRules. */
final class SedmaRules
{
    public const HAND = 4;
    public const FAT = 10;                 // eso a desiatka
    public const LAST = 10;                // posledný štich
    public const TOTAL = 90;

    /** Dvojica, do ktorej miesto patrí: 0 pre miesta 1 a 3, 1 pre miesta 2 a 4. */
    public static function side(int $no): int
    {
        return ($no - 1) % 2;
    }

    /** Prebije karta štich, ktorý sa začal hodnotou $lead? */
    public static function beats(string $card, string $lead): bool
    {
        return $card[0] === $lead || $card[0] === '7';
    }

    /** @return string[] karty, ktorými sa dá prebiť alebo pokračovať */
    public static function beaters(array $hand, string $lead): array
    {
        return array_values(array_filter($hand, static fn($c) => self::beats($c, $lead)));
    }

    public static function points(array $cards): int
    {
        return self::FAT * count(array_filter($cards, static fn($c) => $c[0] === 'A' || $c[0] === 'T'));
    }

    /** Koľko bodov hry získa víťazná dvojica: väčšina 1, všetkých 90 bodov 2, všetky štichy 3. */
    public static function worth(int $loserPoints, int $loserTricks): int
    {
        return $loserTricks === 0 ? 3 : ($loserPoints === 0 ? 2 : 1);
    }

    /**
     * Ťah bota. Pozná iba svoju ruku a karty, ktoré už každý videl.
     *
     * $c: trick (karty štichu), lead (hodnota, null = vynáša), ours (štich má zatiaľ naša dvojica),
     * foes (koľko súperov ešte po nás môže prebiť), mates (hrá po nás ešte spoluhráč?), used (odohraté karty),
     * deck (kariet v balíčku), choice (vynášajúci sa rozhoduje, či pokračuje).
     *
     * @return string|null karta, null = nechať štich
     */
    public static function choose(array $hand, array $c, int $stars): ?string
    {
        $base = self::points($c['trick']);
        $last = $c['deck'] === 0 && count($hand) === 1 ? self::LAST : 0;
        // Slabší bot si nepamätá, čo už odišlo.
        $known = $stars >= 3 ? [...$c['used'], ...$c['trick'], ...$hand] : [...$c['trick'], ...$hand];
        $unseen = max(1, 32 - count(array_unique($known)));
        $noise = [0, 90, 30, 4][$stars];
        $best = null;
        $max = -INF;
        if ($c['choice']) {
            $end = $c['deck'] === 0 && !$hand ? self::LAST : 0;
            $max = ($c['ours'] ? 1 : -1) * ($base + $end + 3);
        }
        $options = $c['choice'] ? self::beaters($hand, $c['lead']) : $hand;
        foreach ($options as $card) {
            $rank = $c['lead'] ?? $card[0];
            $rest = array_values(array_diff($hand, [$card]));
            $ranks = $rank === '7' ? ['7'] : [$rank, '7'];
            $out = 4 * count($ranks) - count(array_filter($known, static fn($k) => in_array($k[0], $ranks, true)));
            // Šanca, že niektorý zo súperov po nás ešte prebije.
            $beaten = 1 - (1 - min(1, $out / $unseen)) ** ($c['foes'] * max(1, count($hand)));
            $spare = count(self::beaters($rest, $rank));
            if ($c['lead'] === null || $c['choice']) {
                $beaten *= 1 - min(0.7, $spare * 0.4); // sám vie štich ešte vziať späť
            }
            $takes = $c['ours'] || self::beats($card, $rank);
            $win = $takes ? 1 - $beaten : ($c['mates'] ? 0.3 : 0.04) * (1 - $beaten / 2);
            $value = (2 * $win - 1) * ($base + self::points([$card]) + $last + 3);
            // Sedmy a dvojice majú cenu aj neskôr.
            if ($rest) {
                $value -= $card[0] === '7' ? 9 : (self::beaters($rest, $card[0]) && $card[0] !== $rank ? 1.5 : 0);
            }
            $value += random_int(-$noise, $noise) / 10;
            if ($value > $max) {
                $max = $value;
                $best = $card;
            }
        }
        return $best;
    }
}
