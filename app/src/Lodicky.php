<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Lodičky: každý si rozmiestni flotilu a potom sa strieľa na súperov. Posledný, kto má na vode loď, vyhráva. */
final class Lodicky
{
    use PartyGame;

    private const KIND = 'lodicky';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 4;
    public const SEATS = 2;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Po zásahu', ['strieľate znova', 'ide ďalší hráč'], 0]];
    public const TIMES = [15, 20, 30, 60];
    public const TIME = 30;
    public const MAX_MISSED = 3;
    public const N = 10;
    public const SHIPS = [4, 3, 3, 2, 2, 2, 1, 1, 1, 1];
    public const PLACE = 75;               // sekundy na rozmiestnenie
    private const XP = 14;
    private const LOG = 50;
    private const LINES = ['sunk' => ['Potopená!', 'Pozdravujte ryby. 😎'], 'lost' => ['Kapitán opúšťa loď posledný.', '😵']];
    private const ABOUT = ['', 'Strieľa naslepo.', 'Keď trafí, loď dorazí.', 'Strieľa do šachovnice a zásah nepustí.'];

    /** Stav v $g: fleet [miesto => zoznam lodí, loď je zoznam políčok], shots [miesto => [políčko => 1 zásah, 0 voda]] výstrely na hráča, ready, last. */
    private function begin(array $nos): void
    {
        $this->g += ['fleet' => array_map(fn() => self::random(), array_flip($nos)), 'shots' => array_fill_keys($nos, []), 'ready' => [], 'last' => null, 'again' => !$this->t['mode']];
        $this->phase('place', self::PLACE * 1000, 'Rozmiestnite lode.');
        $this->sail();
    }

    /** Políčka lode, null keď by vyčnievala. */
    private static function ship(int $at, bool $down, int $len): ?array
    {
        $x = $at % self::N;
        $y = intdiv($at, self::N);
        if ($at < 0 || $at >= self::N ** 2 || ($down ? $y : $x) + $len > self::N) {
            return null;
        }
        return array_map(fn($k) => $at + $k * ($down ? self::N : 1), range(0, $len - 1));
    }

    /** Políčka lode aj s vodou okolo nej, lode sa nesmú dotýkať ani rohom. */
    private static function around(array $ship): array
    {
        $out = [];
        foreach ($ship as $c) {
            for ($dy = -1; $dy < 2; $dy++) {
                for ($dx = -1; $dx < 2; $dx++) {
                    $x = $c % self::N + $dx;
                    $y = intdiv($c, self::N) + $dy;
                    if ($x >= 0 && $y >= 0 && $x < self::N && $y < self::N) {
                        $out[$y * self::N + $x] = true;
                    }
                }
            }
        }
        return array_keys($out);
    }

    private static function random(): array
    {
        while (true) {
            $busy = [];
            $fleet = [];
            foreach (self::SHIPS as $len) {
                for ($i = 0, $ok = false; $i < 200 && !$ok; $i++) {
                    $ship = self::ship(random_int(0, self::N ** 2 - 1), (bool)random_int(0, 1), $len);
                    if ($ok = $ship && !array_intersect($ship, $busy)) {
                        $fleet[] = $ship;
                        array_push($busy, ...self::around($ship));
                    }
                }
                if (!$ok) {
                    continue 2;
                }
            }
            return $fleet;
        }
    }

    /** Flotila z prehliadača: „políčko“ alebo „políčkov“ (zvislo) v poradí lodí, oddelené čiarkou. */
    private static function read(string $text): array
    {
        $parts = explode(',', $text);
        $busy = [];
        $fleet = [];
        foreach (self::SHIPS as $i => $len) {
            $ship = preg_match('/^(\d{1,2})(v?)$/', $parts[$i] ?? '', $m) ? self::ship((int)$m[1], $m[2] === 'v', $len) : null;
            if (!$ship || array_intersect($ship, $busy)) {
                throw new GameError('Lode sa nesmú dotýkať ani rohmi a musia byť celé na vode.');
            }
            $fleet[] = $ship;
            array_push($busy, ...self::around($ship));
        }
        return $fleet;
    }

    /** Keď sú všetci pripravení, začne sa strieľať. */
    private function sail(): void
    {
        if ($this->r['stage'] === 'place' && !array_diff($this->awake(), $this->g['ready'])) {
            $this->tock();
        }
    }

    private function tock(): void
    {
        $nos = $this->nos();
        $this->log(0, 'start');
        $this->turn($nos[array_rand($nos)], null, 800);
    }

    private function afloat(int $no): array
    {
        $g = $this->g;
        return array_values(array_filter($g['fleet'][$no], fn($ship) => array_filter($ship, fn($c) => empty($g['shots'][$no][$c]))));
    }

    /** @return int[] hráči, ktorí ešte majú loď */
    private function alive(): array
    {
        return array_values(array_filter($this->nos(), fn($no) => (bool)$this->afloat($no)));
    }

    private function fire(int $no, int $to, int $i): void
    {
        $g = &$this->g;
        $ship = null;
        foreach ($g['fleet'][$to] as $s) {
            $ship = in_array($i, $s, true) ? $s : $ship;
        }
        $g['shots'][$to][$i] = $ship ? 1 : 0;
        $g['pts'][$no] += $ship ? 1 : 0;
        $sunk = $ship && !array_filter($ship, fn($c) => empty($g['shots'][$to][$c]));
        if ($sunk) {
            // Okolo potopenej lode je určite voda.
            foreach (array_diff(self::around($ship), $ship) as $c) {
                $g['shots'][$to][$c] ??= 0;
            }
            $this->say($no, 'sunk', 35);
        }
        $g['last'] = ['to' => $to, 'i' => $i];
        $this->log($no, 'fire', ['to' => $to, 'i' => $i, 'hit' => (bool)$ship, 'sunk' => $sunk ? count($ship) : 0]);
        if ($sunk && !$this->afloat($to)) {
            $this->log($to, 'lost');
            $this->say($to, 'lost', 60);
            $alive = $this->alive();
            if (count($alive) === 1) {
                $this->win($alive[0]);
                return;
            }
        }
        $this->turn($ship && $g['again'] ? $no : self::after($no, $this->alive()), null, 500);
    }

