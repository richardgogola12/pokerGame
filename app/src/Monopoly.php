<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Magnát: hra na nákup miest, stavanie domov a vyberanie nájomného na ploche s 24 políčkami. */
final class Monopoly
{
    use PartyGame;

    private const KIND = 'monopoly';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 6;
    public const SEATS = 4;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Dĺžka hry', [10 => '10 kôl', 15 => '15 kôl', 25 => '25 kôl', 60 => 'kým neostane posledný'], 15]];
    public const TIMES = [20, 30, 45, 60];
    public const TIME = 30;
    public const MAX_MISSED = 3;
    public const CASH = 1500;
    public const PASS = 200;
    public const BAIL = 50;
    public const JAIL = 6;
    public const HOUSES = 4;               // štvrtý dom je hotel
    private const XP = 18;
    private const LOG = 60;
    /** Políčka: [druh, meno, cena, farba]. */
    public const MAP = [
        ['start', 'Štart'], ['town', 'Stropkov', 60, 'a'], ['card', 'Šanca'], ['town', 'Svidník', 80, 'a'], ['rail', 'Vlak Košice', 150], ['town', 'Bardejov', 100, 'b'],
        ['jail', 'Väzenie'], ['town', 'Humenné', 120, 'b'], ['town', 'Michalovce', 140, 'c'], ['tax', 'Daň', 100], ['town', 'Rožňava', 160, 'c'], ['town', 'Lučenec', 180, 'd'],
        ['park', 'Parkovisko'], ['town', 'Zvolen', 200, 'd'], ['card', 'Šanca'], ['town', 'Martin', 220, 'e'], ['rail', 'Vlak Žilina', 150], ['town', 'Žilina', 240, 'e'],
        ['police', 'Do väzenia'], ['town', 'Trenčín', 260, 'f'], ['town', 'Nitra', 280, 'f'], ['card', 'Šanca'], ['town', 'Košice', 350, 'g'], ['town', 'Bratislava', 400, 'g'],
    ];
    /** Nájom ako násobok základu podľa počtu domov. */
    private const RENT = [1, 4, 9, 16, 24];
    private const CARDS = [
        ['Našli ste zabudnutú vkladnú knižku.', 'cash', 150], ['Vyhrali ste súťaž vo varení gulášu.', 'cash', 100], ['Predali ste starú škodovku.', 'cash', 80], ['Banka sa pomýlila vo váš prospech.', 'cash', 200],
        ['Dostali ste pokutu za parkovanie.', 'cash', -50], ['Zubár vám dal dve korunky.', 'cash', -100], ['Pokazila sa vám práčka.', 'cash', -80], ['Máte narodeniny, každý vám dá 30.', 'each', 30], ['Pozvali ste všetkých na halušky, každému dáte 20.', 'each', -20],
        ['Choďte na Štart.', 'go', 0], ['Pozývajú vás do Bratislavy.', 'go', 23], ['Služobná cesta do Žiliny.', 'go', 17], ['Prichytili vás bez lístka, idete do väzenia.', 'jail', 0], ['Oprava striech: za každý dom zaplatíte 25.', 'roofs', 25],
        ['Vrátili vám preplatok na dani.', 'cash', 60], ['Vráťte sa o tri políčka.', 'back', 3],
    ];
    private const LINES = ['rent' => ['Vitajte v mojom meste! 😎', 'Nájom, prosím.'], 'ouch' => ['Au, moja peňaženka!', '😡'], 'house' => ['Stavia sa!', 'Investícia do budúcnosti.']];
    private const ABOUT = ['', 'Kupuje, čo mu príde pod nohy.', 'Drží si rezervu.', 'Zbiera celé farby a hneď stavia.'];

