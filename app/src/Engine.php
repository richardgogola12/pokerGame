<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Pravidlá a priebeh Texas Hold'em pri jednom stole.
 *
 * Každá zmena beží v transakcii so zamknutým riadkom stola, takže dvaja hráči nikdy
 * nemenia tú istú hru naraz. Cron netreba: vypršané časy a ťahy botov dorobí tick()
 * pri najbližšej požiadavke ktoréhokoľvek hráča.
 */
final class Engine
{
    /** Malé blindy v turnaji podľa úrovne, veľký je dvojnásobok. */
    public const LEVELS = [10, 15, 25, 50, 75, 100, 150, 200, 300, 400, 600, 800, 1000, 1500, 2000, 3000, 5000, 8000, 12000, 20000];

    private const AWAY = 45;               // po koľkých sekundách bez spojenia hráč nedostane karty
    private const AWAY_PUSH = 180;         // dlhšie, ak ho vieme zavolať upozornením
    private const UNSEEN = 12;             // hráč sa na stôl nepozerá, pošle sa mu upozornenie
    private const REMOVE_WAITING = 1800;   // čakanie na začiatok turnaja
    private const REMOVE_AWAY = 300;       // kedy odpojený hráč uvoľní miesto
    private const REMOVE_SITOUT = 900;
    private const WAIT_GONE = 90;         // koľko sekúnd drží poradie čakajúcemu, ktorý zatvoril hru
    private const MAX_MISSED = 2;
    private const NEXT = ['preflop' => ['flop', 3], 'flop' => ['turn', 1], 'turn' => ['river', 1]];

    public array $t;
    /** @var array<int,array> miesta podľa čísla */
    public array $seats = [];
    public ?array $h = null;
    /** @var array<int,array> hráči v aktuálnej hre podľa čísla miesta */
    public array $hp = [];

    private array $pushes = [];
    private array $orig = [];
    private bool $changed = false;
    private int $now;
    private int $drop = 0;                 // koľko z banku tejto hry išlo do jackpotu

    /** Zamkne stôl, dorobí zmeškané udalosti, vykoná $fn a uloží stav. */
    public static function run(int $tableId, ?callable $fn = null): mixed
    {
        $e = null;
        $out = Db::tx(static function () use ($tableId, $fn, &$e): mixed {
            $e = new self($tableId);
            $e->tick();
            $result = $fn ? $fn($e) : null;
            $e->tick();
            $e->save();
            return $result;
        });
        // Až po úspešnom uložení, zopakovaná transakcia by inak poslala správu dvakrát.
        foreach ($e->pushes as $p) {
            Push::later(...$p);
        }
        return $out;
    }

    private function __construct(int $tableId, bool $lock = true)
    {
        $this->now = (int)floor(microtime(true) * 1000);
        $t = Db::one('SELECT * FROM poker_game_tables WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$tableId]);
        if (!$t || !$t['is_open']) {
            throw new GameError('Tento stôl je už zatvorený.');
        }
        $this->t = $t;
        foreach (Db::all('SELECT s.*, u.username, u.is_bot, EXISTS (SELECT 1 FROM poker_game_push x WHERE x.user_id=s.user_id) AS has_push FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id WHERE s.table_id=? ORDER BY s.seat_no', [$tableId]) as $s) {
            $this->seats[$s['seat_no']] = $s;
        }
        if ($t['hand_id']) {
            $this->h = Db::one('SELECT * FROM poker_game_hands WHERE id=?', [$t['hand_id']]);
            foreach (Db::all('SELECT * FROM poker_game_hand_players WHERE hand_id=? ORDER BY seat_no', [$t['hand_id']]) as $p) {
                $this->hp[$p['seat_no']] = $p;
            }
        }
        $this->orig = ['t' => $this->t, 'seats' => $this->seats, 'h' => $this->h, 'hp' => $this->hp];
    }

    // ------------------------------------------------------------------ uloženie

    private function save(): void
    {
        foreach ($this->seats as $no => $s) {
            $this->saveRow('seats', $s, $this->orig['seats'][$no] ?? []);
        }
        if ($this->h) {
            $sameHand = ($this->orig['h']['id'] ?? 0) === $this->h['id'];
            $this->saveRow('hands', $this->h, $sameHand ? $this->orig['h'] : []);
            foreach ($this->hp as $no => $p) {
                $this->saveRow('hand_players', $p, $sameHand ? $this->orig['hp'][$no] : []);
            }
        }
        $this->t['hand_id'] = $this->h['id'] ?? null;
        $this->t['due_at'] = $this->h ? (int)$this->h['act_at'] : ($this->seats ? $this->now + 20000 : 0);
        if ($this->changed) {
            $this->t['version']++;
            $this->t['active_at'] = intdiv($this->now, 1000);
        }
        $this->saveRow('tables', $this->t, $this->orig['t']);
    }

    private function saveRow(string $table, array $row, array $before): void
    {
        $diff = [];
        foreach ($row as $k => $v) {
            if (!in_array($k, ['id', 'username', 'is_bot', 'has_push'], true) && (!array_key_exists($k, $before) || $before[$k] !== $v)) {
                $diff[$k] = $v;
            }
        }
        if ($diff) {
            Db::update($table, (int)$row['id'], $diff);
        }
    }

    /** Stôl tak, ako ho smie vidieť daný používateľ. Cudzie karty obsahuje, iba ak sú vyložené. */
    public static function view(int $tableId, array $user, int $chatSince): array
    {
        return Db::tx(static fn(): array => (new self($tableId, false))->render($user, $chatSince));
    }

    private function render(array $user, int $chatSince): array
    {
        $t = $this->t;
        $h = $this->h;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = [];
        $ids = array_unique([...array_column($this->seats, 'user_id'), ...array_column($this->hp, 'user_id')]);
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::all("SELECT id, username, avatar, is_bot, xp FROM poker_game_users WHERE id IN ($marks)", array_values($ids)) as $u) {
                $people[$u['id']] = $u;
            }
        }
        $sec = intdiv($this->now, 1000);
        $seats = [];
        for ($no = 1; $no <= $t['max_seats']; $no++) {
            $s = $this->seats[$no] ?? null;
            $p = $this->hp[$no] ?? null;
            if (!$s && !$p) {
                continue;
            }
            if ($s && $p && $s['user_id'] !== $p['user_id']) {
                $p = null;
            }
            $u = $people[$s['user_id'] ?? $p['user_id']];
            $mine = $s && $s['user_id'] === $user['id'];
            $row = [
                'no' => $no, 'name' => $u['username'], 'avatar' => $u['avatar'], 'bot' => (bool)$u['is_bot'],
                'gone' => !$s, 'stack' => $s['stack'] ?? 0, 'pending' => $mine ? $s['pending'] : 0,
                'sitOut' => (bool)($s['sit_out'] ?? false), 'leaving' => (bool)($s['leave_next'] ?? false),
                'away' => $s && !$u['is_bot'] && $s['last_seen_at'] < $sec - 25,
                'inHand' => (bool)$p,
            ];
            if ($u['is_bot']) {
                $style = Bot::style($u['username']);
                $row += ['title' => $style['title'], 'stars' => $style['stars'], 'about' => $style['about']];
            } else {
                $row['level'] = Level::of($u['xp']);
            }
            if ($p) {
                $row += [
                    'bet' => $p['bet'], 'folded' => (bool)$p['folded'], 'allIn' => (bool)$p['all_in'],
                    'won' => $p['won'], 'handName' => $p['shown'] ? $p['hand_name'] : '', 'shown' => (bool)$p['shown'],
                    'cards' => $mine || $p['shown'] ? str_split(Cards::toString($this->hole($no)), 2) : null,
                ];
            }
            $seats[] = $row;
        }

