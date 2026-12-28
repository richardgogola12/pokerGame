<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Prezident: kto sa prvý zbaví kariet, je prezident, posledný je otrok a pred ďalším kolom mu odovzdá najlepšie karty. */
final class Prezident
{
    use PartyGame;

    private const KIND = 'prezident';
    public const MIN_SEATS = 3;
    public const MAX_SEATS = 7;
    public const SEATS = 5;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Počet kôl', [1 => '1, bez výmeny kariet', 3 => '3', 5 => '5', 10 => '10'], 3]];
    public const TIMES = [15, 20, 30, 60];
    public const TIME = 30;
    public const MAX_MISSED = 2;
    private const XP = 10;
    private const LOG = 50;
    /** Od najnižšej po najvyššiu, dvojka je najviac. */
    public const RANKS = '3456789TJQKA2';
    private const LINES = ['top' => ['Kloňte sa. 👑', 'Zvyknite si.', '😎'], 'low' => ['Zasa ja…', '😡', 'To sa ešte ukáže.']];
    private const ABOUT = ['', 'Vyloží, čo má, a nerozmýšľa.', 'Zbavuje sa najprv nízkych kariet.', 'Dvojky a esá si drží na koniec.'];

    /**
     * Stav v $g: hands [miesto => karty], pile (null alebo {n, rank, by, cards}), out (kto v tomto štichu pasoval), order (kto už nemá karty, podľa poradia),
     * roles [miesto => poradie z minulého kola], swaps [[komu treba vrátiť, kto vracia, koľko]], of, shown.
     */
    private function begin(array $nos): void
    {
        $this->g += ['of' => (int)$this->t['goal'], 'roles' => []];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        if ($this->latecomers()) {
            $g['roles'] = []; // s novým hráčom sa poradie začína odznova
        }
        $deck = str_split(Cards::toString(Cards::shuffled()), 2);
        $nos = $this->nos();
        $hands = array_fill_keys($nos, []);
        // Karty navyše dostanú tí, ktorí minule skončili najlepšie.
        $deal = $g['roles'] ? array_keys($g['roles']) : $nos;
        foreach ($deck as $i => $c) {
            $hands[$deal[$i % count($deal)]][] = $c;
        }
        $g = ['hands' => array_map(self::sort(...), $hands), 'pile' => null, 'out' => [], 'order' => [], 'swaps' => [], 'gave' => null, 'shown' => null] + $g;
        $g['round']++;
        $g['turn'] = null;
        $this->log(0, 'deal', ['round' => $g['round']]);
        if ($g['roles']) {
            $by = array_keys($g['roles']);
            $n = count($by);
            $this->tribute($by[$n - 1], $by[0], 2);
            if ($n > 3) {
                $this->tribute($by[$n - 2], $by[1], 1);
            }
            $this->swap();
            return;
        }
        // V prvom kole začína ten, kto má trojku krížovú.
        foreach ($g['hands'] as $no => $h) {
            if (in_array('3c', $h, true)) {
                $this->turn($no, null, 1200);
            }
        }
    }

    private static function rank(string $card): int
    {
        return (int)strpos(self::RANKS, $card[0]);
    }

    private static function sort(array $cards): array
    {
        usort($cards, fn($a, $b) => [self::rank($a), $a] <=> [self::rank($b), $b]);
        return $cards;
    }

    /** Horší hráč odovzdá najlepšie karty lepšiemu, ten mu potom vráti karty podľa svojho výberu. */
    private function tribute(int $from, int $to, int $n): void
    {
        $g = &$this->g;
        $best = array_splice($g['hands'][$from], -$n);
        $g['hands'][$to] = self::sort([...$g['hands'][$to], ...$best]);
        $g['swaps'][] = [$from, $to, $n, $best];
    }

    private function swap(): void
    {
        $g = &$this->g;
        if ($g['swaps']) {
            $this->turn($g['swaps'][0][1], null, 1200, 'swap', 'Vyberte karty, ktoré vrátite.');
            return;
        }
        $this->turn(array_key_first($g['roles']), null, 800);
    }

