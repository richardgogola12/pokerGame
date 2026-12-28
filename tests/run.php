<?php
/**
 * Testy pravidiel. Spúšťajú sa z príkazového riadka: php tests/run.php
 * Potrebujú testovaciu databázu v app/config.php, nespúšťajte ich nad ostrou databázou.
 */
declare(strict_types=1);
PHP_SAPI === 'cli' or exit;
require __DIR__ . '/../app/bootstrap.php';

$fail = 0;
function ok(bool $cond, string $what): void
{
    global $fail;
    echo ($cond ? '  ok  ' : ' ZLE  ') . $what . "\n";
    $fail += $cond ? 0 : 1;
}

/** Nastaví presný stav stola, aby sa dali overiť konkrétne situácie. */
function setup(array $stacks, int $sb = 10): array
{
    static $n = 0;
    $n++;
    $users = [];
    foreach ($stacks as $i => $stack) {
        $users[$i] = Db::insert('users', ['username' => "t$n-$i-" . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 1000000, 'created_at' => time()]);
    }
    $id = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Test', 'owner_id' => $users[0], 'max_seats' => 9,
        'small_blind' => $sb, 'big_blind' => 2 * $sb, 'seven_deuce' => 0, 'bomb_every' => 0, 'run_twice' => 0, 'min_buyin' => 1, 'max_buyin' => 1000000, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Db::tx(function () use ($id, $users, $stacks): void {
        foreach ($stacks as $i => $stack) {
            Wallet::take($users[$i], $stack, 'buyin', $id);
            Db::insert('seats', ['table_id' => $id, 'seat_no' => $i + 1, 'user_id' => $users[$i], 'stack' => $stack, 'last_seen_at' => time(), 'joined_at' => time()]);
        }
    });
    return [$id, $users];
}
function act(int $table, string $action, int $amount = 0): void
{
    Engine::run($table, function (Engine $e) use ($action, $amount): void {
        $no = $e->h['turn_seat'];
        $e->act($e->seats[$no]['user_id'], $action, $amount, $e->h['id'], $e->h['seq']);
    });
}
function expire(int $table): void
{
    Db::run('UPDATE poker_game_hands h JOIN poker_game_tables t ON t.hand_id=h.id SET h.act_at=1 WHERE t.id=?', [$table]);
}
function rig(int $table, array $holes, string $board): void
{
    Engine::run($table, function (Engine $e) use ($holes, $board): void {
        foreach ($holes as $no => $c) {
            $e->hp[$no]['hole_enc'] = Security::encrypt($c, "hole|{$e->h['id']}|$no");
        }
        $b = str_split($board, 2);
        $e->h['deck_enc'] = Security::encrypt("2c$b[0]$b[1]$b[2]2c$b[3]2c$b[4]", "deck|{$e->h['id']}");
    });
}
function rejected(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (GameError) {
        return true;
    }
}
function peek(int $table): Engine
{
    return Engine::run($table, fn(Engine $e) => $e);
}

echo "Vyhodnotenie kombinácií\n";
if (in_array('--full', $argv, true)) {
    $count = array_fill(0, 9, 0);
    for ($a = 0; $a < 48; $a++) for ($b = $a + 1; $b < 49; $b++) for ($c = $b + 1; $c < 50; $c++)
        for ($d = $c + 1; $d < 51; $d++) for ($f = $d + 1; $f < 52; $f++) $count[Cards::score([$a, $b, $c, $d, $f]) >> 20]++;
    ok($count === [1302540, 1098240, 123552, 54912, 10200, 5108, 3744, 624, 40], 'počty všetkých 2 598 960 kombinácií sedia');
}
$same = true;
for ($i = 0; $i < 3000; $i++) {
    $c = array_slice(Cards::shuffled(), 0, 7);
    $best = 0;
    for ($x = 0; $x < 6; $x++) for ($y = $x + 1; $y < 7; $y++) {
        $five = $c;
        unset($five[$x], $five[$y]);
        $best = max($best, Cards::score(array_values($five)));
    }
    $same = $same && $best === Cards::score($c) && count(Cards::best($c)) === 5 && Cards::score(Cards::best($c)) === $best;
}
ok($same, 'sedem kariet dá rovnaký výsledok ako najlepšia pätica (3000 náhodných)');
$s = fn(string $x) => Cards::score(Cards::parse($x));
ok($s('AsKsQsJsTs') > $s('9s8s7s6s5s') && Cards::name($s('AsKsQsJsTs')) === 'Kráľovská postupka', 'kráľovská postupka');
ok($s('Ah2d3c4s5h') < $s('2d3c4s5h6h') && Cards::name($s('Ah2d3c4s5h')) === 'Postupka do 5', 'eso ako jednotka');
ok($s('AhAdKcQs9h') > $s('AhAdKcJsTh') && $s('AhAdKcQs9h') === $s('AsAcKhQd9c'), 'vedľajšie karty a remíza');