        $hand = $legal = null;
        $actions = [];
        if ($h) {
            $hand = [
                'id' => $h['id'], 'no' => $h['hand_no'], 'stage' => $h['stage'],
                'board' => $h['board'] === '' ? [] : str_split($h['board'], 2),
                'board2' => $h['board2'] === '' ? [] : str_split($h['board2'], 2), 'runAt' => $h['twice'] ? $h['twice'] - 1 : null, 'bomb' => (bool)$h['bomb'],
                'pots' => $h['stage'] === 'done' ? [] : array_column($this->pots(true), 'amount'),
                'pot' => $h['pot'], 'dealer' => $h['dealer_seat'], 'sb' => $h['sb_seat'], 'bb' => $h['bb_seat'],
                'turn' => $h['turn_seat'], 'seq' => $h['seq'],
                'left' => $h['turn_seat'] !== null && !($this->seats[$h['turn_seat']]['is_bot'] ?? true) ? max(0, $h['act_at'] - $this->now) : null,
                'result' => $h['result'] ? json_decode($h['result'], true) : null,
            ];
            if ($me !== null && isset($this->hp[$me]) && $this->hp[$me]['user_id'] === $user['id'] && !$this->hp[$me]['folded']) {
                $hand['strength'] = Cards::name(Cards::score([...$this->hole($me), ...Cards::parse($h['board'])]));
                if ($h['turn_seat'] === $me) {
                    $legal = $this->legal($me);
                }
            }
            $actions = Db::all('SELECT seq, seat_no AS seat, action, amount, stage FROM poker_game_actions WHERE hand_id=? ORDER BY seq DESC LIMIT 30', [$h['id']]);
            $actions = array_reverse($actions);
        }
        $chat = array_reverse(Db::all(
            'SELECT c.id, c.kind, c.message, c.created_at AS at, c.user_id AS uid, u.username AS name FROM poker_game_chat c
             JOIN poker_game_users u ON u.id=c.user_id WHERE c.table_id=? AND c.id>? ORDER BY c.id DESC LIMIT 40',
            [$t['id'], $chatSince]
        ));
        foreach ($chat as &$c) {
            $c['mine'] = $c['uid'] === $user['id'];
            unset($c['uid']);
        }
        unset($c);

