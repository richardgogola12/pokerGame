<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Človeče, nehnevaj sa. Poloha figúrky je počet políčok od vlastného štartu: -1 = doma, 0 až 39 = na dráhe, od 40 = v cieli.
 * Kto hodí šestku, hádže znova. Na figúrku súpera sa dá vstúpiť, vtedy sa vracia domov a letí po nej paradajka.
 * Jeden riadok v poker_game_rounds je celá hra, vyhráva ten, kto má prvý všetky figúrky v cieli.
 */
final class Clovece
{
    use RoomGame {
        configure as private change;
    }

    private const KIND = 'clovece';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 4;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [2, 3, 4];
    public const FORM = ['goal' => ['Počet figúrok', [2 => '2, krátka hra', 3 => '3', 4 => '4, klasika'], 4]];
    public const TIMES = [10, 15, 20, 30];
    public const TIME = 20;
    public const TRACK = 40;
    public const TRIES = 3;                // hody, keď nemá hráč na dráhe žiadnu figúrku
    private const LOG = 60;
    public const MAX_MISSED = 3;

    private const LINES = [
        'hit' => ['Človeče, nehnevaj sa! 🍅', 'Stál si mi v ceste.', '😂', '😎'],
        'ouch' => ['Toto ti vrátim!', 'Bol som skoro doma…', '😡', '😮'],
        'home' => ['Doma je doma.', '👏'],
    ];

    /**
     * Stav v $g: players, size (figúrok na hráča), pieces [miesto => polohy], tries (koľko hodov ostáva bez figúrky na dráhe), roll (hod čakajúci
     * na ťah), dice (posledný hod {seat, d, x}), hits (vyhodené figúrky), turn, seq, log, result.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        if (!in_array($goal, self::GOALS, true)) {
            throw new GameError('Skontrolujte počet figúrok.');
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
            if ($this->r && $this->r['stage'] !== 'done') {
                $this->timeout();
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
        $this->openRound('roll', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $n = (int)$this->t['goal'];
        $this->r['pot'] = $stake * count($nos);
        $this->g += ['size' => $n, 'pieces' => array_fill_keys($nos, array_fill(0, $n, -1)), 'tries' => 0, 'roll' => 0, 'dice' => null, 'hits' => array_fill_keys($nos, 0)];
        $this->prankDeal();
        $first = $nos[array_rand($nos)];
        $this->log($first, 'start');
        $this->turn($first, 1500);
    }

    /** Štart hráča na spoločnej dráhe. Pri dvoch miestach sedia hráči oproti sebe. */
    public static function color(int $no, int $seats): int
    {
        return $seats === 2 ? ($no - 1) * 2 : $no - 1;
    }

    private function cell(int $no, int $pos): ?int
    {
        return $pos >= 0 && $pos < self::TRACK ? (self::color($no, (int)$this->t['max_seats']) * 10 + $pos) % self::TRACK : null;
    }

    // ------------------------------------------------------------------ ťah

    private function turn(int $no, int $delay = 0): void
    {
        $this->g['tries'] = $this->stuck($no) ? self::TRIES : 1;
        $this->g['roll'] = 0;
        $this->go($no, 'roll', $delay);
    }

    /** Nemá hráč na dráhe nič, čím by sa vedel pohnúť bez šestky? */
    private function stuck(int $no): bool
    {
        for ($d = 1; $d <= 5; $d++) {
            if ($this->moves($no, $d)) {
                return false;
            }
        }
        return true;
    }

    private function go(int $no, string $stage, int $delay = 0): void
    {
        $g = &$this->g;
        $fresh = $g['turn'] !== $no;
        $g['turn'] = $no;
        $g['seq']++;
        $s = $this->seats[$no];
        $this->r['stage'] = $stage;
        $this->r['act_at'] = $this->now + $delay + ($s['is_bot'] ? random_int(700, 1200) : ($s['sit_out'] ? 700 : $this->t['turn_time'] * 1000));
        $this->changed = true;
        if ($fresh && !$s['is_bot'] && !$s['sit_out']) {
            $this->notify($no, 'turn', 'Ste na ťahu, hádžte kockou.');
        }
    }

    /** @return int[] ktoré figúrky sa s hodom $d môžu pohnúť */
    private function moves(int $no, int $d): array
    {
        $own = $this->g['pieces'][$no];
        $out = [];
        foreach ($own as $k => $pos) {
            $to = $pos === -1 ? ($d === 6 ? 0 : null) : $pos + $d;
            if ($to !== null && $to < self::TRACK + $this->g['size'] && !in_array($to, $own, true)) {
                $out[] = $k;
            }
        }
        return $out;
    }