echo "Priebeh hry\n";
[$t] = setup([1000, 1000]);
$e = peek($t);
ok($e->h['dealer_seat'] === $e->h['sb_seat'] && $e->h['turn_seat'] === $e->h['sb_seat'], 'vo dvojici je díler malý blind a začína');
act($t, 'call');
$e = peek($t);
ok($e->h['stage'] === 'preflop' && $e->h['turn_seat'] === $e->h['bb_seat'], 'veľký blind má právo ťahu');
act($t, 'check');
$e = peek($t);
ok($e->h['stage'] === 'flop' && strlen($e->h['board']) === 6 && $e->h['turn_seat'] === $e->h['bb_seat'], 'po flope začína hráč za dílerom');
ok(rejected(fn() => act($t, 'raise', 5)), 'stávka pod minimum sa odmietne');
ok(rejected(fn() => act($t, 'raise', 99999)), 'stávka nad stack sa odmietne');
ok(rejected(fn() => act($t, 'raise', -50)), 'záporná stávka sa odmietne');
ok(rejected(fn() => act($t, 'call')), 'dorovnať bez stávky sa nedá');
$e = peek($t);
$other = $e->seats[$e->h['sb_seat']]['user_id'];
ok(rejected(fn() => Engine::run($t, fn($g) => $g->act($other, 'check', 0, $e->h['id'], $e->h['seq']))), 'ťah mimo poradia sa odmietne');
$who = $e->seats[$e->h['turn_seat']]['user_id'];
ok(rejected(fn() => Engine::run($t, fn($g) => $g->act($who, 'check', 0, $e->h['id'], $e->h['seq'] - 1))), 'zopakovaná stará požiadavka sa odmietne');
act($t, 'raise', 100);
act($t, 'fold');
$e = peek($t);
ok($e->h['stage'] === 'done' && $e->h['pot'] === 40, 'po zložení sa nedorovnaná stávka vráti');
ok($e->seats[1]['stack'] + $e->seats[2]['stack'] === 2000, 'žetóny sedia');

echo "Vedľajšie banky\n";
[$t] = setup([100, 300, 1000]);
rig($t, [1 => 'AsAh', 2 => 'KsKh', 3 => 'QsQh'], '2h7d9c3sJd');
act($t, 'raise', 100 === peek($t)->legal(peek($t)->h['turn_seat'])['max'] ? 100 : peek($t)->legal(peek($t)->h['turn_seat'])['max']);
for ($i = 0; $i < 6 && peek($t)->h['turn_seat'] !== null; $i++) {
    $l = peek($t)->legal(peek($t)->h['turn_seat']);
    act($t, $l['raise'] ? 'raise' : 'call', $l['raise'] ? $l['max'] : 0);
}
for ($i = 0; $i < 6 && peek($t)->h['stage'] !== 'done'; $i++) {
    expire($t);
}
$e = peek($t);
$r = json_decode($e->h['result'], true);
ok(count($r['pots']) === 2 && $r['pots'][0]['amount'] === 297 && $r['pots'][1]['amount'] === 400, 'hlavný bank 300 mínus 1 %, vedľajší 400');
ok([$e->seats[1]['stack'], $e->seats[2]['stack'], $e->seats[3]['stack']] === [297, 400, 700], 'esá berú hlavný bez percenta na jackpot, králi vedľajší, zvyšok sa vracia');

[$t] = setup([500, 500, 500]);
rig($t, [1 => 'AsKh', 2 => 'AdKc', 3 => '2s3h'], 'QhJdTc4s4d');
while (peek($t)->h['stage'] !== 'done') {
    $e = peek($t);
    $l = $e->legal($e->h['turn_seat']);
    act($t, $e->h['turn_seat'] === 3 && $e->h['stage'] === 'flop' ? 'fold' : ($l['check'] ? 'check' : 'call'));
}
$e = peek($t);
ok($e->hp[1]['won'] === 30 && $e->hp[2]['won'] === 30, 'remíza rozdelí bank');

