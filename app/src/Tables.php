<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Zakladanie stolov, zoznam v lobby a prístup k súkromným stolom. */
final class Tables
{
    /** Hry, z ktorých si hráč vyberá. */
    public const GAMES = ['poker' => 'Poker', 'faraon' => 'Faraón', 'sedma' => 'Krížová sedma', 'blackjack' => 'Blackjack', 'obesenec' => 'Obesenec', 'kreslenie' => 'Kreslenie a hádanie', 'zolik' => 'Žolík', 'clovece' => 'Človeče, nehnevaj sa', 'futbal' => 'Slovný futbal s bombou', 'spion' => 'Kto je špión', 'mesto' => 'Meno, mesto, zviera, vec',
        'uno' => 'Posledná karta', 'prezident' => 'Prezident', 'monopoly' => 'Magnát', 'kocky' => 'Kocky', 'pexeso' => 'Pexeso', 'piskvorky' => 'Piškvorky', 'lodicky' => 'Lodičky', 'scrabble' => 'Písmenká', 'kviz' => 'Kvíz', 'tabu' => 'Zakázané slová', 'ktosom' => 'Kto som', 'klamar' => 'Klamár', 'pravdy' => 'Dve pravdy a lož', 'mafia' => 'Mafia', 'vety' => 'Doplň vetu', 'postreh' => 'Postreh'];
    /** Názov hry v 4. páde („zahrať si …“). */
    public const WHAT = ['poker' => 'poker', 'faraon' => 'faraóna', 'sedma' => 'krížovú sedmu', 'blackjack' => 'blackjack', 'obesenec' => 'obesenca', 'kreslenie' => 'kreslenie a hádanie', 'zolik' => 'žolíka', 'clovece' => 'Človeče, nehnevaj sa', 'futbal' => 'slovný futbal s bombou', 'spion' => 'hru Kto je špión', 'mesto' => 'Meno, mesto, zviera, vec',
        'uno' => 'poslednú kartu', 'prezident' => 'prezidenta', 'monopoly' => 'magnáta', 'kocky' => 'kocky', 'pexeso' => 'pexeso', 'piskvorky' => 'piškvorky', 'lodicky' => 'lodičky', 'scrabble' => 'písmenká', 'kviz' => 'kvíz', 'tabu' => 'zakázané slová', 'ktosom' => 'hru Kto som', 'klamar' => 'klamára', 'pravdy' => 'Dve pravdy a lož', 'mafia' => 'mafiu', 'vety' => 'hru Doplň vetu', 'postreh' => 'postreh'];
    /** Hry so spoločným základom RoomGame. */
    public const ROOMS = ['blackjack' => Blackjack::class, 'obesenec' => Obesenec::class, 'kreslenie' => Kreslenie::class, 'zolik' => Zolik::class, 'clovece' => Clovece::class, 'futbal' => Futbal::class, 'spion' => Spion::class, 'mesto' => Mesto::class,
        'uno' => Uno::class, 'prezident' => Prezident::class, 'monopoly' => Monopoly::class, 'kocky' => Kocky::class, 'pexeso' => Pexeso::class, 'piskvorky' => Piskvorky::class, 'lodicky' => Lodicky::class, 'scrabble' => Scrabble::class, 'kviz' => Kviz::class, 'tabu' => Tabu::class, 'ktosom' => Ktosom::class, 'klamar' => Klamar::class, 'pravdy' => Pravdy::class, 'mafia' => Mafia::class, 'vety' => Vety::class, 'postreh' => Postreh::class];
    /** Hry na základe PartyGame, v prehliadači ich vedie party.js. */
    public const PARTY = ['uno', 'prezident', 'monopoly', 'kocky', 'pexeso', 'piskvorky', 'lodicky', 'scrabble', 'kviz', 'tabu', 'ktosom', 'klamar', 'pravdy', 'mafia', 'vety', 'postreh'];
    public const BLINDS = [5, 10, 25, 50, 100, 500];
    public const ENTRIES = [0, 100, 500, 1000, 2500, 5000];
    public const LEVEL_MINUTES = [2, 3, 5, 10];
    public const TOUR_STACK = 3000;
    public const BOMB_EVERY = [0, 5, 10, 20];
    public const TURN_TIMES = [15, 20, 30, 60];
    private const IDLE_CLOSE = 1800;
    private const PER_OWNER = 20;

