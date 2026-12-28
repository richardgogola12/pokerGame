<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Pexeso: hráči po dvoch otáčajú kartičky, kto nájde dvojicu, ide znova. */
final class Pexeso
{
    use PartyGame;

    private const KIND = 'pexeso';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 6;
    public const SEATS = 3;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['goal' => ['Kartičiek', [12 => '24', 18 => '36', 24 => '48', 32 => '64'], 18]];
    public const TIMES = [10, 15, 20, 30];
    public const TIME = 20;
    public const MAX_MISSED = 3;
    private const XP = 10;
    private const LOG = 30;
    private const SHOW = 1700;
    private const PICS = ['🐶', '🐱', '🦊', '🐻', '🐼', '🐸', '🐵', '🦁', '🐷', '🐔', '🦉', '🐝', '🦋', '🐢', '🐙', '🦀', '🐬', '🦔', '🍎', '🍌', '🍉', '🍓', '🍒', '🥕', '🌽', '🍄', '🍕', '🍩', '🍦', '🎈', '🎁', '⚽', '🎸', '🚗', '🚂', '🚀', '⛵', '🚲', '🏰', '🌈', '🌙', '⭐', '🔥', '❄️', '🌵', '🌻', '👑', '💎', '🔔', '🧦', '🎩', '☂️', '🔑', '💡'];
    private const LINES = ['yes' => ['Slonia pamäť. 😎', 'To som si pamätal.'], 'no' => ['Bolo to vedľa…', '😵', 'Ktovie, kde to bolo.']];
    private const ABOUT = ['', 'Kartičky zabúda skôr, než sa otočia.', 'Pamätá si, čo videl pred chvíľou.', 'Má fotografickú pamäť. Skoro.'];

    /** Stav v $g: cards (obrázky), done [kartička => kto ju má], open (otočené), who (kto práve otáčal), seen (naposledy videné kartičky, pamäť botov). */
    private function begin(array $nos): void
    {
        $n = (int)$this->t['goal'];
        $pics = self::PICS;
        shuffle($pics);
        $cards = [...array_slice($pics, 0, $n), ...array_slice($pics, 0, $n)];
        for ($i = count($cards) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$cards[$i], $cards[$j]] = [$cards[$j], $cards[$i]];
        }
        $this->g += ['cards' => $cards, 'done' => [], 'open' => [], 'who' => 0, 'seen' => []];
        $this->turn($nos[array_rand($nos)], null, 1000);
    }

    private function flip(int $no, int $i): void
    {
        $g = &$this->g;
        $g['open'][] = $i;
        $g['who'] = $no;
        $g['seen'] = array_slice([...array_diff($g['seen'], [$i]), $i], -40);
        $this->log($no, 'flip', ['i' => $i]);
        if (count($g['open']) < 2) {
            $this->turn($no);
            return;
        }
        [$a, $b] = $g['open'];
        if ($g['cards'][$a] !== $g['cards'][$b]) {
            $this->say($no, 'no', 12);
            $this->phase('show', self::SHOW);
            return;
        }
        $g['done'][$a] = $g['done'][$b] = $no;
        $g['open'] = [];
        $g['pts'][$no]++;
        $this->log($no, 'pair', ['pic' => $g['cards'][$a]]);
        $this->say($no, 'yes', 20);
        if (count($g['done']) === count($g['cards'])) {
            $this->over($this->best(), array_map(fn($p) => "Dvojice: $p", $g['pts']));
            return;
        }
        $this->turn($no, null, 500);
    }

    private function tock(): void
    {
        $g = &$this->g;
        $g['open'] = [];
        $this->turn(self::after($g['who'], $this->nos()));
    }

    private function hidden(): array
    {
        return array_values(array_diff(array_keys($this->g['cards']), array_keys($this->g['done']), $this->g['open']));
    }

    private function skip(int $no): void
    {
        $this->g['open'] = [];
        $this->turn(self::after($no, $this->nos()));
    }

    private function bot(int $no, int $stars): void
    {
        $g = $this->g;
        $hidden = $this->hidden();
        // Čo si bot pamätá: posledné kartičky istejšie, staršie s nižšou pravdepodobnosťou.
        $know = [];
        foreach (array_reverse($g['seen']) as $age => $i) {
            if (in_array($i, $hidden, true) && random_int(1, 100) <= [0, 45, 72, 92][$stars] - $age * [0, 6, 4, 2][$stars]) {
                $know[$i] = $g['cards'][$i];
            }
        }
        if ($g['open']) {
            $twin = array_search($g['cards'][$g['open'][0]], $know, true);
            $new = array_values(array_diff($hidden, $g['seen'])) ?: $hidden;
            $this->flip($no, $twin !== false ? $twin : $new[array_rand($new)]);
            return;
        }
        foreach (array_count_values($know) as $pic => $n) {
            if ($n > 1) {
                $this->flip($no, array_search($pic, $know, true));
                return;
            }
        }
        $new = array_values(array_diff($hidden, $g['seen'])) ?: $hidden;
        $this->flip($no, $new[array_rand($new)]);
    }

    private function move(int $no, string $what, array $in): void
    {
        $this->mine($no);
        $i = (int)($in['i'] ?? -1);
        if ($what !== 'flip' || !in_array($i, $this->hidden(), true)) {
            throw new GameError('Túto kartičku otočiť nemôžete.');
        }
        $this->flip($no, $i);
    }

    private function left(int $no, int $next): void
    {
        if ($this->g['turn'] === $no) {
            $this->g['open'] = [];
            $this->turn($next);
        }
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $up = [];
        foreach ([...array_keys($g['done']), ...$g['open']] as $i) {
            $up[$i] = $g['cards'][$i];
        }
        return ['size' => count($g['cards']), 'up' => (object)$up, 'open' => $g['open'], 'done' => (object)$g['done']];
    }

    private function legal(int $me): ?array
    {
        return $this->g['turn'] === $me ? ['do' => 'flip'] : null;
    }
}
