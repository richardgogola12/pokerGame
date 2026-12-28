<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Klamár: k čudnému slovu si každý vymyslí falošný význam a potom všetci hádajú, ktorý je pravý. */
final class Klamar
{
    use PartyGame;

    private const KIND = 'klamar';
    public const MIN_SEATS = 3;
    public const MAX_SEATS = 8;
    public const SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Počet slov', [3 => '3', 5 => '5', 8 => '8'], 5]];
    public const TIMES = [60, 90, 120];
    public const TIME = 90;
    public const TIME_LABEL = 'Čas na vymýšľanie';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const PICK = 40;
    public const TRUTH = 2;
    private const XP = 10;
    private const LOG = 30;
    private const LINES = [];

    /** Stav v $g: of, used, word, truth, fakes [miesto => text], list [[text, autori]] (prázdni autori = pravda), votes [miesto => číslo možnosti], shown. */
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
        $all = Texty::words();
        $left = array_values(array_diff(array_keys($all), $g['used']));
        $word = $left[random_int(0, count($left) - 1)];
        $g['used'][] = $word;
        $g = ['word' => $word, 'truth' => $all[$word], 'fakes' => [], 'list' => [], 'votes' => [], 'shown' => null] + $g;
        $g['round']++;
        $this->phase('write', $this->t['turn_time'] * 1000, 'Vymyslite falošný význam slova.');
        $this->flow();
    }

    /** Keď sú hotoví všetci, na ktorých sa čaká, ide sa ďalej hneď. */
    private function flow(): void
    {
        $s = $this->r['stage'];
        if (($s === 'write' && !array_diff($this->awake(), array_keys($this->g['fakes']))) || ($s === 'pick' && !array_diff($this->awake(), array_keys($this->g['votes'])))) {
            $this->tock();
        }
    }

    private static function same(string $a, string $b): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z0-9]/', '', Words::plain($s));
        similar_text($f($a), $f($b), $percent);
        return $percent > 82;
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'write') {
            foreach (array_diff($this->awake(), array_keys($g['fakes'])) as $no) {
                $this->mark($no);
            }
            $list = [[$g['truth'], []]];
            foreach ($g['fakes'] as $no => $text) {
                foreach ($list as $i => [$t, $by]) {
                    if ($by && self::same($t, $text)) {
                        $list[$i][1][] = $no;
                        continue 2;
                    }
                }
                $list[] = [$text, [$no]];
            }
            for ($i = count($list) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
            }
            $g['list'] = $list;
            if (count($list) < 2) {
                // Nikto nič nevymyslel.
                $this->reveal();
                return;
            }
            $this->phase('pick', self::PICK * 1000, 'Uhádnite pravý význam.');
        } elseif ($this->r['stage'] === 'pick') {
            foreach (array_diff($this->awake(), array_keys($g['votes'])) as $no) {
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
        $gain = array_fill_keys($this->nos(), 0);
        foreach ($g['votes'] as $no => $i) {
            $by = $g['list'][$i][1];
            if (!$by) {
                $gain[$no] = ($gain[$no] ?? 0) + self::TRUTH;
            }
            foreach ($by as $o) {
                if (isset($gain[$o])) {
                    $gain[$o]++;
                }
            }
        }
        foreach ($gain as $no => $p) {
            $g['pts'][$no] += $p;
        }
        $g['shown'] = ['list' => array_map(fn($x) => ['text' => $x[0], 'by' => $x[1]], $g['list']), 'votes' => (object)$g['votes'], 'gain' => (object)$gain];
        $this->log(0, 'show', ['word' => $g['word'], 'truth' => $g['truth']]);
        $this->phase('show', 7000 + 1500 * count($g['list']));
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($what === 'write' && $this->r['stage'] === 'write') {
            $text = rtrim(self::text($in, 'text', 90), '.');
            if (mb_strlen($text) < 3) {
                throw new GameError('Napíšte aspoň tri písmená.');
            }
            if (self::same($text, $g['truth'])) {
                throw new GameError('To je takmer presne pravda! Vymyslite niečo falošné.');
            }
            // Veľké začiatočné písmeno by autora prezradilo.
            $g['fakes'][$no] = mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        } elseif ($what === 'pick' && $this->r['stage'] === 'pick') {
            $i = (int)($in['i'] ?? -1);
            if (!isset($g['list'][$i]) || in_array($no, $g['list'][$i][1], true)) {
                throw new GameError('Vlastný význam vybrať nemôžete.');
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
            unset($this->g['fakes'][$no]);
        }
        $this->flow();
    }

    private function badge(int $no): array
    {
        return ['ready' => isset($this->g[$this->r['stage'] === 'write' ? 'fakes' : 'votes'][$no]) && $this->r['stage'] !== 'show'];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return [
            'word' => $g['word'], 'of' => $g['of'], 'my' => $me === null ? null : $g['fakes'][$me] ?? null, 'vote' => $me === null ? null : $g['votes'][$me] ?? null, 'shown' => $g['shown'],
            'list' => $this->r['stage'] === 'pick' ? array_map(fn($x) => ['text' => $x[0], 'mine' => $me !== null && in_array($me, $x[1], true)], $g['list']) : null, 'truth' => $g['shown'] ? $g['truth'] : null,
        ];
    }

    private function legal(int $me): ?array
    {
        return in_array($this->r['stage'], ['write', 'pick'], true) ? ['do' => $this->r['stage']] : null;
    }
}
