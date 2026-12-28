<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Kvíz: otázka so štyrmi odpoveďami, za správnu sú body a za rýchlu ešte viac. */
final class Kviz
{
    use PartyGame;

    private const KIND = 'kviz';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 5;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Počet otázok', [5 => '5', 10 => '10', 15 => '15', 20 => '20'], 10]];
    public const TIMES = [10, 15, 20, 30];
    public const TIME = 15;
    public const TIME_LABEL = 'Čas na odpoveď';
    public const MAX_MISSED = 3;
    public const RIGHT = 5;
    public const FAST = 5;
    private const XP = 8;
    private const LOG = 30;
    private const LINES = ['fast' => ['To vie predsa každý. 😎', 'Ľahké!'], 'wrong' => ['Chyták!', 'Nabudúce.']];
    private const ABOUT = ['', 'Tipuje, ako mu napadne.', 'Vie asi polovicu odpovedí.', 'Číta encyklopédie.'];

    /** Stav v $g: of, used, ask, list (štyri možnosti), good (číslo správnej), start (kedy sa otázka ukázala), says [miesto => [možnosť, ms]], shown. */
    private function begin(array $nos): void
    {
        $this->g += ['of' => (int)$this->t['goal'], 'used' => []];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $this->latecomers();
        $all = Otazky::all();
        do {
            $i = random_int(0, count($all) - 1);
        } while (in_array($i, $g['used'], true));
        $g['used'][] = $i;
        [$ask, $list] = $all[$i];
        $right = $list[0];
        for ($k = 3; $k > 0; $k--) {
            $j = random_int(0, $k);
            [$list[$k], $list[$j]] = [$list[$j], $list[$k]];
        }
        $g = ['ask' => $ask, 'list' => $list, 'good' => array_search($right, $list, true), 'start' => $this->now, 'says' => [], 'shown' => null] + $g;
        $g['round']++;
        $this->phase('ask', $this->t['turn_time'] * 1000);
        foreach ($this->nos() as $no) {
            if ($this->seats[$no]['is_bot']) {
                $stars = Bot::style($this->seats[$no]['username'])['stars'];
                $knows = random_int(1, 100) <= [0, 38, 58, 78][$stars];
                $pick = $knows ? $g['good'] : (($g['good'] + random_int(1, 3)) % 4);
                $g['says'][$no] = [$pick, random_int(2200, (int)($g['span'] * [0, .9, .7, .5][$stars]))];
            }
        }
    }

    private function count(): void
    {
        if ($this->r['stage'] === 'ask' && !array_diff($this->awake(), array_keys($this->g['says']))) {
            $this->tock();
        }
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'ask') {
            foreach (array_diff($this->awake(), array_keys($g['says'])) as $no) {
                $this->mark($no);
            }
            $gain = array_fill_keys($this->nos(), 0);
            $fast = null;
            foreach ($g['says'] as $no => [$i, $ms]) {
                if ($i === $g['good'] && isset($gain[$no])) {
                    $gain[$no] = self::RIGHT + (int)ceil(self::FAST * max(0, 1 - $ms / $g['span']));
                    $g['pts'][$no] += $gain[$no];
                    $fast = $fast === null || $ms < $g['says'][$fast][1] ? $no : $fast;
                } elseif (isset($gain[$no])) {
                    $this->say($no, 'wrong', 6);
                }
            }
            if ($fast !== null) {
                $this->say($fast, 'fast', 15);
            }
            $g['shown'] = ['good' => $g['good'], 'says' => (object)array_map(fn($s) => $s[0], $g['says']), 'gain' => (object)$gain];
            $this->log(0, 'good', ['ask' => $g['ask'], 'text' => $g['list'][$g['good']]]);
            $this->phase('show', 5000);
        } elseif ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->deal();
        }
    }

    private function move(int $no, string $what, array $in): void
    {
        $i = (int)($in['i'] ?? -1);
        if ($what !== 'pick' || $this->r['stage'] !== 'ask' || $i < 0 || $i > 3) {
            throw new GameError('Na odpoveď je už neskoro.');
        }
        if (isset($this->g['says'][$no])) {
            throw new GameError('Odpoveď sa už zmeniť nedá.');
        }
        $this->g['says'][$no] = [$i, $this->now - $this->g['start']];
        $this->count();
    }

    private function swappable(int $no): bool
    {
        return !$this->r['stake'];
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r) {
            $this->count();
        }
    }

    private function left(int $no, int $next): void
    {
        unset($this->g['says'][$no]);
        $this->count();
    }

    private function badge(int $no): array
    {
        $s = $this->g['says'][$no] ?? null;
        return ['ready' => $this->r['stage'] === 'ask' && $s && (!$this->seats[$no]['is_bot'] || $this->now - $this->g['start'] >= $s[1])];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['of' => $g['of'], 'ask' => $g['ask'], 'list' => $g['list'], 'my' => $me === null ? null : $g['says'][$me][0] ?? null, 'shown' => $g['shown']];
    }

    private function legal(int $me): ?array
    {
        return $this->r['stage'] === 'ask' && !isset($this->g['says'][$me]) ? ['do' => 'pick'] : null;
    }
}
