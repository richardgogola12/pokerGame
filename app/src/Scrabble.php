<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Písmenká: zo siedmich písmen sa na spoločnej ploche skladajú slovenské slová ako v krížovke. Hrá sa bez dĺžňov a mäkčeňov. */
final class Scrabble
{
    use PartyGame;

    private const KIND = 'scrabble';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 4;
    public const SEATS = 2;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Dĺžka hry', [1 => 'krátka, 60 písmen', 2 => 'celá, 100 písmen'], 2]];
    public const TIMES = [60, 90, 120, 180];
    public const TIME = 120;
    public const MAX_MISSED = 2;
    public const N = 15;
    public const RACK = 7;
    public const ALL = 50;                 // odmena za všetkých sedem písmen naraz
    private const XP = 16;
    private const LOG = 40;
    /** Písmeno: počet v hre a hodnota. Prázdne políčko (?) zastúpi čokoľvek. */
    public const TILES = [
        'A' => [10, 1], 'O' => [9, 1], 'E' => [8, 1], 'I' => [7, 1], 'N' => [5, 1], 'R' => [5, 1], 'S' => [5, 1], 'T' => [5, 1], 'V' => [4, 1], 'K' => [4, 2], 'L' => [4, 2], 'M' => [4, 2], 'U' => [4, 2],
        'C' => [4, 3], 'D' => [3, 2], 'P' => [3, 2], 'Y' => [3, 2], 'Z' => [3, 2], 'B' => [2, 4], 'H' => [2, 3], 'J' => [2, 3], 'F' => [1, 6], 'G' => [1, 5], '?' => [2, 0],
    ];
    /** Dvojpísmenové slová, ktoré platia. */
    private const SHORT = ' ak am an as az by ci co da do ej es fa ha he hm ho hu im ja je ju ki ku la ma mi mu my na ne ni no od oh oj ok on os pi po re si so su sa ta ti to tu ty ud uh uz us va vo vy yo za ze zo ';
    /** Štvrtina plochy s násobkami, zvyšok je zrkadlovo rovnaký. 3 slovo x3, 2 slovo x2, t písmeno x3, d písmeno x2. */
    private const PREMIUM = ['3..d...3', '.2...t..', '..2...d.', 'd..2...d', '....2...', '.t...t..', '..d...d.', '3..d...2'];
    private const LINES = ['good' => ['To sa mi podarilo! 😎', 'Slovník mám v hlave.'], 'all' => ['Všetkých sedem! 🔥']];
    private const ABOUT = ['', 'Skladá krátke slová.', 'Pozná veľa slov.', 'Hľadá políčka s násobkom.'];

    /** Stav v $g: board (225 znakov, bodka = voľno, malé písmeno = žolík), bag, racks [miesto => písmená], idle (ťahy po sebe bez bodov), last. */
    private function begin(array $nos): void
    {
        $bag = [];
        foreach (self::TILES as $c => [$n]) {
            array_push($bag, ...array_fill(0, $n, $c));
        }
        $bag = self::mix($bag);
        $bag = array_slice($bag, 0, $this->t['goal'] === 1 ? 60 : 100);
        $racks = [];
        foreach ($nos as $no) {
            $racks[$no] = implode('', array_splice($bag, 0, self::RACK));
        }
        $this->g += ['board' => str_repeat('.', self::N ** 2), 'bag' => implode('', $bag), 'racks' => $racks, 'idle' => 0, 'last' => null];
        $this->turn($nos[array_rand($nos)], null, 800);
    }

