<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Piškvorky na ploche 15 × 15 pre dvoch až štyroch hráčov, vyhráva päť v rade. */
final class Piskvorky
{
    use PartyGame;

    private const KIND = 'piskvorky';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 4;
    public const SEATS = 2;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Na výhru treba', ['päť v rade', 'štyri v rade, rýchlejšia hra pre viacerých'], 0], 'goal' => ['Hrá sa na', [1 => 'jednu výhru', 2 => '2 výhry', 3 => '3 výhry'], 2]];
    public const TIMES = [15, 20, 30, 60];
    public const TIME = 30;
    public const MAX_MISSED = 2;
    public const N = 15;
    private const XP = 8;
    private const LOG = 30;
    private const LINES = ['win' => ['Päť! 😎', 'Videli ste to prichádzať?'], 'block' => ['Tadiaľto nie.', 'Kdeže. 😎']];
    private const ABOUT = ['', 'Kreslí, kam ho napadne.', 'Vidí štvorice aj otvorené trojice.', 'Stavia dve hrozby naraz.'];

    /** Stav v $g: cells (reťazec políčok, 0 = prázdne, inak miesto hráča), len (koľko v rade), target, last, line (víťazný rad), first. */
    private function begin(array $nos): void
    {
        $this->g += ['len' => $this->t['mode'] ? 4 : 5, 'target' => (int)$this->t['goal'], 'full' => 0, 'first' => $nos[array_rand($nos)]];
        $this->g['round'] = 0;
        $this->clear();
    }

    private function clear(): void
    {
        $g = &$this->g;
        $g = ['cells' => str_repeat('0', self::N ** 2), 'last' => null, 'line' => [], 'turn' => null] + $g;
        $g['round']++;
        if (!isset($g['players'][$g['first']])) {
            $g['first'] = $this->nos()[0];
        }
        $this->turn($g['first'], null, 600);
    }

    /** Políčka radu, ktorý práve vznikol, inak prázdne pole. */
    private static function row(string $cells, int $i, int $len): array
    {
        $n = self::N;
        $x = $i % $n;
        $y = intdiv($i, $n);
        foreach ([[1, 0], [0, 1], [1, 1], [1, -1]] as [$dx, $dy]) {
            $line = [$i];
            foreach ([1, -1] as $s) {
                for ($k = 1; ; $k++) {
                    $a = $x + $dx * $k * $s;
                    $b = $y + $dy * $k * $s;
                    if ($a < 0 || $b < 0 || $a >= $n || $b >= $n || $cells[$b * $n + $a] !== $cells[$i]) {
                        break;
                    }
                    $line[] = $b * $n + $a;
                }
            }
            if (count($line) >= $len) {
                return $line;
            }
        }
        return [];
    }

    private function put(int $no, int $i): void
    {
        $g = &$this->g;
        $g['cells'][$i] = (string)$no;
        $g['last'] = $i;
        $g['line'] = self::row($g['cells'], $i, $g['len']);
        $this->log($no, 'put', ['i' => $i]);
        if ($g['line']) {
            $g['pts'][$no]++;
            $this->say($no, 'win', 50);
            if ($g['pts'][$no] >= $g['target']) {
                $this->over([$no], array_map(fn($p) => "Vyhraté partie: $p", $g['pts']));
                return;
            }
            $this->log($no, 'line');
            $this->phase('show', 4500);
        } elseif (!str_contains($g['cells'], '0')) {
            $this->log(0, 'full');
            // Druhá plná plocha hru ukončí, rozhodnú vyhrané partie.
            if (++$g['full'] > 1) {
                $this->over($this->best(), array_map(fn($p) => "Vyhraté partie: $p", $g['pts']));
                return;
            }
            $this->phase('show', 3500);
        } else {
            $this->turn(self::after($no, $this->nos()));
        }
    }

    private function tock(): void
    {
        $this->g['first'] = self::after($this->g['first'], $this->nos());
        $this->clear();
    }

    private function skip(int $no): void
    {
        $this->log($no, 'time');
        $this->turn(self::after($no, $this->nos()));
    }