    private function giveCards(int $no, array $cards): void
    {
        $g = &$this->g;
        [$to, , $n] = array_shift($g['swaps']);
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], $cards));
        $g['hands'][$to] = self::sort([...$g['hands'][$to], ...$cards]);
        $this->log($no, 'swap', ['to' => $to, 'x' => $n]);
        $this->swap();
    }

    /** @return array<int,string[]> karty hráča podľa hodnoty */
    private function groups(int $no): array
    {
        $out = [];
        foreach ($this->g['hands'][$no] as $c) {
            $out[self::rank($c)][] = $c;
        }
        return $out;
    }

    private function lay(int $no, array $cards): void
    {
        $g = &$this->g;
        $rank = self::rank($cards[0]);
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], $cards));
        $g['pile'] = ['n' => count($cards), 'rank' => $rank, 'by' => $no, 'cards' => $cards];
        $this->log($no, 'lay', ['cards' => $cards]);
        if (!$g['hands'][$no]) {
            $g['order'][] = $no;
            $this->log($no, 'out', ['place' => count($g['order'])]);
            if (count($g['order']) === 1) {
                $this->say($no, 'top', 60);
            }
            $rest = $this->alive();
            if (count($rest) === 1) {
                $g['order'][] = $rest[0];
                $this->say($rest[0], 'low', 60);
                $this->closeRound();
                return;
            }
        }
        $this->onward($no, $rank === 12);
    }

    /** @return int[] kto má ešte karty */
    private function alive(): array
    {
        return array_keys(array_filter($this->g['hands']));
    }

    /** Ďalší hráč, ktorý nepasoval. Keď taký nie je, štich sa skončil a vynáša ten, kto dal posledné karty. */
    private function onward(int $no, bool $end = false): void
    {
        $g = &$this->g;
        $by = $g['pile']['by'] ?? $no;
        $wait = array_values(array_diff($this->alive(), $g['out'], [$by]));
        if ($end || !$wait) {
            $g['pile'] = $g['pile'] ? $g['pile'] + ['old' => true] : null;
            $g['out'] = [];
            $this->log($by, 'trick');
            $this->turn($g['hands'][$by] ?? [] ? $by : self::after($by, $this->alive()), null, 900);
            return;
        }
        $this->turn(self::after($no, $wait));
    }

    private function closeRound(): void
    {
        $g = &$this->g;
        $n = count($g['order']);
        $gain = [];
        foreach ($g['order'] as $i => $no) {
            $gain[$no] = $n - 1 - $i;
            $g['pts'][$no] += $n - 1 - $i;
        }
        $g['roles'] = array_flip($g['order']);
        $g['shown'] = ['order' => $g['order'], 'gain' => $gain];
        if ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->phase('show', 8000);
        }
    }

    private function tock(): void
    {
        $this->deal();
    }

    private function skip(int $no): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'swap') {
            $this->giveCards($no, array_slice($g['hands'][$no], 0, $g['swaps'][0][2]));
        } elseif (!$g['pile'] || !empty($g['pile']['old'])) {
            $this->lay($no, $this->groupsOf($no)[0]);
        } else {
            $this->pass($no);
        }
    }

    /** @return string[][] skupiny rovnakých kariet od najnižšej */
    private function groupsOf(int $no): array
    {
        $x = $this->groups($no);
        ksort($x);
        return array_values($x);
    }

    private function pass(int $no): void
    {
        $this->g['out'][] = $no;
        $this->log($no, 'pass');
        $this->onward($no);
    }

    private function bot(int $no, int $stars): void
    {
        $g = $this->g;
        if ($this->r['stage'] === 'swap' || !$g['pile'] || !empty($g['pile']['old'])) {
            $this->skip($no);
            return;
        }
        $left = count($g['hands'][$no]);
        foreach ($this->groupsOf($no) as $cards) {
            $rank = self::rank($cards[0]);
            if ($rank <= $g['pile']['rank'] || count($cards) < $g['pile']['n']) {
                continue;
            }
            // Dobrý bot netrhá väčšie skupiny a vysoké karty drží, kým má veľa kariet.
            $split = count($cards) > $g['pile']['n'];
            if ($stars > 1 && (($split && random_int(1, 100) <= 25 * $stars) || ($rank > 10 && $left > 5 && random_int(1, 100) <= 28 * $stars))) {
                continue;
            }
            $this->lay($no, array_slice($cards, 0, $g['pile']['n']));
            return;
        }
        $this->pass($no);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = $this->g;
        $this->mine($no);
        $cards = array_values(array_unique(array_filter(explode(',', is_string($in['cards'] ?? null) ? $in['cards'] : ''))));
        if ($cards && array_diff($cards, $g['hands'][$no])) {
            throw new GameError('Tieto karty nemáte.');
        }
        if ($this->r['stage'] === 'swap') {
            if ($what !== 'swap' || count($cards) !== $g['swaps'][0][2]) {
                throw new GameError('Počet kariet na vrátenie: ' . $g['swaps'][0][2] . '.');
            }
            $this->giveCards($no, $cards);
            return;
        }
        $pile = $g['pile'] && empty($g['pile']['old']) ? $g['pile'] : null;
        if ($what === 'pass') {
            if (!$pile) {
                throw new GameError('Vynášate, musíte niečo vyložiť.');
            }
            $this->pass($no);
        } elseif ($what === 'lay') {
            if (!$cards || count(array_unique(array_map(self::rank(...), $cards))) !== 1) {
                throw new GameError('Vyberte karty rovnakej hodnoty.');
            }
            if ($pile && count($cards) !== $pile['n']) {
                throw new GameError('Treba vyložiť rovnaký počet kariet: ' . $pile['n'] . '.');
            }
            if ($pile && self::rank($cards[0]) <= $pile['rank']) {
                throw new GameError('Treba vyššie karty.');
            }
            $this->lay($no, $cards);
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        $was = $g['turn'];
        unset($g['hands'][$no], $g['roles'][$no]);
        $g['out'] = array_values(array_diff($g['out'], [$no]));
        $g['order'] = array_values(array_diff($g['order'], [$no]));
        $stage = $this->r['stage'];
        if ($stage === 'swap') {
            $g['swaps'] = array_values(array_filter($g['swaps'], fn($s) => $s[0] !== $no && $s[1] !== $no));
            if ($was === $no) {
                $this->swap();
            }
            return;
        }
        if ($stage !== 'play') {
            return;
        }
        $alive = $this->alive();
        if (count($alive) < 2) {
            array_push($g['order'], ...$alive);
            $this->closeRound();
            return;
        }
        if (($g['pile']['by'] ?? 0) === $no) {
            $g['pile']['old'] = true;
            $g['out'] = [];
        }
        if ($was === $no) {
            $wait = array_values(array_diff($alive, $g['out'], [$g['pile']['by'] ?? 0]));
            $wait && empty($g['pile']['old']) ? $this->turn(self::after($no, $wait)) : $this->onward($no, true);
        }
    }

    private function badge(int $no): array
    {
        $g = $this->g;
        $place = array_search($no, $g['order'], true);
        return ['cards' => count($g['hands'][$no] ?? []), 'pass' => in_array($no, $g['out'], true), 'place' => $place === false ? null : $place + 1, 'role' => $g['roles'][$no] ?? null];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $swap = $this->r['stage'] === 'swap' ? $g['swaps'][0] : null;
        return ['pile' => $g['pile'], 'mine' => $me === null ? [] : $g['hands'][$me], 'of' => $g['of'], 'ranked' => count($g['roles']), 'shown' => $g['shown'],
            'swap' => $swap ? ['from' => $swap[0], 'to' => $swap[1], 'n' => $swap[2], 'got' => $me === $swap[1] ? $swap[3] : []] : null];
    }

    private function legal(int $me): ?array
    {
        $g = $this->g;
        if ($g['turn'] !== $me) {
            return null;
        }
        $lead = !$g['pile'] || !empty($g['pile']['old']);
        return ['do' => $this->r['stage'] === 'swap' ? 'swap' : 'lay', 'lead' => $lead, 'n' => $this->r['stage'] === 'swap' ? $g['swaps'][0][2] : ($lead ? 0 : $g['pile']['n']), 'over' => $lead ? -1 : $g['pile']['rank']];
    }
}
