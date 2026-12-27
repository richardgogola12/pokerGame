<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Kto je špión. Všetci poznajú tajné miesto a svoju rolu na ňom, iba špión nie. Hráči sa striedavo pýtajú a odpovedajú,
 * špión blafuje a snaží sa miesto uhádnuť. Pri hre naživo (mode 1) sa rozprávajú sami a stôl iba stráži čas a hlasovania.
 * Jeden riadok v poker_game_rounds je celá hra na dohodnutý počet kôl.
 */
final class Spion
{
    use RoomGame;

    private const KIND = 'spion';
    public const MIN_SEATS = 3;
    public const MAX_SEATS = 8;
    public const SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [3, 5, 8];
    public const MODES = ['Píšeme si v hre', 'Rozprávame sa naživo'];
    public const FORM = ['mode' => ['Otázky a odpovede', self::MODES, 0], 'goal' => ['Počet kôl', [3 => '3', 5 => '5', 8 => '8'], 3]];
    public const TIMES = [180, 300, 420, 600];
    public const TIME = 300;
    public const TIME_LABEL = 'Čas na kolo';
    public const BOTLESS = true;
    public const PLACES = 20;              // z koľkých miest špión vyberá
    public const ASK = 60;                 // sekundy na otázku aj na odpoveď
    public const VOTE = 25;
    public const FINAL = 40;
    private const SHOW = 13000;
    private const TEXT = 140;
    private const LOG = 70;
    private const MAX_MISSED = 2;
    private const LINES = [];

