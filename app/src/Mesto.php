<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Meno, mesto, zviera, vec. Padne písmeno a všetci píšu naraz. Kto má všetko prvý, nechá ostatným už len chvíľu.
 * Potom si hráči odpovede prejdú, sporné namietnu a stôl spočíta body. Jeden riadok v poker_game_rounds je celá hra.
 */
final class Mesto
{
    use RoomGame;

    private const KIND = 'mesto';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [3, 5, 8];
    public const CATS = ['Meno', 'Mesto', 'Zviera', 'Vec', 'Rastlina', 'Jedlo', 'Povolanie'];
    public const MODES = [4, 7];           // koľko okienok sa vypĺňa
    public const FORM = ['mode' => ['Okienka', ['4: meno, mesto, zviera, vec', '7: aj rastlina, jedlo, povolanie'], 0], 'goal' => ['Počet písmen', [3 => '3', 5 => '5', 8 => '8'], 5]];
    public const TIMES = [60, 90, 120];
    public const TIME = 90;
    public const TIME_LABEL = 'Čas na písmeno';
    public const BOTLESS = true;
    public const LETTERS = 'ABCDEFGHIJKLMNOPRSTUVZ';
    public const LAST = 10;                // sekundy, ktoré ostanú ostatným, keď je prvý hotový
    public const CHECK = 60;
    public const POINTS = [5, 10, 15];     // rovnaká, jedinečná a jediná platná odpoveď
    private const TEXT = 30;
    private const LOG = 40;
    private const MAX_MISSED = 2;
    private const LINES = [];

    /**
     * Stav v $g: players, of (počet písmen), cats (počet okienok), time (ms), pts, done, in (kto píše toto písmeno), letter, letters (použité), sheet [miesto => odpovede],
     * ready (kto je hotový), first (kto bol hotový prvý), until, against ["miesto:okienko" => kto namieta], shown (body za písmeno), seq, log, result.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        $mode = (int)($in['mode'] ?? 0);
        if (!in_array($goal, self::GOALS, true) || !isset(self::MODES[$mode])) {
            throw new GameError('Skontrolujte počet okienok a písmen.');
        }
        return ['goal' => $goal, 'mode' => $mode, 'auto_bots' => 0];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 30; $i++) {
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            if ($this->r && $this->r['stage'] !== 'done') {
                match ($this->r['stage']) {
                    'write' => $this->collect(),
                    'check' => $this->score(),
                    default => $this->g['done'] >= $this->g['of'] ? $this->finish() : $this->deal(),
                };
                continue;
            }
            $this->between();
            $nos = $this->payers((int)$this->t['entry']);
            if (count($nos) < self::MIN_SEATS) {
                $this->dropRound();
                return;
            }
            $this->start($nos);
        }
    }

    private function start(array $nos): void
    {
        $stake = (int)$this->t['entry'];
        $this->openRound('show', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $this->r['pot'] = $stake * count($nos);
        $this->g += [
            'of' => (int)$this->t['goal'], 'cats' => self::MODES[$this->t['mode']], 'time' => $this->t['turn_time'] * 1000, 'pts' => array_fill_keys($nos, 0), 'done' => 0, 'in' => [],
            'letter' => '', 'letters' => '', 'sheet' => [], 'ready' => [], 'first' => null, 'until' => 0, 'against' => [], 'shown' => null,
        ];
        $this->g['round'] = 0;
        $this->deal();
    }

    /** Padne ďalšie písmeno. */
    private function deal(): void
    {
        $g = &$this->g;
        if (!$this->r['stake'] && $g['done']) {
            $this->seatWaiting();
            foreach ($this->ready() as $no) {
                if (!$this->dealt($no)) {
                    $least = min($g['pts']);
                    $this->enter($no, 0);
                    $g['pts'][$no] = $least;
                }
            }
        }
        $in = array_values(array_filter($this->ready(), fn($no) => $this->dealt($no)));
        if (count($in) < self::MIN_SEATS) {
            $this->finish();
            return;
        }
        $left = str_split(str_replace(str_split($g['letters'] . ' '), '', self::LETTERS));
        $letter = $left[random_int(0, count($left) - 1)];
        $g = ['in' => $in, 'letter' => $letter, 'letters' => $g['letters'] . $letter, 'sheet' => array_fill_keys($in, array_fill(0, $g['cats'], '')), 'ready' => [], 'first' => null, 'against' => [], 'shown' => null] + $g;
        $g['round']++;
        $g['seq']++;
        // Písmeno sa chvíľu losuje, čas beží až potom.
        $this->r['stage'] = 'write';
        $this->r['act_at'] = $g['until'] = $this->now + 2500 + $g['time'];
        $this->prankDeal();
        $this->log(0, 'letter', ['c' => $letter]);
        foreach ($in as $no) {
            $this->notify($no, 'turn', "Padlo písmeno $letter, píšte.");
        }
    }

