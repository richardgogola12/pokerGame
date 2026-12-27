<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Kreslenie a hádanie: jeden kreslí, ostatní píšu, čo to je. Body má ten, kto uhádne, aj ten, kto kreslí.
 * Jeden riadok v poker_game_rounds je celá hra. Čiary sú zvlášť v poker_game_strokes, aby sa pri kreslení
 * nemusel prepisovať stav hry ani zamykať stôl.
 */
final class Kreslenie
{
    use RoomGame;

    private const KIND = 'kreslenie';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [1, 2, 3];
    public const FORM = ['goal' => ['Každý kreslí', [1 => 'raz', 2 => 'dvakrát', 3 => 'trikrát'], 2]];
    public const SEATS = 6;
    public const TIME = 80;
    public const TIME_LABEL = 'Čas na kresbu';
    public const BOTLESS = true;
    public const TIMES = [60, 80, 100, 120];
    public const POINTS = [10, 8, 7, 6, 5, 4, 3];  // podľa poradia, v akom hráči uhádli
    public const HARD = [0, 2, 4];                 // body navyše za náročnejšie slovo
    private const LOG = 60;
    public const MAX_MISSED = 2;
    private const PICK_TIME = 15000;
    private const MAX_BATCHES = 1500;
    private const LINES = [];

    /**
     * Stav v $g: players, queue (kto ešte bude kresliť), total (koľko kresieb), pts, gain, turn (kto kreslí), offer (tri slová),
     * level, word, words (použité), hints (odkryté pozície), until (koniec kreslenia), found (kto uhádol, v poradí),
     * near (miesto => tip, ktorému chýba kúsok), log, seq, shown, result, done.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        if (!in_array($goal, self::GOALS, true)) {
            throw new GameError('Skontrolujte dĺžku hry.');
        }
        return ['goal' => $goal, 'auto_bots' => 0];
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
                    'pick' => $this->pick(0, true),
                    'draw' => $this->now >= $this->g['until'] ? $this->closeWord() : $this->hint(),
                    default => $this->nextWord(),
                };
                continue;
            }
            $this->between();
            $nos = $this->payers((int)$this->t['entry']);
            if (count($nos) < 2) {
                $this->dropRound();
                return;
            }
            $this->start($nos);
        }
    }

    private function start(array $nos): void
    {
        $stake = (int)$this->t['entry'];
        $this->openRound('pick', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $pts = array_fill_keys($nos, 0);
        shuffle($nos);
        $this->r['pot'] = $stake * count($nos);
        $this->g += [
            'queue' => array_merge(...array_fill(0, $this->t['goal'], $nos)), 'total' => count($nos) * $this->t['goal'], 'pts' => $pts, 'gain' => [], 'offer' => [], 'level' => 0,
            'word' => '', 'words' => [], 'hints' => [], 'until' => 0, 'found' => [], 'near' => [], 'shown' => null, 'done' => 0,
        ];
        $this->openWord();
    }

    private function nextWord(): void
    {
        $g = &$this->g;
        if (!$this->r['stake']) {
            $this->seatWaiting();
            foreach ($this->ready() as $no) {
                if (!$this->dealt($no) && $g['queue']) {
                    // Kto príde neskôr, kreslí toľkokrát, koľko kôl ešte ostáva.
                    $turns = max(1, max(array_count_values($g['queue'])));
                    $least = min($g['pts']);
                    $this->enter($no, 0);
                    $g['pts'][$no] = $least;
                    array_push($g['queue'], ...array_fill(0, $turns, $no));
                    $g['total'] += $turns;
                }
            }
        }
        $g['round']++;
        $this->openWord();
    }

    private function openWord(): void
    {
        $g = &$this->g;
        $ready = $this->ready();
        while ($g['queue'] && !in_array($g['queue'][0], $ready, true)) {
            array_shift($g['queue']);
            $g['total']--;
        }
        if (!$g['queue']) {
            $this->finish();
            return;
        }
        $no = array_shift($g['queue']);
        Db::run('DELETE FROM poker_game_strokes WHERE table_id=? OR created_at<?', [$this->t['id'], intdiv($this->now, 1000) - 86400]);
        $g = ['turn' => $no, 'offer' => Sketch::offer($g['words']), 'word' => '', 'hints' => [], 'found' => [], 'near' => [], 'gain' => [], 'shown' => null] + $g;
        $g['seq']++;
        $this->r['stage'] = 'pick';
        $this->r['act_at'] = $this->now + self::PICK_TIME;
        $this->prankDeal();
        $this->notify($no, 'turn', 'Ste na rade s kreslením, vyberte si slovo.');
        $this->changed = true;
    }

    private function pick(int $level, bool $late = false): void
    {
        $g = &$this->g;
        if ($late) {
            $this->mark($g['turn']);
        }
        $g['level'] = $level;
        $g['word'] = $g['words'][] = $g['offer'][$level];
        $g['offer'] = [];
        $g['time'] = $this->t['turn_time'] * 1000;
        $g['until'] = $this->now + $g['time'];
        $g['seq']++;
        $this->r['stage'] = 'draw';
        $this->log($g['turn'], 'pick');
        $this->schedule();
    }

    /** Písmená sa odkryjú v polovici a v troch štvrtinách času. */
    private function schedule(): void
    {
        $g = $this->g;
        $all = $g['time'] ?? $this->t['turn_time'] * 1000;
        $letters = strlen(str_replace(' ', '', Words::plain($g['word'])));
        $max = $letters < 4 ? 0 : ($letters < 6 ? 1 : ($letters < 12 ? 2 : 4));
        $n = count($g['hints']);
        $at = $n < $max ? $g['until'] - $all + intdiv($all * [50, 68, 80, 90][$n], 100) : PHP_INT_MAX;
        $this->r['act_at'] = min($g['until'], max($at, $this->now + 1));
        $this->changed = true;
    }