        return [
            'v' => $t['version'],
            'table' => [
                'name' => $t['name'], 'seats' => $t['max_seats'], 'sb' => $t['small_blind'], 'bb' => $t['big_blind'],
                'minBuyin' => $t['min_buyin'], 'maxBuyin' => $t['max_buyin'], 'turnTime' => $t['turn_time'],
                'private' => (bool)$t['is_private'], 'locked' => $t['pass_hash'] !== '', 'levelMinutes' => $t['level_minutes'], 'autoBots' => (bool)$t['auto_bots'],
                'jackpot' => $this->isTournament() ? null : Jackpot::amount(), 'seven' => !$this->isTournament() && $t['seven_deuce'], 'bombIn' => $this->bombIn(), 'owner' => $t['owner_id'] === $user['id'] || $user['role'] === 'admin',
            ],
            'tour' => $this->tournamentView($user),
            'me' => ['seat' => $me, 'waiting' => $me === null && (bool)Db::value('SELECT 1 FROM poker_game_queue WHERE table_id=? AND user_id=?', [$t['id'], $user['id']]),
                'chips' => $user['chips'], 'level' => Level::info($user['xp'])],
            'seats' => $seats, 'hand' => $hand, 'legal' => $legal, 'actions' => $actions, 'chat' => $chat,
        ];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 80; $i++) {
            if (!$this->h || $this->h['stage'] === 'done') {
                if ($this->h && $this->h['act_at'] > $this->now) {
                    return;
                }
                $this->betweenHands();
                $ready = $this->ready();
                if (count($ready) < 2 || !$this->humans($ready)) {
                    if ($this->h) {
                        $this->h = null;
                        $this->hp = [];
                        $this->changed = true;
                    }
                    return;
                }
                $this->startHand($ready);
                continue;
            }
            if ($this->h['act_at'] > $this->now) {
                return;
            }
            $this->changed = true;
            $seat = $this->h['turn_seat'];
            if ($seat === null && $this->h['bomb'] && $this->h['stage'] === 'preflop' && count($this->canAct()) > 1) {
                $this->endRound();
            } elseif ($seat === null) {
                $this->runout();
            } elseif ($this->seats[$seat]['is_bot'] ?? false) {
                $this->botTurn($seat);
            } else {
                $this->timeout($seat);
            }
        }
    }

    public function isTournament(): bool
    {
        return $this->t['kind'] === 'sng';
    }

    private function running(): bool
    {
        return $this->t['started_at'] > 0 && $this->t['finished_at'] === 0;
    }

    private function away(array $s): bool
    {
        return !$s['is_bot'] && $s['last_seen_at'] < intdiv($this->now, 1000) - ($s['has_push'] ? self::AWAY_PUSH : self::AWAY);
    }

    /** Upozorní hráča, ktorý sa práve na stôl nepozerá. */
    private function notify(int $no, string $what, string $body): void
    {
        $s = $this->seats[$no];
        if ($s['has_push'] && $s['visible_at'] < intdiv($this->now, 1000) - self::UNSEEN) {
            $this->pushes[] = [$s['user_id'], "$what-{$this->t['id']}", $this->t['name'], $body, 'table.php?t=' . $this->t['code']];
        }
    }

    private function betweenHands(): void
    {
        if ($this->isTournament()) {
            $this->betweenTournamentHands();
            return;
        }
        $sec = intdiv($this->now, 1000);
        foreach ($this->seats as $no => $s) {
            if ($s['pending'] > 0) {
                $this->seats[$no]['stack'] += $s['pending'];
                $this->seats[$no]['pending'] = 0;
                $this->changed = true;
            }
            $s = $this->seats[$no];
            if ($s['is_bot']) {
                if ($s['leave_next']) {
                    $this->removeSeat($no);
                } elseif ($s['stack'] < $this->t['big_blind']) {
                    $this->seats[$no]['stack'] = $this->botStack();
                    $this->changed = true;
                }
                continue;
            }
            if ($s['leave_next']
                || $s['last_seen_at'] < $sec - self::REMOVE_AWAY
                || ($s['sit_out'] && $s['sit_out_at'] < $sec - self::REMOVE_SITOUT)) {
                $this->removeSeat($no);
            } elseif ($s['stack'] === 0 && !$s['sit_out']) {
                $this->setSitOut($no, true);
            }
        }
        $this->seatWaiting();
        if ($this->seats && !$this->humans(array_keys($this->seats))) {
            foreach (array_keys($this->seats) as $no) {
                $this->removeSeat($no);
            }
        }
        $this->autoBots();
    }

    // ------------------------------------------------------------------ boti a čakajúci hráči

    /** Najmenší počet obsadených miest: 60 %, zaokrúhlené nahor. */
    public static function botTarget(int $seats): int
    {
        return intdiv($seats * 6 + 9, 10);
    }

    /** Doplní botov, keď je ľudí málo, a po príchode ľudí ich zasa odoberie. Botov, ktorých pridal zakladateľ, neodoberá. */
    private function autoBots(): void
    {
        if (!$this->t['auto_bots'] || !$this->humans($this->ready())) {
            return;
        }
        $target = self::botTarget($this->t['max_seats']);
        while (count($this->seats) < $target && $this->seatBot(true)) {
            // miesto sa obsadilo
        }
        foreach ($this->seats as $no => $s) {
            if (count($this->seats) > $target && $s['auto_bot']) {
                $this->removeSeat($no);
            }
        }
    }

    private function seatBot(bool $auto): bool
    {
        $free = array_filter(range(1, $this->t['max_seats']), fn($n) => !isset($this->seats[$n]) && !$this->dealt($n));
        $bot = $free ? Db::value('SELECT id FROM poker_game_users WHERE is_bot=1 AND id NOT IN (SELECT user_id FROM poker_game_seats WHERE table_id=?) ORDER BY RAND() LIMIT 1', [$this->t['id']]) : null;
        if (!$bot) {
            return false;
        }
        $this->addSeat((int)$bot, $free[array_rand($free)], $this->isTournament() ? 0 : $this->botStack(), $auto);
        return true;
    }

    /** Patrí miesto do rozohranej hry? Platí aj pre toho, kto už zložil alebo odišiel. */
    private function dealt(int $no): bool
    {
        return $this->h && $this->h['stage'] !== 'done' && isset($this->hp[$no]);
    }

    private function seatWaiting(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach (Db::all('SELECT * FROM poker_game_queue WHERE table_id=? ORDER BY created_at, user_id', [$this->t['id']]) as $q) {
            $free = array_values(array_filter(range(1, $this->t['max_seats']), fn($n) => !isset($this->seats[$n])));
            $bots = array_keys(array_filter($this->seats, static fn($s) => (bool)$s['is_bot']));
            $no = $free[0] ?? $bots[0] ?? null;
            $valid = $q['seen_at'] >= $sec - self::WAIT_GONE && $this->seatOf($q['user_id']) === null
                && $q['amount'] >= $this->t['min_buyin'] && $q['amount'] <= $this->t['max_buyin'] && self::seatsTaken($q['user_id']) < 3;
            if ($valid && $no === null) {
                continue;
            }
            Db::run('DELETE FROM poker_game_queue WHERE table_id=? AND user_id=?', [$this->t['id'], $q['user_id']]);
            $this->changed = true;
            if (!$valid) {
                continue;
            }
            try {
                Wallet::take($q['user_id'], $q['amount'], 'buyin', $this->t['id']);
            } catch (GameError) {
                continue; // žetóny medzitým minul inde
            }
            if (isset($this->seats[$no])) {
                $this->removeSeat($no);
            }
            $this->addSeat($q['user_id'], $no, $q['amount']);
        }
    }

    private static function seatsTaken(int $userId): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM poker_game_seats WHERE user_id=?', [$userId]);
    }

    /** Prisadne, len čo sa skončí rozohraná hra. Vklad sa odpočíta až vtedy. */
    private function wait(int $userId, int $amount): void
    {
        if ((int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$userId]) < $amount) {
            throw new GameError('Na účte nemáte dosť žetónov.');
        }
        $sec = intdiv($this->now, 1000);
        Db::run('INSERT INTO poker_game_queue (table_id, user_id, amount, created_at, seen_at) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE amount=VALUES(amount), seen_at=VALUES(seen_at)', [$this->t['id'], $userId, $amount, $sec, $sec]);
        $this->changed = true;
    }

    public function stopWaiting(int $userId): void
    {
        Db::run('DELETE FROM poker_game_queue WHERE table_id=? AND user_id=?', [$this->t['id'], $userId]);
        $this->changed = true;
    }

    private function ready(): array
    {
        if ($this->isTournament()) {
            // V turnaji dostáva karty každý, kto má žetóny. Neprítomnému ich postupne zoberú blindy.
            return $this->running() ? array_keys(array_filter($this->seats, static fn($s) => $s['stack'] > 0)) : [];
        }
        return array_keys(array_filter($this->seats, fn($s) => $s['stack'] > 0 && !$s['sit_out'] && !$this->away($s)));
    }

    private function humans(array $seatNos): bool
    {
        foreach ($seatNos as $no) {
            if (!$this->seats[$no]['is_bot']) {
                return true;
            }
        }
        return false;
    }

    private function botStack(): int
    {
        return min((int)$this->t['max_buyin'], (int)$this->t['big_blind'] * 100);
    }

    // ------------------------------------------------------------------ rozdanie

    /** Najbližšie miesto za $from v smere hry spomedzi $nos. */
    private static function after(int $from, array $nos): int
    {
        sort($nos);
        foreach ($nos as $n) {
            if ($n > $from) {
                return $n;
            }
        }
        return $nos[0];
    }

    private function startHand(array $nos): void
    {
        if ($this->isTournament()) {
            $this->t['level_no'] = $this->level();
            $this->t['small_blind'] = self::LEVELS[$this->t['level_no']];
            $this->t['big_blind'] = 2 * $this->t['small_blind'];
        }
        $dealer = self::after($this->t['dealer_seat'], $nos);
        // Vo dvojici je díler zároveň malý blind a pred flopom ide prvý.
        $sb = count($nos) === 2 ? $dealer : self::after($dealer, $nos);
        $bb = self::after($sb, $nos);
        $deck = Cards::shuffled();
        $sec = intdiv($this->now, 1000);
        $bomb = $this->bombIn() === 1;

        $this->t['dealer_seat'] = $dealer;
        $this->t['hand_no']++;
        $row = [
            'table_id' => $this->t['id'], 'hand_no' => $this->t['hand_no'],
            'small_blind' => $this->t['small_blind'], 'big_blind' => $this->t['big_blind'],
            'stage' => 'preflop', 'board' => '', 'deck_enc' => '',
            'dealer_seat' => $dealer, 'sb_seat' => $sb, 'bb_seat' => $bb,
            'current_bet' => $bomb ? 0 : $this->t['big_blind'], 'min_raise' => $this->t['big_blind'],
            'turn_seat' => null, 'act_at' => 0, 'seq' => 0, 'pot' => 0, 'result' => null,
            'started_at' => $sec, 'ended_at' => null, 'bomb' => $bomb ? 1 : 0, 'twice' => 0, 'board2' => '',
        ];
        $this->h = ['id' => Db::insert('hands', $row)] + $row;
        $this->hp = [];
        foreach ($nos as $no) {
            $hole = Cards::toString(array_splice($deck, 0, 2));
            $p = [
                'hand_id' => $this->h['id'], 'seat_no' => $no, 'user_id' => $this->seats[$no]['user_id'],
                'hole_enc' => Security::encrypt($hole, "hole|{$this->h['id']}|$no"),
                'start_stack' => $this->seats[$no]['stack'],
                'bet' => 0, 'committed' => 0, 'acted' => 0, 'folded' => 0, 'all_in' => 0,
                'shown' => 0, 'won' => 0, 'hand_name' => '',
            ];
            $this->hp[$no] = ['id' => Db::insert('hand_players', $p)] + $p;
        }
        $this->setDeck($deck);
        $this->changed = true;
        if ($bomb) {
            // Každý vloží rovnako a stávkuje sa až po flope.
            foreach ($nos as $no) {
                $this->pay($no, 2 * $this->t['big_blind']);
                $this->logAction($no, 'ante', $this->hp[$no]['bet']);
            }
            $this->h['act_at'] = $this->now + 3400;
            return;
        }
        $this->pay($sb, $this->t['small_blind']);
        $this->logAction($sb, 'sb', $this->hp[$sb]['bet']);
        $this->pay($bb, $this->t['big_blind']);
        $this->logAction($bb, 'bb', $this->hp[$bb]['bet']);
        $this->proceed($bb);
    }

    /** O koľko hier príde bomb pot, null ak je vypnutý. */
    private function bombIn(): ?int
    {
        $every = $this->t['bomb_every'];
        return $every && !$this->isTournament() ? $every - $this->t['hand_no'] % $every : null;
    }

    private function setDeck(array $deck): void
    {
        $this->h['deck_enc'] = Security::encrypt(Cards::toString($deck), "deck|{$this->h['id']}");
    }

    public function hole(int $no): array
    {
        return Cards::parse(Security::decrypt($this->hp[$no]['hole_enc'], "hole|{$this->h['id']}|$no"));
    }

    private function pay(int $no, int $amount): void
    {
        $amount = min($amount, $this->seats[$no]['stack']);
        $this->seats[$no]['stack'] -= $amount;
        $this->hp[$no]['bet'] += $amount;
        $this->hp[$no]['committed'] += $amount;
        $this->h['pot'] += $amount;
        if ($this->seats[$no]['stack'] === 0) {
            $this->hp[$no]['all_in'] = 1;
        }
    }

    private function logAction(int $no, string $action, int $amount = 0): void
    {
        $this->h['seq']++;
        Db::insert('actions', [
            'hand_id' => $this->h['id'], 'seq' => $this->h['seq'], 'seat_no' => $no,
            'user_id' => $this->hp[$no]['user_id'], 'stage' => $this->h['stage'],
            'action' => $action, 'amount' => $amount, 'created_at' => intdiv($this->now, 1000),
        ]);
    }

    // ------------------------------------------------------------------ stávky

    private function live(): array
    {
        return array_keys(array_filter($this->hp, static fn($p) => !$p['folded']));
    }

    private function canAct(): array
    {
        return array_keys(array_filter($this->hp, static fn($p) => !$p['folded'] && !$p['all_in']));
    }

    private function nextToAct(int $from): ?int
    {
        $can = $this->canAct();
        if (!$can) {
            return null;
        }
        if (count($can) === 1) {
            // Proti samým all-in hráčom sa rozhoduje iba vtedy, ak ešte treba dorovnať.
            $others = array_map(fn($n) => $this->hp[$n]['bet'], array_diff($this->live(), $can));
            if ($this->hp[$can[0]]['bet'] >= ($others ? max($others) : 0)) {
                return null;
            }
        }
        $need = array_values(array_filter($can, fn($n) => !$this->hp[$n]['acted'] || $this->hp[$n]['bet'] < $this->h['current_bet']));
        return $need ? self::after($from, $need) : null;
    }

    private function proceed(int $from): void
    {
        $live = $this->live();
        if (count($live) === 1) {
            $this->refundUncalled();
            $won = $this->h['pot'] - $this->drop($this->h['pot']);
            $this->finish([['amount' => $won, 'winners' => [$live[0] => $won], 'name' => '']]);
            return;
        }
        $next = $this->nextToAct($from);
        if ($next !== null) {
            $this->giveTurn($next);
        } else {
            $this->endRound();
        }
    }

    private function giveTurn(int $no): void
    {
        $s = $this->seats[$no];
        $this->h['turn_seat'] = $no;
        if ($s['is_bot']) {
            $this->h['act_at'] = $this->now + random_int(1100, 2600);
        } elseif ($s['leave_next']) {
            $this->h['act_at'] = $this->now;
        } elseif ($this->isTournament() && ($s['sit_out'] || $this->away($s))) {
            $this->h['act_at'] = $this->now + 1200; // na neprítomného sa v turnaji nečaká
        } else {
            $this->h['act_at'] = $this->now + $this->t['turn_time'] * 1000;
            $this->notify($no, 'turn', "Ste na ťahu. Máte {$this->t['turn_time']} sekúnd.");
        }
    }

    private function endRound(): void
    {
        $this->refundUncalled();
        if ($this->h['stage'] === 'river') {
            $this->showdown();
            return;
        }
        if (count($this->canAct()) <= 1) {
            foreach ($this->live() as $no) {
                $this->hp[$no]['shown'] = 1;
            }
            $this->clearBets();
            if ($this->t['run_twice'] && !$this->isTournament() && $this->h['pot'] >= 20 * $this->h['big_blind']) {
                $this->h['twice'] = 1 + intdiv(strlen($this->h['board']), 2); // koľko kariet je pre obe dohrania spoločných
            }
            $this->h['turn_seat'] = null;
            $this->h['act_at'] = $this->now + 1600;
            return;
        }
        $this->clearBets();
        $this->dealStreet();
        $this->giveTurn(self::after($this->h['dealer_seat'], $this->canAct()));
    }

    private function clearBets(): void
    {
        foreach ($this->hp as $no => $_) {
            $this->hp[$no]['bet'] = 0;
            $this->hp[$no]['acted'] = 0;
        }
        $this->h['current_bet'] = 0;
        $this->h['min_raise'] = $this->h['big_blind'];
    }

    private function dealStreet(): void
    {
        [$stage, $n] = self::NEXT[$this->h['stage']];
        $deck = Cards::parse(Security::decrypt($this->h['deck_enc'], "deck|{$this->h['id']}"));
        array_shift($deck); // spálená karta
        $this->h['board'] .= Cards::toString(array_splice($deck, 0, $n));
        $this->h['stage'] = $stage;
        $this->setDeck($deck);
    }

    private function runout(): void
    {
        if ($this->h['stage'] === 'river') {
            if ($this->h['twice'] && strlen($this->h['board2']) < 10) {
                $this->dealSecond();
                $this->h['act_at'] = $this->now + 1600;
                return;
            }
            $this->showdown();
            return;
        }
        $this->dealStreet();
        $this->h['act_at'] = $this->now + 1600;
    }

    /** Druhé dohranie pokračuje z toho istého balíčka od kariet, ktoré ležali na stole pri all-ine. */
    private function dealSecond(): void
    {
        if ($this->h['board2'] === '') {
            $this->h['board2'] = substr($this->h['board'], 0, 2 * ($this->h['twice'] - 1));
        }
        $deck = Cards::parse(Security::decrypt($this->h['deck_enc'], "deck|{$this->h['id']}"));
        array_shift($deck);
        $this->h['board2'] .= Cards::toString(array_splice($deck, 0, $this->h['board2'] === '' ? 3 : 1));
        $this->setDeck($deck);
    }

    /** Vráti časť stávky, ktorú nikto nedorovnal. */
    private function refundUncalled(): void
    {
        $sums = array_map(static fn($p) => $p['committed'], $this->hp);
        arsort($sums);
        $nos = array_keys($sums);
        $extra = $sums[$nos[0]] - $sums[$nos[1]];
        $no = $nos[0];
        if ($extra <= 0 || $this->hp[$no]['folded']) {
            return;
        }
        $this->hp[$no]['committed'] -= $extra;
        $this->hp[$no]['bet'] = max(0, $this->hp[$no]['bet'] - $extra);
        $this->hp[$no]['all_in'] = 0;
        $this->seats[$no]['stack'] += $extra;
        $this->h['pot'] -= $extra;
    }

    /** Hlavný a vedľajšie banky: [['amount' => int, 'eligible' => int[]], …] */
    public function pots(bool $withoutBets = false): array
    {
        $in = [];
        foreach ($this->hp as $no => $p) {
            $in[$no] = $p['committed'] - ($withoutBets ? $p['bet'] : 0);
        }
        $levels = array_unique(array_filter(array_map(fn($n) => $in[$n], $this->live())));
        sort($levels);
        $pots = [];
        $prev = 0;
        foreach ($levels as $level) {
            $amount = 0;
            foreach ($in as $c) {
                $amount += max(0, min($c, $level) - $prev);
            }
            $eligible = array_values(array_filter($this->live(), fn($n) => $in[$n] >= $level));
            $pots[] = ['amount' => $amount, 'eligible' => $eligible];
            $prev = $level;
        }
        // Vklad zložených hráčov nad najvyššou úrovňou patrí do posledného banku.
        $rest = array_sum($in) - array_sum(array_column($pots, 'amount'));
        if ($rest > 0) {
            if ($pots) {
                $pots[count($pots) - 1]['amount'] += $rest;
            } else {
                $pots[] = ['amount' => $rest, 'eligible' => $this->live()];
            }
        }
        return $pots;
    }

    private function showdown(): void
    {
        $boards = [Cards::parse($this->h['board'])];
        if ($this->h['twice']) {
            $boards[] = Cards::parse($this->h['board2']);
        }
        $score = [];
        foreach ($this->live() as $no) {
            $this->hp[$no]['shown'] = 1;
            foreach ($boards as $run => $board) {
                $score[$run][$no] = Cards::score([...$this->hole($no), ...$board]);
            }
            $this->hp[$no]['hand_name'] = mb_substr(implode(' / ', array_unique(array_map(static fn($s) => Cards::name($s[$no]), $score))), 0, 60);
        }
        $pots = $this->pots();
        $pots[0]['amount'] -= $this->drop($pots[0]['amount']);
        $result = [];
        foreach ($boards as $run => $board) {
            foreach ($pots as $pot) {
                // Pri dvoch dohraniach sa každý bank delí na polovice, nepárny žetón patrí prvému.
                $amount = count($boards) === 1 ? $pot['amount'] : intdiv($pot['amount'] + 1 - $run, 2);
                $best = max(array_map(static fn($n) => $score[$run][$n], $pot['eligible']));
                $winners = array_values(array_filter($pot['eligible'], static fn($n) => $score[$run][$n] === $best));
                $share = intdiv($amount, count($winners));
                $odd = $amount % count($winners);
                $paid = [];
                // Nedeliteľné žetóny dostanú hráči najbližšie za dílerom.
                for ($from = $this->h['dealer_seat'], $left = $winners; $left; $left = array_values(array_diff($left, [$from]))) {
                    $from = self::after($from, $left);
                    $paid[$from] = $share + ($odd-- > 0 ? 1 : 0);
                }
                $result[] = ['amount' => $amount, 'winners' => $paid, 'name' => Cards::name($best), 'run' => $run];
            }
        }
        $this->finish($result, $boards, $score);
    }

    /** Jedno percento z banku, ktorý sa dostal aspoň po flop, ide do jackpotu. */
    private function drop(int $pot): int
    {
        if (!$this->isTournament() && $this->h['board'] !== '') {
            $this->drop = intdiv($pot, 100);
            Jackpot::feed($this->drop);
        }
        return $this->drop;
    }

    /** Poker a postupka vo farbe vyhrávajú podiel z jackpotu, aj keď hráč bank nezískal. Boti nárok nemajú. */
    private function jackpots(array $boards, array $score): array
    {
        $out = [];
        if ($this->isTournament()) {
            return $out;
        }
        foreach ($this->live() as $no) {
            $s = $this->seats[$no] ?? null;
            if (!$s || $s['is_bot'] || $s['user_id'] !== $this->hp[$no]['user_id']) {
                continue;
            }
            $share = $name = null;
            foreach ($boards as $run => $board) {
                $x = Jackpot::share($score[$run][$no], $board);
                if ($x > (int)$share) {
                    [$share, $name] = [$x, Cards::name($score[$run][$no])];
                }
            }
            if ($share) {
                $out[] = ['seat' => $no, 'name' => $name, 'amount' => Jackpot::pay($s['user_id'], $share, $name, $this->h['id'], $this->t['id'])];
            }
        }
        return $out;
    }

    private function isSevenDeuce(int $no): bool
    {
        $c = Cards::toString($this->hole($no));
        return $this->t['seven_deuce'] && !$this->isTournament() && in_array($c[0] . $c[2], ['72', '27'], true);
    }

    /** Kto sám vyhrá so 7-2, dostane od každého, kto mal v tejto hre karty, veľký blind. */
    private function sevenDeuce(array $pots): ?array
    {
        $winners = array_unique(array_merge(...array_map(static fn($p) => array_keys($p['winners']), $pots)));
        $no = $winners[0];
        if (count($winners) !== 1 || !isset($this->seats[$no]) || !$this->isSevenDeuce($no)) {
            return null;
        }
        $sum = 0;
        foreach ($this->hp as $k => $p) {
            if ($k !== $no && ($this->seats[$k]['user_id'] ?? 0) === $p['user_id']) {
                $pay = min($this->h['big_blind'], $this->seats[$k]['stack']);
                $this->seats[$k]['stack'] -= $pay;
                $this->hp[$k]['committed'] += $pay;
                $sum += $pay;
            }
        }
        $this->seats[$no]['stack'] += $sum;
        $this->hp[$no]['won'] += $sum;
        $this->hp[$no]['shown'] = 1;
        return ['seat' => $no, 'amount' => $sum];
    }

    /**
     * @param array $boards spoločné karty jednotlivých dohraní, prázdne pri výhre bez vyloženia
     * @param array $score skóre podľa dohrania a miesta
     */
    private function finish(array $pots, array $boards = [], array $score = []): void
    {
        $showdown = (bool)$boards;
        $out = [];
        foreach ($pots as $pot) {
            $winners = [];
            foreach ($pot['winners'] as $no => $amount) {
                $this->hp[$no]['won'] += $amount;
                $this->seats[$no]['stack'] += $amount;
                $winners[] = [
                    'seat' => $no, 'amount' => $amount,
                    'cards' => $showdown ? str_split(Cards::toString(Cards::best([...$this->hole($no), ...$boards[$pot['run']]])), 2) : [],
                ];
            }
            $out[] = ['amount' => $pot['amount'], 'name' => $pot['name'], 'winners' => $winners, 'run' => $pot['run'] ?? 0];
        }
        $wonPot = array_map(static fn($p) => $p['won'], $this->hp);
        $extra = array_filter(['seven' => $this->sevenDeuce($pots), 'jackpot' => $showdown ? $this->jackpots($boards, $score) : []]);
        // Turnajové žetóny nemajú cenu na účte, do zisku a najväčšieho banku sa nerátajú.
        $real = $this->isTournament() ? 0 : 1;
        foreach ($this->hp as $no => $p) {
            $best = max([0, ...array_column($score, $no)]);
            Db::run(
                'UPDATE poker_game_users SET hands_played=hands_played+1, hands_won=hands_won+?, biggest_pot=GREATEST(biggest_pot,?),
                 net_chips=net_chips+?, best_hand=IF(?>best_score,?,best_hand), best_score=GREATEST(best_score,?) WHERE id=?',
                [$p['won'] > 0 ? 1 : 0, $wonPot[$no] * $real, ($p['won'] - $p['committed']) * $real, $best, $best ? Cards::name($best) : '', $best, $p['user_id']]
            );
            $this->hp[$no]['bet'] = 0;
            if (!Db::value('SELECT is_bot FROM poker_game_users WHERE id=?', [$p['user_id']])) {
                Level::grant($p['user_id'], Level::HAND + ($p['won'] > 0 ? Level::WIN + ($this->h['bomb'] ? Level::BOMB : 0) : 0)
                    + (($extra['seven']['seat'] ?? 0) === $no ? Level::SEVEN : 0)
                    + (in_array($no, array_column($extra['jackpot'] ?? [], 'seat'), true) ? Level::JACKPOT : 0), $this->t['id']);
            }
        }
        $this->botTalk($showdown);
        $this->h['result'] = json_encode(['showdown' => $showdown, 'pots' => $out] + $extra, JSON_UNESCAPED_UNICODE);
        $this->h['stage'] = 'done';
        $this->h['turn_seat'] = null;
        $this->h['deck_enc'] = '';
        $this->h['ended_at'] = intdiv($this->now, 1000);
        $this->h['act_at'] = $this->now + ($showdown ? 6500 + 1500 * (count($out) - 1) : 3500) + (isset($extra['jackpot']) ? 5000 : 0) + (isset($extra['seven']) ? 2500 : 0);
    }

    // ------------------------------------------------------------------ ťahy

    /** @return array{call:int,check:bool,raise:bool,min:int,max:int} */
    public function legal(int $no): array
    {
        $p = $this->hp[$no];
        $stack = $this->seats[$no]['stack'];
        $owed = max(0, $this->h['current_bet'] - $p['bet']);
        $max = $p['bet'] + $stack;
        // Neúplné navýšenie (all-in) neotvára ďalšie navyšovanie tomu, kto už ťahal.
        $reopened = !$p['acted'] || $owed >= $this->h['min_raise'];
        return [
            'call'  => min($owed, $stack),
            'check' => $owed === 0,
            'raise' => $reopened && $max > $this->h['current_bet'] && count($this->canAct()) > 1,
            'min'   => min($max, $this->h['current_bet'] + $this->h['min_raise']),
            'max'   => $max,
        ];
    }

    private function apply(int $no, string $action, int $amount): void
    {
        $legal = $this->legal($no);
        switch ($action) {
            case 'fold':
                $this->hp[$no]['folded'] = 1;
                $this->logAction($no, 'fold');
                break;
            case 'check':
                if (!$legal['check']) {
                    throw new GameError('Čakať sa nedá, treba dorovnať alebo zložiť.');
                }
                $this->logAction($no, 'check');
                break;
            case 'call':
                if ($legal['check']) {
                    throw new GameError('Nie je čo dorovnať.');
                }
                $this->pay($no, $legal['call']);
                $this->logAction($no, $this->hp[$no]['all_in'] ? 'allin' : 'call', $this->hp[$no]['bet']);
                break;
            case 'raise':
                if (!$legal['raise'] || $amount < $legal['min'] || $amount > $legal['max']) {
                    throw new GameError('Takéto navýšenie teraz nie je možné.');
                }
                $opening = $this->h['current_bet'] === 0;
                $size = $amount - $this->h['current_bet'];
                $this->pay($no, $amount - $this->hp[$no]['bet']);
                if ($size >= $this->h['min_raise']) {
                    $this->h['min_raise'] = $size;
                    foreach ($this->hp as $k => $_) {
                        $this->hp[$k]['acted'] = 0;
                    }
                }
                $this->h['current_bet'] = $amount;
                $this->logAction($no, $this->hp[$no]['all_in'] ? 'allin' : ($opening ? 'bet' : 'raise'), $amount);
                break;
            default:
                throw new GameError('Neznámy ťah.');
        }
        $this->hp[$no]['acted'] = 1;
        $this->changed = true;
        $this->proceed($no);
    }

    private function botTurn(int $no): void
    {
        $style = Bot::style($this->seats[$no]['username']);
        if ($style['stars'] > 1 && $this->isSevenDeuce($no)) {
            $style['bluff'] += 25; // bonus za 7-2 láka blafovať aj botov
        }
        [$action, $amount] = Bot::decide(
            $this->hole($no), Cards::parse($this->h['board']), count($this->live()) - 1,
            $this->legal($no), $this->h['pot'], $this->h['big_blind'], $this->h['current_bet'],
            $style, $style['moody'] && $this->upset($no)
        );
        $this->apply($no, $action, $amount);
    }

    /** Prehral tento bot v posledných štyroch hrách pri stole veľký bank? */
    private function upset(int $no): bool
    {
        return (bool)Db::value(
            'SELECT 1 FROM poker_game_hand_players p JOIN poker_game_hands h ON h.id=p.hand_id
             WHERE h.table_id=? AND h.hand_no>=? AND h.id<>? AND p.user_id=? AND p.committed>p.won+15*h.big_blind LIMIT 1',
            [$this->t['id'], $this->h['hand_no'] - 4, $this->h['id'], $this->seats[$no]['user_id']]
        );
    }

    // ------------------------------------------------------------------ reči a hádzanie

    /** Čo sa dá po hráčovi hodiť: názov v 4. páde a úroveň, od ktorej to hráč má. */
    public const ITEMS = [
        '🍅' => ['paradajku', 1], '🥚' => ['vajce', 1], '🍺' => ['pivo', 1], '🌹' => ['ružu', 1],
        '🥧' => ['koláč', 3], '🐔' => ['sliepku', 5], '🐟' => ['rybu', 8], '👑' => ['korunu', 12],
    ];

    private function post(int $no, string $kind, string $message): void
    {
        Db::insert('chat', ['table_id' => $this->t['id'], 'user_id' => $this->seats[$no]['user_id'], 'kind' => $kind, 'message' => $message, 'created_at' => intdiv($this->now, 1000)]);
        $this->changed = true;
    }

    private function botSays(int $no, string $event): void
    {
        $line = Bot::line($this->seats[$no]['username'], $event);
        $this->post($no, mb_strlen($line) < 3 ? 'emote' : 'bot', $line);
    }

    /** Po skončení hry sa občas ozve jeden z botov. Z hlášok sa nedajú vyčítať zakryté karty. */
    private function botTalk(bool $showdown): void
    {
        $won = $lost = [];
        foreach ($this->hp as $no => $p) {
            if (($this->seats[$no]['user_id'] ?? 0) !== $p['user_id']) {
                continue;
            }
            if ($p['won'] > $p['committed']) {
                $won[] = $no;
            } elseif ($p['committed'] >= 15 * $this->h['big_blind']) {
                $lost[] = $no;
            }
        }
        $isBot = fn(int $no): bool => (bool)$this->seats[$no]['is_bot'];
        $big = $this->h['pot'] >= 25 * $this->h['big_blind'];
        $roll = random_int(1, 100);
        $losers = array_values(array_filter($lost, $isBot));
        if ($losers && $won && $roll <= 45) {
            $no = $losers[array_rand($losers)];
            $this->botSays($no, 'lose');
            if ($roll <= 15) {
                $this->post($no, 'throw', ['🍅', '🥚', '🍺', '🌹'][random_int(0, 3)] . ' ' . $this->seats[$won[0]]['username']);
            }
        } elseif ($won && $isBot($won[0]) && $roll <= ($big ? 55 : 14)) {
            $this->botSays($won[0], $showdown ? 'win' : 'steal');
        }
    }

    /** Hodí vec po inom hráčovi. Zasiahnutý bot sa občas ozve alebo hodí niečo naspäť. */
    public function throwAt(int $userId, int $no, string $item): void
    {
        $from = $this->mySeat($userId);
        if (!isset(self::ITEMS[$item])) {
            throw new GameError('Toto sa hodiť nedá.');
        }
        if (Level::of((int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$userId])) < self::ITEMS[$item][1]) {
            throw new GameError('Toto získate až na úrovni ' . self::ITEMS[$item][1] . '.');
        }
        if (!isset($this->seats[$no]) || $no === $from) {
            throw new GameError('Na tomto mieste nie je po kom hádzať.');
        }
        $this->post($from, 'throw', "$item {$this->seats[$no]['username']}");
        if (!$this->seats[$no]['is_bot']) {
            return;
        }
        $roll = random_int(1, 100);
        $kind = in_array($item, ['🍅', '🥚', '🥧', '🐔', '🐟'], true) ? 'hit' : 'gift';
        if ($roll <= 60) {
            $this->botSays($no, $kind);
        }
        if ($roll > 45) {
            $back = $kind === 'gift' ? $item : ['🍅', '🥚'][random_int(0, 1)];
            $this->post($no, 'throw', "$back {$this->seats[$from]['username']}");
        }
    }

    private function timeout(int $no): void
    {
        $leaving = (bool)$this->seats[$no]['leave_next'];
        $this->seats[$no]['missed']++;
        if ($this->seats[$no]['missed'] >= self::MAX_MISSED && !$leaving) {
            $this->setSitOut($no, true);
        }
        $this->apply($no, !$leaving && $this->legal($no)['check'] ? 'check' : 'fold', 0);
    }

    // ------------------------------------------------------------------ príkazy hráčov

    public function seatOf(int $userId): ?int
    {
        foreach ($this->seats as $no => $s) {
            if ($s['user_id'] === $userId) {
                return $no;
            }
        }
        return null;
    }

    private function mySeat(int $userId): int
    {
        return $this->seatOf($userId) ?? throw new GameError('Pri tomto stole nesedíte.');
    }

    /** Hrá hráč na tomto mieste ešte o bank? */
    private function inPlay(int $no): bool
    {
        return $this->h && $this->h['stage'] !== 'done' && isset($this->hp[$no])
            && $this->hp[$no]['user_id'] === $this->seats[$no]['user_id'] && !$this->hp[$no]['folded'];
    }

    public function act(int $userId, string $action, int $amount, int $handId, int $seq): void
    {
        $no = $this->mySeat($userId);
        if (!$this->h || $this->h['id'] !== $handId || $this->h['turn_seat'] !== $no || $this->h['seq'] !== $seq) {
            throw new GameError('Tento ťah už neplatí, hra medzitým pokročila.');
        }
        $this->seats[$no]['missed'] = 0;
        $this->apply($no, $action, $amount);
    }

    public function sit(int $userId, int $no, int $amount): void
    {
        if ($this->seatOf($userId) !== null) {
            throw new GameError('Pri tomto stole už sedíte.');
        }
        // Pri hre o žetóny bot svoje miesto človeku prenechá.
        $bot = !$this->isTournament() && ($this->seats[$no]['is_bot'] ?? false);
        if ($no < 1 || $no > $this->t['max_seats'] || (isset($this->seats[$no]) && !$bot)) {
            throw new GameError('Toto miesto je obsadené. Vyberte si iné.');
        }
        if ($amount < $this->t['min_buyin'] || $amount > $this->t['max_buyin']) {
            throw new GameError('Vklad musí byť od ' . chips($this->t['min_buyin']) . ' do ' . chips($this->t['max_buyin']) . ' žetónov.');
        }
        if (self::seatsTaken($userId) >= 3) {
            throw new GameError('Naraz môžete sedieť najviac pri troch stoloch.');
        }
        // Zložený hráč mohol odísť, no jeho miesto patrí do rozohranej hry.
        if ($this->dealt($no)) {
            $this->wait($userId, $amount);
            return;
        }
        if ($this->isTournament()) {
            if ($this->t['started_at'] > 0) {
                throw new GameError($this->running() ? 'Turnaj už beží, pridať sa nedá.' : 'Turnaj sa skončil. Počkajte na nové kolo.');
            }
            if ($amount > 0) {
                Wallet::take($userId, $amount, 'entry', $this->t['id']);
            }
            $this->addSeat($userId, $no, 0);
            $this->startIfFull();
        } else {
            Wallet::take($userId, $amount, 'buyin', $this->t['id']);
            $this->stopWaiting($userId);
            if ($bot) {
                $this->removeSeat($no);
            }
            $this->addSeat($userId, $no, $amount);
        }
        foreach ($this->seats as $k => $s) {
            if ($k !== $no && $this->isTournament() === false) {
                $this->notify($k, 'join', "{$this->seats[$no]['username']} si k vám prisadol. Čaká na hru.");
            }
        }
    }

    private function addSeat(int $userId, int $no, int $stack, bool $autoBot = false): void
    {
        $sec = intdiv($this->now, 1000);
        $row = [
            'table_id' => $this->t['id'], 'seat_no' => $no, 'user_id' => $userId, 'stack' => $stack, 'pending' => 0,
            'sit_out' => 0, 'sit_out_at' => 0, 'leave_next' => 0, 'missed' => 0, 'last_seen_at' => $sec, 'visible_at' => $sec, 'joined_at' => $sec,
            'auto_bot' => $autoBot ? 1 : 0,
        ];
        $u = Db::one('SELECT username, is_bot FROM poker_game_users WHERE id=?', [$userId]);
        $this->seats[$no] = $this->orig['seats'][$no] = ['id' => Db::insert('seats', $row)] + $row + $u
            + ['has_push' => Db::value('SELECT 1 FROM poker_game_push WHERE user_id=? LIMIT 1', [$userId]) ?? 0];
        ksort($this->seats);
        $this->changed = true;
    }

    private function removeSeat(int $no): void
    {
        $s = $this->seats[$no];
        Db::run('DELETE FROM poker_game_seats WHERE id=?', [$s['id']]);
        if (!$s['is_bot'] && !$this->isTournament()) {
            Wallet::add($s['user_id'], $s['stack'] + $s['pending'], 'cashout', $this->t['id']);
        } elseif (!$s['is_bot'] && $this->t['started_at'] === 0) {
            Wallet::add($s['user_id'], $this->t['entry'], 'refund', $this->t['id']);
        }
        unset($this->seats[$no]);
        $this->changed = true;
    }

    /** @return bool true, ak hráč odišiel hneď; false, ak odíde po skončení hry */
    public function leave(int $userId): bool
    {
        return $this->leaveSeat($this->mySeat($userId));
    }

    private function leaveSeat(int $no): bool
    {
        $running = $this->isTournament() && $this->running();
        if (!$running && !$this->inPlay($no)) {
            $this->removeSeat($no);
            return true;
        }
        // Kto vzdá bežiaci turnaj, dostane umiestnenie po skončení rozohranej hry.
        $this->seats[$no]['leave_next'] = 1;
        $this->changed = true;
        if ($this->h && $this->h['turn_seat'] === $no) {
            $this->apply($no, 'fold', 0);
            if ($running) {
                return false;
            }
            $this->removeSeat($no);
            return true;
        }
        return false;
    }

    public function topUp(int $userId, int $amount): void
    {
        if ($this->isTournament()) {
            throw new GameError('V turnaji sa žetóny dokúpiť nedajú.');
        }
        $no = $this->mySeat($userId);
        $s = $this->seats[$no];
        if ($s['stack'] + $s['pending'] + $amount > $this->t['max_buyin']) {
            throw new GameError('Pri tomto stole môžete mať po dokúpení najviac ' . chips($this->t['max_buyin']) . ' žetónov.');
        }
        Wallet::take($userId, $amount, 'rebuy', $this->t['id']);
        $this->seats[$no]['pending'] += $amount;
        if ($s['stack'] === 0) {
            $this->setSitOut($no, false);
        }
        $this->changed = true;
    }

    public function sitOut(int $userId, bool $out): void
    {
        $no = $this->mySeat($userId);
        if (!$out && !$this->isTournament() && $this->seats[$no]['stack'] + $this->seats[$no]['pending'] === 0 && !$this->inPlay($no)) {
            throw new GameError('Najprv si dokúpte žetóny.');
        }
        $this->setSitOut($no, $out);
    }

    private function setSitOut(int $no, bool $out): void
    {
        $this->seats[$no]['sit_out'] = $out ? 1 : 0;
        $this->seats[$no]['sit_out_at'] = $out ? intdiv($this->now, 1000) : 0;
        $this->seats[$no]['missed'] = 0;
        $this->changed = true;
    }

    /** Po skončení hry môže hráč dobrovoľne ukázať karty. */
    public function show(int $userId): void
    {
        $no = $this->mySeat($userId);
        if (!$this->h || $this->h['stage'] !== 'done' || ($this->hp[$no]['user_id'] ?? 0) !== $userId) {
            throw new GameError('Karty sa dajú ukázať až po skončení hry.');
        }
        $this->hp[$no]['shown'] = 1;
        $this->changed = true;
    }

    public function seen(int $userId, bool $visible = true): void
    {
        $no = $this->seatOf($userId);
        if ($no !== null) {
            $this->seats[$no]['last_seen_at'] = intdiv($this->now, 1000);
            $this->seats[$no]['visible_at'] = $visible ? intdiv($this->now, 1000) : 0;
        }
    }

    private function requireOwner(array $user): void
    {
        if ($this->t['owner_id'] !== $user['id'] && $user['role'] !== 'admin') {
            throw new GameError('Toto môže iba ten, kto stôl založil.');
        }
    }

    public function addBot(array $user): void
    {
        $this->requireOwner($user);
        if ($this->isTournament() && $this->t['started_at'] > 0) {
            throw new GameError('Do rozbehnutého turnaja sa boti pridať nedajú.');
        }
        if (!$this->seatBot(false)) {
            throw new GameError(count($this->seats) >= $this->t['max_seats'] ? 'Pri stole nie je voľné miesto.' : 'Bota teraz pridať nemožno. Skúste to po skončení tejto hry.');
        }
        $this->startIfFull();
    }

    public function kick(array $user, int $no): void
    {
        $this->requireOwner($user);
        if ($this->isTournament() && $this->t['started_at'] > 0) {
            throw new GameError('Z rozbehnutého turnaja nikoho odobrať nemožno.');
        }
        if (!isset($this->seats[$no]) || $this->seats[$no]['user_id'] === $user['id']) {
            throw new GameError('Na tomto mieste nie je koho odobrať.');
        }
        if ($this->seats[$no]['is_bot']) {
            // Inak by namiesto odobratého bota hneď prišiel ďalší.
            $this->t['auto_bots'] = 0;
        }
        $this->leaveSeat($no);
    }

    /** Zmena nastavení zakladateľom. Blindy a čas platia od ďalšieho ťahu alebo hry, rozohraná hra sa nemení. */
    public function configure(array $user, array $in): void
    {
        $this->requireOwner($user);
        if ($this->isTournament() && $this->running()) {
            throw new GameError('Počas turnaja sa nastavenia meniť nedajú.');
        }
        $row = Tables::settings($in, $this->isTournament());
        foreach ($this->seats as $no => $s) {
            if ($no > $row['max_seats'] && $s['is_bot'] && !$this->isTournament() && !$this->dealt($no)) {
                $this->removeSeat($no);
            }
        }
        $highest = max([0, ...array_keys($this->seats), ...($this->h && $this->h['stage'] !== 'done' ? array_keys($this->hp) : [])]);
        if ($row['max_seats'] < $highest) {
            if ($this->seats[$highest]['is_bot'] ?? false) {
                throw new GameError('Na rušenom mieste práve hrá bot. Skúste to po skončení tejto hry.');
            }
            throw new GameError("Na mieste číslo $highest niekto sedí, preto treba aspoň $highest miest.");
        }
        $password = (string)($in['password'] ?? '');
        if (!$row['is_private'] || !empty($in['nopass'])) {
            $row['pass_hash'] = '';
        } elseif ($password !== '') {
            $row['pass_hash'] = Tables::hashPassword($password);
        }
        foreach ($row as $k => $v) {
            $this->t[$k] = $v;
        }
        if ($row['is_private']) {
            // Kto už pri stole sedí, nesmie ostať vonku za novým heslom.
            foreach ($this->seats as $s) {
                Tables::addMember($this->t['id'], $s['user_id']);
            }
        }
        $this->changed = true;
        $this->startIfFull();
    }

    // ------------------------------------------------------------------ turnaj

    private function level(): int
    {
        $elapsed = max(0, intdiv($this->now, 1000) - $this->t['started_at']);
        return min(count(self::LEVELS) - 1, intdiv($elapsed, $this->t['level_minutes'] * 60));
    }

    /** Výhry od prvého miesta. Zvyšok po delení dostane víťaz. */
    public static function prizes(int $players, int $pool): array
    {
        $share = $players <= 3 ? [100] : ($players <= 6 ? [65, 35] : [50, 30, 20]);
        $out = array_map(static fn($p) => intdiv($pool * $p, 100), $share);
        $out[0] += $pool - array_sum($out);
        return $out;
    }

    private function startIfFull(): void
    {
        if ($this->isTournament() && count($this->seats) >= $this->t['max_seats']) {
            $this->begin();
        }
    }

    public function start(array $user): void
    {
        $this->requireOwner($user);
        if (!$this->isTournament() || $this->t['started_at'] > 0) {
            throw new GameError('Tento turnaj sa už začal.');
        }
        if (count($this->seats) < 2) {
            throw new GameError('Na turnaj treba aspoň dvoch hráčov.');
        }
        $this->begin();
    }

    private function begin(): void
    {
        $n = count($this->seats);
        $this->t['started_at'] = intdiv($this->now, 1000);
        $this->t['round_no']++;
        $this->t['entrants'] = $n;
        $this->t['prize_pool'] = $this->t['entry'] * $n;
        $this->t['dealer_seat'] = array_rand($this->seats);
        foreach ($this->seats as $no => $s) {
            $this->seats[$no]['stack'] = $this->t['start_stack'];
            $this->setSitOut($no, false);
            if (!$s['is_bot']) {
                Db::run('UPDATE poker_game_users SET net_chips=net_chips-? WHERE id=?', [$this->t['entry'], $s['user_id']]);
                $this->notify($no, 'start', 'Turnaj sa začína, rozdávajú sa karty.');
            }
        }
        $this->changed = true;
    }

    private function betweenTournamentHands(): void
    {
        if (!$this->running()) {
            if ($this->t['started_at'] === 0) {
                foreach ($this->seats as $no => $s) {
                    if (!$s['is_bot'] && $s['last_seen_at'] < intdiv($this->now, 1000) - self::REMOVE_WAITING) {
                        $this->removeSeat($no);
                    }
                }
                if ($this->seats && !$this->humans(array_keys($this->seats))) {
                    foreach (array_keys($this->seats) as $no) {
                        $this->removeSeat($no);
                    }
                }
            }
            return;
        }
        // Pri súčasnom vypadnutí je vyššie ten, kto mal na začiatku hry viac žetónov.
        $out = array_keys(array_filter($this->seats, static fn($s) => $s['stack'] === 0));
        usort($out, fn($a, $b) => ($this->hp[$a]['start_stack'] ?? 0) <=> ($this->hp[$b]['start_stack'] ?? 0));
        $quit = array_keys(array_filter($this->seats, static fn($s) => $s['stack'] > 0 && $s['leave_next']));
        foreach ([...$out, ...$quit] as $no) {
            if (count($this->seats) > 1) {
                $this->placeOut($no);
            }
        }
        // Keď už hrajú iba boti, poradie určí počet žetónov a nikto na ne nečaká.
        if (!$this->humans(array_keys($this->seats))) {
            $rest = array_keys($this->seats);
            usort($rest, fn($a, $b) => $this->seats[$a]['stack'] <=> $this->seats[$b]['stack']);
            foreach (array_slice($rest, 0, -1) as $no) {
                $this->placeOut($no);
            }
        }
        if (count($this->seats) === 1) {
            $this->placeOut(array_key_first($this->seats));
            $this->t['finished_at'] = intdiv($this->now, 1000);
        }
    }

    private function placeOut(int $no): void
    {
        $s = $this->seats[$no];
        $place = count($this->seats);
        $prize = self::prizes($this->t['entrants'], $this->t['prize_pool'])[$place - 1] ?? 0;
        Db::insert('results', [
            'table_id' => $this->t['id'], 'round_no' => $this->t['round_no'], 'user_id' => $s['user_id'],
            'place' => $place, 'prize' => $prize, 'created_at' => intdiv($this->now, 1000),
        ]);
        if (!$s['is_bot']) {
            Level::grant($s['user_id'], Level::TOUR * ($this->t['entrants'] - $place), $this->t['id']);
        }
        if (!$s['is_bot'] && $prize > 0) {
            Wallet::add($s['user_id'], $prize, 'prize', $this->t['id']);
            Db::run('UPDATE poker_game_users SET net_chips=net_chips+? WHERE id=?', [$prize, $s['user_id']]);
        }
        $this->removeSeat($no);
    }

    /** Nové kolo pri tom istom stole a s tým istým odkazom. */
    public function again(array $user): void
    {
        if (!$this->isTournament() || $this->t['finished_at'] === 0) {
            throw new GameError('Nové kolo sa dá otvoriť až po skončení turnaja.');
        }
        $played = Db::value('SELECT 1 FROM poker_game_results WHERE table_id=? AND round_no=? AND user_id=?', [$this->t['id'], $this->t['round_no'], $user['id']]);
        if (!$played) {
            $this->requireOwner($user);
        }
        foreach (['started_at', 'finished_at', 'level_no', 'entrants', 'prize_pool'] as $k) {
            $this->t[$k] = 0;
        }
        $this->t['small_blind'] = self::LEVELS[0];
        $this->t['big_blind'] = 2 * self::LEVELS[0];
        $this->changed = true;
    }

    private function tournamentView(array $user): ?array
    {
        $t = $this->t;
        if (!$this->isTournament()) {
            return null;
        }
        $players = $t['started_at'] ? $t['entrants'] : count($this->seats);
        $next = min(count(self::LEVELS) - 1, $t['level_no'] + 1);
        $len = $t['level_minutes'] * 60;
        $results = $t['started_at'] ? Db::all(
            'SELECT r.place, r.prize, r.user_id, u.username AS name FROM poker_game_results r JOIN poker_game_users u ON u.id=r.user_id
             WHERE r.table_id=? AND r.round_no=? ORDER BY r.place', [$t['id'], $t['round_no']]) : [];
        $mine = null;
        foreach ($results as $i => $r) {
            if ($r['user_id'] === $user['id']) {
                $mine = $r['place'];
            }
            unset($results[$i]['user_id']);
        }
        return [
            'entry' => $t['entry'], 'stack' => $t['start_stack'], 'players' => $players, 'pool' => $t['entry'] * $players,
            'prizes' => array_values(array_filter(self::prizes(max(1, $players), $t['entry'] * $players))),
            'state' => $t['finished_at'] ? 'done' : ($t['started_at'] ? 'on' : 'wait'),
            'level' => $t['level_no'] + 1, 'nextSb' => self::LEVELS[$next],
            'nextIn' => $this->running() ? max(0, $t['started_at'] + $next * $len - intdiv($this->now, 1000)) : $len,
            'results' => $results, 'myPlace' => $mine,
        ];
    }

    /** Pri zrušení turnaja sa nevyplatené výhry rozdelia medzi tých, čo ešte hrajú. */
    private function cancelTournament(): void
    {
        if ($this->running() && $this->seats) {
            $paid = (int)Db::value('SELECT COALESCE(SUM(prize),0) FROM poker_game_results WHERE table_id=? AND round_no=?', [$this->t['id'], $this->t['round_no']]);
            $share = intdiv($this->t['prize_pool'] - $paid, count($this->seats));
            foreach ($this->seats as $s) {
                if (!$s['is_bot']) {
                    Wallet::add($s['user_id'], $share, 'refund', $this->t['id']);
                    Db::run('UPDATE poker_game_users SET net_chips=net_chips+? WHERE id=?', [$share, $s['user_id']]);
                }
            }
            $this->t['finished_at'] = intdiv($this->now, 1000);
        }
    }

    /** Zruší rozohranú hru, vráti vklady a zatvorí stôl. */
    public static function close(int $tableId): void
    {
        Db::tx(static function () use ($tableId): void {
            $e = new self($tableId);
            if ($e->h && $e->h['stage'] !== 'done') {
                foreach ($e->isTournament() ? [] : $e->hp as $no => $p) {
                    if (isset($e->seats[$no]) && $e->seats[$no]['user_id'] === $p['user_id']) {
                        $e->seats[$no]['stack'] += $p['committed'];
                    } elseif (!Db::value('SELECT is_bot FROM poker_game_users WHERE id=?', [$p['user_id']])) {
                        Wallet::add($p['user_id'], $p['committed'], 'cashout', $tableId);
                    }
                }
                $e->h['stage'] = 'done';
                $e->h['turn_seat'] = null;
                $e->h['deck_enc'] = '';
                $e->h['ended_at'] = time();
                $e->h['result'] = json_encode(['cancelled' => true, 'showdown' => false, 'pots' => []]);
            }
            if ($e->isTournament()) {
                $e->cancelTournament();
            }
            foreach (array_keys($e->seats) as $no) {
                $e->removeSeat($no);
            }
            Db::run('DELETE FROM poker_game_queue WHERE table_id=?', [$tableId]);
            $e->t['is_open'] = 0;
            $e->changed = true;
            $e->save();
        });
    }
}