    /** Overí nastavenia stola zo vstupu a vráti hodnoty stĺpcov. */
    public static function settings(array $in, string $kind): array
    {
        $tour = $kind === 'sng';
        $name = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 30) {
            throw new GameError('Názov stola musí mať 3 až 30 znakov.');
        }
        $seats = $kind === 'sedma' ? Sedma::SEATS : (int)($in['seats'] ?? 0);
        $turn = (int)($in['turn'] ?? 0);
        if (!in_array($turn, self::times($kind), true) || $seats < 1 || $seats > 9) {
            throw new GameError('Skontrolujte nastavenie stola.');
        }
        $row = ['fun' => empty($in['fun']) ? 0 : 1, 'name' => $name, 'max_seats' => $seats, 'turn_time' => $turn, 'is_private' => empty($in['private']) ? 0 : 1];
        if ($kind === 'faraon') {
            $stake = (int)($in['stake'] ?? -1);
            if (!in_array($stake, Faraon::STAKES, true) || $seats < 2 || $seats > Faraon::MAX_SEATS) {
                throw new GameError('Skontrolujte vklad a počet miest.');
            }
            return $row + ['entry' => $stake, 'red_seven' => empty($in['red']) ? 0 : 1, 'green_jack' => empty($in['green']) ? 0 : 1, 'auto_bots' => empty($in['bots']) ? 0 : 1];
        }
        if ($kind === 'sedma') {
            $stake = (int)($in['stake'] ?? -1);
            $goal = (int)($in['goal'] ?? 0);
            if (!in_array($stake, Sedma::STAKES, true) || !in_array($goal, Sedma::GOALS, true)) {
                throw new GameError('Skontrolujte vklad a dĺžku hry.');
            }
            return ['max_seats' => Sedma::SEATS, 'entry' => $stake, 'goal' => $goal, 'auto_bots' => empty($in['bots']) ? 0 : 1] + $row;
        }
        if (isset(self::ROOMS[$kind])) {
            return (self::ROOMS[$kind])::settings($in, $row);
        }
        if ($seats < 2) {
            throw new GameError('Skontrolujte nastavenie stola.');
        }
        if ($tour) {
            $row['level_minutes'] = (int)($in['level'] ?? 0);
            if (!in_array($row['level_minutes'], self::LEVEL_MINUTES, true)) {
                throw new GameError('Skontrolujte dĺžku úrovne.');
            }
            return $row;
        }
        $sb = (int)($in['blind'] ?? 0);
        if (!in_array($sb, self::BLINDS, true)) {
            throw new GameError('Skontrolujte výšku blindov.');
        }
        $bomb = (int)($in['bomb'] ?? 10);
        if (!in_array($bomb, self::BOMB_EVERY, true)) {
            throw new GameError('Skontrolujte, ako často má byť bomb pot.');
        }
        $row += ['bomb_every' => $bomb, 'seven_deuce' => empty($in['seven']) ? 0 : 1, 'run_twice' => empty($in['twice']) ? 0 : 1];
        return $row + ['auto_bots' => empty($in['bots']) ? 0 : 1, 'small_blind' => $sb, 'big_blind' => $sb * 2, 'min_buyin' => $sb * 40, 'max_buyin' => $sb * 400];
    }

    /** Časy na ťah, z ktorých sa pri hre vyberá. */
    private static function times(string $game): array
    {
        $room = self::ROOMS[$game] ?? null;
        return $room && defined("$room::TIMES") ? $room::TIMES : self::TURN_TIMES;
    }

    /** Polia formulára pre nový stôl ($t = null) aj pre nastavenia existujúceho. */
    public static function fields(?array $t, string $name = '', string $game = 'poker'): void
    {
        $tour = $t && $t['kind'] === 'sng';
        $faraon = $game === 'faraon';
        $sedma = $game === 'sedma';
        $poker = $game === 'poker';
        $room = self::ROOMS[$game] ?? null;
        $select = static function (string $id, string $label, array $options, int $value, string $cols): void {
            echo "<div class=\"$cols\"><label class=\"form-label\" for=\"f-$id\">$label</label><select class=\"form-select\" id=\"f-$id\" name=\"$id\">";
            foreach ($options as $v => $text) {
                echo "<option value=\"$v\"" . ($v === $value ? ' selected' : '') . '>' . e($text) . '</option>';
            }
            echo '</select></div>';
        };
        $map = static fn(array $values, callable $text) => array_combine($values, array_map($text, $values));
        echo '<label class="form-label" for="f-name">Názov stola</label><input class="form-control" id="f-name" name="name" required minlength="3" maxlength="30" value="' . e($t['name'] ?? $name) . '">';
        if ($poker && !$tour) {
            echo '<div class="row g-3" data-only="cash">';
            $select('blind', 'Blindy', $map(self::BLINDS, static fn($b) => chips($b) . ' / ' . chips($b * 2) . ', vklad od ' . chips($b * 40)), $t['small_blind'] ?? 10, 'col-12');
            echo '</div>';
        }
        if ($poker && (!$t || $tour)) {
            echo '<div class="row g-3" data-only="sng">';
            if (!$t) {
                $select('entry', 'Vstup do turnaja', $map(self::ENTRIES, static fn($x) => $x ? chips($x) . ' žetónov' : 'zadarmo'), 500, 'col-6');
            }
            $select('level', 'Blindy rastú každé', $map(self::LEVEL_MINUTES, static fn($m) => $m . ' min'), $t['level_minutes'] ?? 5, $t ? 'col-12' : 'col-6');
            echo '</div>';
        }
        if (!$poker) {
            echo '<div class="row g-3">';
            $select('stake', $game === 'blackjack' ? 'Najnižšia stávka, najvyššia je jej dvadsaťnásobok' : 'Vklad každého hráča na celú hru', $map($room ? $room::STAKES : Faraon::STAKES, static fn($x) => $x ? chips($x) . ' žetónov' : 'bez žetónov, len tak'), $t['entry'] ?? (in_array($game, ['obesenec', 'kreslenie'], true) || (in_array($game, self::PARTY, true) && defined("$room::BOTLESS")) || ($room && $room::STAKES === [0]) ? 0 : 100), 'col-12');
            echo '</div>';
        }
        if ($room && defined("$room::MODES")) {
            echo '<div class="row g-3">';
            $select('goal', 'Dĺžka hry', $map($room::GOALS, static fn($n) => "$n " . ($n < 5 ? 'slová' : 'slov')), $t['goal'] ?? $room::GOALS[1], 'col-6');
            $select('mode', 'Slová', $room::MODES, $t['mode'] ?? 0, 'col-6');
            echo '</div>';
        }
        echo '<div class="row g-3">';
        // Novšie hry majú svoje voľby v konštante FORM: stĺpec => popis, možnosti, predvolená hodnota.
        foreach ($room && defined("$room::FORM") ? $room::FORM : [] as $id => [$label, $options, $default]) {
            $select($id, $label, $options, $t[$id] ?? $default, 'col-12');
        }
        if ($sedma) {
            $select('goal', 'Hrá sa do', $map(Sedma::GOALS, static fn($n) => $n === 1 ? 'jedného rozdania' : "$n bodov hry"), $t['goal'] ?? 3, 'col-6');
        } else {
            $select('seats', 'Miest', $map(range($room ? $room::MIN_SEATS : 2, $room ? $room::MAX_SEATS : ($faraon ? Faraon::MAX_SEATS : 9)), 'strval'), $t['max_seats'] ?? ($room && defined("$room::SEATS") ? $room::SEATS : ($faraon || $room ? 4 : 6)), 'col-6');
        }
        $select('turn', $room && defined("$room::TIME_LABEL") ? $room::TIME_LABEL : 'Čas na ťah', $map(self::times($game), static fn($s) => $s < 180 ? "$s s" : intdiv($s, 60) . ' min'), $t['turn_time'] ?? ($room && defined("$room::TIME") ? $room::TIME : 30), 'col-6');
        echo '</div>';
        $switch = static function (string $id, string $column, string $label) use ($t, $poker): void {
            echo '<div class="form-check form-switch mt-4"' . ($poker ? ' data-only="cash"' : '') . "><input class=\"form-check-input\" type=\"checkbox\" role=\"switch\" id=\"f-$id\" name=\"$id\"" . (!$t || $t[$column] ? ' checked' : '') . ">
                <label class=\"form-check-label\" for=\"f-$id\">$label</label></div>";
        };
        if ($faraon) {
            $switch('green', 'green_jack', 'Na zeleného dolníka môže ísť iba dolník alebo zelená karta. Keď je to vypnuté, ide naň hocičo');
            $switch('red', 'red_seven', 'Červená sedma vráti do hry toho, kto už nemá karty');
            $switch('bots', 'auto_bots', 'Dopĺňať botov, aby bolo obsadených aspoň 60 % miest');
        } elseif ($sedma) {
            $switch('bots', 'auto_bots', 'Chýbajúcich hráčov nahradiť botmi. Keď je to vypnuté, hra počká na štyroch ľudí');
        } elseif ($room && !defined("$room::BOTLESS")) {
            $switch('bots', 'auto_bots', 'Dopĺňať botov, aby bolo obsadených aspoň 60 % miest');
        } elseif ($poker && !$tour) {
            echo '<div class="row g-3" data-only="cash">';
            $select('bomb', 'Bomb pot, všetci vložia a ide sa rovno na flop', $map(self::BOMB_EVERY, static fn($n) => $n ? "každú $n. hru" : 'vypnutý'), $t['bomb_every'] ?? 10, 'col-12');
            echo '</div>';
            $switch('seven', 'seven_deuce', 'Kto vyhrá so 7-2, dostane od každého bonus vo výške veľkého blindu');
            $switch('twice', 'run_twice', 'Veľké banky pri all-ine dohrať dvakrát');
            $switch('bots', 'auto_bots', 'Dopĺňať botov, aby bolo obsadených aspoň 60 % miest');
        }
        echo '<div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" role="switch" id="f-fun" name="fun"' . (!$t || $t['fun'] ? ' checked' : '') . '>
            <label class="form-check-label" for="f-fun">Žarty: tresty pre porazených, fľaky, opitý stôl, krupiérove poznámky, sliepka a pohreb</label></div>';
        echo '<div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" role="switch" id="f-private" name="private"' . ($t && $t['is_private'] ? ' checked' : '') . '>
            <label class="form-check-label" for="f-private">Súkromný stôl, príde iba ten, komu pošlem odkaz</label></div>
            <div id="f-pass-box"' . (!$t || !$t['is_private'] ? ' hidden' : '') . '><label class="form-label" for="f-pass">' . ($t && $t['pass_hash'] !== '' ? 'Nové heslo stola (prázdne ponechá súčasné)' : 'Heslo stola (nepovinné)') . '</label>
            <input class="form-control" id="f-pass" name="password" maxlength="40" autocomplete="off">';
        if ($t && $t['pass_hash'] !== '') {
            echo '<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="f-nopass" name="nopass"><label class="form-check-label" for="f-nopass">Zrušiť heslo</label></div>';
        }
        echo '</div>';
    }

    public static function hashPassword(string $password): string
    {
        if (strlen($password) > 72) {
            throw new GameError('Heslo stola je príliš dlhé.');
        }
        return $password === '' ? '' : password_hash($password, PASSWORD_DEFAULT);
    }

    public static function create(array $user, array $in): string
    {
        $kind = is_string($in['kind'] ?? null) && ($in['kind'] === 'sng' || ($in['kind'] !== 'poker' && isset(self::GAMES[$in['kind']]))) ? $in['kind'] : 'cash';
        $tour = $kind === 'sng';
        $row = self::settings($in, $kind);
        if (self::gameOf($kind) !== 'poker') {
            $row += ['kind' => $kind, 'small_blind' => 0, 'big_blind' => 0, 'min_buyin' => 0, 'max_buyin' => 0];
        }
        if ($tour) {
            $entry = (int)($in['entry'] ?? -1);
            if (!in_array($entry, self::ENTRIES, true)) {
                throw new GameError('Skontrolujte vstup do turnaja.');
            }
            $row += [
                'kind' => 'sng', 'entry' => $entry, 'min_buyin' => $entry, 'max_buyin' => $entry, 'start_stack' => self::TOUR_STACK,
                'small_blind' => Engine::LEVELS[0], 'big_blind' => 2 * Engine::LEVELS[0],
            ];
        }
        if ((int)Db::value('SELECT COUNT(*) FROM poker_game_tables WHERE owner_id=? AND is_open=1 AND finished_at=0', [$user['id']]) >= self::PER_OWNER) {
            throw new GameError('Môžete mať najviac ' . self::PER_OWNER . ' otvorených stolov. Niektorý najprv zatvorte.');
        }
        Security::throttle('create|' . $user['id'], 20, 3600);
        $code = Auth::randomCode(10);
        $id = Db::insert('tables', $row + [
            'code' => $code, 'owner_id' => $user['id'],
            'pass_hash' => $row['is_private'] ? self::hashPassword((string)($in['password'] ?? '')) : '',
            'created_at' => time(), 'active_at' => time(),
        ]);
        if ($row['is_private']) {
            self::addMember($id, $user['id']);
        }
        return $code;
    }

    /** Zapamätá si, ktorú hru si hráč vybral naposledy. */
    public static function remember(array $user, string $game): string
    {
        if ($user['game'] !== $game) {
            Db::run('UPDATE poker_game_users SET game=? WHERE id=?', [$game, $user['id']]);
        }
        return $game;
    }

    /** @return array<string,array{tables:int,people:int}> koľko sa hrá v ktorej hre, bez súkromných stolov */
    public static function busy(): array
    {
        $out = array_map(static fn() => ['tables' => 0, 'people' => 0], self::GAMES);
        foreach (Db::all("SELECT IF(t.kind IN ('cash','sng'),'poker',t.kind) AS game, COUNT(DISTINCT t.id) AS tables, COUNT(u.id) AS people
             FROM poker_game_tables t LEFT JOIN poker_game_seats s ON s.table_id=t.id AND s.last_seen_at>? LEFT JOIN poker_game_users u ON u.id=s.user_id AND u.is_bot=0
             WHERE t.is_open=1 AND t.finished_at=0 AND t.is_private=0 GROUP BY 1", [time() - 60]) as $r) {
            $out[$r['game']] = ['tables' => $r['tables'], 'people' => $r['people']];
        }
        return $out;
    }

    /** Hra, do ktorej druh stola patrí. */
    public static function gameOf(string $kind): string
    {
        return isset(self::GAMES[$kind]) ? $kind : 'poker';
    }

    /** Trieda, ktorá pri stole vedie hru. */
    public static function engine(array $t): string
    {
        return (['faraon' => Faraon::class, 'sedma' => Sedma::class] + self::ROOMS)[$t['kind']] ?? Engine::class;
    }

    public static function byCode(string $code): array
    {
        $t = preg_match('/^[A-Z0-9]{10}$/', $code)
            ? Db::one('SELECT * FROM poker_game_tables WHERE code=? AND is_open=1', [$code]) : null;
        return $t ?? throw new GameError('Tento stôl neexistuje alebo je už zatvorený.');
    }

    public static function needsPassword(array $t, array $user): bool
    {
        return $t['pass_hash'] !== '' && $t['owner_id'] !== $user['id'] && !self::isMember($t['id'], $user['id']);
    }

    /** Kód pozvánky je sám osebe náhodný a neuhádnuteľný, heslo je druhá vrstva. */
    public static function enter(array $t, array $user, string $password): void
    {
        Security::throttle("table-pass|{$t['id']}|{$user['id']}", 8, 900);
        if (!password_verify($password, $t['pass_hash'])) {
            throw new GameError('Heslo stola nesedí.');
        }
        self::addMember($t['id'], $user['id']);
    }

    public static function addMember(int $tableId, int $userId): void
    {
        Db::run('INSERT IGNORE INTO poker_game_members (table_id, user_id, joined_at) VALUES (?,?,?)', [$tableId, $userId, time()]);
    }

    private static function isMember(int $tableId, int $userId): bool
    {
        return (bool)Db::value('SELECT 1 FROM poker_game_members WHERE table_id=? AND user_id=?', [$tableId, $userId]);
    }

    /** @param string $game kľúč z GAMES */
    public static function lobby(array $user, string $game): array
    {
        self::sweep();
        $rows = Db::all(
            'SELECT t.id, t.code, t.name, t.is_private, t.max_seats, t.small_blind, t.big_blind, t.min_buyin, t.max_buyin, t.kind, t.entry, t.started_at,
                    t.owner_id, u.username AS owner
             FROM poker_game_tables t JOIN poker_game_users u ON u.id=t.owner_id
             WHERE t.is_open=1 AND t.finished_at=0 AND IF(t.kind IN (\'cash\',\'sng\'),\'poker\',t.kind)=? AND (t.is_private=0 OR t.owner_id=?
                OR EXISTS (SELECT 1 FROM poker_game_members m WHERE m.table_id=t.id AND m.user_id=?))
             ORDER BY EXISTS (SELECT 1 FROM poker_game_seats s WHERE s.table_id=t.id) DESC, t.owner_id=? DESC, t.active_at DESC LIMIT 60',
            [$game, $user['id'], $user['id'], $user['id']]
        );
        $seats = [];
        if ($rows) {
            $marks = implode(',', array_fill(0, count($rows), '?'));
            foreach (Db::all(
                "SELECT s.table_id, s.seat_no, s.user_id, u.username, u.avatar FROM poker_game_seats s
                 JOIN poker_game_users u ON u.id=s.user_id WHERE s.table_id IN ($marks)", array_column($rows, 'id')) as $s) {
                $seats[$s['table_id']][] = $s;
            }
        }
        return array_map(static fn($t) => [
            'code' => $t['code'], 'name' => $t['name'], 'private' => (bool)$t['is_private'], 'seats' => $t['max_seats'],
            'sb' => $t['small_blind'], 'bb' => $t['big_blind'], 'min' => $t['min_buyin'], 'max' => $t['max_buyin'],
            'owner' => $t['owner'], 'game' => $game, 'tour' => $t['kind'] === 'sng', 'entry' => $t['entry'], 'running' => $t['started_at'] > 0,
            'mine' => in_array($user['id'], array_column($seats[$t['id']] ?? [], 'user_id'), true),
            'players' => array_map(static fn($s) => ['no' => $s['seat_no'], 'name' => $s['username'], 'avatar' => $s['avatar']], $seats[$t['id']] ?? []),
        ], $rows);
    }

    /** Opustené hry sa zrušia a žetóny sa vrátia hráčom. Súkromný stôl a turnaj sa pritom zatvoria, verejný stôl ostáva voľný pre ďalších. */
    private static function sweep(): void
    {
        $now = time();
        $stale = Db::all(
            'SELECT t.id, t.kind, t.is_private FROM poker_game_tables t WHERE t.is_open=1 AND t.active_at<?
             AND (t.is_private=1 OR t.kind=\'sng\' OR EXISTS (SELECT 1 FROM poker_game_seats x WHERE x.table_id=t.id))
             AND NOT EXISTS (SELECT 1 FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id
                             WHERE s.table_id=t.id AND u.is_bot=0 AND s.last_seen_at>=?) LIMIT 3',
            [$now - self::IDLE_CLOSE, $now - 300]
        );
        foreach ($stale as $t) {
            try {
                self::engine($t)::close($t['id'], !$t['is_private'] && $t['kind'] !== 'sng');
                Live::changed($t['id']);
            } catch (GameError) {
                // Medzitým ho zatvoril niekto iný.
            }
        }
        $late = Db::all('SELECT id, kind FROM poker_game_tables WHERE is_open=1 AND due_at>0 AND due_at<? LIMIT 3', [($now - 60) * 1000]);
        foreach ($late as $t) {
            try {
                self::engine($t)::run($t['id']);
                Live::changed($t['id']);
            } catch (GameError) {
            }
        }
    }
}