    /** @return int[] hráči písmena, ktorí nemajú pauzu */
    private function awake(): array
    {
        return array_values(array_filter($this->g['in'], fn($no) => !$this->seats[$no]['sit_out']));
    }

    private function allReady(): bool
    {
        return !array_diff($this->awake(), $this->g['ready']);
    }

    /** Čas na písanie sa skončil, odpovede idú na stôl. */
    private function collect(): void
    {
        $g = &$this->g;
        foreach ($g['in'] as $no) {
            if (implode('', $g['sheet'][$no]) === '') {
                $this->mark($no);
            }
        }
        $g['ready'] = [];
        $g['seq']++;
        $this->r['stage'] = 'check';
        $this->r['act_at'] = $this->now + self::CHECK * 1000;
        $this->log(0, 'check');
        $this->changed = true;
    }

    // ------------------------------------------------------------------ odpovede a body

    /** Začína sa odpoveď správnym písmenom? */
    private function fits(string $text): bool
    {
        return $text !== '' && str_starts_with(Words::plain($text), $this->g['letter']);
    }

    /** Odpoveď neplatí, keď proti nej namieta viac ako polovica ostatných. */
    private function rejected(int $no, int $cat): bool
    {
        $others = array_diff($this->g['in'], [$no]);
        $against = array_intersect($this->g['against']["$no:$cat"] ?? [], $others);
        $votes = array_unique(array_merge(array_diff($this->awake(), [$no]), $against));
        return count($against) * 2 > count($votes);
    }

    /** @return array<int,int[]> body hráčov po okienkach */
    private function points(): array
    {
        $g = $this->g;
        $out = array_fill_keys($g['in'], array_fill(0, $g['cats'], 0));
        for ($cat = 0; $cat < $g['cats']; $cat++) {
            $valid = [];
            foreach ($g['in'] as $no) {
                $text = $g['sheet'][$no][$cat];
                if ($this->fits($text) && !$this->rejected($no, $cat)) {
                    $valid[$no] = preg_replace('/[^\p{L}\p{N}]+/u', '', Words::plain($text));
                }
            }
            $same = array_count_values($valid);
            foreach ($valid as $no => $word) {
                $out[$no][$cat] = self::POINTS[count($valid) === 1 ? 2 : ($same[$word] > 1 ? 0 : 1)];
            }
        }
        return $out;
    }

    private function score(): void
    {
        $g = &$this->g;
        $points = $this->points();
        $gain = array_map('array_sum', $points);
        foreach ($gain as $no => $p) {
            $g['pts'][$no] += $p;
        }
        $g['shown'] = ['points' => $points, 'gain' => $gain];
        $g['done']++;
        $g['seq']++;
        $best = max($gain);
        $this->log((int)array_search($best, $gain, true), 'end', ['p' => $best]);
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now + 9000;
        $this->changed = true;
    }

    // ------------------------------------------------------------------ koniec hry