echo "Neúplné navýšenie\n";
[$t] = setup([1000, 1000, 150]);
$e = peek($t);
// Hráč 1 = SB? Poradie závisí od dílera, preto sa hrá podľa miest.
$log = [];
while (true) {
    $e = peek($t);
    $no = $e->h['turn_seat'];
    $l = $e->legal($no);
    if ($no !== 3 && $e->h['current_bet'] < 100) {
        act($t, 'raise', 100);
    } elseif ($no === 3 && $e->h['current_bet'] === 100) {
        act($t, 'raise', 150);
        $log[] = 'short';
    } elseif ($log) {
        if ($e->hp[$no]['acted']) {
            ok(!$l['raise'] && $l['call'] === 50, 'po all-in pod minimum sa už nedá znova navyšovať, iba dorovnať');
            break;
        }
        act($t, 'call');
    } else {
        act($t, 'call');
    }
}

echo "Odchody a časový limit\n";
[$t, $u] = setup([1000, 1000, 1000]);
$e = peek($t);
$no = $e->h['turn_seat'];
expire($t);
$e = peek($t);
ok($e->hp[$no]['folded'] === 1 && $e->h['turn_seat'] !== $no, 'po vypršaní času sa karty zložia');
$bbUser = $e->seats[$e->h['bb_seat']]['user_id'];
$before = (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$bbUser]);
ok(Engine::run($t, fn($g) => $g->leave($bbUser)) === false, 'odchod počas hry počká na jej koniec');
act($t, 'call');
expire($t);
peek($t);
ok((int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$bbUser]) === $before + 980, 'odchádzajúci dostane späť zvyšok žetónov');

echo "Náhodná hra a zachovanie žetónov\n";
mt_srand(7);
Db::run('UPDATE poker_game_jackpot SET amount=1000000'); // aby ho výhra neznížila pod začiatočnú výšku
$rewards = static fn(string $ids) => (int)Db::value("SELECT COALESCE(SUM(amount),0) FROM poker_game_transactions WHERE kind='level' AND user_id IN ($ids)");
$hands = 0;
$bad = 0;
$start = microtime(true);
for ($g = 0; $g < 12; $g++) {
    $n = mt_rand(2, 9);
    $stacks = [];
    for ($i = 0; $i < $n; $i++) {
        $stacks[] = mt_rand(5, 900);
    }
    [$t, $users] = setup($stacks);
    Db::update('tables', $t, ['seven_deuce' => 1, 'bomb_every' => 5, 'run_twice' => 1]);
    $before = Jackpot::amount();
    $marks = implode(',', $users);
    // Do jackpotu pribudne presne to, čo pri stole ubudlo. Výhra z neho sa z oboch strán vyruší.
    $total = fn() => Jackpot::amount() - $before - $rewards($marks) + (int)Db::value("SELECT SUM(chips) FROM poker_game_users WHERE id IN ($marks)")
        + (int)Db::value('SELECT COALESCE(SUM(stack+pending),0) FROM poker_game_seats WHERE table_id=?', [$t])
        + (int)Db::value("SELECT COALESCE(SUM(IF(h.stage='done',0,h.pot)),0) FROM poker_game_hands h JOIN poker_game_tables t ON t.hand_id=h.id WHERE t.id=?", [$t]);
    $expect = $total();
    for ($i = 0; $i < 220; $i++) {
        $e = peek($t);
        if (!$e->h) {
            break;
        }
        if ($e->h['stage'] === 'done' || $e->h['turn_seat'] === null) {
            $hands += $e->h['stage'] === 'done' ? 1 : 0;
            expire($t);
            continue;
        }
        $no = $e->h['turn_seat'];
        $l = $e->legal($no);
        $x = mt_rand(1, 100);
        if ($x <= 4) {
            $uid = $users[array_rand($users)];
            if ($e->seatOf($uid) !== null) {
                Engine::run($t, fn($g) => $g->leave($uid));
            }
        } elseif ($x <= 30 && $l['raise']) {
            act($t, 'raise', mt_rand(1, 4) === 1 ? $l['max'] : mt_rand($l['min'], $l['max']));
        } elseif ($x <= 45 && !$l['check']) {
            act($t, 'fold');
        } else {
            act($t, $l['check'] ? 'check' : 'call');
        }
        if ($total() !== $expect) {
            $bad++;
        }
    }
    Engine::close($t);
    if ((int)Db::value("SELECT SUM(chips) FROM poker_game_users WHERE id IN ($marks)") + Jackpot::amount() - $before - $rewards($marks) !== $expect) {
        $bad++;
    }
}
ok($bad === 0, "žiadny žetón nepribudol ani sa nestratil ($hands hier, " . round(microtime(true) - $start, 1) . ' s)');

