<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Spoločný základ novších hier (blackjack a ďalšie): miesta, čakanie na miesto, boti a zápis výsledkov.
 * Hry všetkých druhov sú v poker_game_rounds, hráči v poker_game_round_players a štatistika v poker_game_stats.
 *
 * Trieda určí konštanty KIND, MIN_SEATS, MAX_SEATS, STAKES, LINES, LOG a metódy tick(), render(), about(), cancel(),
 * act(), gone() (hráč počas hry odišiel) a statickú extra() (stĺpce stola z formulára).
 */
trait RoomGame
{
    use CardGame;

    private static function store(): string
    {
        return 'rounds';
    }

    private static function slot(): string
    {
        return 'round_id';
    }

    private function restored(): void
    {
    }

    // ------------------------------------------------------------------ hra a jej zápis

    private function openRound(string $stage, int $stake): void
    {
        $this->dropRound();
        $this->t['hand_no']++;
        $row = [
            'kind' => self::KIND, 'table_id' => $this->t['id'], 'round_no' => $this->t['hand_no'], 'stage' => $stage, 'state_enc' => '',
            'stake' => $stake, 'pot' => 0, 'winner_id' => null, 'note' => '', 'act_at' => 0, 'started_at' => intdiv($this->now, 1000), 'ended_at' => null,
        ];
        $this->r = ['id' => Db::insert('rounds', $row)] + $row;
        $this->g = ['players' => [], 'log' => [], 'n' => 0, 'seq' => 0, 'turn' => null, 'result' => null, 'round' => 1, 'deck' => []];
        $this->changed = true;
    }

    private function dropRound(): void
    {
        if (!$this->r) {
            return;
        }
        if (!$this->g['players']) {
            Db::run('DELETE FROM poker_game_rounds WHERE id=?', [$this->r['id']]);
            $this->r = null;
            $this->g = $this->orig['g'] = [];
            $this->changed = true;
            return;
        }
        $this->storeRound();
        $this->forget();
    }

    /** Zapíše hráča do hry a vyberie od neho žetóny. Bot platí akože, jeho žetóny nie sú od nikoho. */
    private function enter(int $no, int $pay): void
    {
        $uid = $this->seats[$no]['user_id'];
        $human = !$this->seats[$no]['is_bot'];
        if ($pay && $human) {
            Wallet::take($uid, $pay, self::KIND, $this->t['id']);
        }
        // Kto počas dlhej hry bez žetónov odíde a vráti sa, má už v nej svoj riadok.
        Db::run("INSERT INTO poker_game_round_players (round_id, user_id, seat_no, paid) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE seat_no=VALUES(seat_no), paid=paid+VALUES(paid), won=0, note=''", [$this->r['id'], $uid, $no, $pay]);
        $this->g['players'][$no] = $uid;
        ksort($this->g['players']);
    }