    private function finish(): void
    {
        $g = &$this->g;
        $top = max($g['pts']);
        $win = $top > 0 ? array_keys($g['pts'], $top, true) : array_keys($g['pts']);
        $pot = (int)$this->r['pot'];
        $share = intdiv($pot, count($win));
        $won = [];
        foreach ($g['players'] as $no => $uid) {
            $is = in_array($no, $win, true);
            $won[$no] = $is ? $share + ($no === $win[0] ? $pot - $share * count($win) : 0) : 0;
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is && $top > 0, $g['pts'][$no] . ' b.', 7 * $g['done'] + ($is && $top > 0 ? 10 : 0));
        }
        $this->r['winner_id'] = count($win) === 1 ? $g['players'][$win[0]] : null;
        $this->r['note'] = count($win) > 1 ? 'Remíza' : '';
        $rest = array_values(array_diff(array_keys($g['pts']), $win));
        $low = $rest ? min(array_intersect_key($g['pts'], array_flip($rest))) : 0;
        $last = array_values(array_filter($rest, static fn($no) => $g['pts'][$no] === $low));
        $this->prankResult($win, $rest, count($last) === 1 ? [$last[0] => $win[0]] : []);
        $this->end(['win' => $win, 'won' => $won, 'pts' => $g['pts']], 10000);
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
        unset($g['players'][$no], $g['pts'][$no], $g['sheet'][$no], $g['shown']['points'][$no], $g['shown']['gain'][$no]);
        $g['in'] = array_values(array_diff($g['in'], [$no]));
        $g['ready'] = array_values(array_diff($g['ready'], [$no]));
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        if (!$g['players']) {
            $this->cancel();
        } elseif (count($g['players']) < self::MIN_SEATS) {
            $this->finish();
        } elseif (count($g['in']) < self::MIN_SEATS && $this->r['stage'] !== 'show') {
            // Písmeno nemá kto dohrať, ide sa na ďalšie.
            $g['shown'] = null;
            $g['done']++;
            $this->r['stage'] = 'show';
            $this->r['act_at'] = $this->now;
        } else {
            $this->hurry();
        }
    }

    /** Keď sú hotoví všetci, nečaká sa na koniec času. */
    private function hurry(): void
    {
        if (!$this->awake() || !$this->allReady()) {
            return;
        }
        if ($this->r['stage'] === 'write') {
            $this->collect();
        } elseif ($this->r['stage'] === 'check') {
            $this->score();
        }
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->playing($no)) {
            $this->hurry();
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

    public function addBot(array $user): void
    {
        throw new GameError('Túto hru hrajú iba ľudia, bot sa k nej pridať nedá.');
    }

    // ------------------------------------------------------------------ príkazy hráčov

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $this->check((int)($in['hand'] ?? 0), ['save' => 'write', 'finish' => 'write', 'object' => 'check', 'done' => 'check'][$what] ?? '');
        $g = &$this->g;
        if (!$this->dealt($no) || !in_array($no, $g['in'], true)) {
            throw new GameError('Toto písmeno nehráte.');
        }
        if ($what === 'save' || $what === 'finish') {
            if (in_array($no, $g['ready'], true)) {
                throw new GameError('Svoj papier ste už odovzdali.');
            }
            $g['sheet'][$no] = $this->sheet((string)($in['text'] ?? ''));
            $this->changed = true;
            if ($what === 'finish') {
                foreach ($g['sheet'][$no] as $i => $text) {
                    if (!$this->fits($text)) {
                        throw new GameError($text === '' ? 'Ešte chýba ' . mb_strtolower(self::CATS[$i]) . '.' : "$text sa nezačína na {$g['letter']}.");
                    }
                }
                $g['ready'][] = $no;
                $this->log($no, 'finish');
                if ($g['first'] === null) {
                    $g['first'] = $no;
                    $this->r['act_at'] = $g['until'] = min($g['until'], $this->now + self::LAST * 1000);
                    $g['seq']++;
                }
                $this->hurry();
            }
        } elseif ($what === 'object') {
            $who = (int)($in['seat'] ?? 0);
            $cat = (int)($in['cat'] ?? -1);
            if ($who === $no || !in_array($who, $g['in'], true) || !isset($g['sheet'][$who][$cat]) || !$this->fits($g['sheet'][$who][$cat])) {
                throw new GameError('Proti tejto odpovedi sa namietať nedá.');
            }
            $list = $g['against']["$who:$cat"] ?? [];
            $g['against']["$who:$cat"] = in_array($no, $list, true) ? array_values(array_diff($list, [$no])) : [...$list, $no];
            $this->changed = true;
        } else {
            $g['ready'] = array_values(array_unique([...$g['ready'], $no]));
            $this->changed = true;
            $this->hurry();
        }
        $this->seats[$no]['missed'] = 0;
    }

    /** Odpovede prídu ako riadky textu, jeden na okienko. @return string[] */
    private function sheet(string $text): array
    {
        $rows = explode("\n", $text);
        $out = [];
        for ($i = 0; $i < $this->g['cats']; $i++) {
            $out[] = mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $rows[$i] ?? '')), 0, self::TEXT);
        }
        return $out;
    }

    // ------------------------------------------------------------------ pohľad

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
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id'])
                + ($in ? ['pts' => $g['pts'][$no], 'plays' => in_array($no, $g['in'], true), 'ready' => in_array($no, $g['ready'], true), 'filled' => count(array_filter($g['sheet'][$no] ?? [], fn($x) => $x !== ''))] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $stage = $r['stage'];
            $open = $stage === 'check' || $g['shown'] !== null;
            $play = $me !== null && $this->dealt($me) && in_array($me, $g['in'], true);
            $bad = [];
            foreach ($open ? $g['sheet'] : [] as $no => $list) {
                foreach ($list as $cat => $text) {
                    if (!$this->fits($text) || $this->rejected($no, $cat)) {
                        $bad[] = "$no:$cat";
                    }
                }
            }
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $stage, 'round' => $g['round'], 'of' => $g['of'], 'seq' => $g['seq'], 'turn' => null, 'pot' => $r['pot'], 'letter' => $g['letter'],
                'cats' => array_slice(self::CATS, 0, $g['cats']), 'first' => $g['first'], 'left' => in_array($stage, ['write', 'check'], true) ? max(0, $r['act_at'] - $this->now) : null,
                'span' => $stage === 'check' ? self::CHECK * 1000 : ($g['first'] === null ? $g['time'] : self::LAST * 1000),
                'sheet' => $open ? $g['sheet'] : null, 'against' => $open ? array_filter($g['against']) : null, 'bad' => $bad, 'mine' => $play && $stage === 'write' ? $g['sheet'][$me] : null,
                'shown' => $g['shown'], 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($play && !$this->seats[$me]['sit_out'] && in_array($stage, ['write', 'check'], true)) {
                $legal = ['do' => $stage, 'ready' => in_array($me, $g['ready'], true)];
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal'], 'mode' => $this->t['mode']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return '';
    }
}