    private function hint(): void
    {
        $free = [];
        foreach (str_split(Words::plain($this->g['word'])) as $i => $c) {
            if ($c !== ' ' && !in_array($i, $this->g['hints'], true)) {
                $free[] = $i;
            }
        }
        $this->g['hints'][] = $free[array_rand($free)];
        $this->schedule();
    }

    /** @return int[] kto teraz háda */
    private function guessers(): array
    {
        return array_values(array_filter(array_keys($this->g['players']), fn($no) => $no !== $this->g['turn'] && (in_array($no, $this->g['found'], true) || in_array($no, $this->ready(), true))));
    }

    private function guess(int $no, string $text): void
    {
        $g = &$this->g;
        unset($g['near'][$no]);
        if (!Words::same($text, $g['word'])) {
            if (Sketch::near($text, $g['word'])) {
                $g['near'][$no] = $text;
                $this->log($no, 'near');
            } else {
                $this->log($no, 'guess', ['text' => $text]);
            }
            return;
        }
        $p = self::POINTS[min(count($g['found']), count(self::POINTS) - 1)] + self::HARD[$g['level']];
        $g['found'][] = $no;
        $g['gain'][$no] = $p;
        $this->log($no, 'good', ['p' => $p]);
        if (!array_diff($this->guessers(), $g['found'])) {
            $this->closeWord();
            return;
        }
        // Keď už niekto uhádol, ostatným ostane najviac polovica času.
        if (count($g['found']) === 1) {
            $g['until'] = min($g['until'], $this->now + max(20000, intdiv($g['until'] - $this->now, 2)));
            $this->schedule();
        }
    }

    // ------------------------------------------------------------------ koniec kresby a hry

