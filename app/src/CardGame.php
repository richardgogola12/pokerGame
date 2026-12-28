<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Spoločný základ hier so sedmovými kartami: transakcia, uloženie šifrovaného stavu, miesta a boti pri stole.
 * Rovnako ako pri pokri beží každá zmena v transakcii so zamknutým stolom a vypršané časy aj ťahy botov
 * dorobí tick() pri najbližšej požiadavke.
 *
 * Trieda určí KIND (druh stola, zároveň názov tabuľky s hrami a stĺpca s rozohranou hrou), LINES, LOG,
 * a metódy tick(), render(), about(), removeSeat(), cancel() a restored() (doplní stav zo staršej verzie).
 */
trait CardGame
{
    use Seating;

    public array $t;
    /** @var array<int,array> */
    public array $seats = [];
    public ?array $r = null;               // riadok hry
    public array $g = [];                  // rozbalený stav hry, popisuje ho trieda

    private array $pushes = [];
    private array $orig = [];
    private bool $changed = false;
    private int $now;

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
        foreach ($e->pushes as $p) {
            Push::later(...$p);
        }
        return $out;
    }

    /** Tabuľka s hrami a stĺpec stola s rozohranou hrou. Novšie hry ich majú spoločné, pozri RoomGame. */
    private static function store(): string
    {
        return self::KIND;
    }

    private static function slot(): string
    {
        return self::KIND . '_id';
    }

    private function __construct(int $tableId, bool $lock = true)
    {
        $this->now = (int)floor(microtime(true) * 1000);
        $t = Db::one('SELECT * FROM poker_game_tables WHERE id=? AND kind=?' . ($lock ? ' FOR UPDATE' : ''), [$tableId, self::KIND]);
        if (!$t || !$t['is_open']) {
            throw new GameError('Tento stôl je už zatvorený.');
        }
        $this->t = $t;
        foreach (Db::all('SELECT s.*, u.username, u.is_bot, EXISTS (SELECT 1 FROM poker_game_push x WHERE x.user_id=s.user_id) AS has_push FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id WHERE s.table_id=? ORDER BY s.seat_no', [$tableId]) as $s) {
            $this->seats[$s['seat_no']] = $s;
        }
        if ($t[self::slot()]) {
            $this->r = Db::one('SELECT * FROM poker_game_' . self::store() . ' WHERE id=?', [$t[self::slot()]]);
            $this->g = json_decode(Security::decrypt($this->r['state_enc'], self::KIND . "|{$this->r['id']}"), true, 16, JSON_THROW_ON_ERROR);
            $this->restored();
        }
        $this->orig = ['t' => $this->t, 'seats' => $this->seats, 'g' => $this->g];
    }

    private function save(): void
    {
        foreach ($this->seats as $no => $s) {
            $this->saveRow('seats', $s, $this->orig['seats'][$no] ?? []);
        }
        if ($this->r) {
            $this->storeRound();
        }
        $this->t[self::slot()] = $this->r['id'] ?? null;
        $this->t['due_at'] = $this->r ? (int)$this->r['act_at'] : ($this->seats ? $this->now + 20000 : 0);
        if ($this->changed) {
            $this->t['version']++;
            $this->t['active_at'] = intdiv($this->now, 1000);
        }
        $this->saveRow('tables', $this->t, $this->orig['t']);
    }

    private function storeRound(): void
    {
        if ($this->g !== $this->orig['g']) {
            $this->r['state_enc'] = Security::encrypt(json_encode($this->g, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), self::KIND . "|{$this->r['id']}");
        }
        $row = $this->r;
        unset($row['id']);
        Db::update(self::store(), (int)$this->r['id'], $row);
    }

    public static function view(int $tableId, array $user, int $chatSince): array
    {
        return Db::tx(static fn(): array => (new self($tableId, false))->render($user, $chatSince));
    }

    /** Spoločné údaje o hráčovi na mieste, karty doplní hra. */
    private function seatRow(int $no, array $u, bool $in, int $viewer): array
    {
        $s = $this->seats[$no];
        $row = [
            'no' => $no, 'name' => $u['username'], 'avatar' => $u['avatar'], 'bot' => (bool)$u['is_bot'], 'gone' => false,
            'sitOut' => (bool)$s['sit_out'], 'leaving' => false, 'away' => !$u['is_bot'] && $s['last_seen_at'] < intdiv($this->now, 1000) - 25, 'inHand' => $in,
            'fun' => $this->prankSeat($no, $viewer),
        ];
        if (!$u['is_bot']) {
            return $row + ['level' => Level::of($u['xp'])];
        }
        $style = Bot::style($u['username']);
        return $row + ['title' => $style['title'], 'stars' => $style['stars'], 'about' => self::about($style['stars'])];
    }

    private function tableRow(array $user): array
    {
        $t = $this->t;
        return [
            'name' => $t['name'], 'seats' => $t['max_seats'], 'stake' => $t['entry'], 'minBuyin' => $t['entry'], 'turnTime' => $t['turn_time'],
            'private' => (bool)$t['is_private'], 'locked' => $t['pass_hash'] !== '', 'autoBots' => (bool)$t['auto_bots'],
            'owner' => $t['owner_id'] === $user['id'] || $user['role'] === 'admin',
        ] + $this->prankTable();
    }

    private function myRow(?int $me, array $user): array
    {
        return [
            'seat' => $me, 'waiting' => $me === null && (bool)Db::value('SELECT 1 FROM poker_game_queue WHERE table_id=? AND user_id=?', [$this->t['id'], $user['id']]),
            'chips' => $user['chips'], 'level' => Level::info($user['xp']),
        ];
    }

    private function frame(int $userId, int $chatSince): array
    {
        return ['v' => $this->t['version'], 'game' => self::KIND, 'tour' => null, 'actions' => [], 'chat' => $this->chat($userId, $chatSince)];
    }

    /** Dohraté karty už nikto nepotrebuje, výsledok ostáva v poker_game_*_players. */
    private function forget(): void
    {
        Db::update(self::store(), (int)$this->r['id'], ['state_enc' => '']);
        $this->r = null;
        $this->g = $this->orig['g'] = [];
        $this->changed = true;
    }

    private function ready(): array
    {
        return array_keys(array_filter($this->seats, fn($s) => !$s['sit_out'] && !$this->away($s)));
    }

    /** Číslo kola pre prehliadač, každé kolo má iné. */
    public function handId(): int
    {
        return $this->r['id'] * 1000 + $this->g['round'];
    }

    /** Miesta, ktoré môžu nastúpiť do hry s daným vkladom. */
    private function payers(int $stake): array
    {
        $nos = [];
        foreach ($this->ready() as $no) {
            if ($stake && !$this->seats[$no]['is_bot'] && $this->chipsOf($no) < $stake) {
                $this->setSitOut($no, true);
                continue;
            }
            $nos[] = $no;
        }
        return $nos;
    }

    private function chipsOf(int $no): int
    {
        return (int)Db::value('SELECT chips FROM poker_game_users WHERE id=? FOR UPDATE', [$this->seats[$no]['user_id']]);
    }

    /** Má hráč na tomto mieste karty v poslednej rozdanej hre? */
    private function dealt(int $no): bool
    {
        return isset($this->g['players'][$no]) && $this->g['players'][$no] === ($this->seats[$no]['user_id'] ?? 0);
    }

    private function playing(int $no): bool
    {
        return $this->r && $this->r['stage'] !== 'done' && $this->dealt($no);
    }

    private function log(int $no, string $what, array $more = []): void
    {
        $this->g['log'][] = ['n' => ++$this->g['n'], 'seat' => $no, 'a' => $what] + $more;
        $this->g['log'] = array_slice($this->g['log'], -self::LOG);
        $this->changed = true;
    }

    private function say(int $no, string $event, int $percent): void
    {
        if ($this->seats[$no]['is_bot'] && random_int(1, 100) <= $percent) {
            $line = self::LINES[$event][array_rand(self::LINES[$event])];
            $this->post($no, mb_strlen($line) < 3 ? 'emote' : 'bot', $line);
        }
    }

    private function end(array $result, int $pause): void
    {
        $this->g['result'] = $result;
        $this->g['turn'] = null;
        $this->g['deck'] = [];
        $this->r['stage'] = 'done';
        $this->r['ended_at'] = intdiv($this->now, 1000);
        $this->r['act_at'] = $this->now + $pause;
        $this->changed = true;
    }

    /** @param int|null $no miesto pre bota, null = ktorékoľvek voľné */
    private function seatBot(bool $auto, ?int $no = null): bool
    {
        $free = $no ? [$no] : array_filter(range(1, $this->t['max_seats']), fn($n) => !isset($this->seats[$n]));
        $bot = $free ? Db::value('SELECT id FROM poker_game_users WHERE is_bot=1 AND id NOT IN (SELECT user_id FROM poker_game_seats WHERE table_id=?) ORDER BY RAND() LIMIT 1', [$this->t['id']]) : null;
        if (!$bot) {
            return false;
        }
        $this->addSeat((int)$bot, $free[array_rand($free)], $auto);
        return true;
    }

    private function addSeat(int $userId, int $no, bool $autoBot = false): void
    {
        $sec = intdiv($this->now, 1000);
        $row = [
            'table_id' => $this->t['id'], 'seat_no' => $no, 'user_id' => $userId, 'sit_out' => 0, 'sit_out_at' => 0, 'missed' => 0,
            'last_seen_at' => $sec, 'visible_at' => $sec, 'joined_at' => $sec, 'auto_bot' => $autoBot ? 1 : 0,
        ];
        $u = Db::one('SELECT username, is_bot FROM poker_game_users WHERE id=?', [$userId]);
        $this->seats[$no] = $this->orig['seats'][$no] = ['id' => Db::insert('seats', $row)] + $row + $u
            + ['has_push' => Db::value('SELECT 1 FROM poker_game_push WHERE user_id=? LIMIT 1', [$userId]) ?? 0];
        ksort($this->seats);
        $this->changed = true;
    }

    public function leave(int $userId): bool
    {
        $this->removeSeat($this->mySeat($userId));
        return true;
    }

    public function addBot(array $user): void
    {
        $this->requireOwner($user);
        if (!$this->seatBot(false)) {
            throw new GameError('Pri stole nie je voľné miesto.');
        }
    }

    /** Vráti vklady rozohranej hry, uvoľní miesta a zatvorí stôl. S $keep ostane prázdny stôl otvorený. */
    public static function close(int $tableId, bool $keep = false): void
    {
        Db::tx(static function () use ($tableId, $keep): void {
            $e = new self($tableId);
            if ($e->r && $e->r['stage'] !== 'done') {
                $e->cancel();
            }
            if ($e->r) {
                $e->storeRound();
                $e->forget();
            }
            foreach (array_keys($e->seats) as $no) {
                $e->removeSeat($no);
            }
            Db::run('DELETE FROM poker_game_queue WHERE table_id=?', [$tableId]);
            $e->t['is_open'] = $keep ? 1 : 0;
            $e->changed = true;
            $e->save();
        });
    }
}
