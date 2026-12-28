<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Slovný futbal s bombou. Hráč s bombou musí napísať slovo na posledné písmeno predošlého a bomba letí ďalej.
 * Ako dlho bude bomba horieť, je náhoda, ale všetci pri stole vidia, koľko sekúnd ešte ostáva. Komu vybuchne v ruke, príde o život.
 * Jeden riadok v poker_game_rounds je celá hra, bank berie posledný živý.
 */
final class Futbal
{
    use RoomGame;

    private const KIND = 'futbal';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 5;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [1, 2, 3, 5];
    public const FORM = ['goal' => ['Životy', [1 => '1, rýchla hra', 2 => '2', 3 => '3', 5 => '5, dlhá hra'], 3]];
    public const TIMES = [20, 30, 45, 60];
    public const TIME = 45;
    public const TIME_LABEL = 'Bomba horí najviac';
    public const LONG = 10;                // od koľkých písmen slovo vráti stratený život
    public const GRACE = 4000;             // po prihrávke bomba určite chvíľu nevybuchne
    private const BOOM = 4000;
    private const LOG = 60;
    public const MAX_MISSED = 4;

    private const LINES = [
        'pass' => ['Na, drž!', 'Horúce, horúce!', 'Tu máš darček. 🎁', '😅', '😎'],
        'boom' => ['Au!', 'Mal som to na jazyku…', 'Kto to sem dal?!', '😵', '😡'],
        'luck' => ['Tesné!', 'Uf.', '😂'],
    ];

    /**
     * Stav v $g: players, max (životov na začiatku), lives [miesto => životy], order (vyradení po poradí), word a by (posledné slovo a kto ho napísal), last (to isté bez dĺžňov),
     * used (všetky použité slová), words a best (počet slov a najdlhšie slovo hráča), lit (kedy sa bomba zapálila), bomb (kedy vybuchne), turn, seq, log, result.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        if (!in_array($goal, self::GOALS, true)) {
            throw new GameError('Skontrolujte počet životov.');
        }
        return ['goal' => $goal];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 40; $i++) {
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            if ($this->r && $this->r['stage'] === 'play') {
                $this->timeout();
                continue;
            }
            if ($this->r && $this->r['stage'] === 'boom') {
                $this->light($this->heir($this->g['by']));
                continue;
            }
            $this->between();
            $nos = $this->payers((int)$this->t['entry']);
            if (count($nos) < 2 || !$this->humans($nos)) {
                $this->dropRound();
                return;
            }
            $this->start($nos);
        }
    }

    private function start(array $nos): void
    {
        $stake = (int)$this->t['entry'];
        $this->openRound('play', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $this->r['pot'] = $stake * count($nos);
        $this->g += ['max' => (int)$this->t['goal'], 'lives' => array_fill_keys($nos, (int)$this->t['goal']), 'order' => [], 'word' => '', 'last' => '', 'by' => null, 'used' => [],
            'words' => array_fill_keys($nos, 0), 'best' => array_fill_keys($nos, ''), 'lit' => 0, 'bomb' => 0];
        $this->prankDeal();
        $this->light($nos[array_rand($nos)], 2000);
    }

    /** @return int[] miesta hráčov, ktorí ešte majú život */
    private function alive(): array
    {
        return array_keys(array_filter($this->g['lives']));
    }

    /** Bombu dostáva ten, komu vybuchla, a keď už nehrá, ďalší po ňom. */
    private function heir(int $no): int
    {
        return ($this->g['lives'][$no] ?? 0) > 0 ? $no : self::after($no, $this->alive());
    }

    /** Nová bomba a nové začiatočné slovo. */
    private function light(int $no, int $delay = 0): void
    {
        $g = &$this->g;
        for ($i = 0, $plain = ''; $i < 200 && ($plain === '' || isset($g['used'][$plain]) || in_array($plain[-1], ['i', 'y', 'x', 'g', 'f'], true)); $i++) {
            $plain = array_rand(Slova::bots());
        }
        $g['used'][$plain] = 1;
        $g['word'] = Slova::bots()[$plain];
        $g['last'] = $plain;
        $g['by'] = null;
        $g['lit'] = $this->now + $delay;
        $max = $this->t['turn_time'] * 1000;
        $g['bomb'] = $g['lit'] + ($this->humans($this->alive()) ? random_int(intdiv($max, 3), $max) : random_int(3000, 9000));
        $this->log($no, 'lit', ['w' => $g['word']]);
        $this->give($no, $delay);
    }

