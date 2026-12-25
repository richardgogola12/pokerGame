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
        'small_blind' => $sb, 'big_blind' => 2 * $sb, 'min_buyin' => 1, 'max_buyin' => 1000000, 'turn_time' => 20, 'created_at' => time(), 'active_at' => time()]);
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
ok(count($r['pots']) === 2 && $r['pots'][0]['amount'] === 300 && $r['pots'][1]['amount'] === 400, 'hlavný bank 300, vedľajší 400');
ok([$e->seats[1]['stack'], $e->seats[2]['stack'], $e->seats[3]['stack']] === [300, 400, 700], 'esá berú hlavný, králi vedľajší, zvyšok sa vracia');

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
    $marks = implode(',', $users);
    $total = fn() => (int)Db::value("SELECT SUM(chips) FROM poker_game_users WHERE id IN ($marks)")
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
    if ((int)Db::value("SELECT SUM(chips) FROM poker_game_users WHERE id IN ($marks)") !== $expect) {
        $bad++;
    }
}
ok($bad === 0, "žiadny žetón nepribudol ani sa nestratil ($hands hier, " . round(microtime(true) - $start, 1) . ' s)');

echo $fail ? "\nNeúspešné testy: $fail\n" : "\nVšetko v poriadku.\n";
exit($fail ? 1 : 0);