echo "Turnaj\n";
function tour(int $n, int $entry, int $seats = 9): array
{
    [$t, $u] = setup(array_fill(0, $n, 1));
    Db::run('DELETE FROM poker_game_seats WHERE table_id=?', [$t]);
    Db::update('tables', $t, ['kind' => 'sng', 'entry' => $entry, 'min_buyin' => $entry, 'max_buyin' => $entry, 'start_stack' => 3000, 'level_minutes' => 5, 'max_seats' => $seats, 'small_blind' => 10, 'big_blind' => 20]);
    foreach ($u as $i => $id) {
        Engine::run($t, fn($g) => $g->sit($id, $i + 1, $entry));
    }
    return [$t, $u, Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[0]])];
}
$wallets = fn(array $u) => (int)Db::value('SELECT SUM(chips) FROM poker_game_users WHERE id IN (' . implode(',', $u) . ')') - $rewards(implode(',', $u));
[$t, $u, $owner] = tour(4, 500);
$e = peek($t);
ok(!$e->h && $e->seats[1]['stack'] === 0, 'pred začiatkom sa nerozdáva');
$w = $wallets($u);
Engine::run($t, fn($g) => $g->leave($u[3]));
ok($wallets($u) === $w + 500, 'odhlásenie pred začiatkom vráti vstup');
Engine::run($t, fn($g) => $g->sit($u[3], 4, 500));
ok(rejected(fn() => Engine::run($t, fn($g) => $g->start(['id' => $u[1], 'role' => 'player']))), 'začať môže iba zakladateľ');
$w = $wallets($u);
Engine::run($t, fn($g) => $g->start($owner));
$e = peek($t);
ok($e->h && array_sum(array_column($e->seats, 'stack')) + $e->h['pot'] === 12000, 'všetci začínajú s 3 000');
ok(rejected(fn() => Engine::run($t, fn($g) => $g->topUp($u[0], 100))), 'dokúpiť sa nedá');
Db::run('UPDATE poker_game_tables SET started_at=started_at-660 WHERE id=?', [$t]);
$left = false;
$sum = true;
for ($i = 0; $i < 4000 && !peek($t)->t['finished_at']; $i++) {
    $e = peek($t);
    if ($e->h['stage'] === 'done' || $e->h['turn_seat'] === null) {
        expire($t);
        continue;
    }
    if (!$left && $e->h['hand_no'] === 3) {
        ok($e->t['big_blind'] === 50, 'blindy po dvoch úrovniach narástli na 25/50');
        Engine::run($t, fn($g) => $g->leave($u[2]));
        $left = true;
        continue;
    }
    $l = $e->legal($e->h['turn_seat']);
    act($t, $left && $l['raise'] && mt_rand(1, 3) === 1 ? 'raise' : ($l['check'] ? 'check' : 'call'), $l['max']);
}
$res = Db::all('SELECT user_id, place, prize FROM poker_game_results WHERE table_id=? ORDER BY place', [$t]);
ok(array_column($res, 'place') === [1, 2, 3, 4] && array_column($res, 'prize') === [1300, 700, 0, 0], 'poradie 1 až 4 a výhry 65/35');
ok($wallets($u) === $w + 2000, 'na účty sa vrátil presne bank turnaja, nie turnajové žetóny');
Engine::run($t, fn($g) => $g->again($owner));
ok(peek($t)->t['started_at'] === 0 && peek($t)->t['big_blind'] === 20, 'nové kolo pri tom istom stole');
[$t, $u] = tour(3, 1000, 3);
$w = $wallets($u);
ok(peek($t)->t['started_at'] > 0, 'plný stôl začne sám');
Engine::close($t);
ok($wallets($u) === $w + 3000, 'zrušený turnaj vráti vstupy');
[$t, $u, $owner] = tour(3, 0);
Engine::run($t, fn($g) => $g->start($owner));
if (peek($t)->h['turn_seat'] === 2) {
    act($t, 'call'); // ťah dostal ešte ako prítomný
}
Db::run('UPDATE poker_game_seats SET last_seen_at=1 WHERE table_id=? AND user_id=?', [$t, $u[1]]);
for ($i = 0; $i < 60; $i++) {
    $e = peek($t);
    if ($e->h['turn_seat'] === 2) {
        break;
    }
    $e->h['turn_seat'] === null || $e->h['stage'] === 'done' ? expire($t) : act($t, $e->legal($e->h['turn_seat'])['check'] ? 'check' : 'call');
}
ok($e->h['turn_seat'] === 2 && $e->h['act_at'] - microtime(true) * 1000 < 1500, 'na odpojeného sa v turnaji nečaká');
Engine::close($t);