    private function give(int $no, int $delay = 0): void
    {
        $g = &$this->g;
        $g['turn'] = $no;
        $g['seq']++;
        $s = $this->seats[$no];
        // Kto bombu práve chytil, má vždy aspoň chvíľu na jedno slovo.
        $g['bomb'] = max($g['bomb'], $this->now + $delay + ($this->humans($this->alive()) ? self::GRACE : 1200));
        $at = $g['bomb'];
        if ($s['is_bot']) {
            $stars = Bot::style($s['username'])['stars'];
            $think = $this->humans($this->alive()) ? random_int(1600, [0, 7500, 5500, 4000][$stars]) : random_int(500, 1100);
            $at = min($at, $this->now + $delay + $think);
        } elseif ($s['sit_out']) {
            $at = $g['bomb'] = $this->now + $delay + 1500;
        }
        $this->r['stage'] = 'play';
        $this->r['act_at'] = $at;
        $this->changed = true;
    }

    private function timeout(): void
    {
        $g = $this->g;
        $no = $g['turn'];
        if ($g['bomb'] <= $this->now) {
            $this->boom($no);
            return;
        }
        $word = $this->think($no);
        if ($word === null) {
            $this->r['act_at'] = $g['bomb']; // na nič neprišiel a čaká, či nevybuchne
            $this->changed = true;
            return;
        }
        $this->pass($no, $word, Slova::bots()[$word]);
    }

    /** Slovo bota. Najlepší boti radi prihrajú písmeno, na ktoré sa ťažko hľadá. */
    private function think(int $no): ?string
    {
        $stars = Bot::style($this->seats[$no]['username'])['stars'];
        if (random_int(1, 100) <= [0, 14, 8, 4][$stars]) {
            return null;
        }
        $next = Slova::next($this->g['last']);
        $list = array_values(array_filter(array_keys(Slova::bots()), fn($w) => Slova::follows($w, $next) && !isset($this->g['used'][$w])));
        if (!$list) {
            return null;
        }
        $best = null;
        for ($i = 0; $i < $stars; $i++) {
            $w = $list[array_rand($list)];
            if ($best === null || strpos('aotnkresvmpldhczbjuigfyxqw', $w[-1]) > strpos('aotnkresvmpldhczbjuigfyxqw', $best[-1])) {
                $best = $w;
            }
        }
        return $best;
    }

    // ------------------------------------------------------------------ priebeh

    private function pass(int $no, string $plain, string $word): void
    {
        $g = &$this->g;
        $g['used'][$plain] = 1;
        $g['words'][$no]++;
        $g['word'] = $word;
        $g['last'] = $plain;
        $g['by'] = $no;
        if (strlen($plain) > strlen(Words::plain($g['best'][$no]))) {
            $g['best'][$no] = $word;
        }
        $heal = strlen($plain) >= self::LONG && $g['lives'][$no] < $g['max'];
        $g['lives'][$no] += $heal ? 1 : 0;
        $this->log($no, 'word', ['w' => $word, 'heal' => $heal]);
        $this->say($no, $g['bomb'] - $this->now < 1500 ? 'luck' : 'pass', 8);
        $this->give(self::after($no, $this->alive()));
    }

    private function boom(int $no): void
    {
        $g = &$this->g;
        $g['lives'][$no]--;
        $g['turn'] = null;
        $g['by'] = $no;
        $g['seq']++;
        $this->mark($no);
        $this->log($no, 'boom', ['left' => $g['lives'][$no], 'on' => $g['last']]);
        $this->say($no, 'boom', 50);
        if (!$g['lives'][$no]) {
            $g['order'][] = $no;
            if (count($this->alive()) === 1) {
                $this->finish($this->alive()[0]);
                return;
            }
        }
        $this->r['stage'] = 'boom';
        $this->r['act_at'] = $this->now + self::BOOM;
    }