    /** Výsledok hráča: $paid vložil, $won dostáva späť. */
    private function settle(int $no, int $paid, int $won, bool $win, string $note, int $xp): void
    {
        $uid = $this->g['players'][$no];
        Db::run('UPDATE poker_game_round_players SET paid=?, won=?, note=? WHERE round_id=? AND user_id=?', [$paid, $won, $note, $this->r['id'], $uid]);
        if ($this->isBot($uid)) {
            return;
        }
        if ($won > 0) {
            Wallet::add($uid, $won, self::KIND . '_win', $this->t['id']);
        }
        Db::run('INSERT INTO poker_game_stats (user_id, game, played, won, net) VALUES (?,?,1,?,?)
            ON DUPLICATE KEY UPDATE played=played+1, won=won+VALUES(won), net=net+VALUES(net)', [$uid, self::KIND, $win ? 1 : 0, $won - $paid]);
        Level::grant($uid, $xp, $this->t['id']);
    }

    private function giveBack(int $no, int $amount): void
    {
        $uid = $this->g['players'][$no];
        if ($amount > 0 && !$this->isBot($uid)) {
            Wallet::add($uid, $amount, self::KIND . '_back', $this->t['id']);
        }
        Db::run('DELETE FROM poker_game_round_players WHERE round_id=? AND user_id=?', [$this->r['id'], $uid]);
    }

    private function isBot(int $userId): bool
    {
        $no = $this->seatOf($userId);
        return (bool)($no !== null ? $this->seats[$no]['is_bot'] : Db::value('SELECT is_bot FROM poker_game_users WHERE id=?', [$userId]));
    }

    private function mark(int $no): void
    {
        if (!$this->seats[$no]['is_bot'] && !$this->seats[$no]['sit_out'] && ++$this->seats[$no]['missed'] >= self::MAX_MISSED) {
            $this->setSitOut($no, true);
        }
    }

    private function check(int $roundId, string $stage, ?int $seq = null): void
    {
        if (!$this->r || $this->r['stage'] !== $stage || $this->handId() !== $roundId || ($seq !== null && $this->g['seq'] !== $seq)) {
            throw new GameError('Tento ťah už neplatí, hra medzitým pokročila.');
        }
    }

    // ------------------------------------------------------------------ miesta medzi hrami

    private function between(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach ($this->seats as $no => $s) {
            if (!$s['is_bot'] && !$this->playing($no) && ($s['last_seen_at'] < $sec - 300 || ($s['sit_out'] && $s['sit_out_at'] < $sec - 600))) {
                $this->removeSeat($no);
            }
        }
        $this->seatWaiting();
        $bots = $this->t['auto_bots'] && $this->humans($this->ready());
        $target = $bots ? self::botTarget($this->t['max_seats']) : 0;
        while (count($this->seats) < $target && $this->seatBot(true)) {
            // miesto sa obsadilo
        }
        foreach ($this->seats as $no => $s) {
            if ($s['is_bot'] && (!$this->humans(array_keys($this->seats)) || ($s['auto_bot'] && $bots && count($this->seats) > $target) || ($s['auto_bot'] && !$this->t['auto_bots']))) {
                $this->removeSeat($no);
            }
        }
    }

    /** Môže človek prevziať miesto bota aj počas hry? */
    private function swappable(int $no): bool
    {
        return false;
    }

    public function sit(int $userId, int $no): void
    {
        if ($this->seatOf($userId) !== null) {
            throw new GameError('Pri tomto stole už sedíte.');
        }
        $bot = (bool)($this->seats[$no]['is_bot'] ?? false);
        if ($no < 1 || $no > $this->t['max_seats'] || (isset($this->seats[$no]) && !$bot)) {
            throw new GameError('Toto miesto je obsadené. Vyberte si iné.');
        }
        if ((int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$userId]) < $this->t['entry']) {
            throw new GameError('Treba aspoň ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        if (self::seatsTaken($userId) >= 3) {
            throw new GameError('Naraz môžete sedieť najviac pri troch stoloch.');
        }
        if ($bot && $this->playing($no) && !$this->swappable($no)) {
            $sec = intdiv($this->now, 1000);
            Db::run('INSERT INTO poker_game_queue (table_id, user_id, amount, created_at, seen_at) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE amount=VALUES(amount), seen_at=VALUES(seen_at)', [$this->t['id'], $userId, $no, $sec, $sec]);
            $this->changed = true;
            return;
        }
        $this->stopWaiting($userId);
        $this->seatHuman($no, $userId);
        foreach (array_keys($this->seats) as $k) {
            if ($k !== $no) {
                $this->notify($k, 'join', "{$this->seats[$no]['username']} si k vám prisadol. Čaká na hru.");
            }
        }
    }

    private function seatHuman(int $no, int $userId): void
    {
        $swap = isset($this->seats[$no]) && $this->playing($no) && $this->swappable($no);
        if ($swap) {
            Db::run('DELETE FROM poker_game_round_players WHERE round_id=? AND user_id=?', [$this->r['id'], $this->g['players'][$no]]);
            Db::run('DELETE FROM poker_game_seats WHERE id=?', [$this->seats[$no]['id']]);
            unset($this->seats[$no]);
        } elseif (isset($this->seats[$no])) {
            $this->removeSeat($no);
        }
        $this->addSeat($userId, $no);
        if ($swap) {
            $this->enter($no, 0);
        }
    }

    private function seatWaiting(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach (Db::all('SELECT * FROM poker_game_queue WHERE table_id=? ORDER BY created_at, user_id', [$this->t['id']]) as $q) {
            $uid = $q['user_id'];
            if ($q['seen_at'] < $sec - 90 || $this->seatOf($uid) !== null || self::seatsTaken($uid) >= 3) {
                $this->stopWaiting($uid);
                continue;
            }
            foreach ([(int)$q['amount'], ...range(1, $this->t['max_seats'])] as $no) {
                if ($no <= $this->t['max_seats'] && (!isset($this->seats[$no]) || ($this->seats[$no]['is_bot'] && (!$this->playing($no) || $this->swappable($no))))) {
                    $this->stopWaiting($uid);
                    $this->seatHuman($no, $uid);
                    break;
                }
            }
        }
    }

    private function removeSeat(int $no): void
    {
        if ($this->playing($no)) {
            $this->gone($no);
        }
        Db::run('DELETE FROM poker_game_seats WHERE id=?', [$this->seats[$no]['id']]);
        unset($this->seats[$no]);
        $this->changed = true;
    }

    public function sitOut(int $userId, bool $out): void
    {
        $no = $this->mySeat($userId);
        if (!$out && !$this->playing($no) && $this->chipsOf($no) < $this->t['entry']) {
            throw new GameError('Treba aspoň ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        $before = (bool)$this->seats[$no]['sit_out'];
        $this->setSitOut($no, $out);
        if ($before !== $out) {
            $this->paused($no, $out);
        }
    }

    /** Hráč si dal pauzu alebo sa z nej vrátil. */
    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r && $this->g['turn'] === $no) {
            $this->r['act_at'] = min($this->r['act_at'], $this->now);
        }
    }

    public function kick(array $user, int $no): void
    {
        $this->requireOwner($user);
        if (!isset($this->seats[$no]) || $this->seats[$no]['user_id'] === $user['id']) {
            throw new GameError('Na tomto mieste nie je koho odobrať.');
        }
        if ($this->seats[$no]['is_bot']) {
            $this->t['auto_bots'] = 0; // inak by namiesto odobratého bota hneď prišiel ďalší
        }
        $this->kicked = true;
        $this->removeSeat($no);
        $this->kicked = false;
    }

    /** Koho odoberie zakladateľ, ten o vklad neprišiel vlastnou vinou. */
    private bool $kicked = false;

    public static function settings(array $in, array $row): array
    {
        $stake = (int)($in['stake'] ?? -1);
        if (!in_array($stake, self::STAKES, true) || $row['max_seats'] < self::MIN_SEATS || $row['max_seats'] > self::MAX_SEATS) {
            throw new GameError('Skontrolujte vklad a počet miest.');
        }
        return self::extra($in) + $row + ['entry' => $stake, 'auto_bots' => empty($in['bots']) ? 0 : 1];
    }

    public function configure(array $user, array $in): void
    {
        $this->requireOwner($user);
        $busy = $this->r && $this->r['stage'] !== 'done' ? array_keys($this->g['players']) : [];
        $this->reshape(Tables::settings($in, self::KIND), $in, $busy, true);
    }
}