echo "Nastavenia stola\n";
[$t, $u] = setup([1000, 1000, 1000]);
$cfg = ['name' => 'Premenovaný', 'blind' => 50, 'seats' => 4, 'turn' => 60, 'private' => true, 'password' => 'mrkva'];
$own = ['id' => $u[0], 'role' => 'player'];
ok(rejected(fn() => Engine::run($t, fn($g) => $g->configure(['id' => $u[1], 'role' => 'player'], $cfg))), 'cudzí hráč ich nezmení');
Engine::run($t, fn($g) => $g->configure($own, $cfg));
$e = peek($t);
ok($e->t['name'] === 'Premenovaný' && $e->h['big_blind'] === 20 && $e->t['big_blind'] === 100, 'rozohraná hra ostáva s pôvodnými blindmi');
ok(!Tables::needsPassword($e->t, ['id' => $u[1]]), 'sediaci hráč nové heslo nepotrebuje');
ok(rejected(fn() => Engine::run($t, fn($g) => $g->configure($own, ['seats' => 2] + $cfg))), 'obsadené miesto sa nedá zrušiť');
Engine::close($t);

echo "Boti\n";
ok(array_map([Engine::class, 'botTarget'], range(2, 9)) === [2, 2, 3, 3, 4, 5, 5, 6], '60 % miest zaokrúhlených nahor');
$bots = static fn(Engine $g) => count(array_filter($g->seats, static fn($s) => (bool)$s['is_bot']));
$on = static fn(int $t, int $seats) => Db::run('UPDATE poker_game_tables SET auto_bots=1, max_seats=?, min_buyin=100 WHERE id=?', [$seats, $t]);
$done = static function (int $t): void {
    for ($i = 0; $i < 60 && ($e = peek($t)) && $e->h && $e->h['stage'] !== 'done'; $i++) {
        expire($t);
    }
    expire($t);
};
[$t, $u] = setup([1000]);
$on($t, 6);
$e = peek($t);
ok(count($e->seats) === 4 && $bots($e) === 3 && $e->h !== null, 'k jednému hráčovi zo šiestich miest prisadnú traja boti a hrá sa');
[, $v] = setup([500]);
$free = current(array_diff(range(1, 6), array_keys($e->seats)));
Engine::run($t, fn($g) => $g->sit($v[0], $free, 500));
Db::run('UPDATE poker_game_seats SET last_seen_at=? WHERE table_id=?', [time(), $t]);
$done($t);
$e = peek($t);
ok(count($e->seats) === 4 && $bots($e) === 2, 'po príchode druhého hráča jeden bot odíde');
Engine::close($t);

[$t, $u] = setup([1000]);
$on($t, 2);
$e = peek($t);
ok(count($e->seats) === 2 && $bots($e) === 1, 'stôl pre dvoch doplní bot');
$chips = static fn(int $id) => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$id]);
$had = $chips($v[0]);
Engine::run($t, fn($g) => $g->sit($v[0], 2, 500));
ok(peek($t)->seatOf($v[0]) === null && $chips($v[0]) === $had, 'počas hry človek čaká a vklad sa ešte neodpočíta');
$done($t);
$e = peek($t);
ok($e->seatOf($v[0]) === 2 && $bots($e) === 0 && $chips($v[0]) === $had - 500, 'po hre dostane miesto bota a vklad sa odpočíta raz');
ok((int)Db::value('SELECT COUNT(*) FROM poker_game_queue WHERE table_id=?', [$t]) === 0, 'poradie je prázdne');
[, $w] = setup([10]);
ok(rejected(fn() => Engine::run($t, fn($g) => $g->sit($w[0], 1, 500))), 'miesto človeka sa obsadiť nedá');
Engine::close($t);