    private function roll(int $no): void
    {
        $g = &$this->g;
        $d = random_int(1, 6);
        $g['dice'] = ['seat' => $no, 'd' => $d, 'x' => ($g['dice']['x'] ?? 0) + 1];
        $g['tries']--;
        $moves = $this->moves($no, $d);
        $this->log($no, 'roll', ['d' => $d, 'go' => (bool)$moves]);
        $g['roll'] = $d;
        if (!$moves) {
            if ($d === 6) {
                $g['tries'] = 1;
            }
            $g['tries'] > 0 ? $this->go($no, 'roll', 500) : $this->pass($no);
            return;
        }
        // Rovnocenné figúrky doma netreba vyberať, jediná možnosť sa zahrá sama.
        $own = $g['pieces'][$no];
        if (count(array_unique(array_map(static fn($k) => $own[$k], $moves))) === 1) {
            $this->move($no, $moves[0]);
            return;
        }
        $this->go($no, 'move', 500);
    }

    private function move(int $no, int $k): void
    {
        $g = &$this->g;
        $d = $g['roll'];
        $from = $g['pieces'][$no][$k];
        $to = $from === -1 ? 0 : $from + $d;
        $g['pieces'][$no][$k] = $to;
        $hit = null;
        $cell = $this->cell($no, $to);
        foreach ($cell === null ? [] : $g['pieces'] as $o => $list) {
            foreach ($o === $no ? [] : $list as $j => $pos) {
                if ($this->cell($o, $pos) === $cell) {
                    $g['pieces'][$o][$j] = -1;
                    $g['hits'][$no]++;
                    $hit = [$o, $j, $pos];
                }
            }
        }
        $this->log($no, 'move', ['k' => $k, 'from' => $from, 'to' => $to, 'hit' => $hit]);
        if ($hit) {
            $this->say($no, 'hit', 45);
            $this->say($hit[0], 'ouch', 45);
        } elseif ($to >= self::TRACK) {
            $this->say($no, 'home', 25);
        }
        if (min($g['pieces'][$no]) >= self::TRACK) {
            $this->finish($no);
            return;
        }
        $walk = 350 + 130 * ($from === -1 ? 1 : $d) + ($hit ? 900 : 0);
        if ($d === 6) {
            $g['tries'] = 1;
            $g['roll'] = 0;
            $this->go($no, 'roll', $walk);
            return;
        }
        $this->pass($no, $walk);
    }

    private function pass(int $no, int $delay = 600): void
    {
        $this->turn(self::after($no, array_keys($this->g['players'])), $delay);
    }

    // ------------------------------------------------------------------ vypršaný čas a boti

    private function timeout(): void
    {
        $g = $this->g;
        $no = $g['turn'];
        $bot = (bool)$this->seats[$no]['is_bot'];
        if (!$bot) {
            $this->mark($no);
        }
        if ($this->r['stage'] === 'roll') {
            $this->roll($no);
            return;
        }
        $this->move($no, $this->choose($no, $bot ? Bot::style($this->seats[$no]['username'])['stars'] : 2));
    }

    private function choose(int $no, int $stars): int
    {
        $g = $this->g;
        $d = $g['roll'];
        $score = [];
        foreach ($this->moves($no, $d) as $k) {
            $from = $g['pieces'][$no][$k];
            $to = $from === -1 ? 0 : $from + $d;
            $cell = $this->cell($no, $to);
            $s = $to / 8 + ($from === -1 ? 9 : 0) + ($to >= self::TRACK && $from < self::TRACK ? 12 : 0) - ($from >= self::TRACK ? 4 : 0);
            foreach ($g['pieces'] as $o => $list) {
                foreach ($o === $no ? [] : $list as $pos) {
                    $at = $this->cell($o, $pos);
                    if ($at === null) {
                        continue;
                    }
                    if ($at === $cell) {
                        $s += 14 + $pos / 3;
                    } elseif ($stars === 3 && $cell !== null && ($gap = ($cell - $at + self::TRACK) % self::TRACK) <= 6 && $pos + $gap < self::TRACK) {
                        $s -= 3 + $to / 8; // súper by ma vedel vyhodiť
                    }
                    if ($stars === 3 && ($mine = $this->cell($no, $from)) !== null && ($mine - $at + self::TRACK) % self::TRACK <= 6) {
                        $s += 2 + $from / 8;
                    }
                }
            }
            $score[$k] = $s + ($stars === 1 ? random_int(0, 25) : random_int(0, 2));
        }
        return (int)array_search(max($score), $score, true);
    }

