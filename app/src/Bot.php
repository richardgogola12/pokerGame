<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Počítačový hráč. Pozná iba svoje karty a spoločné karty na stole. */
final class Bot
{
    /**
     * Povahy botov. stars: obtiažnosť 1 až 3, tight: koľko šance navyše chce na dorovnanie, aggr: chuť navyšovať,
     * bluff: percento blafov, noise: nepresnosť odhadu, rounds: dôkladnosť odhadu, trap: ako často silnú kombináciu
     * najprv skryje, size: veľkosť stávok, wary: ako vážne berie cudzie stávky, moody: po prehre sa rozčúli.
     */
    private const BASE = ['tight' => 0.0, 'aggr' => 1.0, 'bluff' => 6, 'noise' => 50, 'rounds' => 90, 'trap' => 0, 'size' => 1.0, 'wary' => 0.05, 'moody' => false];
    private const STYLES = [
        'Bot Bety' => ['stars' => 2, 'title' => 'Blaférka', 'about' => 'Stavia, aj keď nič nemá. Občas jej treba neveriť.', 'bluff' => 22, 'tight' => -0.02],
        'Bot Cyril' => ['stars' => 1, 'title' => 'Opatrný', 'about' => 'Hrá iba s dobrými kartami. Keď navýši on, radšej zložte.', 'bluff' => 1, 'tight' => 0.12, 'aggr' => 0.45, 'noise' => 40],
        'Bot Dorota' => ['stars' => 3, 'title' => 'Profíčka', 'about' => 'Počíta šance, vníma vaše stávky a zbytočne neriskuje.', 'bluff' => 9, 'aggr' => 1.1, 'noise' => 12, 'rounds' => 220, 'wary' => 0.16],
        'Bot Edo' => ['stars' => 1, 'title' => 'Zvedavec', 'about' => 'Dorovná skoro všetko, lebo chce vidieť karty. Blafovať naňho nemá zmysel.', 'bluff' => 2, 'tight' => -0.1, 'aggr' => 0.3, 'noise' => 80, 'wary' => 0.0],
        'Bot Fero' => ['stars' => 2, 'title' => 'Agresor', 'about' => 'Navyšuje často a veľa. Počkajte si naňho so silnou kombináciou.', 'bluff' => 20, 'tight' => -0.03, 'aggr' => 1.5, 'size' => 1.35],
        'Bot Gita' => ['stars' => 2, 'title' => 'Náladová', 'about' => 'Hrá rozumne, kým neprehrá veľký bank. Potom sa pár hier hnevá a riskuje.', 'moody' => true, 'wary' => 0.1],
        'Bot Hugo' => ['stars' => 3, 'title' => 'Lišiak', 'about' => 'So silnými kartami sa tvári nenápadne a udrie až na konci.', 'bluff' => 7, 'tight' => 0.01, 'noise' => 18, 'rounds' => 180, 'trap' => 40, 'aggr' => 1.2, 'wary' => 0.15],
        'Bot Iveta' => ['stars' => 1, 'title' => 'Šťastlivka', 'about' => 'Hrá podľa pocitu a verí na šťastie. Nikdy neviete, čo drží.', 'noise' => 170, 'tight' => -0.06, 'aggr' => 0.8, 'wary' => 0.0],
    ];