[$t, $u] = setup([1000]);
$on($t, 6);
$e = peek($t);
$botSeat = key(array_filter($e->seats, static fn($s) => (bool)$s['is_bot']));
Engine::run($t, fn($g) => $g->kick(['id' => $u[0], 'role' => 'player'], $botSeat));
$done($t);
$e = peek($t);
ok($e->t['auto_bots'] === 0 && $bots($e) === 2, 'odobratého bota nenahradí ďalší');
Engine::close($t);

echo "Povahy botov a hádzanie\n";
$names = array_column(Db::all('SELECT username FROM poker_game_users WHERE is_bot=1'), 'username');
ok(count(array_unique(array_map(static fn($n) => Bot::style($n)['title'], $names))) === count($names), 'každý bot má vlastnú povahu');
$short = true;
foreach ($names as $n) {
    foreach (['win', 'steal', 'lose', 'hit', 'gift'] as $event) {
        for ($i = 0; $i < 12; $i++) {
            $short = $short && mb_strlen(Bot::line($n, $event)) <= 60;
        }
    }
}
ok($short, 'hlášky sa zmestia do bubliny');
[$t, $u] = setup([1000, 1000]);
$throw = static fn(int $who, int $seat, string $what) => Engine::run($t, static fn($g) => $g->throwAt($who, $seat, $what));
ok(rejected(fn() => $throw($u[0], 2, '👑')), 'korunu má hráč až od svojej úrovne');
Db::update('users', $u[0], ['xp' => Level::need(12)]);
$throw($u[0], 2, '👑');
$throw($u[0], 2, '🍅');
$last = Db::one('SELECT kind, message, user_id FROM poker_game_chat WHERE table_id=? ORDER BY id DESC LIMIT 1', [$t]);
ok($last['kind'] === 'throw' && $last['user_id'] === $u[0] && str_starts_with($last['message'], '🍅 t'), 'hodená paradajka je v priebehu hry');
ok(rejected(fn() => $throw($u[0], 1, '🍅')) && rejected(fn() => $throw($u[0], 5, '🍅')), 'po sebe ani do prázdna sa nehádže');
ok(rejected(fn() => $throw($u[0], 2, '💣')) && rejected(fn() => $throw($v[0], 2, '🍅')), 'neznáma vec ani hráč mimo stola neprejde');
Engine::close($t);

