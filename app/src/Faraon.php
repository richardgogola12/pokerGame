<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Priebeh hry faraón pri jednom stole. Rovnako ako pri pokri beží každá zmena v transakcii
 * so zamknutým stolom a vypršané časy a ťahy botov dorobí tick() pri najbližšej požiadavke.
 *
 * Celý stav hry vrátane kariet je jeden zašifrovaný JSON v poker_game_faraon.state_enc.
 */
final class Faraon
{
    use Seating;

    public const STAKES = [0, 50, 100, 250, 500, 1000, 5000];
    public const MAX_SEATS = 5;            // pri piatich ostane po rozdaní 6 kariet v balíčku
    private const REMOVE_AWAY = 300;
    private const REMOVE_SITOUT = 900;
    private const WAIT_GONE = 90;
    private const MAX_MISSED = 2;
    private const LOG = 24;

    /** Hlášky botov: výhra, sedma pre ďalšieho, návrat červenou sedmou. */
    private const LINES = [
        'win' => ['A je to! Všetko preč z ruky.', 'Kto rozdáva ďalšie?', 'Dnes mi karta ide.', '😎', '😂'],
        'seven' => ['Tri kartičky pre vás!', 'Nech sa páči, ťahajte.', 'Sedma je sedma. 😇', '😂'],
        'back' => ['Kamže, kamže? Pekne späť!', 'Ešte sme neskončili!', '😎'],
    ];

    public array $t;
    /** @var array<int,array> */
    public array $seats = [];
    public ?array $r = null;               // riadok hry
    /** Rozbalený stav: players, hands, deck, pile, suit, take, skip, by, any, out, turn, seq, n, dealer, log, result */
    public array $g = [];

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

