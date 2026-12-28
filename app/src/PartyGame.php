<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Základ hier z verzie 3.0.0 nad RoomGame. Trieda určí konštanty KIND, MIN_SEATS, MAX_SEATS, STAKES, FORM, TIMES, TIME a metódy:
 *   begin($nos)        prvý stav hry a prvý ťah
 *   move($no,$what,$in) príkaz hráča
 *   show($me)          stav hry pre prehliadač, nesmie prezradiť nič, čo hráč nemá vedieť
 *   legal($me)         čo môže hráč práve spraviť, null = nič
 *   skip($no)          hráč nestihol ťah (alebo má pauzu)
 *   bot($no,$stars)    ťah bota, iba pri hrách s botmi
 *   tock()             skončila sa prestávka (iný stav ako ťah hráča)
 *   left($no)          hráč odišiel počas hry
 * Spoločné kľúče v $g: players, pts [miesto => body], turn, seq, span (dĺžka časomiery v ms), round, log, result.
 */
trait PartyGame
{
    use RoomGame;

    /** Voľby z formulára musia byť medzi ponúknutými. */
    private static function extra(array $in): array
    {
        $out = ['goal' => 1, 'mode' => 0] + (defined('self::BOTLESS') ? ['auto_bots' => 0] : []);
        foreach (self::FORM as $id => [$label, $options]) {
            $value = (int)($in[$id] ?? -1);
            if (!isset($options[$value])) {
                throw new GameError("Skontrolujte nastavenie: $label.");
            }
            $out[$id] = $value;
        }
        return $out;
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 60; $i++) {
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            if ($this->r && $this->r['stage'] !== 'done') {
                $this->step();
                continue;
            }
            $this->between();
            $nos = $this->payers((int)$this->t['entry']);
            if (count($nos) < self::MIN_SEATS || !$this->humans($nos)) {
                $this->dropRound();
                return;
            }
            $this->launch($nos);
        }
    }

    private function step(): void
    {
        $no = $this->g['turn'];
        if ($no === null) {
            $this->tock();
        } elseif ($this->seats[$no]['is_bot']) {
            $this->bot($no, Bot::style($this->seats[$no]['username'])['stars']);
        } else {
            $this->mark($no);
            $this->skip($no);
        }
    }

    private function launch(array $nos): void
    {
        $stake = (int)$this->t['entry'];
        $this->openRound('play', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $this->r['pot'] = $stake * count($nos);
        $this->g += ['pts' => array_fill_keys($nos, 0), 'span' => 0];
        $this->prankDeal();
        $this->begin($nos);
    }

    /** Na ťahu je hráč $no. Bot premýšľa krátko, hráč s pauzou sa preskočí. */
    private function turn(int $no, ?int $ms = null, int $pause = 0, string $stage = 'play', string $text = 'Ste na ťahu.'): void
    {
        $g = &$this->g;
        $s = $this->seats[$no];
        $new = $g['turn'] !== $no;
        $g['turn'] = $no;
        $g['seq']++;
        $g['span'] = $ms ?? $this->t['turn_time'] * 1000;
        $this->r['stage'] = $stage;
        $this->r['act_at'] = $this->now + $pause + ($s['is_bot'] ? random_int(900, 2100) : ($s['sit_out'] ? 700 : $g['span']));
        $this->changed = true;
        if ($new && !$s['is_bot'] && !$s['sit_out']) {
            $this->notify($no, 'turn', $text);
        }
    }

    /** Stav bez hráča na ťahu: prestávka, spoločné písanie, hlasovanie. */
    private function phase(string $stage, int $ms, string $text = ''): void
    {
        $g = &$this->g;
        $g['turn'] = null;
        $g['seq']++;
        $g['span'] = $ms;
        $this->r['stage'] = $stage;
        $this->r['act_at'] = $this->now + $ms;
        $this->changed = true;
        foreach ($text === '' ? [] : array_keys($g['players']) as $no) {
            if (!$this->seats[$no]['is_bot'] && !$this->seats[$no]['sit_out']) {
                $this->notify($no, 'turn', $text);
            }
        }
    }

    /** @return int[] hráči hry podľa miest */
    private function nos(): array
    {
        return array_keys($this->g['players']);
    }

    /** @return int[] hráči, na ktorých sa čaká: hrajú, nie sú boti a nemajú pauzu */
    private function awake(): array
    {
        return array_values(array_filter($this->nos(), fn($no) => !$this->seats[$no]['sit_out'] && !$this->seats[$no]['is_bot']));
    }

    /** Pri hre bez žetónov sa dá pridať medzi kolami, s bodmi posledného hráča. @return int[] noví hráči */
    private function latecomers(): array
    {
        if ($this->r['stake']) {
            return [];
        }
        $this->seatWaiting();
        $new = [];
        foreach ($this->ready() as $no) {
            if (!$this->dealt($no)) {
                $least = $this->g['pts'] ? min($this->g['pts']) : 0;
                $this->enter($no, 0);
                $this->g['pts'][$no] = $least;
                $new[] = $no;
            }
        }
        return $new;
    }

    // ------------------------------------------------------------------ koniec hry

    /** Víťazi podľa bodov. @return int[] */
    private function best(): array
    {
        return array_keys($this->g['pts'], max($this->g['pts']), true);
    }

    /** @param int[] $win víťazi, bank sa medzi nich delí  @param array<int,string> $notes výsledok hráča do histórie */
    private function over(array $win, array $notes = [], int $pause = 10000): void
    {
        $g = &$this->g;
        $pot = (int)$this->r['pot'];
        $share = intdiv($pot, count($win));
        $won = [];
        foreach ($this->nos() as $no) {
            $is = in_array($no, $win, true);
            $won[$no] = $is ? $share + ($no === $win[0] ? $pot - $share * count($win) : 0) : 0;
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is, mb_substr($notes[$no] ?? $g['pts'][$no] . ' b.', 0, 60), self::XP + ($is ? 12 : 0));
        }
        $this->r['winner_id'] = count($win) === 1 ? $g['players'][$win[0]] : null;
        $this->r['note'] = count($win) > 1 ? 'Remíza' : '';
        $rest = array_values(array_diff($this->nos(), $win));
        $low = $rest ? min(array_map(fn($no) => $g['pts'][$no], $rest)) : 0;
        $last = array_values(array_filter($rest, fn($no) => $g['pts'][$no] === $low));
        $this->prankResult($win, $rest, count($last) === 1 ? [$last[0] => $win[0]] : []);
        $this->log($win[0], 'win', ['win' => $win]);
        $this->end(['win' => $win, 'won' => $won, 'pts' => $g['pts']], $pause);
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
        $next = self::after($no, array_diff($this->nos(), [$no]) ?: [$no]);
        unset($g['players'][$no], $g['pts'][$no]);
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        if (!array_filter($g['players'], fn($uid) => !$this->isBot($uid))) {
            $this->cancel();
        } elseif (count($g['players']) < 2) {
            $this->over($this->nos());
        } else {
            $this->left($no, $next);
        }
    }

    private function cancel(): void
    {
        foreach ($this->nos() as $no) {
            $this->giveBack($no, (int)$this->r['stake']);
        }
        $this->r['note'] = 'Hra sa zrušila';
        $this->end(['cancelled' => true], 1500);
    }

    // ------------------------------------------------------------------ príkazy a pohľad

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $stage = $this->r['stage'] ?? 'done';
        $this->check((int)($in['hand'] ?? 0), $stage === 'done' ? '-' : $stage, isset($in['seq']) ? (int)$in['seq'] : null);
        if (!$this->dealt($no)) {
            throw new GameError('V tejto hre nehráte, pridáte sa v ďalšej.');
        }
        $this->move($no, is_string($in['action'] ?? null) ? $in['action'] : '', $in);
        if (isset($this->seats[$no])) {
            $this->seats[$no]['missed'] = 0;
        }
        $this->changed = true;
    }

    private function mine(int $no): void
    {
        if ($this->g['turn'] !== $no) {
            throw new GameError('Teraz nie ste na ťahu.');
        }
    }

    private static function text(array $in, string $key, int $max, bool $empty = false): string
    {
        $text = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', is_string($in[$key] ?? null) ? $in[$key] : ''));
        if (($text === '' && !$empty) || mb_strlen($text) > $max) {
            throw new GameError("Napíšte text, najviac $max znakov.");
        }
        return $text;
    }

    /** Údaje pri mene hráča, dopĺňa hra. */
    private function badge(int $no): array
    {
        return [];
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
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id']) + ($in ? $this->badge($no) + ['pts' => $g['pts'][$no] ?? 0] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $in = $me !== null && $this->dealt($me) ? $me : null;
            $bot = $g['turn'] !== null && ($this->seats[$g['turn']]['is_bot'] ?? true);
            $hand = $this->show($in) + [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'round' => $g['round'], 'turn' => $g['turn'], 'seq' => $g['seq'], 'pot' => $r['pot'],
                'left' => $r['stage'] === 'done' || $bot ? null : max(0, $r['act_at'] - $this->now), 'span' => max(1, $g['span']), 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($in !== null && $r['stage'] !== 'done' && !$this->seats[$in]['sit_out']) {
                $legal = $this->legal($in);
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal'], 'mode' => $this->t['mode']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return defined('self::BOTLESS') ? '' : self::ABOUT[$stars];
    }

    private function bot(int $no, int $stars): void
    {
        $this->skip($no);
    }

    private function skip(int $no): void
    {
    }

    private function tock(): void
    {
    }

    private function swappable(int $no): bool
    {
        return !defined('self::BOTLESS') && !$this->r['stake'] && $this->g['turn'] !== $no;
    }
}