echo "Jackpot, 7-2, bomb pot a dve dohrania\n";
$finish = static function (int $t): Engine {
    for ($i = 0; $i < 40 && ($e = peek($t))->h['stage'] !== 'done'; $i++) {
        $no = $e->h['turn_seat'];
        $no === null ? expire($t) : act($t, $e->legal($no)['check'] ? 'check' : 'call');
    }
    return peek($t);
};
$result = static fn(Engine $e): array => json_decode($e->h['result'], true);
$b = static fn(string $x) => Cards::parse($x);
ok(Jackpot::share($s('KsKhKdKc2h'), $b('KdKc2h3s4d')) === 25 && Jackpot::share($s('9h8h7h6h5h'), $b('9h8h7h2s2d')) === 50 && Jackpot::share($s('AhKhQhJhTh'), $b('QhJhTh2s2d')) === 100, 'podiely 25, 50 a 100 %');
ok(Jackpot::share($s('9h8h7h6h5h'), $b('8h7h6h5h4h')) === 50 && Jackpot::share($s('8h7h6h5h4h'), $b('8h7h6h5h4h')) === 0, 'vyššia postupka s vlastnou kartou nárok má, tá celá zo stola nie');
ok(Jackpot::share($s('KsKhKdKcAh'), $b('KsKhKdKc2h')) === 0 && Jackpot::share($s('KsKhKd2c2h'), $b('KdKs2c2h4d')) === 0, 'poker ležiaci na stole ani full house nárok nemajú');
Db::run('UPDATE poker_game_jackpot SET amount=40000');
[$t, $u] = setup([1000, 1000, 1000]);
rig($t, [1 => 'AsAh', 2 => 'KsKh', 3 => 'Qs3h'], 'AdAcKdKc5s');
$c0 = $chips($u[0]);
$c1 = $chips($u[1]);
$e = $finish($t);
$r = $result($e);
ok(count($r['jackpot']) === 2 && $chips($u[0]) === $c0 + 10000 + 1000 && $chips($u[1]) === $c1 + 7500 + 1000 && Jackpot::amount() === 22500, 'dva pokre naraz: 25 % a potom 25 % zo zvyšku, aj keď jeden bank prehral, k tomu odmena za 2. úroveň');
ok((int)Db::value("SELECT SUM(amount) FROM poker_game_transactions WHERE kind='jackpot' AND user_id=?", [$u[0]]) === 10000, 'jackpot je v pohyboch žetónov');
Db::run('UPDATE poker_game_jackpot SET amount=12000');
[$t, $u] = setup([1000, 1000]);
Db::run('UPDATE poker_game_users SET is_bot=1 WHERE id=?', [$u[1]]);
rig($t, [1 => '2s3h', 2 => 'AhKh'], 'QhJhTh4s4d');
$e = $finish($t);
ok(empty($result($e)['jackpot']) && Jackpot::amount() === 12000, 'bot jackpot nedostane');
Db::run('UPDATE poker_game_users SET is_bot=0 WHERE id=?', [$u[1]]);
[$t, $u] = setup([1000, 1000]);
rig($t, [1 => 'AhKh', 2 => '2s3h'], 'QhJhTh4s4d');
$finish($t);
ok(Jackpot::amount() === Jackpot::START, 'po kráľovskej postupke začína jackpot odznova');

[$t, $u] = setup([1000, 1000, 1000]);
Db::update('tables', $t, ['seven_deuce' => 1]);
rig($t, [1 => '7s2h', 2 => 'KsQh', 3 => 'Js9h'], '7d2c5h8sKd');
$e = $finish($t);
ok($result($e)['seven'] === ['seat' => 1, 'amount' => 40] && $e->seats[1]['stack'] === 1080 && $e->seats[2]['stack'] === 960, 'výhra so 7-2 prinesie veľký blind od každého');
[$t, $u] = setup([1000, 1000]);
Db::update('tables', $t, ['seven_deuce' => 1]);
rig($t, [1 => '7s2h', 2 => '2s7h'], 'AdKcQh8s8d');
ok(!isset($result($finish($t))['seven']), 'pri delenom banku bonus nie je');
[$t, $u] = setup([1000, 1000]);
Db::update('tables', $t, ['seven_deuce' => 1]);
$no = peek($t)->h['turn_seat'];
rig($t, [$no => '7s2h', 3 - $no => 'AsAh'], 'AdKcQh8s8d');
act($t, 'raise', 200);
act($t, 'fold');
$e = peek($t);
ok($result($e)['seven']['amount'] === 20 && $e->hp[$no]['shown'] === 1 && $e->hp[3 - $no]['shown'] === 0, 'vydarený blaf so 7-2 sa ukáže, karty súpera nie');

[$t, $u] = setup([1000, 1000, 30]);
act($t, 'fold');
act($t, 'fold');
Db::update('tables', $t, ['bomb_every' => 2]);
expire($t);
$e = peek($t);
ok($e->h['bomb'] === 1 && $e->h['turn_seat'] === null && $e->h['pot'] === 40 + 40 + min(40, $e->hp[3]['start_stack']), 'v bomb pote vložia všetci dva veľké blindy');
expire($t);
$e = peek($t);
ok($e->h['stage'] === 'flop' && $e->h['turn_seat'] !== null && $e->legal($e->h['turn_seat'])['check'], 'ide sa rovno na flop a stávky sú od nuly');
$sum = array_sum(array_column($finish($t)->seats, 'stack'));
ok($sum === 2030 - intdiv(peek($t)->h['pot'], 100), 'žetóny po bomb pote sedia');