    private function __construct(int $tableId, bool $lock = true)
    {
        $this->now = (int)floor(microtime(true) * 1000);
        $t = Db::one("SELECT * FROM poker_game_tables WHERE id=? AND kind='faraon'" . ($lock ? ' FOR UPDATE' : ''), [$tableId]);
        if (!$t || !$t['is_open']) {
            throw new GameError('Tento stôl je už zatvorený.');
        }
        $this->t = $t;
        foreach (Db::all('SELECT s.*, u.username, u.is_bot, EXISTS (SELECT 1 FROM poker_game_push x WHERE x.user_id=s.user_id) AS has_push FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id WHERE s.table_id=? ORDER BY s.seat_no', [$tableId]) as $s) {
            $this->seats[$s['seat_no']] = $s;
        }
        if ($t['faraon_id']) {
            $this->r = Db::one('SELECT * FROM poker_game_faraon WHERE id=?', [$t['faraon_id']]);
            $this->g = json_decode(Security::decrypt($this->r['state_enc'], "faraon|{$this->r['id']}"), true, 16, JSON_THROW_ON_ERROR);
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
        $this->t['faraon_id'] = $this->r['id'] ?? null;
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
            $this->r['state_enc'] = Security::encrypt(json_encode($this->g, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "faraon|{$this->r['id']}");
        }
        $row = $this->r;
        unset($row['id']);
        Db::update('faraon', (int)$this->r['id'], $row);
    }

    // ------------------------------------------------------------------ pohľad hráča

    public static function view(int $tableId, array $user, int $chatSince): array
    {
        return Db::tx(static fn(): array => (new self($tableId, false))->render($user, $chatSince));
    }

    private function render(array $user, int $chatSince): array
    {
        $t = $this->t;
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $sec = intdiv($this->now, 1000);
        $done = $r && $r['stage'] === 'done';
        $seats = [];
        foreach ($this->seats as $no => $s) {
            $u = $people[$s['user_id']];
            $in = $this->dealt($no);
            $row = [
                'no' => $no, 'name' => $u['username'], 'avatar' => $u['avatar'], 'bot' => (bool)$u['is_bot'], 'gone' => false,
                'sitOut' => (bool)$s['sit_out'], 'leaving' => false, 'away' => !$u['is_bot'] && $s['last_seen_at'] < $sec - 25, 'inHand' => $in,
            ];
            if ($u['is_bot']) {
                $style = Bot::style($u['username']);
                $row += ['title' => $style['title'], 'stars' => $style['stars'], 'about' => self::about($style['stars'])];
            } else {
                $row['level'] = Level::of($u['xp']);
            }
            if ($in) {
                $hand = $g['hands'][$no];
                $row += [
                    'count' => count($hand), 'out' => in_array($no, $g['out'], true), 'won' => $done && ($g['result']['seat'] ?? 0) === $no,
                    'cards' => $no === $me || $done ? $hand : null,
                ];
            }
            $seats[] = $row;
        }
        $hand = $legal = null;
        if ($r) {
            $turn = $g['turn'];
            $hand = [
                'id' => $r['id'], 'no' => $r['round_no'], 'stage' => $r['stage'], 'pot' => $r['pot'], 'stake' => $r['stake'],
                'pile' => array_slice($g['pile'], -4), 'pileCount' => count($g['pile']), 'deck' => count($g['deck']),
                'suit' => $g['suit'], 'any' => $g['any'], 'take' => $g['take'], 'skip' => $g['skip'],
                'dealer' => $g['dealer'], 'turn' => $turn, 'seq' => $g['seq'], 'rescue' => (bool)$g['out'],
                'left' => $turn !== null && !($this->seats[$turn]['is_bot'] ?? true) ? max(0, $r['act_at'] - $this->now) : null,
                'result' => $g['result'], 'events' => $g['log'],
            ];
            if (!$done && $turn !== null && $turn === $me) {
                $legal = ['leads' => FaraonRules::leads($g['hands'][$me], $g)];
            }
        }
        return [
            'v' => $t['version'], 'game' => 'faraon',
            'table' => [
                'name' => $t['name'], 'seats' => $t['max_seats'], 'stake' => $t['entry'], 'minBuyin' => $t['entry'], 'turnTime' => $t['turn_time'],
                'private' => (bool)$t['is_private'], 'locked' => $t['pass_hash'] !== '', 'autoBots' => (bool)$t['auto_bots'], 'redSeven' => (bool)$t['red_seven'],
                'owner' => $t['owner_id'] === $user['id'] || $user['role'] === 'admin',
            ],
            'tour' => null,
            'me' => ['seat' => $me, 'waiting' => $me === null && (bool)Db::value('SELECT 1 FROM poker_game_queue WHERE table_id=? AND user_id=?', [$t['id'], $user['id']]),
                'chips' => $user['chips'], 'level' => Level::info($user['xp'])],
            'seats' => $seats, 'hand' => $hand, 'legal' => $legal, 'actions' => [], 'chat' => $this->chat($user['id'], $chatSince),
        ];
    }

    public static function about(int $stars): string
    {
        return ['', 'Vykladá karty podľa nálady a špeciálne si nešetrí.', 'Horníkov si šetrí a sedmy hádže vtedy, keď to bolí. Občas sa pomýli.',
            'Sleduje, koľko kariet vám ostáva, a špeciálne karty si drží na pravú chvíľu.'][$stars];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 60; $i++) {
            if (!$this->r || $this->r['stage'] === 'done') {
                if ($this->r && $this->r['act_at'] > $this->now) {
                    return;
                }
                $this->between();
                if (!$this->start()) {
                    if ($this->r) {
                        $this->storeRound();
                        $this->forget();
                    }
                    return;
                }
                continue;
            }
            if ($this->r['act_at'] > $this->now) {
                return;
            }
            $no = $this->g['turn'];
            if ($this->seats[$no]['is_bot']) {
                $this->botTurn($no);
            } else {
                $forced = $this->g['skip'] > 0 && !FaraonRules::leads($this->g['hands'][$no], $this->g);
                if (!$forced && !$this->seats[$no]['sit_out'] && ++$this->seats[$no]['missed'] >= self::MAX_MISSED) {
                    $this->setSitOut($no, true);
                }
                $this->pass($no);
            }
        }
    }

    /** Dohraté karty už nikto nepotrebuje, výsledok ostáva v poker_game_faraon_players. */
    private function forget(): void
    {
        Db::update('faraon', (int)$this->r['id'], ['state_enc' => '']);
        $this->r = null;
        $this->g = $this->orig['g'] = [];
        $this->changed = true;
    }