    // ------------------------------------------------------------------ koniec hry

    /** Koľko políčok už má hráč za sebou, na poradie porazených. */
    private function progress(int $no): int
    {
        return array_sum(array_map(static fn($p) => $p + 1, $this->g['pieces'][$no]));
    }

    private function finish(int $winner): void
    {
        $g = &$this->g;
        $pot = (int)$this->r['pot'];
        $won = $far = [];
        foreach ($g['players'] as $no => $uid) {
            $home = count(array_filter($g['pieces'][$no], static fn($p) => $p >= self::TRACK));
            $won[$no] = $no === $winner ? $pot : 0;
            $far[$no] = $this->progress($no);
            $this->settle($no, (int)$this->r['stake'], $won[$no], $no === $winner, "v cieli $home z {$g['size']}, vyhodil {$g['hits'][$no]}×", 6 * $g['size'] + ($no === $winner ? 12 : 0));
        }
        $this->r['winner_id'] = $g['players'][$winner];
        $rest = array_values(array_diff(array_keys($g['players']), [$winner]));
        asort($far);
        $last = array_key_first($far);
        $this->prankResult([$winner], $rest, $rest ? [$last => $winner] : []);
        $this->end(['win' => $winner, 'won' => $won, 'hits' => $g['hits']], 9000);
    }

    /** Od počtu miest závisí, kde má kto štart, preto sa počas hry nemení. */
    public function configure(array $user, array $in): void
    {
        if ($this->r && $this->r['stage'] !== 'done' && (int)($in['seats'] ?? 0) !== (int)$this->t['max_seats']) {
            throw new GameError('Počet miest sa dá zmeniť až po skončení hry.');
        }
        $this->change($user, $in);
    }

    private function swappable(int $no): bool
    {
        return !$this->r['stake'] && $this->g['turn'] !== $no;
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
        foreach (['players', 'pieces', 'hits'] as $k) {
            unset($g[$k][$no]);
        }
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        $humans = array_filter($g['players'], fn($uid) => !$this->isBot($uid));
        if (!$humans) {
            $this->cancel();
        } elseif (count($g['players']) < 2) {
            $this->finish(array_key_first($g['players']));
        } elseif ($g['turn'] === $no) {
            $this->pass($no);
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
        $what = (string)($in['action'] ?? '');
        $this->check((int)($in['hand'] ?? 0), ['roll' => 'roll', 'move' => 'move'][$what] ?? '', (int)($in['seq'] ?? -1));
        if ($this->g['turn'] !== $no || !$this->dealt($no)) {
            throw new GameError('Teraz nie ste na rade.');
        }
        if ($what === 'roll') {
            $this->roll($no);
        } else {
            $k = (int)($in['piece'] ?? -1);
            if (!in_array($k, $this->moves($no, $this->g['roll']), true)) {
                throw new GameError('Touto figúrkou sa teraz pohnúť nedá.');
            }
            $this->move($no, $k);
        }
        $this->seats[$no]['missed'] = 0;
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
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id']) + ['color' => self::color($no, (int)$this->t['max_seats'])]
                + ($in ? ['pieces' => $g['pieces'][$no], 'home' => count(array_filter($g['pieces'][$no], static fn($p) => $p >= self::TRACK)), 'hits' => $g['hits'][$no]] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $turn = $g['turn'];
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'turn' => $turn, 'seq' => $g['seq'], 'pot' => $r['pot'], 'size' => $g['size'], 'dice' => $g['dice'], 'roll' => $g['roll'], 'tries' => $g['tries'],
                'left' => $turn !== null && !($this->seats[$turn]['is_bot'] ?? true) ? max(0, $r['act_at'] - $this->now) : null, 'span' => $this->t['turn_time'] * 1000, 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($me !== null && $turn === $me && !$this->seats[$me]['sit_out']) {
                $legal = ['do' => $r['stage']] + ($r['stage'] === 'move' ? ['moves' => $this->moves($me, $g['roll'])] : []);
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Posúva figúrky, ako mu napadne.', 'Rád vyhadzuje a ponáhľa sa domov.', 'Vyhadzuje, uteká a nikdy nezastane tam, kde ho viete dobehnúť.'][$stars];
    }
}
