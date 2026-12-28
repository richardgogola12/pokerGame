<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Doplň vetu: všetci dopĺňajú tú istú vetu a hlasujú o najvtipnejšej. */
final class Vety
{
    use PartyGame;

    private const KIND = 'vety';
    public const MIN_SEATS = 3;
    public const MAX_SEATS = 8;
    public const SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Počet viet', [3 => '3', 5 => '5', 8 => '8', 12 => '12'], 5]];
    public const TIMES = [45, 60, 90, 120];
    public const TIME = 60;
    public const TIME_LABEL = 'Čas na písanie';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const PICK = 35;
    private const XP = 10;
    private const LOG = 30;
    private const LINES = [];

    /** Stav v $g: of, used, text (veta), fills [miesto => doplnenie], list [[text, miesto]], votes [miesto => číslo], shown. */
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
        $all = Texty::sentences();
        $left = array_values(array_diff(array_keys($all), $g['used']));
        $i = $left[random_int(0, count($left) - 1)];
        $g['used'][] = $i;
        $g = ['text' => $all[$i], 'fills' => [], 'list' => [], 'votes' => [], 'shown' => null] + $g;
        $g['round']++;
        $this->phase('write', $this->t['turn_time'] * 1000, 'Doplňte vetu.');
        $this->flow();
    }

    /** Kto môže hlasovať: aspoň jedna veta nie je jeho. @return int[] */
    private function voters(): array
    {
        return array_values(array_filter($this->awake(), fn($no) => (bool)array_filter($this->g['list'], fn($x) => $x[1] !== $no)));
    }

    private function flow(): void
    {
        $s = $this->r['stage'];
        if (($s === 'write' && !array_diff($this->awake(), array_keys($this->g['fills']))) || ($s === 'pick' && !array_diff($this->voters(), array_keys($this->g['votes'])))) {
            $this->tock();
        }
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'write') {
            foreach (array_diff($this->awake(), array_keys($g['fills'])) as $no) {
                $this->mark($no);
            }
            $list = [];
            foreach ($g['fills'] as $no => $text) {
                array_splice($list, random_int(0, count($list)), 0, [[$text, $no]]);
            }
            $g['list'] = $list;
            if (count($list) < 2) {
                $this->reveal();
                return;
            }
            $this->phase('pick', self::PICK * 1000, 'Hlasujte za najvtipnejšiu vetu.');
        } elseif ($this->r['stage'] === 'pick') {
            foreach (array_diff($this->voters(), array_keys($g['votes'])) as $no) {
                $this->mark($no);
            }
            $this->reveal();
        } elseif ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->deal();
        }
    }

    private function reveal(): void
    {
        $g = &$this->g;
        $votes = array_fill(0, max(1, count($g['list'])), 0);
        foreach ($g['votes'] as $i) {
            $votes[$i]++;
        }
        $gain = array_fill_keys($this->nos(), 0);
        $top = max($votes);
        $best = $top ? array_keys($votes, $top, true) : [];
        foreach ($g['list'] as $i => [$text, $no]) {
            if (isset($gain[$no])) {
                // Hlas je bod, jediný víťaz kola má bod navyše.
                $gain[$no] = $votes[$i] + ($best === [$i] ? 1 : 0);
                $g['pts'][$no] += $gain[$no];
            }
        }
        if (count($best) === 1) {
            $this->log($g['list'][$best[0]][1], 'best', ['text' => str_replace('___', $g['list'][$best[0]][0], $g['text'])]);
        }
        $g['shown'] = ['list' => array_map(fn($x, $n) => ['text' => $x[0], 'by' => $x[1], 'votes' => $n], $g['list'], array_slice($votes, 0, count($g['list']))), 'gain' => (object)$gain];
        $this->phase('show', 6000 + 1500 * count($g['list']));
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($what === 'write' && $this->r['stage'] === 'write') {
            $g['fills'][$no] = rtrim(self::text($in, 'text', 80), '.');
        } elseif ($what === 'pick' && $this->r['stage'] === 'pick') {
            $i = (int)($in['i'] ?? -1);
            if (!isset($g['list'][$i]) || $g['list'][$i][1] === $no) {
                throw new GameError('Za vlastnú vetu hlasovať nemôžete.');
            }
            $g['votes'][$no] = $i;
        } else {
            throw new GameError('Na toto je už neskoro.');
        }
        $this->flow();
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r) {
            $this->flow();
        }
    }

    private function left(int $no, int $next): void
    {
        unset($this->g['votes'][$no]);
        if (count($this->nos()) < 3 && $this->r['stage'] === 'write') {
            $this->over($this->best());
            return;
        }
        if ($this->r['stage'] === 'write') {
            unset($this->g['fills'][$no]);
        }
        $this->flow();
    }

    private function badge(int $no): array
    {
        return ['ready' => isset($this->g[$this->r['stage'] === 'write' ? 'fills' : 'votes'][$no]) && $this->r['stage'] !== 'show'];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return [
            'text' => $g['text'], 'of' => $g['of'], 'my' => $me === null ? null : $g['fills'][$me] ?? null, 'vote' => $me === null ? null : $g['votes'][$me] ?? null, 'shown' => $g['shown'],
            'list' => $this->r['stage'] === 'pick' ? array_map(fn($x) => ['text' => $x[0], 'mine' => $x[1] === $me], $g['list']) : null,
        ];
    }

    private function legal(int $me): ?array
    {
        $s = $this->r['stage'];
        return $s === 'write' || ($s === 'pick' && in_array($me, $this->voters(), true)) ? ['do' => $s] : null;
    }
}