    private function finish(int $winner): void
    {
        $g = &$this->g;
        $pot = (int)$this->r['pot'];
        $won = [];
        foreach ($g['players'] as $no => $uid) {
            $won[$no] = $no === $winner ? $pot : 0;
            $n = $g['words'][$no];
            $this->settle($no, (int)$this->r['stake'], $won[$no], $no === $winner, "Slová: $n" . ($n ? ", najdlhšie {$g['best'][$no]}" : ''), min(40, 6 + 2 * $n) + ($no === $winner ? 12 : 0));
        }
        $this->r['winner_id'] = $g['players'][$winner];
        $rest = array_values(array_diff(array_keys($g['players']), [$winner]));
        $out = array_values(array_intersect($g['order'], $rest));
        $this->prankResult([$winner], $rest, $out ? [$out[0] => $winner] : []);
        $this->end(['win' => $winner, 'won' => $won, 'words' => $g['words'], 'best' => $g['best']], 9000);
    }

    private function swappable(int $no): bool
    {
        return !$this->r['stake'] && $this->g['turn'] !== $no && $this->g['lives'][$no] > 0;
    }

    private function gone(int $no): void
    {
        $g = &$this->g;
        if ($this->kicked) {
            $this->giveBack($no, (int)$this->r['stake']);
            $this->r['pot'] -= $this->r['stake'];
        } else {
            $this->settle($no, (int)$this->r['stake'], 0, false, 'Odchod počas hry', 0);
        }
        $next = self::after($no, array_diff($this->alive(), [$no]) ?: [$no]);
        foreach (['players', 'lives', 'words', 'best'] as $k) {
            unset($g[$k][$no]);
        }
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        if (!array_filter($g['players'], fn($uid) => !$this->isBot($uid))) {
            $this->cancel();
        } elseif (count($this->alive()) < 2) {
            $this->finish($this->alive()[0]);
        } elseif ($g['turn'] === $no) {
            $this->give($next);
        }
    }

    private function cancel(): void
    {
        foreach (array_keys($this->g['players']) as $no) {
            $this->giveBack($no, (int)$this->r['stake']);
        }
        $this->r['note'] = 'Hra sa zrušila';
        $this->end(['cancelled' => true], 1500);
    }

    // ------------------------------------------------------------------ príkazy a pohľad

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $this->check((int)($in['hand'] ?? 0), ($in['action'] ?? '') === 'word' ? 'play' : '', (int)($in['seq'] ?? -1));
        $g = $this->g;
        if ($g['turn'] !== $no || !$this->dealt($no)) {
            throw new GameError('Bombu má niekto iný.');
        }
        $word = mb_strtolower(trim((string)($in['text'] ?? '')));
        $plain = Slova::plain($word);
        if ($plain === null) {
            throw new GameError('Napíšte jedno slovo, aspoň ' . Slova::MIN . ' písmená.');
        }
        $next = Slova::next($g['last']);
        if (!Slova::follows($plain, $next)) {
            throw new GameError('Slovo sa musí začínať na ' . self::letters($next) . '.');
        }
        if (isset($g['used'][$plain])) {
            throw new GameError("Slovo $word už padlo.");
        }
        if (!Slova::known($plain)) {
            throw new GameError("Slovo $word nie je v slovníku. Skúste základný tvar.");
        }
        $this->seats[$no]['missed'] = 0;
        $this->pass($no, $plain, $word);
    }

    private static function letters(array $next): string
    {
        return implode(' alebo ', array_map('strtoupper', $next));
    }

    private function render(array $user, int $chatSince): array
    {
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $seats = [];
        foreach (array_keys($this->seats) as $no) {
            $in = $this->dealt($no);
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id']) + ($in ? ['lives' => $g['lives'][$no], 'words' => $g['words'][$no]] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'turn' => $g['turn'], 'seq' => $g['seq'], 'pot' => $r['pot'], 'lives' => $g['max'],
                'word' => $g['word'], 'by' => $r['stage'] === 'play' ? $g['by'] : null, 'letter' => self::letters(Slova::next($g['last'])), 'count' => count($g['used']),
                'left' => $r['stage'] === 'play' ? max(0, $g['bomb'] - $this->now) : null, 'span' => max(1, $g['bomb'] - $g['lit']), 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($me !== null && $g['turn'] === $me && !$this->seats[$me]['sit_out']) {
                $legal = ['do' => 'word'];
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Dlho hľadá slová a bomba mu často vybuchne.', 'Slová pozná a prihráva svižne.', 'Prihráva rýchlo a na písmená, na ktoré sa ťažko hľadá.'][$stars];
    }
}
