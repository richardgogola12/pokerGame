<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Posledná karta: karty štyroch farieb, prikladá sa podľa farby alebo znaku, kto sa zbaví všetkých, vyhráva kolo. */
final class Uno
{
    use PartyGame;

    private const KIND = 'uno';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 4;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [1 => 0, 2 => 200, 5 => 500];
    public const FORM = ['goal' => ['Hrá sa', [1 => 'na jedno kolo', 2 => 'do 200 bodov', 5 => 'do 500 bodov'], 1], 'mode' => ['Karty +2 a +4', ['sčítavajú sa, ďalší môže priložiť svoju', 'berie hneď ďalší hráč'], 0]];
    public const TIMES = [15, 20, 30, 60];
    public const TIME = 30;
    public const MAX_MISSED = 2;
    private const XP = 10;
    private const LOG = 40;
    private const HAND = 7;
    private const LINES = ['nasty' => ['Prosím, vezmite si. 🎁', 'Nič osobné!', '😎'], 'ouch' => ['To nemyslíte vážne.', '😡', 'Au!'], 'one' => ['Jedna!', 'Posledná! 😎']];
    private const ABOUT = ['', 'Priloží prvú kartu, ktorú nájde.', 'Šetrí si divoké karty.', 'Sleduje, kto má málo kariet, a takého nenechá skončiť.'];

    /**
     * Karty: farba r y g b a znak 0 až 9, S stojí, R smer, D +2. Divoké sú wW a wF (+4).
     * Stav v $g: hands [miesto => karty], deck, pile (odhodené), color (platná farba), dir, need (koľko kariet treba zobrať), drawn (práve potiahnutá karta, ktorá sa dá priložiť),
     * said [miesta, ktoré ohlásili poslednú kartu], open (kto neohlásil a dá sa nachytať), target (hranica bodov), stack, shown (koniec kola).
     */
    private function begin(array $nos): void
    {
        $this->g += ['target' => self::GOALS[$this->t['goal']], 'stack' => !$this->t['mode'], 'first' => $nos[array_rand($nos)]];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $this->latecomers();
        $deck = [];
        foreach (['r', 'y', 'g', 'b'] as $c) {
            foreach ([0, 1, 1, 2, 2, 3, 3, 4, 4, 5, 5, 6, 6, 7, 7, 8, 8, 9, 9, 'S', 'S', 'R', 'R', 'D', 'D'] as $x) {
                $deck[] = $c . $x;
            }
        }
        array_push($deck, ...array_fill(0, 4, 'wW'), ...array_fill(0, 4, 'wF'));
        $deck = self::mix($deck);
        $g['hands'] = [];
        foreach ($this->nos() as $no) {
            $g['hands'][$no] = array_splice($deck, 0, self::HAND);
        }
        // Začína sa vždy číslom, aby prvý hráč nebol v nevýhode.
        for ($i = 0; !is_numeric($deck[$i][1]); $i++) {
            // hľadá sa prvé číslo
        }
        $top = array_splice($deck, $i, 1)[0];
        $g = ['deck' => $deck, 'pile' => [$top], 'color' => $top[0], 'dir' => 1, 'need' => 0, 'drawn' => null, 'said' => [], 'open' => null, 'shown' => null] + $g;
        $g['round']++;
        $g['turn'] = null;
        if (!isset($g['players'][$g['first']])) {
            $g['first'] = $this->nos()[0];
        }
        $this->log(0, 'deal', ['round' => $g['round']]);
        $this->turn($g['first'], null, 1200);
    }