    /**
     * Stav v $g: of (počet kôl), pos, cash, own [políčko => miesto], homes [políčko => počet], jail [miesto => pokusy], out [miesta mimo hry v poradí], dice, doubles (dvojice v tomto ťahu),
     * path (odkiaľ kam sa išlo naposledy), card (posledná karta šance), offer ({from,to,i,sum}), offered (ponuka v tomto ťahu už bola), first (kto začal kolo).
     */
    private function begin(array $nos): void
    {
        $first = $nos[array_rand($nos)];
        $this->g += [
            'of' => (int)$this->t['goal'], 'pos' => array_fill_keys($nos, 0), 'cash' => array_fill_keys($nos, self::CASH), 'own' => [], 'homes' => [], 'jail' => [], 'out' => [], 'dice' => null, 'doubles' => 0,
            'path' => null, 'card' => null, 'offer' => null, 'offered' => false, 'first' => $first,
        ];
        $this->g['round'] = 1;
        $this->worth();
        $this->go($first, 800);
    }

    /** @return int[] */
    private function alive(): array
    {
        return array_values(array_diff($this->nos(), $this->g['out']));
    }

    /** Body sú majetok: hotovosť, mestá a domy v nákupnej cene. */
    private function worth(): void
    {
        $g = &$this->g;
        foreach ($this->nos() as $no) {
            $sum = $g['cash'][$no];
            foreach (array_keys($g['own'], $no, true) as $i) {
                $sum += self::MAP[$i][2] + ($g['homes'][$i] ?? 0) * self::build($i);
            }
            $g['pts'][$no] = in_array($no, $g['out'], true) ? 0 : $sum;
        }
        $this->changed = true;
    }

    private static function build(int $i): int
    {
        return (int)(round(self::MAP[$i][2] / 20) * 10);
    }

    /** @return int[] políčka rovnakej farby */
    private static function group(int $i): array
    {
        $c = self::MAP[$i][3] ?? '';
        return $c === '' ? [] : array_keys(array_filter(self::MAP, fn($s) => ($s[3] ?? '') === $c));
    }

    private function full(int $i): bool
    {
        $by = $this->g['own'][$i] ?? 0;
        $group = self::group($i);
        return $by && $group && !array_filter($group, fn($k) => ($this->g['own'][$k] ?? 0) !== $by);
    }

    private function rent(int $i): int
    {
        $g = $this->g;
        $s = self::MAP[$i];
        if ($s[0] === 'rail') {
            return count(array_filter([4, 16], fn($k) => ($g['own'][$k] ?? 0) === $g['own'][$i])) === 2 ? 80 : 35;
        }
        $base = (int)round($s[2] / 10);
        $n = $g['homes'][$i] ?? 0;
        return $n ? $base * self::RENT[$n] : $base * ($this->full($i) ? 2 : 1);
    }

    // ------------------------------------------------------------------ ťah

    private function go(int $no, int $pause = 0, bool $again = false): void
    {
        $g = &$this->g;
        if (!$again) {
            $g['doubles'] = 0;
            $g['offered'] = false;
        }
        $this->turn($no, null, $pause, 'roll');
    }

    /** Koniec ťahu: po dvojici sa hádže znova, inak ide ďalší. */
    private function done(int $no): void
    {
        $g = &$this->g;
        $this->worth();
        $alive = $this->alive();
        if (count($alive) < 2) {
            $this->finish();
            return;
        }
        if ($g['doubles'] && !isset($g['jail'][$no]) && !in_array($no, $g['out'], true)) {
            $this->go($no, 1200, true);
            return;
        }
        $next = self::after($no, $alive);
        // Kolo sa končí, keď sa prejde cez hráča, ktorý začínal.
        $nos = $this->nos();
        $step = $no;
        $lap = false;
        do {
            $step = self::after($step, $nos);
            $lap = $lap || $step === $g['first'];
        } while ($step !== $next);
        if ($lap && ++$g['round'] > $g['of']) {
            $g['round'] = $g['of'];
            $this->finish();
            return;
        }
        $this->go($next, 1200);
    }

    private function finish(): void
    {
        $this->worth();
        $this->over($this->best(), array_map(fn($p) => "Majetok $p", $this->g['pts']), 14000);
    }