    private function win(int $no): void
    {
        $this->over([$no], array_map(fn($p) => "Zásahy: $p", $this->g['pts']), 12000);
    }

    /** @return int[] políčka, kam sa na hráča ešte nestrieľalo */
    private function water(int $to): array
    {
        return array_values(array_diff(range(0, self::N ** 2 - 1), array_keys($this->g['shots'][$to])));
    }

    private function skip(int $no): void
    {
        $this->log($no, 'time');
        $this->turn(self::after($no, $this->alive()));
    }

    private function bot(int $no, int $stars): void
    {
        $foes = array_values(array_diff($this->alive(), [$no]));
        $to = $foes[array_rand($foes)];
        foreach ($foes as $f) {
            $to = $this->wounded($f) ? $f : $to;
        }
        $free = $this->water($to);
        $hits = $this->wounded($to);
        if ($hits && random_int(1, 100) <= [0, 55, 90, 100][$stars]) {
            $n = self::N;
            $try = [];
            foreach ($hits as $c) {
                foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                    $x = $c % $n + $dx;
                    $y = intdiv($c, $n) + $dy;
                    $k = $y * $n + $x;
                    if ($x >= 0 && $y >= 0 && $x < $n && $y < $n && in_array($k, $free, true)) {
                        // Dva zásahy v rade prezradia smer lode.
                        $try[$k] = in_array($c - $dx - $n * $dy, $hits, true) ? 2 : max($try[$k] ?? 0, 1);
                    }
                }
            }
            if ($try) {
                $best = array_keys($try, max($try), true);
                $this->fire($no, $to, $best[array_rand($best)]);
                return;
            }
        }
        $even = array_values(array_filter($free, fn($c) => ($c % self::N + intdiv($c, self::N)) % 2 === 0));
        $free = $stars === 3 && $even ? $even : $free;
        $this->fire($no, $to, $free[array_rand($free)]);
    }

    /** Zásahy do lodí, ktoré ešte plávajú. */
    private function wounded(int $no): array
    {
        $out = [];
        foreach ($this->afloat($no) as $ship) {
            array_push($out, ...array_filter($ship, fn($c) => !empty($this->g['shots'][$no][$c])));
        }
        return $out;
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'place') {
            if (in_array($no, $g['ready'], true)) {
                throw new GameError('Už ste pripravení.');
            }
            if ($what === 'mix') {
                $g['fleet'][$no] = self::random();
            } elseif ($what === 'ready') {
                $g['fleet'][$no] = self::read(is_string($in['fleet'] ?? null) ? $in['fleet'] : '');
                $g['ready'][] = $no;
                $this->sail();
            } else {
                throw new GameError('Najprv rozmiestnite lode.');
            }
            return;
        }
        $this->mine($no);
        $to = (int)($in['to'] ?? 0);
        $i = (int)($in['i'] ?? -1);
        if ($what !== 'fire' || $to === $no || !in_array($to, $this->alive(), true) || !in_array($i, $this->water($to), true)) {
            throw new GameError('Sem sa strieľať nedá.');
        }
        $this->fire($no, $to, $i);
    }

    private function swappable(int $no): bool
    {
        return !$this->r['stake'] && $this->g['turn'] !== $no && (bool)$this->afloat($no);
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r && $this->r['stage'] === 'place') {
            $this->sail();
        } elseif ($out && $this->r && $this->g['turn'] === $no) {
            $this->r['act_at'] = min($this->r['act_at'], $this->now);
        }
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        unset($g['fleet'][$no], $g['shots'][$no]);
        $g['ready'] = array_values(array_diff($g['ready'], [$no]));
        $alive = $this->alive();
        if (count($alive) === 1) {
            $this->win($alive[0]);
        } elseif ($this->r['stage'] === 'place') {
            $this->sail();
        } elseif ($g['turn'] === $no) {
            $this->turn(self::after($no, $alive));
        }
    }

    private function badge(int $no): array
    {
        return ['ships' => count($this->afloat($no)), 'ready' => in_array($no, $this->g['ready'], true)];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $sea = [];
        foreach ($this->nos() as $no) {
            $sunk = array_values(array_udiff($g['fleet'][$no], $this->afloat($no), fn($a, $b) => $a <=> $b));
            $sea[$no] = ['shots' => (object)$g['shots'][$no], 'sunk' => $sunk] + ($no === $me || $this->r['stage'] === 'done' ? ['fleet' => $g['fleet'][$no]] : []);
        }
        return ['n' => self::N, 'sea' => (object)$sea, 'last' => $g['last'], 'again' => $g['again']];
    }

    private function legal(int $me): ?array
    {
        if ($this->r['stage'] === 'place') {
            return in_array($me, $this->g['ready'], true) ? null : ['do' => 'place', 'fleet' => $this->g['fleet'][$me]];
        }
        return $this->g['turn'] === $me ? ['do' => 'fire', 'to' => array_values(array_diff($this->alive(), [$me]))] : null;
    }
}