    private static function mix(array $cards): array
    {
        for ($i = count($cards) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$cards[$i], $cards[$j]] = [$cards[$j], $cards[$i]];
        }
        return $cards;
    }

    /** Dá sa karta práve priložiť? */
    private function fits(int $no, string $card): bool
    {
        $g = $this->g;
        $top = end($g['pile']);
        if ($g['need']) {
            return $g['stack'] && ($card === 'wF' || ($card[1] === 'D' && $top[1] === 'D'));
        }
        if ($g['drawn'] !== null && $card !== $g['drawn']) {
            return false;
        }
        if ($card === 'wF') {
            // +4 iba vtedy, keď hráč nemá kartu platnej farby.
            return !array_filter($g['hands'][$no], fn($c) => $c[0] === $g['color']);
        }
        return $card[0] === 'w' || $card[0] === $g['color'] || ($top[0] !== 'w' && $card[1] === $top[1]);
    }

    private function next(int $no, int $steps = 1): int
    {
        $nos = $this->nos();
        $i = array_search($no, $nos, true);
        return $nos[((int)$i + $this->g['dir'] * $steps + 2 * count($nos)) % count($nos)];
    }

    private function take(int $no, int $n): array
    {
        $g = &$this->g;
        $got = [];
        while ($n-- > 0) {
            if (!$g['deck']) {
                $top = array_pop($g['pile']);
                $g['deck'] = self::mix($g['pile']);
                $g['pile'] = [$top];
            }
            if (!$g['deck']) {
                break;
            }
            $got[] = array_pop($g['deck']);
        }
        array_push($g['hands'][$no], ...$got);
        $g['said'] = array_values(array_diff($g['said'], [$no]));
        return $got;
    }

    private function play(int $no, string $card, string $color, bool $say): void
    {
        $g = &$this->g;
        array_splice($g['hands'][$no], array_search($card, $g['hands'][$no], true), 1);
        $g['pile'][] = $card;
        $g['color'] = $card[0] === 'w' ? $color : $card[0];
        $g['drawn'] = null;
        $left = count($g['hands'][$no]);
        $g['open'] = null;
        if ($left === 1) {
            if ($say) {
                $g['said'][] = $no;
                $this->say($no, 'one', 40);
            } else {
                $g['open'] = $no;
            }
        }
        $this->log($no, 'play', ['c' => $card, 'color' => $g['color'], 'say' => $left === 1 && $say]);
        $two = count($g['hands']) === 2;
        if ($card[1] === 'R') {
            $g['dir'] *= -1;
        }
        $skip = $card[1] === 'S' || ($card[1] === 'R' && $two) ? 2 : 1;
        $plus = ['D' => 2, 'F' => 4][$card[1]] ?? 0;
        $next = $this->next($no);
        if ($plus) {
            $g['need'] += $plus;
            $this->say($no, 'nasty', 25);
        }
        if (!$left) {
            if ($plus) {
                $this->take($next, $g['need']);
            }
            $this->closeRound($no);
            return;
        }
        if ($plus && !$g['stack']) {
            $this->pay($next);
            return;
        }
        $this->turn($this->next($no, $skip));
    }

    /** Hráč berie trestné karty a prichádza o ťah. */
    private function pay(int $no): void
    {
        $g = &$this->g;
        $n = $g['need'];
        $g['need'] = 0;
        $this->take($no, $n);
        $this->log($no, 'take', ['x' => $n]);
        $this->say($no, 'ouch', 35);
        $this->turn($this->next($no));
    }

    private function draw(int $no): void
    {
        $g = &$this->g;
        if ($g['need']) {
            $this->pay($no);
            return;
        }
        $card = $this->take($no, 1)[0] ?? null;
        $this->log($no, 'draw');
        $g['drawn'] = $card;
        if ($card !== null && $this->fits($no, $card)) {
            $this->turn($no);
            return;
        }
        $g['drawn'] = null;
        $this->turn($this->next($no));
    }

    private static function worth(string $card): int
    {
        return is_numeric($card[1]) ? (int)$card[1] : ($card[0] === 'w' ? 50 : 20);
    }

    private function closeRound(int $no): void
    {
        $g = &$this->g;
        $sum = 0;
        foreach ($g['hands'] as $cards) {
            $sum += array_sum(array_map(self::worth(...), $cards));
        }
        $g['pts'][$no] += $sum;
        $g['shown'] = ['win' => $no, 'p' => $sum, 'hands' => $g['hands']];
        $g['first'] = $no;
        $this->log($no, 'round', ['p' => $sum]);
        if ($g['pts'][$no] >= $g['target']) {
            $this->over([$no], array_map(fn($h) => 'Karty v ruke: ' . count($h), $g['hands']));
        } else {
            $this->phase('show', 7000);
        }
    }

    private function tock(): void
    {
        $this->deal();
    }

    private function skip(int $no): void
    {
        if ($this->g['drawn'] !== null) {
            $this->g['drawn'] = null;
            $this->turn($this->next($no));
        } else {
            $this->draw($no);
            if ($this->r['stage'] === 'play' && $this->g['turn'] === $no) {
                $this->g['drawn'] = null;
                $this->turn($this->next($no));
            }
        }
    }

    private function bot(int $no, int $stars): void
    {
        $g = &$this->g;
        if ($g['open'] !== null && $g['open'] !== $no && random_int(1, 100) <= 25 * $stars) {
            $this->grab($no, $g['open']);
        }
        $can = array_values(array_unique(array_filter($g['hands'][$no], fn($c) => $this->fits($no, $c))));
        if (!$can) {
            $g['drawn'] !== null ? $this->skip($no) : $this->draw($no);
            return;
        }
        $count = array_count_values(array_map(fn($c) => $c[0], $g['hands'][$no]));
        unset($count['w']);
        arsort($count);
        $color = (string)(array_key_first($count) ?? ['r', 'y', 'g', 'b'][random_int(0, 3)]);
        $danger = count($g['hands'][$this->next($no)]) < 3;
        $value = fn($c) => $stars === 1 ? 0 : ($c[0] === 'w' ? ($danger && $c === 'wF' && $stars === 3 ? 60 : -20) : ($count[$c[0]] ?? 0) + (is_numeric($c[1]) ? (int)$c[1] / 10 : ($danger && $stars === 3 ? 40 : 1)));
        shuffle($can);
        usort($can, fn($a, $b) => $value($b) <=> $value($a));
        $this->play($no, $can[0], $color, random_int(1, 100) <= 70 + 9 * $stars);
    }

    /** Nachytaný hráč zabudol ohlásiť poslednú kartu. */
    private function grab(int $by, int $no): void
    {
        $this->g['open'] = null;
        $this->take($no, 2);
        $this->log($by, 'catch', ['who' => $no]);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($this->r['stage'] !== 'play') {
            throw new GameError('Kolo sa skončilo.');
        }
        if ($what === 'say') {
            if ($g['open'] !== $no) {
                throw new GameError('Teraz nie je čo ohlásiť.');
            }
            $g['open'] = null;
            $g['said'][] = $no;
            $this->log($no, 'one');
            return;
        }
        if ($what === 'catch') {
            if ($g['open'] === null || $g['open'] === $no) {
                throw new GameError('Už je neskoro, nie je koho nachytať.');
            }
            $this->grab($no, $g['open']);
            return;
        }
        $this->mine($no);
        if ($what === 'draw' && $g['drawn'] === null) {
            $this->draw($no);
        } elseif ($what === 'pass' && $g['drawn'] !== null) {
            $g['drawn'] = null;
            $this->turn($this->next($no));
        } elseif ($what === 'play') {
            $card = is_string($in['card'] ?? null) ? $in['card'] : '';
            $color = is_string($in['color'] ?? null) ? $in['color'] : '';
            if (!in_array($card, $g['hands'][$no], true) || !$this->fits($no, $card)) {
                throw new GameError($card === 'wF' ? 'Kartu +4 môžete dať, iba keď nemáte kartu platnej farby.' : 'Túto kartu teraz priložiť nemôžete.');
            }
            if ($card[0] === 'w' && !in_array($color, ['r', 'y', 'g', 'b'], true)) {
                throw new GameError('Vyberte farbu.');
            }
            $this->play($no, $card, $color, !empty($in['say']));
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        array_unshift($g['deck'], ...$g['hands'][$no]);
        unset($g['hands'][$no]);
        $g['open'] = $g['open'] === $no ? null : $g['open'];
        if ($g['turn'] === $no) {
            $g['drawn'] = null;
            $this->turn($next);
        }
    }

    private function badge(int $no): array
    {
        return ['cards' => count($this->g['hands'][$no] ?? []), 'one' => in_array($no, $this->g['said'], true)];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['top' => end($g['pile']), 'under' => array_slice($g['pile'], -4, -1), 'color' => $g['color'], 'dir' => $g['dir'], 'need' => $g['need'], 'open' => $g['open'], 'deckLeft' => count($g['deck']), 'target' => $g['target'],
            'mine' => $me === null ? [] : $g['hands'][$me], 'drawn' => $me === $g['turn'] ? $g['drawn'] : null, 'shown' => $g['shown']];
    }

    private function legal(int $me): array
    {
        $g = $this->g;
        $on = $g['turn'] === $me;
        return ['turn' => $on, 'can' => $on ? array_values(array_unique(array_filter($g['hands'][$me], fn($c) => $this->fits($me, $c)))) : [], 'catch' => $g['open'] !== null && $g['open'] !== $me, 'say' => $g['open'] === $me];
    }
}