    private function roll(int $no): void
    {
        $g = &$this->g;
        $a = random_int(1, 6);
        $b = random_int(1, 6);
        $g['dice'] = [$a, $b];
        $g['card'] = null;
        $this->log($no, 'roll', ['a1' => $a, 'b1' => $b]);
        if (isset($g['jail'][$no])) {
            $g['doubles'] = 0;
            if ($a !== $b && ++$g['jail'][$no] < 3) {
                $this->log($no, 'sits');
                $g['path'] = null;
                $this->done($no);
                return;
            }
            if ($a !== $b) {
                $this->pay($no, self::BAIL, null);
                if (in_array($no, $g['out'], true)) {
                    $this->done($no);
                    return;
                }
            }
            unset($g['jail'][$no]);
            $this->log($no, 'free');
        } elseif ($a === $b) {
            if (++$g['doubles'] > 2) {
                $this->arrest($no);
                $this->done($no);
                return;
            }
        } else {
            $g['doubles'] = 0;
        }
        $this->walk($no, $a + $b);
    }

    private function walk(int $no, int $n): void
    {
        $g = &$this->g;
        $from = $g['pos'][$no];
        $to = ($from + $n + 24) % 24;
        $g['path'] = ['no' => $no, 'from' => $from, 'n' => $n, 'id' => $g['seq']];
        $g['pos'][$no] = $to;
        if ($n > 0 && $from + $n >= 24) {
            $g['cash'][$no] += self::PASS;
            $this->log($no, 'pass', ['sum' => self::PASS]);
        }
        $this->land($no, $to);
    }

    private function land(int $no, int $i): void
    {
        $g = &$this->g;
        [$kind] = self::MAP[$i];
        if ($kind === 'town' || $kind === 'rail') {
            $by = $g['own'][$i] ?? 0;
            if (!$by) {
                if ($g['cash'][$no] >= self::MAP[$i][2]) {
                    $this->worth();
                    $this->turn($no, null, 1200, 'buy');
                    return;
                }
                $this->log($no, 'poor', ['i' => $i]);
            } elseif ($by !== $no) {
                $sum = $this->rent($i);
                $this->log($no, 'rent', ['to' => $by, 'sum' => $sum, 'i' => $i]);
                $this->say($by, 'rent', $sum > 150 ? 50 : 10);
                $this->say($no, 'ouch', $sum > 250 ? 50 : 0);
                $this->pay($no, $sum, $by);
            }
        } elseif ($kind === 'tax') {
            $this->log($no, 'tax', ['sum' => self::MAP[$i][2]]);
            $this->pay($no, self::MAP[$i][2], null);
        } elseif ($kind === 'police') {
            $this->arrest($no);
        } elseif ($kind === 'card') {
            if ($this->chance($no)) {
                return;
            }
        }
        $this->done($no);
    }

    private function arrest(int $no): void
    {
        $g = &$this->g;
        $g['pos'][$no] = self::JAIL;
        $g['jail'][$no] = 0;
        $g['doubles'] = 0;
        $this->log($no, 'jail');
    }

    /** Karta šance. Vráti true, keď sa hráč ešte pohol a o konci ťahu sa už rozhodlo. */
    private function chance(int $no): bool
    {
        $g = &$this->g;
        [$text, $what, $n] = self::CARDS[random_int(0, count(self::CARDS) - 1)];
        $g['card'] = $text;
        $this->log($no, 'card', ['text' => $text]);
        switch ($what) {
            case 'cash':
                $n > 0 ? $g['cash'][$no] += $n : $this->pay($no, -$n, null);
                break;
            case 'each':
                foreach (array_diff($this->alive(), [$no]) as $o) {
                    if (in_array($no, $g['out'], true)) {
                        break;
                    }
                    $n > 0 ? $this->pay($o, $n, $no) : $this->pay($no, -$n, $o);
                }
                break;
            case 'roofs':
                $homes = 0;
                foreach (array_keys($g['own'], $no, true) as $i) {
                    $homes += $g['homes'][$i] ?? 0;
                }
                $homes && $this->pay($no, $homes * $n, null);
                break;
            case 'jail':
                $this->arrest($no);
                break;
            case 'go':
                $card = $g['card'];
                $this->walk($no, ($n - $g['pos'][$no] + 24) % 24 ?: 24);
                $g['card'] = $card;
                return true;
            case 'back':
                $card = $g['card'];
                $this->walk($no, -$n);
                $g['card'] = $card;
                return true;
        }
        return false;
    }