    /** Hlášky podľa povahy: výhra, výhra bez vyloženia, prehra veľkého banku, zásah vajcom či paradajkou, darček. */
    private const LINES = [
        'Bot Bety' => [
            'win' => ['A tentoraz som ich naozaj mala!', 'Vidíte? Ja neklamem. Dnes.', '😎'],
            'steal' => ['Chcete vedieť, čo som mala? Nepoviem.', 'Ďakujem, že ste mi uverili.', '😂'],
            'lose' => ['No dobre, toto bol blaf.', 'Skoro ste zložili, priznajte sa.', '😮'],
            'hit' => ['Aj tak vám neverím tie karty!', 'Hej! Toto boli nové šaty!'],
            'gift' => ['Lichotíte mi. Aj tak vás oblafnem.', 'Ďakujem. Mám zložiť? Nezložím.'],
        ],
        'Bot Cyril' => [
            'win' => ['Trpezlivosť prináša žetóny.', 'Na toto som čakal hodinu.', '👍'],
            'steal' => ['Aj ja viem byť nebezpečný.', 'Radšej ste zložili. Rozumné.'],
            'lose' => ['Vedel som, že som mal zložiť.', 'Tak a teraz desať hier nehrám.', '😮'],
            'hit' => ['Preto si nosím dáždnik.', 'Prosím vás, opatrne!'],
            'gift' => ['Ďakujem, odložím si to na horšie časy.', 'To je pre mňa? Naozaj?'],
        ],
        'Bot Dorota' => [
            'win' => ['Pravdepodobnosť bola na mojej strane.', 'Presne podľa výpočtu.', '😎'],
            'steal' => ['Zložiť bolo správne rozhodnutie.', 'Zaujímavé. Zapamätám si to.'],
            'lose' => ['Šance boli dobré, karty nie.', 'Dlhodobo sa to vyrovná.', '👏'],
            'hit' => ['Uhol správny, sila priveľká.', 'Emócie vás budú stáť žetóny.'],
            'gift' => ['Milé, ale stávku vám neznížim.', 'Ďakujem. Pokračujeme?'],
        ],
        'Bot Edo' => [
            'win' => ['Ja som len chcel vidieť karty!', 'Jéj, to je všetko moje?', '😂'],
            'steal' => ['Počkajte, veď som chcel vidieť, čo máte!', 'Už nikto? Škoda.'],
            'lose' => ['Ale aspoň som to videl.', 'Hm, zvedavosť je drahá.', '🤔'],
            'hit' => ['Mňam, paradajkový šalát!', 'A čo ešte viete hodiť?'],
            'gift' => ['Čo je to? Ukážte! Ďakujem!', 'Aj pre mňa? Super!'],
        ],
        'Bot Fero' => [
            'win' => ['Kto ďalší?', 'Takto sa to hrá!', '😎'],
            'steal' => ['Bojíte sa? Robíte dobre.', 'Tak ľahko? Aspoň trochu bojujte!'],
            'lose' => ['Nabudúce stavím dvakrát toľko!', 'Toto si ešte vybavíme.', '😡'],
            'hit' => ['Tak vy takto? Ideme all-in!', 'Vojna! Kde mám vajcia?'],
            'gift' => ['Neskúšajte si ma kúpiť. No dobre, beriem.', 'Aj drsní chlapi majú radi darčeky.'],
        ],
        'Bot Gita' => [
            'win' => ['Dnes je krásny deň!', 'Mám vás všetkých rada!', '👏'],
            'steal' => ['Konečne ma niekto berie vážne.', 'Tak to má byť.'],
            'lose' => ['To snáď nie! Teraz ma uvidíte!', 'Kto miešal tie karty?!', '😡'],
            'hit' => ['Dnes na toto fakt nemám náladu!', 'Tak a som nahnevaná.'],
            'gift' => ['Zlepšili ste mi náladu.', 'Vy ste ale zlatí!'],
        ],
        'Bot Hugo' => [
            'win' => ['Vraj čakám, lebo nič nemám. Ale kdeže.', 'Pasca sklapla.', '😂'],
            'steal' => ['Škoda, chcel som, aby ste dorovnali.', 'Uhádli ste. Alebo nie?'],
            'lose' => ['Dobre zahraté. Dám si pozor.', 'Líška oklamala lišiaka.', '👏'],
            'hit' => ['To som čakal. Ale nie tak skoro.', 'Pomsta sa podáva studená.'],
            'gift' => ['Čo za tým je? Aj tak ďakujem.', 'Podozrivo milé.'],
        ],
        'Bot Iveta' => [
            'win' => ['Moje šťastné ponožky fungujú!', 'Cítila som to v kostiach!', '🍀'],
            'steal' => ['Ani som sa nepozrela na karty!', 'Šťastie praje odvážnym.'],
            'lose' => ['Zajtra má byť šťastný deň.', 'Asi som si zle sadla.', '😮'],
            'hit' => ['Vraj to nosí šťastie!', 'Trafili ste moju štvorlístkovú brošňu!'],
            'gift' => ['Vedela som, že dnes niečo dostanem!', 'To je znamenie!'],
        ],
    ];

    /** @return array{stars:int,title:string,about:string} */
    public static function style(string $name): array
    {
        return (self::STYLES[$name] ?? ['stars' => 2, 'title' => 'Bot', 'about' => 'Počítačový hráč.']) + self::BASE;
    }

    public static function line(string $name, string $event): string
    {
        $lines = self::LINES[$name][$event] ?? ['👍'];
        return $lines[array_rand($lines)];
    }

    /**
     * @param array{call:int,check:bool,raise:bool,min:int,max:int} $legal
     * @param array $style povaha zo style()
     * @param bool $angry náladový bot nedávno prehral veľa
     * @return array{0:string,1:int}
     */
    public static function decide(array $hole, array $board, int $opponents, array $legal, int $pot, int $bigBlind, int $currentBet, array $style = self::BASE, bool $angry = false): array
    {
        if ($angry && $style['moody']) {
            $style = ['tight' => -0.12, 'aggr' => 1.6, 'bluff' => 22, 'wary' => 0.0] + $style;
        }
        $call = $legal['call'];
        $eq = self::equity($hole, $board, min($opponents, 4), $style['rounds']);
        $eq += random_int(-$style['noise'], $style['noise']) / 1000;
        // Kto stavia veľa, mal by mať lepšie karty než náhodné.
        $eq -= $style['wary'] * min(1, $call / max(1, $pot));
        $fair = 1 / (min($opponents, 4) + 1);
        $odds = $call > 0 ? $call / ($pot + $call) : 0.0;
        $roll = random_int(1, 100);

        $strong = $eq > $fair + (1 - $fair) * 0.42;
        $good = $eq > $fair + (1 - $fair) * 0.18;
        $bluff = $roll <= $style['bluff'] && $call <= $bigBlind * 2;
        // Lišiak na začiatku iba dorovná, silu ukáže až pri štvrtej karte.
        $hiding = $strong && count($board) < 4 && $roll <= $style['trap'];

        if ($legal['raise'] && !$hiding && (($strong && $roll <= 80 * $style['aggr']) || ($good && $call === 0 && $roll <= 55 * $style['aggr']) || $bluff)) {
            $size = ($strong ? random_int(55, 100) : random_int(40, 65)) / 100 * $style['size'];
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
        return $eq >= $odds + $margin + $style['tight'] ? ['call', 0] : ['fold', 0];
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