    private function bot(int $no, int $stars): void
    {
        $g = $this->g;
        $n = self::N;
        $cells = $g['cells'];
        if (trim($cells, '0') === '') {
            $this->put($no, intdiv($n * $n, 2));
            return;
        }
        $best = [-1.0, 0];
        // Vo viacerých sa nebráni každý všetkým, inak by sa plocha vždy iba zaplnila.
        $care = [];
        foreach ($this->nos() as $who) {
            $care[$who] = $who === $no ? 1.15 : (count($g['players']) < 3 ? 1.0 : ($who === self::after($no, $this->nos()) ? .8 : random_int(5, 60) / 100));
        }
        foreach (str_split($cells) as $i => $c) {
            if ($c !== '0' || !$this->near($cells, $i)) {
                continue;
            }
            $v = 0.0;
            foreach ($this->nos() as $who) {
                $v += $this->threat($cells, $i, (string)$who, $g['len']) * $care[$who];
            }
            $v *= 1 + random_int(0, [0, 90, 22, 4][$stars]) / 100;
            if ($v > $best[0]) {
                $best = [$v, $i];
            }
        }
        if ($best[0] > 5000 && $stars > 1) {
            $this->say($no, 'block', 6);
        }
        $this->put($no, $best[1]);
    }

    private function near(string $cells, int $i): bool
    {
        $n = self::N;
        for ($y = max(0, intdiv($i, $n) - 2); $y <= min($n - 1, intdiv($i, $n) + 2); $y++) {
            if (trim(substr($cells, $y * $n + max(0, $i % $n - 2), min($n - 1, $i % $n + 2) - max(0, $i % $n - 2) + 1), '0') !== '') {
                return true;
            }
        }
        return false;
    }

    /** Akú hrozbu by mal hráč, keby zahral na políčko. */
    private function threat(string $cells, int $i, string $who, int $len): float
    {
        $n = self::N;
        $sum = 0.0;
        $strong = 0;
        foreach ([[1, 0], [0, 1], [1, 1], [1, -1]] as [$dx, $dy]) {
            $run = 1;
            $open = 0;
            $gap = 0;
            foreach ([1, -1] as $s) {
                $x = $i % $n;
                $y = intdiv($i, $n);
                $hole = false;
                for ($k = 1; $k < $len + 1; $k++) {
                    $a = $x + $dx * $k * $s;
                    $b = $y + $dy * $k * $s;
                    if ($a < 0 || $b < 0 || $a >= $n || $b >= $n) {
                        break;
                    }
                    $c = $cells[$b * $n + $a];
                    if ($c === $who) {
                        $hole ? $gap++ : $run++;
                    } elseif ($c === '0' && !$hole) {
                        $hole = true;
                        $open++;
                    } else {
                        break;
                    }
                }
            }
            $size = min($len, $run + ($gap ? min($gap, 1) * .8 : 0));
            $v = match (true) {
                $run >= $len => 100000,
                $run === $len - 1 && $open === 2 => 12000,
                $run === $len - 1 && $open === 1, $run + $gap >= $len - 1 && $open => 2600,
                $run === $len - 2 && $open === 2 => 1900,
                default => $open ? 6 ** $size * $open : 0,
            };
            $strong += $v >= 1900 ? 1 : 0;
            $sum += $v;
        }
        return $sum + ($strong > 1 ? 6000 : 0);
    }

    private function move(int $no, string $what, array $in): void
    {
        $this->mine($no);
        $i = (int)($in['i'] ?? -1);
        if ($what !== 'put' || $i < 0 || $i >= self::N ** 2 || $this->g['cells'][$i] !== '0') {
            throw new GameError('Sem sa zahrať nedá.');
        }
        $this->put($no, $i);
    }

    private function left(int $no, int $next): void
    {
        if ($this->g['turn'] === $no) {
            $this->turn($next);
        }
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['n' => self::N, 'cells' => $g['cells'], 'last' => $g['last'], 'line' => $g['line'], 'len' => $g['len'], 'target' => $g['target']];
    }

    private function legal(int $me): ?array
    {
        return $this->g['turn'] === $me ? ['do' => 'put'] : null;
    }
}