    private static function mix(array $a): array
    {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }
        return $a;
    }

    public static function premium(int $i): string
    {
        $x = $i % self::N;
        $y = intdiv($i, self::N);
        return self::PREMIUM[min($y, 14 - $y)][min($x, 14 - $x)];
    }

    /** Celá plocha s násobkami pre prehliadač. */
    private static function map(): string
    {
        return implode('', array_map(self::premium(...), range(0, self::N ** 2 - 1)));
    }

    private static function known(string $word): bool
    {
        static $lists = [];
        $w = strtolower($word);
        if (strlen($w) < 3) {
            return str_contains(self::SHORT, " $w ");
        }
        if (isset(Slova::bots()[$w])) {
            return true;
        }
        $lists[$w[0]] ??= (string)@file_get_contents(ROOT . "/assets/slova/{$w[0]}.txt");
        return str_contains($lists[$w[0]], "\n$w\n");
    }

    /** Slovo na ploche, ktoré ide cez políčko daným smerom (1 doprava, 15 nadol). @return int[] políčka */
    private static function line(string $b, int $i, int $d): array
    {
        $n = self::N;
        $edge = fn(int $c, int $s) => $d === 1 ? $c % $n === ($s < 0 ? 0 : $n - 1) : ($s < 0 ? $c < $n : $c >= $n * ($n - 1));
        while (!$edge($i, -1) && $b[$i - $d] !== '.') {
            $i -= $d;
        }
        $out = [$i];
        while (!$edge($i, 1) && $b[$i + $d] !== '.') {
            $out[] = $i += $d;
        }
        return $out;
    }

    /**
     * Skontroluje položenie a spočíta body.
     * @param array<int,string> $put políčko => písmeno, malé písmeno je žolík
     * @return array{0:int,1:string[],2:string,3:int[]} body, slová, nová plocha, políčka hlavného slova
     */
    private static function score(string $board, array $put): array
    {
        $n = self::N;
        ksort($put);
        $cells = array_keys($put);
        $new = $board;
        foreach ($put as $i => $c) {
            if ($i < 0 || $i >= $n ** 2 || $board[$i] !== '.') {
                throw new GameError('Políčko je už obsadené.');
            }
            $new[$i] = $c;
        }
        $first = trim($board, '.') === '';
        $row = count(array_unique(array_map(fn($i) => intdiv($i, $n), $cells))) === 1;
        $col = count(array_unique(array_map(fn($i) => $i % $n, $cells))) === 1;
        if (!$cells || (!$row && !$col)) {
            throw new GameError('Písmená položte do jedného radu alebo stĺpca.');
        }
        if ($first && (!isset($put[112]) || count($put) < 2)) {
            throw new GameError('Prvé slovo musí ísť cez stred plochy a mať aspoň dve písmená.');
        }
        $d = count($cells) === 1 ? (count(self::line($new, $cells[0], 1)) > 1 ? 1 : $n) : ($row ? 1 : $n);
        $main = self::line($new, $cells[0], $d);
        if (array_diff($cells, $main)) {
            throw new GameError('Medzi písmenami nesmie byť medzera.');
        }
        $lines = [$main];
        foreach ($cells as $i) {
            $cross = self::line($new, $i, $d === 1 ? $n : 1);
            if (count($cross) > 1) {
                $lines[] = $cross;
            }
        }
        if (!$first && count($lines) === 1 && count($main) === count($cells)) {
            throw new GameError('Slovo musí nadviazať na písmená, ktoré už na ploche ležia.');
        }
        $sum = 0;
        $words = [];
        foreach ($lines as $line) {
            if (count($line) < 2) {
                continue;
            }
            $word = strtoupper(implode('', array_map(fn($i) => $new[$i], $line)));
            if (!self::known($word)) {
                throw new GameError("Slovo $word nie je v slovníku.");
            }
            $words[] = $word;
            $s = 0;
            $times = 1;
            foreach ($line as $i) {
                $v = self::TILES[$new[$i]][1] ?? 0;
                if (isset($put[$i])) {
                    $p = self::premium($i);
                    $v *= ['t' => 3, 'd' => 2][$p] ?? 1;
                    $times *= ['3' => 3, '2' => 2][$p] ?? 1;
                }
                $s += $v;
            }
            $sum += $s * $times;
        }
        return [$sum + (count($put) === self::RACK ? self::ALL : 0), $words, $new, $main];
    }

    /** Odoberie písmená zo stojana, malé písmeno berie žolíka. Null, keď ich hráč nemá. */
    private static function without(string $rack, array $letters): ?string
    {
        foreach ($letters as $c) {
            $at = strpos($rack, ctype_lower($c) ? '?' : $c);
            if ($at === false) {
                return null;
            }
            $rack = substr_replace($rack, '', $at, 1);
        }
        return $rack;
    }

    private function place(int $no, array $put): void
    {
        $g = &$this->g;
        $rest = self::without($g['racks'][$no], $put);
        if ($rest === null) {
            throw new GameError('Také písmená nemáte.');
        }
        [$sum, $words, $board] = self::score($g['board'], $put);
        $g['board'] = $board;
        $g['pts'][$no] += $sum;
        $g['idle'] = 0;
        $g['racks'][$no] = $rest;
        $this->fill($no);
        $g['last'] = ['by' => $no, 'cells' => array_keys($put), 'words' => $words, 'pts' => $sum];
        $this->log($no, 'word', ['words' => $words, 'pts' => $sum, 'all' => count($put) === self::RACK]);
        if (count($put) === self::RACK) {
            $this->say($no, 'all', 100);
        } elseif ($sum > 24) {
            $this->say($no, 'good', 40);
        }
        if ($g['racks'][$no] === '') {
            $this->finish($no);
        } else {
            $this->turn(self::after($no, $this->nos()), null, 600);
        }
    }

    private function fill(int $no): void
    {
        $g = &$this->g;
        $need = self::RACK - strlen($g['racks'][$no]);
        $g['racks'][$no] .= substr($g['bag'], 0, $need);
        $g['bag'] = substr($g['bag'], $need);
    }

    private function idle(int $no): void
    {
        $g = &$this->g;
        if (++$g['idle'] >= max(6, 2 * count($g['players']))) {
            $this->finish(null);
        } else {
            $this->turn(self::after($no, $this->nos()));
        }
    }

    /** Zvyšné písmená sa odrátajú, kto minul všetky, dostane ich hodnotu od ostatných. */
    private function finish(?int $out): void
    {
        $g = &$this->g;
        $all = 0;
        foreach ($g['racks'] as $no => $rack) {
            $v = $rack === '' ? 0 : array_sum(array_map(fn($c) => self::TILES[$c][1], str_split($rack)));
            $g['pts'][$no] = max(0, $g['pts'][$no] - $v);
            $all += $v;
        }
        if ($out !== null) {
            $g['pts'][$out] += $all;
        }
        $this->over($this->best(), [], 14000);
    }

    private function swap(int $no, string $letters): void
    {
        $g = &$this->g;
        $take = str_split($letters);
        $rest = $letters === '' ? null : self::without($g['racks'][$no], $take);
        if ($rest === null || strlen($g['bag']) < self::RACK) {
            throw new GameError($rest === null ? 'Vyberte písmená, ktoré chcete vymeniť.' : 'Vo vrecúšku je už málo písmen na výmenu.');
        }
        $g['racks'][$no] = $rest;
        $this->fill($no);
        $g['bag'] = implode('', self::mix(str_split($g['bag'] . $letters)));
        $this->log($no, 'swap', ['n' => count($take)]);
        $this->idle($no);
    }

    private function skip(int $no): void
    {
        $this->log($no, 'time');
        $this->idle($no);
    }

    private function move(int $no, string $what, array $in): void
    {
        $this->mine($no);
        $text = fn(string $k) => is_string($in[$k] ?? null) ? $in[$k] : '';
        if ($what === 'lay') {
            $put = [];
            foreach (explode(',', $text('cells')) as $part) {
                if (!preg_match('/^(\d{1,3})([A-Za-z])$/D', $part, $m) || isset($put[(int)$m[1]]) || count($put) >= self::RACK) {
                    throw new GameError('Položte písmená na plochu.');
                }
                $put[(int)$m[1]] = $m[2];
            }
            $this->place($no, $put);
        } elseif ($what === 'swap') {
            $this->swap($no, preg_match('/^[A-Z?]{0,7}$/D', $text('letters')) ? $text('letters') : '');
        } elseif ($what === 'pass') {
            $this->log($no, 'pass');
            $this->idle($no);
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    // ------------------------------------------------------------------ bot

    private function bot(int $no, int $stars): void
    {
        $best = $this->options($this->g['board'], $this->g['racks'][$no], [0, 5, 7, 12][$stars]);
        if ($best) {
            usort($best, fn($a, $b) => $b[0] <=> $a[0]);
            $this->place($no, $best[min(count($best) - 1, (int)(count($best) * [0, .6, .22, 0][$stars]))][1]);
            return;
        }
        if (strlen($this->g['bag']) >= self::RACK) {
            $this->swap($no, substr($this->g['racks'][$no], 0, 4));
            return;
        }
        $this->log($no, 'pass');
        $this->idle($no);
    }

    /** Všetky položenia známych slov. @return list<array{0:int,1:array<int,string>}> */
    private function options(string $board, string $rack, int $longest): array
    {
        $n = self::N;
        $first = trim($board, '.') === '';
        $wild = substr_count($rack, '?');
        $have = count_chars($rack, 1);
        $out = [];
        $words = array_filter(array_map(strtoupper(...), [...array_keys(Slova::bots()), ...explode(' ', trim(self::SHORT))]), fn($w) => strlen($w) <= $longest);
        $t0 = hrtime(true);
        foreach ([1, $n] as $d) {
            for ($k = 0; $k < $n; $k++) {
                $start = $d === 1 ? $k * $n : $k;
                $line = '';
                $near = '';
                for ($p = 0; $p < $n; $p++) {
                    $c = $start + $p * $d;
                    $line .= strtoupper($board[$c]);
                    $o = $n + 1 - $d;
                    $side = ($d === 1 ? $k > 0 : $k > 0) && $board[$c - $o] !== '.' || $k < $n - 1 && $board[$c + $o] !== '.';
                    $near .= $board[$c] !== '.' || $side || ($first && $c === 112) ? '1' : '0';
                }
                if (!str_contains($near, '1')) {
                    continue;
                }
                $letters = count_chars($line, 1);
                foreach ($words as $w) {
                    $miss = 0;
                    foreach (count_chars($w, 1) as $c => $m) {
                        $miss += max(0, $m - ($have[$c] ?? 0) - ($letters[$c] ?? 0));
                    }
                    if ($miss > $wild) {
                        continue;
                    }
                    $len = strlen($w);
                    for ($p = 0; $p + $len <= $n; $p++) {
                        if (($p > 0 && $line[$p - 1] !== '.') || ($p + $len < $n && $line[$p + $len] !== '.') || !str_contains(substr($near, $p, $len), '1')) {
                            continue;
                        }
                        $left = $have;
                        $free = $wild;
                        $put = [];
                        for ($q = 0; $q < $len; $q++) {
                            $on = $line[$p + $q];
                            if ($on === $w[$q]) {
                                continue;
                            }
                            if ($on !== '.') {
                                continue 2;
                            }
                            $o = ord($w[$q]);
                            if (($left[$o] ?? 0) > 0) {
                                $left[$o]--;
                                $put[$start + ($p + $q) * $d] = $w[$q];
                            } elseif ($free-- > 0) {
                                $put[$start + ($p + $q) * $d] = strtolower($w[$q]);
                            } else {
                                continue 2;
                            }
                        }
                        if (!$put) {
                            continue;
                        }
                        try {
                            $out[] = [self::score($board, $put)[0], $put];
                        } catch (GameError) {
                            // krížové slovo neexistuje
                        }
                    }
                }
                // Dlhšie ako sekundu bot nehľadá.
                if ($out && hrtime(true) - $t0 > 7e8) {
                    return $out;
                }
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ zvyšok

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        $g['bag'] = implode('', self::mix(str_split($g['bag'] . $g['racks'][$no])));
        unset($g['racks'][$no]);
        if ($g['turn'] === $no) {
            $this->turn($next);
        }
    }

    private function badge(int $no): array
    {
        return ['tiles' => strlen($this->g['racks'][$no])];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['board' => $g['board'], 'map' => self::map(), 'vals' => array_map(fn($t) => $t[1], self::TILES), 'rack' => $me === null ? '' : $g['racks'][$me], 'bag' => strlen($g['bag']), 'last' => $g['last']];
    }

    private function legal(int $me): ?array
    {
        return $this->g['turn'] === $me ? ['do' => 'lay', 'swap' => strlen($this->g['bag']) >= self::RACK] : null;
    }
}