// Kto do bomb potu vloží viac, ako má jediný súper, dostane zvyšok späť a neráta sa mu to za výhru.
[$t, $u] = setup([1000, 1000]);
Db::update('tables', $t, ['bomb_every' => 2]);
act($t, 'fold');
Db::run('UPDATE poker_game_seats SET stack=15 WHERE table_id=? AND seat_no=2', [$t]);
expire($t);
peek($t);
expire($t);
$e = peek($t);
ok($e->h['bomb'] === 1 && $e->h['pot'] === 30 && $e->hp[1]['committed'] === 15 && $e->hp[1]['shown'] === 1, 'nedorovnaná časť bomb potu sa vráti a karty sa ukážu');
$finish($t);
ok(array_sum(array_column(peek($t)->hp, 'won')) === 30, 'v banku je iba to, o čo sa hralo');

[$t, $u] = setup([1000, 1000]);
Db::update('tables', $t, ['run_twice' => 1]);
// Prvé dohranie dá súperovi trojicu, druhé nechá vyhrať esá. Medzi nimi sú spálené karty.
Engine::run($t, function (Engine $e): void {
    foreach ([1 => 'AsAh', 2 => 'KsKh'] as $no => $c) {
        $e->hp[$no]['hole_enc'] = Security::encrypt($c, "hole|{$e->h['id']}|$no");
    }
    $e->h['deck_enc'] = Security::encrypt('2c' . 'Kd4c5h' . '2c' . '8s' . '2c' . '9d' . '3c' . '3d6c7h' . '3c' . 'Ts' . '3c' . 'Jd', "deck|{$e->h['id']}");
});
act($t, 'raise', 1000);
act($t, 'call');
$e = $finish($t);
$r = $result($e);
ok($e->h['board'] === 'Kd4c5h8s9d' && $e->h['board2'] === '3d6c7hTsJd', 'zvyšok sa rozdal dvakrát z toho istého balíčka');
ok([$e->seats[1]['stack'], $e->seats[2]['stack']] === [990, 990] && count($r['pots']) === 2 && $r['pots'][0]['winners'][0]['seat'] === 2 && $r['pots'][1]['winners'][0]['seat'] === 1, 'každé dohranie rozhodlo o polovici banku');
Engine::close($t);
Db::run('UPDATE poker_game_jackpot SET amount=?', [Jackpot::START]);

echo "Úrovne\n";
ok(array_map([Level::class, 'of'], [0, 99, 100, 299, 300, 600]) === [1, 1, 2, 2, 3, 4], 'hranice úrovní');
[$t, $u] = setup([1000, 1000]);
Db::update('users', $u[0], ['xp' => 95]);
$c0 = $chips($u[0]);
rig($t, [1 => 'AsAh', 2 => 'KsQh'], '2d3c7h8sTd');
$finish($t);
ok((int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$u[0]]) === 115 && (int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$u[1]]) === 10, '10 bodov za hru a 10 za výhru');
ok($chips($u[0]) === $c0 + 1000, 'za druhú úroveň pribudne 1 000 žetónov');
$player = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[0]]);
ok(rejected(fn() => Looks::save($player, ['casino' => 'vegas'])), 'zamknuté kasíno sa zapnúť nedá');
Looks::save($player, ['casino' => 'pivnica']);
ok(Db::value('SELECT casino FROM poker_game_users WHERE id=?', [$u[0]]) === 'pivnica', 'odomknuté kasíno sa uloží');
Engine::close($t);

echo "Upozornenia\n";
foreach (['https://evil.example/x', 'http://fcm.googleapis.com/x', 'https://fcm.googleapis.com.evil.sk/x', 'https://127.0.0.1/x', 'https://a@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x'] as $bad) {
    ok(rejected(fn() => Push::subscribe($u[0], $bad, str_repeat('A', 87), str_repeat('A', 22))), "odmietne $bad");
}

require __DIR__ . '/faraon.php';
require __DIR__ . '/sedma.php';
require __DIR__ . '/pranks.php';
require __DIR__ . '/blackjack.php';
require __DIR__ . '/obesenec.php';
require __DIR__ . '/kreslenie.php';
require __DIR__ . '/zolik.php';
require __DIR__ . '/clovece.php';
require __DIR__ . '/futbal.php';
require __DIR__ . '/spion.php';
require __DIR__ . '/mesto.php';
require __DIR__ . '/party.php';
require __DIR__ . '/stoly.php';
require __DIR__ . '/live.php';
require __DIR__ . '/uvod.php';

echo $fail ? "\nNeúspešné testy: $fail\n" : "\nVšetko v poriadku.\n";
exit($fail ? 1 : 0);