    /** Zaplatí. Keď hotovosť nestačí, banka odkúpi domy a mestá za polovicu, a keď ani to nestačí, hráč končí. */
    private function pay(int $no, int $sum, ?int $to): void
    {
        $g = &$this->g;
        while ($g['cash'][$no] < $sum && ($i = $this->cheapest($no)) !== null) {
            if (!empty($g['homes'][$i])) {
                $g['homes'][$i]--;
                $got = intdiv(self::build($i), 2);
                $this->log($no, 'sellhome', ['i' => $i, 'sum' => $got]);
            } else {
                unset($g['own'][$i], $g['homes'][$i]);
                $got = intdiv(self::MAP[$i][2], 2);
                $this->log($no, 'sell', ['i' => $i, 'sum' => $got]);
            }
            $g['cash'][$no] += $got;
        }
        $real = min($sum, $g['cash'][$no]);
        $g['cash'][$no] -= $real;
        if ($to !== null) {
            $g['cash'][$to] += $real;
        }
        if ($real < $sum) {
            $g['out'][] = $no;
            unset($g['jail'][$no]);
            $this->log($no, 'bust');
        }
    }

    /** Čo banka odkúpi najskôr: domy, potom mestá mimo celej farby, vždy najlacnejšie. */
    private function cheapest(int $no): ?int
    {
        $best = null;
        foreach (array_keys($this->g['own'], $no, true) as $i) {
            $homes = $this->g['homes'][$i] ?? 0;
            // Mesto z farby, na ktorej ešte stojí dom, sa predať nedá.
            $busy = !$homes && array_filter(self::group($i), fn($k) => !empty($this->g['homes'][$k]));
            $score = self::MAP[$i][2] + ($homes ? 0 : 1000) + ($this->full($i) ? 1000 : 0) + ($busy ? 5000 : 0) - $homes * 500;
            if ($best === null || $score < $best[0]) {
                $best = [$score, $i];
            }
        }
        return $best[1] ?? null;
    }

    // ------------------------------------------------------------------ stavanie a obchod

    /** @return int[] kde sa dá práve stavať: celá farba, rovnomerne a s dosť peniazmi */
    private function sites(int $no): array
    {
        $g = $this->g;
        return array_values(array_filter(array_keys($g['own'], $no, true), function ($i) use ($g, $no) {
            $n = $g['homes'][$i] ?? 0;
            return $this->full($i) && $n < self::HOUSES && $g['cash'][$no] >= self::build($i) && !array_filter(self::group($i), fn($k) => ($g['homes'][$k] ?? 0) < $n);
        }));
    }

    /** @return int[] cudzie mestá, o ktoré sa dá požiadať: na farbe nestoja domy */
    private function wares(int $no): array
    {
        $g = $this->g;
        return array_values(array_filter(array_keys($g['own']), fn($i) => $g['own'][$i] !== $no && !array_filter(self::group($i), fn($k) => !empty($g['homes'][$k]))));
    }

    private function home(int $no, int $i): void
    {
        $g = &$this->g;
        $g['cash'][$no] -= self::build($i);
        $g['homes'][$i] = ($g['homes'][$i] ?? 0) + 1;
        $this->log($no, 'home', ['i' => $i, 'n1' => $g['homes'][$i]]);
        $this->say($no, 'house', 12);
        $this->worth();
    }