    private function closeWord(): void
    {
        $g = &$this->g;
        $all = count($this->guessers());
        if ($g['found'] && $all && isset($g['players'][$g['turn']])) {
            $g['gain'][$g['turn']] = (int)round((self::POINTS[0] + self::HARD[$g['level']]) * count($g['found']) / $all);
        }
        $g['shown'] = ['word' => $g['word'], 'by' => $g['turn'], 'gain' => $g['gain'], 'found' => count($g['found']), 'all' => $all];
        foreach ($g['gain'] as $no => $p) {
            $g['pts'][$no] += $p;
        }
        $g['gain'] = $g['near'] = [];
        $g['done']++;
        $g['seq']++;
        $this->log(0, 'end', ['word' => $g['word']]);
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now + 7000;
        $this->changed = true;
    }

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
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is && $top > 0, $g['pts'][$no] . ' b.', 6 * $g['done'] + ($is ? 10 : 0));
        }
        $this->r['winner_id'] = count($win) === 1 ? $g['players'][$win[0]] : null;
        $this->r['note'] = count($win) > 1 ? 'Remíza' : '';
        $rest = array_diff(array_keys($g['pts']), $win);
        $low = $rest ? min(array_intersect_key($g['pts'], array_flip($rest))) : 0;
        $last = array_values(array_filter($rest, static fn($no) => $g['pts'][$no] === $low));
        $this->prankResult($win, array_values($rest), count($last) === 1 ? [$last[0] => $win[0]] : []);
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
        unset($g['players'][$no], $g['pts'][$no], $g['gain'][$no], $g['near'][$no]);
        $before = count($g['queue']);
        $g['queue'] = array_values(array_diff($g['queue'], [$no]));
        $g['total'] -= $before - count($g['queue']);
        $g['found'] = array_values(array_diff($g['found'], [$no]));
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        if (count($g['players']) < 2) {
            $g['players'] ? $this->finish() : $this->cancel();
            return;
        }
        if ($this->r['stage'] === 'draw' && ($g['turn'] === $no || !array_diff($this->guessers(), $g['found']))) {
            $this->closeWord();
        } elseif ($this->r['stage'] === 'pick' && $g['turn'] === $no) {
            $g['total']--;
            $this->skip();
        }
    }

    /** Bez slova sa ide na ďalšiu kresbu, spraví to tick() hneď po tejto zmene. */
    private function skip(): void
    {
        $this->g['turn'] = null;
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now;
        $this->changed = true;
    }

    /** Kto kreslí alebo vyberá slovo a dá si pauzu, toho kresba sa preskočí. */
    private function paused(int $no, bool $out): void
    {
        if (!$out || !$this->playing($no)) {
            return;
        }
        if ($this->g['turn'] === $no && $this->r['stage'] === 'pick') {
            $this->g['total']--;
            $this->skip();
        } elseif ($this->r['stage'] === 'draw' && ($this->g['turn'] === $no || !array_diff($this->guessers(), $this->g['found']))) {
            $this->closeWord();
        }
    }

    private function cancel(): void
    {
        foreach (array_keys($this->g['players']) as $no) {
            $this->giveBack($no, (int)$this->r['stake']);
        }
        Db::run('DELETE FROM poker_game_strokes WHERE table_id=?', [$this->t['id']]);
        $this->r['note'] = 'Hra sa zrušila';
        $this->end(['cancelled' => true], 1500);
    }

    public function addBot(array $user): void
    {
        throw new GameError('Kresliť vedia iba ľudia, bot sa k tejto hre pridať nedá.');
    }

    // ------------------------------------------------------------------ príkazy hráčov

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $hand = (int)($in['hand'] ?? 0);
        if ($what === 'pick') {
            $this->check($hand, 'pick');
            $level = (int)($in['level'] ?? -1);
            if ($this->g['turn'] !== $no || !isset($this->g['offer'][$level])) {
                throw new GameError('Slovo teraz vybrať nemôžete.');
            }
            $this->pick($level);
        } elseif ($what === 'guess') {
            $this->check($hand, 'draw');
            $text = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['text'] ?? '')));
            if (!$this->dealt($no) || $this->g['turn'] === $no || in_array($no, $this->g['found'], true)) {
                throw new GameError('Teraz hádať nemôžete.');
            }
            if ($text === '' || mb_strlen($text) > 40) {
                throw new GameError('Tip môže mať najviac 40 znakov.');
            }
            $this->guess($no, $text);
        } elseif ($what === 'done') {
            $this->check($hand, 'draw');
            if ($this->g['turn'] !== $no) {
                throw new GameError('Teraz nekreslíte.');
            }
            $this->closeWord();
        } else {
            throw new GameError('Neznáma požiadavka.');
        }
        $this->seats[$no]['missed'] = 0;
    }

    /** Hádané slovo sa do chatu napísať nedá. */
    public static function hush(int $tableId, string $message): void
    {
        $e = new self($tableId, false);
        if ($e->r && $e->r['stage'] === 'draw' && Sketch::leaks($message, $e->g['word'])) {
            throw new GameError('Hádané slovo do chatu nepatrí. Tipuje sa do políčka pod kresbou.');
        }
    }

    /** Uloží ďalší kúsok kresby. Stôl sa pritom nezamyká. */
    public static function ink(int $tableId, int $userId, int $hand, string $data): void
    {
        if (!Sketch::valid($data)) {
            throw new GameError('Kresba sa nedá prečítať.');
        }
        $e = new self($tableId, false);
        if (!$e->r || $e->r['stage'] !== 'draw' || $e->handId() !== $hand || $e->g['turn'] !== $e->seatOf($userId) || $e->now > $e->g['until']) {
            throw new GameError('Čas na kreslenie sa skončil.');
        }
        if ((int)Db::value('SELECT COUNT(*) FROM poker_game_strokes WHERE table_id=? AND hand_id=?', [$tableId, $hand]) >= self::MAX_BATCHES) {
            throw new GameError('Na tento papier sa už viac nezmestí.');
        }
        Db::insert('strokes', ['table_id' => $tableId, 'hand_id' => $hand, 'data' => $data, 'created_at' => intdiv($e->now, 1000)]);
    }

    /** Kúsky kresby, ktoré prehliadač ešte nemá. */
    public static function sheet(int $tableId, int $hand, int $since): array
    {
        $rows = Db::all('SELECT id, data FROM poker_game_strokes WHERE table_id=? AND hand_id=? AND id>? ORDER BY id', [$tableId, $hand, $since]);
        return ['hand' => $hand, 'last' => $rows ? end($rows)['id'] : $since, 'data' => implode(';', array_column($rows, 'data'))];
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
                + ($in ? ['pts' => $g['pts'][$no] + ($g['gain'][$no] ?? 0), 'found' => in_array($no, $g['found'], true)] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $open = $g['shown'] !== null || $r['stage'] === 'done';
            $knows = $open || ($me !== null && $this->dealt($me) && ($g['turn'] === $me || in_array($me, $g['found'], true)));
            $mask = [];
            foreach ($g['word'] === '' ? [] : mb_str_split($g['word']) as $i => $c) {
                $mask[] = $c === ' ' ? ' ' : ($knows || in_array($i, $g['hints'], true) ? mb_strtoupper($c) : null);
            }
            $end = $r['stage'] === 'draw' ? $g['until'] : $r['act_at'];
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'word' => $mask, 'level' => $g['level'], 'round' => min($g['done'] + ($open ? 0 : 1), $g['total']), 'of' => $g['total'],
                'turn' => $r['stage'] === 'done' ? null : $g['turn'], 'seq' => $g['seq'], 'pot' => $r['pot'], 'left' => in_array($r['stage'], ['pick', 'draw'], true) ? max(0, $end - $this->now) : null,
                'span' => $r['stage'] === 'pick' ? self::PICK_TIME : $g['time'] ?? $this->t['turn_time'] * 1000, 'shown' => $g['shown'], 'result' => $g['result'], 'events' => $g['log'],
                'near' => $me !== null && $r['stage'] === 'draw' ? $g['near'][$me] ?? '' : '',
            ];
            if ($me !== null && $this->dealt($me) && !$this->seats[$me]['sit_out']) {
                if ($g['turn'] === $me && $r['stage'] === 'pick') {
                    $legal = ['do' => 'pick', 'words' => array_map(static fn($w, $i) => [$w, Sketch::LEVELS[$i], self::HARD[$i]], $g['offer'], array_keys($g['offer']))];
                } elseif ($r['stage'] === 'draw') {
                    $legal = $g['turn'] === $me ? ['do' => 'draw'] : (in_array($me, $g['found'], true) ? null : ['do' => 'guess']);
                }
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return 'Kresliť nevie, iba sa pozerá.';
    }
}
