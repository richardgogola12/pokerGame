<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Dve pravdy a lož: každý o sebe napíše tri veci, jedna je vymyslená, a ostatní hľadajú ktorá. */
final class Pravdy
{
    use PartyGame;

    private const KIND = 'pravdy';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 5;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Počet kôl', [1 => '1', 2 => '2', 3 => '3'], 1]];
    public const TIMES = [90, 120, 180, 240];
    public const TIME = 180;
    public const TIME_LABEL = 'Čas na písanie';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const PICK = 40;
    private const XP = 10;
    private const LOG = 40;
    private const LINES = [];

    /** Stav v $g: of, sets [miesto => [tri vety v pomiešanom poradí, číslo lži]], queue (kto ešte príde na rad), who, votes [miesto => číslo vety], shown. */
    private function begin(array $nos): void
    {
        $this->g += ['of' => (int)$this->t['goal']];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $this->latecomers();
        $g = ['sets' => [], 'queue' => [], 'who' => null, 'votes' => [], 'shown' => null] + $g;
        $g['round']++;
        $this->phase('write', $this->t['turn_time'] * 1000, 'Napíšte o sebe dve pravdy a jednu lož.');
        $this->flow();
    }

    /** @return int[] kto háda o práve odhalenom hráčovi */
    private function voters(): array
    {
        return array_values(array_diff($this->awake(), [$this->g['who']]));
    }

    private function flow(): void
    {
        $s = $this->r['stage'];
        if (($s === 'write' && !array_diff($this->awake(), array_keys($this->g['sets']))) || ($s === 'pick' && !array_diff($this->voters(), array_keys($this->g['votes'])))) {
            $this->tock();
        }
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'write') {
            foreach (array_diff($this->awake(), array_keys($g['sets'])) as $no) {
                $this->mark($no);
            }
            $g['queue'] = array_keys($g['sets']);
            shuffle($g['queue']);
            $this->onward();
        } elseif ($this->r['stage'] === 'pick') {
            foreach (array_diff($this->voters(), array_keys($g['votes'])) as $no) {
                $this->mark($no);
            }
            $this->reveal();
        } else {
            $this->onward();
        }
    }

    private function onward(): void
    {
        $g = &$this->g;
        $g['votes'] = [];
        $g['shown'] = null;
        $who = array_shift($g['queue']);
        if ($who !== null) {
            $g['who'] = $who;
            $this->phase('pick', self::PICK * 1000);
            foreach ($this->voters() as $no) {
                $this->notify($no, 'turn', "Čo o sebe {$this->seats[$who]['username']} vymýšľa? Hlasujte.");
            }
            $this->flow();
        } elseif ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->deal();
        }
    }

    private function reveal(): void
    {
        $g = &$this->g;
        [$texts, $lie] = $g['sets'][$g['who']];
        $gain = array_fill_keys($this->nos(), 0);
        foreach ($g['votes'] as $no => $i) {
            $gain[$i === $lie ? $no : $g['who']]++;
        }
        foreach ($gain as $no => $p) {
            $g['pts'][$no] += $p;
        }
        $g['shown'] = ['lie' => $lie, 'votes' => (object)$g['votes'], 'gain' => (object)$gain];
        $this->log($g['who'], 'lie', ['text' => $texts[$lie]]);
        $this->phase('show', 9000);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($what === 'write' && $this->r['stage'] === 'write') {
            $lie = (int)($in['lie'] ?? -1);
            $set = array_map(fn($k) => self::text($in, $k, 90), ['a', 'b', 'c']);
            if ($lie < 0 || $lie > 2) {
                throw new GameError('Označte, ktorá veta je lož.');
            }
            if (count(array_unique(array_map(mb_strtolower(...), $set))) < 3) {
                throw new GameError('Napíšte tri rôzne vety.');
            }
            $order = [0, 1, 2];
            shuffle($order);
            $g['sets'][$no] = [array_map(fn($i) => $set[$i], $order), (int)array_search($lie, $order, true)];
        } elseif ($what === 'pick' && $this->r['stage'] === 'pick' && $no !== $g['who']) {
            $i = (int)($in['i'] ?? -1);
            if ($i < 0 || $i > 2) {
                throw new GameError('Vyberte jednu z troch viet.');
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
        $g = &$this->g;
        unset($g['votes'][$no], $g['sets'][$no]);
        $g['queue'] = array_values(array_diff($g['queue'], [$no]));
        if ($g['who'] === $no && in_array($this->r['stage'], ['pick', 'show'], true)) {
            $this->onward();
        } else {
            $this->flow();
        }
    }

    private function badge(int $no): array
    {
        return ['ready' => ($this->r['stage'] === 'write' && isset($this->g['sets'][$no])) || ($this->r['stage'] === 'pick' && isset($this->g['votes'][$no])), 'who' => $this->g['who'] === $no];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $on = in_array($this->r['stage'], ['pick', 'show', 'done'], true) && isset($g['sets'][$g['who']]);
        return [
            'of' => $g['of'], 'wrote' => $me !== null && isset($g['sets'][$me]), 'who' => $on ? $g['who'] : null, 'texts' => $on ? $g['sets'][$g['who']][0] : null, 'vote' => $me === null ? null : $g['votes'][$me] ?? null,
            'rest' => count($g['queue']), 'shown' => $g['shown'],
        ];
    }

    private function legal(int $me): ?array
    {
        $s = $this->r['stage'];
        return ($s === 'write' && !isset($this->g['sets'][$me])) || ($s === 'pick' && $me !== $this->g['who']) ? ['do' => $s] : null;
    }
}