    /**
     * Stav v $g: players, of (počet kôl), aloud (hra naživo), time (ms na kolo), pts, done (dohraté kolá), in (kto hrá toto kolo), spy, loc (tajné miesto), list (miesta na výber),
     * roles, used (kto už v kole obvinil), turn, asker (kto sa pýtal naposledy), until (koniec kola), due (koniec otázky či odpovede),
     * vote ({by, who, yes, stage, rest, due} počas obvinenia), votes (záverečné hlasovanie), places (použité miesta), shown, seq, log, result.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        $mode = (int)($in['mode'] ?? 0);
        if (!in_array($goal, self::GOALS, true) || !isset(self::MODES[$mode])) {
            throw new GameError('Skontrolujte dĺžku hry a spôsob otázok.');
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
                    'ask', 'answer', 'talk' => $this->now >= $this->g['until'] ? $this->lastVote() : $this->silence(),
                    'vote' => $this->acquit(null),
                    'final' => $this->count(),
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
            'of' => (int)$this->t['goal'], 'aloud' => (bool)$this->t['mode'], 'time' => $this->t['turn_time'] * 1000, 'pts' => array_fill_keys($nos, 0), 'done' => 0, 'in' => [], 'spy' => 0, 'loc' => '',
            'list' => [], 'roles' => [], 'used' => [], 'asker' => null, 'until' => 0, 'due' => 0, 'vote' => null, 'votes' => [], 'places' => [], 'shown' => null,
        ];
        $this->g['round'] = 0;
        $this->deal();
    }

    /** Nové kolo: miesto, roly a špión. */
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
        $g['round']++;
        $all = Miesta::names();
        $loc = array_values(array_diff($all, $g['places']))[random_int(0, count($all) - count($g['places']) - 1)];
        $rest = array_values(array_diff($all, [$loc]));
        shuffle($rest);
        $list = [$loc, ...array_slice($rest, 0, self::PLACES - 1)];
        shuffle($list);
        $spy = $in[random_int(0, count($in) - 1)];
        $roles = Miesta::roles($loc); // rol je sedem, práve pre všetkých okrem špióna
        shuffle($roles);
        $cast = array_values(array_diff($in, [$spy]));
        $g['places'][] = $loc;
        $g = ['in' => $in, 'spy' => $spy, 'loc' => $loc, 'list' => $list, 'roles' => array_combine($cast, array_slice($roles, 0, count($cast))), 'used' => [], 'asker' => null, 'vote' => null, 'votes' => [], 'shown' => null] + $g;
        $g['until'] = $this->now + 6000 + $g['time'];
        $this->prankDeal();
        $first = $in[random_int(0, count($in) - 1)];
        $this->log($first, 'deal', ['round' => $g['round']]);
        $this->go($first, $g['aloud'] ? 'talk' : 'ask', 6000);
    }

    private function go(int $no, string $stage, int $delay = 0): void
    {
        $g = &$this->g;
        $g['turn'] = $no;
        $g['seq']++;
        $this->r['stage'] = $stage;
        $g['due'] = $stage === 'talk' ? $g['until'] : $this->now + $delay + ($this->seats[$no]['sit_out'] ? 1500 : self::ASK * 1000);
        $this->r['act_at'] = min($g['due'], $g['until']);
        $this->changed = true;
        if ($stage !== 'talk' && !$this->seats[$no]['sit_out']) {
            $this->notify($no, 'turn', $stage === 'ask' ? 'Ste na rade s otázkou.' : 'Niekto sa vás pýta, odpovedzte.');
        }
    }

    /** Hráč nestihol otázku alebo odpoveď. */
    private function silence(): void
    {
        $g = $this->g;
        $no = $g['turn'];
        $this->mark($no);
        $this->log($no, $this->r['stage'] === 'ask' ? 'skip' : 'mute');
        if ($this->r['stage'] === 'ask') {
            $others = array_values(array_diff($this->awake() ?: $g['in'], [$no]));
            $this->go($others ? $others[array_rand($others)] : $no, 'ask');
        } else {
            $this->go($no, 'ask');
        }
    }

    /** @return int[] hráči kola, ktorí nemajú pauzu */
    private function awake(): array
    {
        return array_values(array_filter($this->g['in'], fn($no) => !$this->seats[$no]['sit_out']));
    }

    /** Koho sa hráč môže spýtať. Toho, kto sa práve pýtal jeho, iba keď hrajú traja. @return int[] */
    private function targets(int $no): array
    {
        $g = $this->g;
        return array_values(array_diff($this->awake(), [$no, count($g['in']) > 3 ? $g['asker'] : null]));
    }

    // ------------------------------------------------------------------ obvinenie a hlasovanie

    private function accuse(int $no, int $who): void
    {
        $g = &$this->g;
        $g['used'][] = $no;
        $g['vote'] = ['by' => $no, 'who' => $who, 'yes' => [$no], 'stage' => $this->r['stage'], 'rest' => $g['until'] - $this->now, 'due' => max(15000, $g['due'] - $this->now)];
        $g['seq']++;
        $this->r['stage'] = 'vote';
        $this->r['act_at'] = $this->now + self::VOTE * 1000;
        $this->log($no, 'accuse', ['who' => $who]);
        foreach ($this->jury() as $o) {
            $this->notify($o, 'turn', "{$this->seats[$no]['username']} niekoho obvinil. Hlasujte.");
        }
        $this->tally();
    }

    /** Kto ešte musí súhlasiť s obvinením. @return int[] */
    private function jury(): array
    {
        return array_values(array_diff($this->awake(), [$this->g['vote']['who']], $this->g['vote']['yes']));
    }

    private function tally(): void
    {
        $v = $this->g['vote'];
        if ($this->jury()) {
            return;
        }
        // Samotný žalobca na odsúdenie nestačí, musí s ním súhlasiť aspoň jeden ďalší.
        if (count($v['yes']) < 2) {
            $this->acquit(null);
            return;
        }
        $this->reveal($v['who'] === $this->g['spy'] ? 'caught' : 'innocent', $v['who'], $v['by']);
    }

    /** Niekto nesúhlasil alebo nehlasoval, hra pokračuje. */
    private function acquit(?int $by): void
    {
        $g = &$this->g;
        $v = $g['vote'];
        $g['vote'] = null;
        $this->log($by ?? 0, 'free', ['who' => $v['who']]);
        $g['until'] = $this->now + $v['rest'];
        $g['seq']++;
        $this->r['stage'] = $v['stage'];
        $g['due'] = $v['stage'] === 'talk' ? $g['until'] : $this->now + $v['due'];
        $this->r['act_at'] = min($g['due'], $g['until']);
        $this->changed = true;
    }

    /** Čas vypršal, všetci naraz ukážu na podozrivého. */
    private function lastVote(): void
    {
        $g = &$this->g;
        $g['turn'] = null;
        $g['votes'] = [];
        $g['seq']++;
        $this->r['stage'] = 'final';
        $this->r['act_at'] = $this->now + self::FINAL * 1000;
        $this->log(0, 'final');
        foreach ($this->awake() as $no) {
            $this->notify($no, 'turn', 'Čas vypršal. Ukážte na špióna.');
        }
        $this->changed = true;
    }

    /** Odsúdený je ten, na koho ukáže viac ako polovica hráčov kola. */
    private function count(): void
    {
        $g = $this->g;
        $n = array_count_values($g['votes']);
        arsort($n);
        $who = $n ? array_key_first($n) : null;
        if ($who === null || $n[$who] * 2 <= count($g['in'])) {
            $this->reveal('hidden');
        } else {
            $this->reveal($who === $g['spy'] ? 'voted' : 'innocent', $who);
        }
    }

    private function reveal(string $how, ?int $who = null, ?int $by = null, ?string $guess = null): void
    {
        $g = &$this->g;
        $spy = $g['spy'];
        $gain = [];
        foreach ($g['in'] as $no) {
            $gain[$no] = $no === $spy ? ['innocent' => 4, 'guessed' => 4, 'hidden' => 2][$how] ?? 0
                : (in_array($how, ['caught', 'voted', 'missed', 'left'], true) ? 1 : 0) + ($how === 'caught' && $no === $by || $how === 'voted' && ($g['votes'][$no] ?? 0) === $spy ? 1 : 0);
            $g['pts'][$no] += $gain[$no];
        }
        $g['shown'] = ['how' => $how, 'loc' => $g['loc'], 'spy' => $spy, 'who' => $who, 'by' => $by, 'guess' => $guess, 'roles' => $g['roles'], 'gain' => $gain, 'votes' => $g['votes']];
        $g['turn'] = $g['vote'] = null;
        $g['done']++;
        $g['seq']++;
        $this->log($spy, 'end', ['loc' => $g['loc'], 'how' => $how]);
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now + self::SHOW;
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
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is && $top > 0, $g['pts'][$no] . ' b.', 10 * $g['done'] + ($is && $top > 0 ? 10 : 0));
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
        $name = $this->seats[$no]['username'];
        if ($this->kicked) {
            $this->giveBack($no, (int)$this->r['stake']);
            $this->r['pot'] -= $this->r['stake'];
        } else {
            $this->settle($no, (int)$this->r['stake'], 0, false, 'Odchod počas hry', 0);
        }
        unset($g['players'][$no], $g['pts'][$no], $g['votes'][$no]);
        $g['in'] = array_values(array_diff($g['in'], [$no]));
        $this->log($no, 'leave', ['name' => $name]);
        if (!$g['players']) {
            $this->cancel();
        } elseif (count($g['players']) < self::MIN_SEATS) {
            $this->finish();
        } elseif ($this->r['stage'] !== 'show') {
            $this->shrink($no);
        }
    }

    /** V kole ubudol hráč. */
    private function shrink(int $no): void
    {
        $g = &$this->g;
        $v = $g['vote'];
        if ($no === $g['spy']) {
            $this->reveal('left');
        } elseif (count($g['in']) < self::MIN_SEATS) {
            $this->reveal('void');
        } elseif ($v && ($v['who'] === $no || $v['by'] === $no)) {
            $this->acquit(null);
        } elseif ($v) {
            $g['vote']['yes'] = array_values(array_diff($v['yes'], [$no]));
            $this->tally();
        } elseif ($this->r['stage'] === 'final') {
            $this->ballots();
        }
        if (($g['turn'] ?? 0) === $no && in_array($this->r['stage'], ['ask', 'answer', 'talk', 'vote'], true)) {
            $next = $g['in'][array_rand($g['in'])];
            if ($this->r['stage'] === 'vote') {
                $g['turn'] = $next;
                $g['vote']['stage'] = $g['aloud'] ? 'talk' : 'ask';
            } else {
                $this->go($next, $g['aloud'] ? 'talk' : 'ask');
            }
        }
    }

    private function ballots(): void
    {
        if (!array_diff($this->awake(), array_keys($this->g['votes']))) {
            $this->count();
        }
    }

    private function paused(int $no, bool $out): void
    {
        if (!$out || !$this->playing($no) || !in_array($no, $this->g['in'], true)) {
            return;
        }
        if ($this->r['stage'] === 'vote') {
            $this->tally();
        } elseif ($this->r['stage'] === 'final') {
            $this->ballots();
        } elseif ($this->g['turn'] === $no && in_array($this->r['stage'], ['ask', 'answer'], true)) {
            $this->r['act_at'] = $this->g['due'] = $this->now;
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
        throw new GameError('Blafovať vedia iba ľudia, bot sa k tejto hre pridať nedá.');
    }

    // ------------------------------------------------------------------ príkazy hráčov

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $stage = $this->r['stage'] ?? '';
        $open = in_array($stage, ['ask', 'answer', 'talk'], true) ? $stage : '';
        $this->check((int)($in['hand'] ?? 0), ['ask' => 'ask', 'answer' => 'answer', 'accuse' => $open, 'guess' => $open, 'vote' => 'vote', 'suspect' => 'final'][$what] ?? '', in_array($what, ['ask', 'answer', 'vote'], true) ? (int)($in['seq'] ?? -1) : null);
        $g = &$this->g;
        if (!$this->dealt($no) || !in_array($no, $g['in'], true)) {
            throw new GameError('V tomto kole nehráte.');
        }
        $to = (int)($in['seat'] ?? 0);
        switch ($what) {
            case 'ask':
                if ($g['turn'] !== $no) {
                    throw new GameError('Teraz sa pýta niekto iný.');
                }
                if (!in_array($to, $this->targets($no), true)) {
                    throw new GameError('Tohto hráča sa teraz spýtať nedá.');
                }
                $this->log($no, 'ask', ['to' => $to, 'text' => self::text($in)]);
                $g['asker'] = $no;
                $this->go($to, 'answer');
                break;
            case 'answer':
                if ($g['turn'] !== $no) {
                    throw new GameError('Otázka nebola pre vás.');
                }
                $this->log($no, 'answer', ['text' => self::text($in)]);
                $this->go($no, 'ask');
                break;
            case 'accuse':
                if (in_array($no, $g['used'], true)) {
                    throw new GameError('V tomto kole ste už raz obvinili.');
                }
                if ($to === $no || !in_array($to, $g['in'], true)) {
                    throw new GameError('Vyberte, koho obviňujete.');
                }
                $this->accuse($no, $to);
                break;
            case 'guess':
                $place = (int)($in['place'] ?? -1);
                if ($no !== $g['spy'] || !isset($g['list'][$place])) {
                    throw new GameError('Miesto háda iba špión.');
                }
                $this->reveal($g['list'][$place] === $g['loc'] ? 'guessed' : 'missed', null, null, $g['list'][$place]);
                break;
            case 'vote':
                if (!in_array($no, $this->jury(), true)) {
                    throw new GameError('V tomto hlasovaní už nehlasujete.');
                }
                if (empty($in['yes'])) {
                    $this->acquit($no);
                } else {
                    $g['vote']['yes'][] = $no;
                    $this->changed = true;
                    $this->tally();
                }
                break;
            case 'suspect':
                if ($to === $no || !in_array($to, $g['in'], true)) {
                    throw new GameError('Vyberte, na koho ukazujete.');
                }
                $g['votes'][$no] = $to;
                $this->changed = true;
                $this->ballots();
        }
        $this->seats[$no]['missed'] = 0;
    }

    private static function text(array $in): string
    {
        $text = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['text'] ?? '')));
        if ($text === '' || mb_strlen($text) > self::TEXT) {
            throw new GameError('Napíšte najviac ' . self::TEXT . ' znakov.');
        }
        return $text;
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
                + ($in ? ['pts' => $g['pts'][$no], 'plays' => in_array($no, $g['in'], true), 'voted' => $r['stage'] === 'final' && isset($g['votes'][$no])] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $stage = $r['stage'];
            $live = in_array($stage, ['ask', 'answer', 'talk', 'vote', 'final'], true);
            $play = $live && $me !== null && $this->dealt($me) && in_array($me, $g['in'], true);
            $clock = in_array($stage, ['ask', 'answer', 'talk'], true);
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $stage, 'round' => $g['round'], 'of' => $g['of'], 'aloud' => $g['aloud'], 'turn' => $live ? $g['turn'] : null, 'seq' => $g['seq'], 'pot' => $r['pot'],
                'left' => $clock ? max(0, $r['act_at'] - $this->now) : ($live ? max(0, $r['act_at'] - $this->now) : null),
                'span' => ['talk' => $g['time'], 'vote' => self::VOTE * 1000, 'final' => self::FINAL * 1000][$stage] ?? self::ASK * 1000,
                'rest' => $clock ? max(0, $g['until'] - $this->now) : ($stage === 'vote' ? $g['vote']['rest'] : null), 'ticks' => $clock,
                'list' => $live ? $g['list'] : [], 'vote' => $g['vote'] ? ['by' => $g['vote']['by'], 'who' => $g['vote']['who'], 'yes' => $g['vote']['yes']] : null,
                'mine' => $play ? ($me === $g['spy'] ? ['spy' => true] : ['spy' => false, 'loc' => $g['loc'], 'role' => $g['roles'][$me]]) : null,
                'shown' => $g['shown'], 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($play && !$this->seats[$me]['sit_out']) {
                $legal = ['guess' => $clock && $me === $g['spy'], 'accuse' => $clock && !in_array($me, $g['used'], true)] + match (true) {
                    $stage === 'ask' && $g['turn'] === $me => ['do' => 'ask', 'to' => $this->targets($me)],
                    $stage === 'answer' && $g['turn'] === $me => ['do' => 'answer'],
                    $stage === 'vote' && in_array($me, $this->jury(), true) => ['do' => 'vote'],
                    $stage === 'final' => ['do' => 'suspect', 'pick' => $g['votes'][$me] ?? null],
                    default => ['do' => ''],
                };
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