    private function offer(int $no, int $i, int $sum): void
    {
        $g = &$this->g;
        $to = $g['own'][$i];
        $g['offered'] = true;
        $g['offer'] = ['from' => $no, 'to' => $to, 'i' => $i, 'sum' => $sum];
        $this->log($no, 'offer', ['to' => $to, 'i' => $i, 'sum' => $sum]);
        $this->turn($to, 20000, 0, 'offer', 'Dostali ste ponuku na kúpu mesta.');
    }

    private function answer(bool $yes): void
    {
        $g = &$this->g;
        ['from' => $from, 'to' => $to, 'i' => $i, 'sum' => $sum] = $g['offer'];
        $g['offer'] = null;
        if ($yes) {
            $g['cash'][$from] -= $sum;
            $g['cash'][$to] += $sum;
            $g['own'][$i] = $from;
        }
        $this->log($to, $yes ? 'deal' : 'refuse', ['to' => $from, 'i' => $i, 'sum' => $sum]);
        $this->worth();
        $this->go($from, 600, true);
    }

    // ------------------------------------------------------------------ hráč, čas a bot

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        $this->mine($no);
        $i = (int)($in['i'] ?? -1);
        $stage = $this->r['stage'];
        if ($stage === 'offer' && ($what === 'yes' || $what === 'no')) {
            $this->answer($what === 'yes');
        } elseif ($stage === 'buy' && $what === 'buy') {
            $this->buy($no);
        } elseif ($stage === 'buy' && $what === 'leave') {
            $this->done($no);
        } elseif ($stage === 'roll' && $what === 'roll') {
            $this->roll($no);
        } elseif ($stage === 'roll' && $what === 'bail' && isset($g['jail'][$no]) && $g['cash'][$no] >= self::BAIL) {
            $g['cash'][$no] -= self::BAIL;
            unset($g['jail'][$no]);
            $this->log($no, 'free');
            $this->roll($no);
        } elseif ($stage === 'roll' && $what === 'home') {
            if (!in_array($i, $this->sites($no), true)) {
                throw new GameError('Tu teraz stavať nemôžete.');
            }
            $this->home($no, $i);
            $this->turn($no, null, 0, 'roll');
        } elseif ($stage === 'roll' && $what === 'offer') {
            $sum = (int)($in['sum'] ?? 0);
            if ($g['offered'] || !in_array($i, $this->wares($no), true) || $sum < 10 || $sum > $g['cash'][$no]) {
                throw new GameError($g['offered'] ? 'V jednom ťahu sa dá dať iba jedna ponuka.' : 'Takúto ponuku dať nemôžete.');
            }
            $this->offer($no, $i, $sum);
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function buy(int $no): void
    {
        $g = &$this->g;
        $i = $g['pos'][$no];
        $g['cash'][$no] -= self::MAP[$i][2];
        $g['own'][$i] = $no;
        $this->log($no, 'buy', ['i' => $i, 'sum' => self::MAP[$i][2]]);
        $this->done($no);
    }

    /** Kto nestihne, hodí sa za neho kockami, mesto však nekúpi a ponuku neprijme. */
    private function skip(int $no): void
    {
        match ($this->r['stage']) {
            'offer' => $this->answer(false),
            'buy' => $this->done($no),
            default => $this->roll($no),
        };
    }

    /** Koľko má mesto pre hráča cenu: dvojnásobok, keď mu doplní farbu, a trojnásobok, keď by doplnilo farbu kupcovi. */
    private function value(int $i, int $seller, int $buyer): float
    {
        $g = $this->g;
        $mates = array_diff(self::group($i), [$i]);
        $has = fn(int $no) => $mates && !array_filter($mates, fn($k) => ($g['own'][$k] ?? 0) !== $no);
        return self::MAP[$i][2] * ($has($seller) ? 3.5 : ($has($buyer) ? 2 : 1.3));
    }

    private function bot(int $no, int $stars): void
    {
        $g = $this->g;
        $cash = $g['cash'][$no];
        $keep = [0, 0, 180, 120][$stars];
        if ($this->r['stage'] === 'offer') {
            $o = $g['offer'];
            $this->answer($o['sum'] >= $this->value($o['i'], $no, $o['from']) * [0, .8, 1, 1.05][$stars]);
            return;
        }
        if ($this->r['stage'] === 'buy') {
            $i = $g['pos'][$no];
            $mates = array_filter(self::group($i), fn($k) => ($g['own'][$k] ?? 0) !== 0);
            $cash - self::MAP[$i][2] >= ($mates ? 0 : $keep) ? $this->buy($no) : $this->done($no);
            return;
        }
        if (isset($g['jail'][$no]) && $cash > 400 && $g['round'] < $g['of'] / 2) {
            $this->move($no, 'bail', []);
            return;
        }
        $sites = $this->sites($no);
        if ($sites && $cash - self::build(end($sites)) >= $keep + 60) {
            $this->home($no, end($sites));
            $this->turn($no, null, 0, 'roll');
            return;
        }
        if ($stars > 1 && !$g['offered'] && random_int(0, 2) === 0) {
            foreach ($this->wares($no) as $i) {
                $mates = array_diff(self::group($i), [$i]);
                $sum = (int)(round(self::MAP[$i][2] * random_int(170, 220) / 1000) * 10);
                if ($mates && !array_filter($mates, fn($k) => ($g['own'][$k] ?? 0) !== $no) && $cash - $sum > $keep) {
                    $this->offer($no, $i, $sum);
                    return;
                }
            }
        }
        $this->roll($no);
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        $offer = $g['offer'];
        foreach (array_keys($g['own'], $no, true) as $i) {
            unset($g['own'][$i], $g['homes'][$i]);
        }
        unset($g['pos'][$no], $g['cash'][$no], $g['jail'][$no]);
        $g['out'] = array_values(array_diff($g['out'], [$no]));
        $g['first'] = $g['first'] === $no ? $next : $g['first'];
        $alive = $this->alive();
        if (count($alive) < 2) {
            $this->finish();
        } elseif ($offer && ($offer['from'] === $no || $offer['to'] === $no)) {
            $g['offer'] = null;
            $offer['from'] === $no ? $this->go(self::after($no, $alive)) : $this->go($offer['from'], 0, true);
        } elseif ($g['turn'] === $no) {
            $this->go(self::after($no, $alive));
        }
    }

    private function badge(int $no): array
    {
        $g = $this->g;
        return ['cash' => $g['cash'][$no], 'bust' => in_array($no, $g['out'], true), 'jailed' => isset($g['jail'][$no])];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $rent = [];
        foreach (array_keys($g['own']) as $i) {
            $rent[$i] = $this->rent($i);
        }
        return [
            'of' => $g['of'], 'pos' => (object)$g['pos'], 'own' => (object)$g['own'], 'homes' => (object)array_filter($g['homes']), 'rent' => (object)$rent, 'dice' => $g['dice'], 'path' => $g['path'],
            'card' => $g['card'], 'offer' => $g['offer'], 'map' => self::MAP,
        ];
    }

    private function legal(int $me): ?array
    {
        $g = $this->g;
        if ($g['turn'] !== $me) {
            return null;
        }
        $s = $this->r['stage'];
        if ($s === 'roll') {
            $sites = $this->sites($me);
            return ['do' => 'roll', 'cash' => $g['cash'][$me], 'jail' => isset($g['jail'][$me]) ? 3 - $g['jail'][$me] : 0, 'sites' => (object)array_combine($sites, array_map(self::build(...), $sites)), 'wares' => $g['offered'] ? [] : $this->wares($me)];
        }
        return ['do' => $s, 'i' => $s === 'buy' ? $g['pos'][$me] : $g['offer']['i'], 'cash' => $g['cash'][$me]];
    }
}