    private function between(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach ($this->seats as $no => $s) {
            if (!$s['is_bot'] && ($s['last_seen_at'] < $sec - self::REMOVE_AWAY || ($s['sit_out'] && $s['sit_out_at'] < $sec - self::REMOVE_SITOUT))) {
                $this->removeSeat($no);
            }
        }
        $this->seatWaiting();
        if ($this->seats && !$this->humans(array_keys($this->seats))) {
            foreach (array_keys($this->seats) as $no) {
                $this->removeSeat($no);
            }
        }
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

    private function ready(): array
    {
        return array_keys(array_filter($this->seats, fn($s) => !$s['sit_out'] && !$this->away($s)));
    }

    // ------------------------------------------------------------------ rozdanie

    private function start(): bool
    {
        $stake = (int)$this->t['entry'];
        $nos = [];
        foreach ($this->ready() as $no) {
            if ($stake && !$this->seats[$no]['is_bot'] && $this->chipsOf($no) < $stake) {
                $this->setSitOut($no, true);
                continue;
            }
            $nos[] = $no;
        }
        if (count($nos) < 2 || !$this->humans($nos)) {
            return false;
        }
        if ($this->r) {
            $this->storeRound();
            $this->forget();
        }
        $dealer = self::after($this->t['dealer_seat'], $nos);
        $deck = FaraonRules::deck();
        $hands = $players = [];
        foreach ($nos as $no) {
            $hands[$no] = array_splice($deck, 0, FaraonRules::HAND);
            $players[$no] = $this->seats[$no]['user_id'];
        }
        // Hra sa nezačína kartou so zvláštnym účinkom, taká ide dospodu balíčka.
        foreach ($deck as $i => $c) {
            if (FaraonRules::plain($c)) {
                break;
            }
        }
        $deck = [...array_slice($deck, $i + 1), ...array_slice($deck, 0, $i)];
        $this->t['dealer_seat'] = $dealer;
        $this->t['hand_no']++;
        $this->r = [
            'table_id' => $this->t['id'], 'round_no' => $this->t['hand_no'], 'stage' => 'play', 'state_enc' => '', 'stake' => $stake,
            'pot' => $stake * count($nos), 'winner_id' => null, 'act_at' => 0, 'started_at' => intdiv($this->now, 1000), 'ended_at' => null,
        ];
        $this->r = ['id' => Db::insert('faraon', $this->r)] + $this->r;
        foreach ($players as $no => $uid) {
            Db::insert('faraon_players', ['round_id' => $this->r['id'], 'user_id' => $uid, 'seat_no' => $no]);
            if ($stake && !$this->seats[$no]['is_bot']) {
                Wallet::take($uid, $stake, 'faraon', $this->t['id']);
            }
        }
        $this->g = [
            'players' => $players, 'hands' => $hands, 'deck' => $deck, 'pile' => [$c], 'top' => $c, 'suit' => $c[1],
            'take' => 0, 'skip' => 0, 'by' => 0, 'any' => false, 'out' => [], 'turn' => null, 'seq' => 0, 'n' => 0,
            'dealer' => $dealer, 'log' => [], 'result' => null,
        ];
        $this->changed = true;
        $this->giveTurn(self::after($dealer, $nos), 1900);
        return true;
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
        return $this->r && $this->r['stage'] === 'play' && $this->dealt($no);
    }

    // ------------------------------------------------------------------ ťahy

    private function log(int $no, string $what, array $more = []): void
    {
        $this->g['log'][] = ['n' => ++$this->g['n'], 'seat' => $no, 'a' => $what] + $more;
        $this->g['log'] = array_slice($this->g['log'], -self::LOG);
        $this->changed = true;
    }

    private function giveTurn(int $no, int $delay = 0): void
    {
        $g = &$this->g;
        $g['turn'] = $no;
        $g['seq']++;
        $s = $this->seats[$no];
        $stuck = $g['skip'] > 0 && !FaraonRules::leads($g['hands'][$no], $g);
        if ($s['is_bot']) {
            $wait = $stuck ? 1100 : random_int(1200, 2300);
        } else {
            // Kto nemá čím odpovedať na eso, stojí a nikoho nezdržuje.
            $wait = $stuck ? 1600 : ($s['sit_out'] ? 1500 : $this->t['turn_time'] * 1000);
            if (!$stuck && !$s['sit_out']) {
                $this->notify($no, 'turn', 'Ste na ťahu, hrá sa faraón.');
            }
        }
        $this->r['act_at'] = $this->now + $delay + $wait;
        $this->changed = true;
    }

    /** Posunie ťah ďalej. Keď príde rad na hráča bez kariet, vyhral. */
    private function advance(int $from): void
    {
        $next = self::after($from, array_keys($this->g['players']));
        if (in_array($next, $this->g['out'], true)) {
            $this->finish($next);
            return;
        }
        if ($this->g['skip'] > 0 && $next === $this->g['by']) {
            $this->g['skip'] = 0; // esá zastavujú iba súperov
        }
        $this->giveTurn($next);
    }

    /** Vyloží karty jedného ťahu. */
    private function lay(int $no, array $cards, string $suit): void
    {
        $g = &$this->g;
        $cards = FaraonRules::order($cards, $g['hands'][$no], $g);
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], $cards));
        array_push($g['pile'], ...$cards);
        $g['top'] = end($cards);
        $g['suit'] = $g['top'][1];
        $g['any'] = false;
        $rank = $cards[0][0];
        $empty = !$g['hands'][$no];

        if (count($cards) === 4) {
            // Spálená: účinky neplatia a hráč ide ešte raz čímkoľvek.
            $g['take'] = $g['skip'] = 0;
            $g['any'] = true;
            $this->log($no, 'burn', ['cards' => $cards]);
            if (!$empty) {
                $this->giveTurn($no, 700);
                return;
            }
        } else {
            if ($rank === 'H') {
                $g['suit'] = str_contains(FaraonRules::SUITS, $suit) && strlen($suit) === 1 ? $suit : FaraonRules::bestSuit($g['hands'][$no], $g['suit']);
            }
            $this->log($no, 'play', ['cards' => $cards] + ($rank === 'H' ? ['suit' => $g['suit']] : []));
            if (in_array(FaraonRules::PHARAOH, $cards, true)) {
                $g['take'] = 0;
                $g['any'] = true;
            } elseif ($rank === '7') {
                $n = count($cards);
                if ($g['out'] && $this->t['red_seven'] && in_array(FaraonRules::RED_SEVEN, $cards, true)) {
                    $back = array_shift($g['out']);
                    $this->log($back, 'back', ['count' => $this->draw($back, FaraonRules::SEVEN)]);
                    $n--;
                    $this->say($no, 'back', 60);
                }
                $g['take'] += $n * FaraonRules::SEVEN;
            } elseif ($rank === 'A') {
                // Kto odpovie esom, nestojí a pošle zastavenie ďalej.
                $g['skip'] += count($cards) - ($g['skip'] > 0 ? 1 : 0);
                $g['by'] = $no;
            }
        }
        if ($empty) {
            $g['out'][] = $no;
            $this->log($no, 'out');
            if (!$this->t['red_seven']) {
                $this->finish($no);
                return;
            }
        }
        $this->advance($no);
        if ($rank === '7' && $g['take'] >= 6 && $this->r['stage'] === 'play') {
            $this->say($no, 'seven', 35);
        }
    }

    /** Hráč nič nevyloží: za sedmy ťahá, na eso stojí, inak si potiahne jednu kartu. */
    private function pass(int $no): void
    {
        $g = &$this->g;
        if ($g['skip'] > 0) {
            $g['skip']--;
            $this->log($no, 'stand');
        } else {
            $forced = $g['take'] > 0;
            $got = $this->draw($no, $forced ? $g['take'] : 1);
            $g['take'] = 0;
            $this->log($no, $forced ? 'take' : 'draw', ['count' => $got]);
        }
        $this->advance($no);
    }

    private function draw(int $no, int $n): int
    {
        $g = &$this->g;
        for ($i = 0; $i < $n; $i++) {
            if (!$g['deck']) {
                $g['deck'] = FaraonRules::shuffle(array_slice($g['pile'], 0, -1));
                $g['pile'] = [$g['top']];
                if (!$g['deck']) {
                    break;
                }
                $this->log($no, 'shuffle');
            }
            $g['hands'][$no][] = array_pop($g['deck']);
        }
        return $i;
    }

    private function botTurn(int $no): void
    {
        $g = $this->g;
        $next = self::after($no, array_keys($g['players']));
        [$cards, $suit] = FaraonRules::choose($g['hands'][$no], $g, Bot::style($this->seats[$no]['username'])['stars'],
            count($g['hands'][$next]), $g['out'] && $this->t['red_seven']);
        $cards ? $this->lay($no, $cards, $suit) : $this->pass($no);
    }

    private function say(int $no, string $event, int $percent): void
    {
        if ($this->seats[$no]['is_bot'] && random_int(1, 100) <= $percent) {
            $line = self::LINES[$event][array_rand(self::LINES[$event])];
            $this->post($no, mb_strlen($line) < 3 ? 'emote' : 'bot', $line);
        }
    }

    private function finish(int $winner): void
    {
        $pot = (int)$this->r['pot'];
        $stake = (int)$this->r['stake'];
        foreach ($this->g['players'] as $no => $uid) {
            $won = $no === $winner;
            Db::run('UPDATE poker_game_faraon_players SET won=?, cards_left=? WHERE round_id=? AND user_id=?', [$won ? $pot : 0, count($this->g['hands'][$no]), $this->r['id'], $uid]);
            if ($this->seats[$no]['is_bot']) {
                continue;
            }
            if ($won) {
                Wallet::add($uid, $pot, 'faraon_win', $this->t['id']);
            }
            Db::run('UPDATE poker_game_users SET faraon_played=faraon_played+1, faraon_won=faraon_won+?, faraon_net=faraon_net+? WHERE id=?', [$won ? 1 : 0, ($won ? $pot : 0) - $stake, $uid]);
            Level::grant($uid, Level::HAND + ($won ? Level::WIN : 0), $this->t['id']);
        }
        $this->r['winner_id'] = $this->g['players'][$winner];
        $this->end(['seat' => $winner, 'amount' => $pot], 7000);
        $this->say($winner, 'win', 45);
    }

    /** Vráti vklady všetkým, ktorí ešte hrajú, a hru ukončí bez víťaza. */
    private function cancel(): void
    {
        foreach ($this->g['players'] as $no => $uid) {
            if (!$this->seats[$no]['is_bot']) {
                Wallet::add($uid, (int)$this->r['stake'], 'faraon_back', $this->t['id']);
            }
        }
        $this->end(['cancelled' => true], 500);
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

    // ------------------------------------------------------------------ príkazy hráčov

    /** @param string $cards karty oddelené čiarkou, prázdne = ťahať alebo stáť */
    public function act(int $userId, string $cards, string $suit, int $roundId, int $seq): void
    {
        $no = $this->mySeat($userId);
        if (!$this->r || $this->r['id'] !== $roundId || $this->g['turn'] !== $no || $this->g['seq'] !== $seq) {
            throw new GameError('Tento ťah už neplatí, hra medzitým pokročila.');
        }
        $this->seats[$no]['missed'] = 0;
        if ($cards === '') {
            $this->pass($no);
            return;
        }
        if (!preg_match('/^[789TDHKA][czlg](,[789TDHKA][czlg]){0,3}$/D', $cards)) {
            throw new GameError('Neznámy ťah.');
        }
        $this->lay($no, explode(',', $cards), $suit);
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
            throw new GameError('Na vklad treba ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        if (self::seatsTaken($userId) >= 3) {
            throw new GameError('Naraz môžete sedieť najviac pri troch stoloch.');
        }
        if ($bot && $this->playing($no)) {
            $sec = intdiv($this->now, 1000);
            Db::run('INSERT INTO poker_game_queue (table_id, user_id, amount, created_at, seen_at) VALUES (?, ?, 0, ?, ?)
                ON DUPLICATE KEY UPDATE seen_at=VALUES(seen_at)', [$this->t['id'], $userId, $sec, $sec]);
            $this->changed = true;
            return;
        }
        $this->stopWaiting($userId);
        if ($bot) {
            $this->removeSeat($no);
        }
        $this->addSeat($userId, $no);
        foreach (array_keys($this->seats) as $k) {
            if ($k !== $no) {
                $this->notify($k, 'join', "{$this->seats[$no]['username']} si k vám prisadol. Čaká na hru.");
            }
        }
    }

    private function seatWaiting(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach (Db::all('SELECT * FROM poker_game_queue WHERE table_id=? ORDER BY created_at, user_id', [$this->t['id']]) as $q) {
            $free = array_values(array_filter(range(1, $this->t['max_seats']), fn($n) => !isset($this->seats[$n])));
            $bots = array_keys(array_filter($this->seats, static fn($s) => (bool)$s['is_bot']));
            $no = $free[0] ?? $bots[0] ?? null;
            $valid = $q['seen_at'] >= $sec - self::WAIT_GONE && $this->seatOf($q['user_id']) === null && self::seatsTaken($q['user_id']) < 3;
            if ($valid && $no === null) {
                continue;
            }
            $this->stopWaiting($q['user_id']);
            if (!$valid) {
                continue;
            }
            if (isset($this->seats[$no])) {
                $this->removeSeat($no);
            }
            $this->addSeat($q['user_id'], $no);
        }
    }

    private function seatBot(bool $auto): bool
    {
        $free = array_filter(range(1, $this->t['max_seats']), fn($n) => !isset($this->seats[$n]));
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

    /** Uvoľní miesto. Karty rozohranej hry sa vrátia do balíčka a vklad ostane v banku. */
    private function removeSeat(int $no): void
    {
        if ($this->playing($no)) {
            $this->withdraw($no);
        }
        Db::run('DELETE FROM poker_game_seats WHERE id=?', [$this->seats[$no]['id']]);
        unset($this->seats[$no]);
        $this->changed = true;
    }

    private function withdraw(int $no): void
    {
        $g = &$this->g;
        $uid = $g['players'][$no];
        $turn = $g['turn'];
        if (!$this->seats[$no]['is_bot']) {
            Db::run('UPDATE poker_game_faraon_players SET cards_left=? WHERE round_id=? AND user_id=?', [count($g['hands'][$no]), $this->r['id'], $uid]);
            Db::run('UPDATE poker_game_users SET faraon_played=faraon_played+1, faraon_net=faraon_net-? WHERE id=?', [$this->r['stake'], $uid]);
        }
        $g['deck'] = FaraonRules::shuffle([...$g['deck'], ...$g['hands'][$no]]);
        unset($g['players'][$no], $g['hands'][$no]);
        $g['out'] = array_values(array_diff($g['out'], [$no]));
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        $left = array_keys($g['players']);
        if (!$this->humans($left)) {
            $this->cancel();
        } elseif (count($left) === 1) {
            $this->finish($left[0]);
        } elseif ($turn === $no) {
            $this->advance($no);
        }
    }

    public function leave(int $userId): bool
    {
        $this->removeSeat($this->mySeat($userId));
        return true;
    }

    public function sitOut(int $userId, bool $out): void
    {
        $no = $this->mySeat($userId);
        if (!$out && !$this->playing($no) && $this->chipsOf($no) < $this->t['entry']) {
            throw new GameError('Na vklad treba ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        $this->setSitOut($no, $out);
        if ($this->r && $this->g['turn'] === $no) {
            // Pauza ťah hneď ukončí, inak by sa jej zapínaním dal čas na ťah naťahovať.
            $out ? $this->pass($no) : $this->giveTurn($no);
        }
    }

    public function addBot(array $user): void
    {
        $this->requireOwner($user);
        if (!$this->seatBot(false)) {
            throw new GameError('Pri stole nie je voľné miesto.');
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
        } elseif ($this->playing($no) && $this->r['stake'] > 0) {
            // Koho odoberú, ten o vklad neprišiel vlastnou vinou.
            Wallet::add($this->seats[$no]['user_id'], (int)$this->r['stake'], 'faraon_back', $this->t['id']);
            Db::run('UPDATE poker_game_users SET faraon_net=faraon_net+? WHERE id=?', [$this->r['stake'], $this->seats[$no]['user_id']]);
            $this->r['pot'] -= $this->r['stake'];
        }
        $this->removeSeat($no);
    }

    /** Vklad platí od ďalšej hry, rozohraná sa nemení. */
    public function configure(array $user, array $in): void
    {
        $this->requireOwner($user);
        $busy = array_filter(array_keys($this->seats), fn($no) => $this->playing($no));
        $this->reshape(Tables::settings($in, 'faraon'), $in, array_values($busy), true);
    }

    /** Vráti vklady rozohranej hry a zatvorí stôl. */
    public static function close(int $tableId): void
    {
        Db::tx(static function () use ($tableId): void {
            $e = new self($tableId);
            if ($e->r && $e->r['stage'] === 'play') {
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
            $e->t['is_open'] = 0;
            $e->changed = true;
            $e->save();
        });
    }
}
