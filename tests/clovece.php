<?php
declare(strict_types=1);

echo "Človeče, nehnevaj sa\n";
function clovece(int $n, array $pieces = [], int $stake = 100, int $seats = 4): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'cl-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Cl', 'kind' => 'clovece', 'entry' => $stake, 'goal' => 4, 'owner_id' => $u[1], 'max_seats' => $seats, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Clovece::run($t, function (Clovece $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    Clovece::run($t, function (Clovece $e) use ($pieces): void {
        $e->g['turn'] = 1;
        $e->g['pieces'] = $pieces + $e->g['pieces'];
    });
    return [$t, $u];
}
/** Zahrá ťah s daným hodom, náhoda sa obíde. */
$clRoll = fn(int $t, int $d) => Clovece::run($t, function (Clovece $e) use ($d): Clovece {
    $e->g['roll'] = $d;
    $e->r['stage'] = 'move';
    return $e;
});
$cl = fn(int $t, int $uid, string $what, int $piece = 0) => Clovece::run($t, function (Clovece $e) use ($uid, $what, $piece): Clovece {
    $e->act($uid, ['action' => $what, 'piece' => $piece, 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e;
});
[$t, $u] = clovece(3);
ok($purse($u[1]) === 9900 && rejected(fn() => $cl($t, $u[2], 'roll')) && rejected(fn() => $cl($t, $u[1], 'move')), 'hádže iba ten, kto je na rade');
$clRoll($t, 5);
ok(rejected(fn() => $cl($t, $u[1], 'move')), 'z domu sa ide iba na šestku');
$clRoll($t, 6);
$e = $cl($t, $u[1], 'move');
ok($e->g['pieces'][1] === [0, -1, -1, -1] && $e->g['turn'] === 1 && $e->r['stage'] === 'roll', 'šestka nasadí figúrku a hádže sa znova');
$clRoll($t, 6);
ok(rejected(fn() => $cl($t, $u[1], 'move', 1)), 'na vlastnú figúrku sa nasadiť nedá');
$clRoll($t, 4);
$e = $cl($t, $u[1], 'move');
ok($e->g['pieces'][1][0] === 4 && $e->g['turn'] === 2 && $e->g['tries'] === 3, 'posun a ďalší hráč, bez figúrok má tri hody');
[$t, $u] = clovece(3, [1 => [7, 20, -1, -1], 2 => [0, -1, -1, -1], 3 => [31, -1, -1, -1]]);
$clRoll($t, 3);
$e = $cl($t, $u[1], 'move', 0);
ok($e->g['pieces'][1][0] === 10 && $e->g['pieces'][2][0] === -1 && $e->g['hits'][1] === 1 && $e->g['pieces'][3][0] === 31, 'vyhodenie súpera na jeho štarte');
[$t, $u] = clovece(2, [1 => [38, 41, 43, 42], 2 => [5, 5, 5, 5]]);
$clRoll($t, 6);
ok(rejected(fn() => $cl($t, $u[1], 'move', 0)), 'za cieľ sa zájsť nedá');
$clRoll($t, 3);
ok(rejected(fn() => $cl($t, $u[1], 'move', 0)), 'v cieli sa na vlastnú figúrku vstúpiť nedá');
$clRoll($t, 2);
$e = $cl($t, $u[1], 'move', 0);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === 1 && $purse($u[1]) === 10100 && $purse($u[2]) === 9900, 'všetky figúrky v cieli berú bank');
[$t, $u] = clovece(3);
Clovece::run($t, fn($e) => $e->leave($u[1]));
$e = Clovece::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && !isset($e->g['pieces'][1]), 'po odchode ide ďalší');
Clovece::run($t, fn($e) => $e->leave($u[3]));
$e = Clovece::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $purse($u[2]) === 10200, 'posledný pri stole vyhráva');
ok(Clovece::color(1, 2) === 0 && Clovece::color(2, 2) === 2 && Clovece::color(4, 4) === 3, 'dvaja sedia oproti sebe');
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [Db::insert('users', ['username' => 'cl-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()])]);
$steps = $done = $bad = 0;
for ($k = 0; $k < 3; $k++) {
    $t = Tables::byCode(Tables::create($owner, ['kind' => 'clovece', 'name' => 'Boti', 'stake' => 0, 'goal' => 4, 'seats' => 4, 'turn' => 20, 'bots' => 1, 'fun' => 1]))['id'];
    Clovece::run($t, function (Clovece $e) use ($owner): void {
        $e->sit($owner['id'], 1);
        $e->addBot($owner);
        $e->addBot($owner);
    });
    for ($i = 0; $i < 3000; $i++) {
        Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]);
        Db::run('UPDATE poker_game_seats SET missed=0, last_seen_at=? WHERE table_id=?', [time(), $t]);
        $e = Clovece::run($t, fn($e) => $e);
        $steps++;
        $cells = [];
        foreach ($e->g['pieces'] ?? [] as $no => $list) {
            foreach ($list as $p) {
                if ($p >= 0) {
                    $cells[] = $p < 40 ? (Clovece::color($no, 4) * 10 + $p) % 40 : "$no:$p";
                }
            }
        }
        $bad += count($cells) === count(array_unique($cells)) ? 0 : 1;
        if ($e->r['stage'] === 'done') {
            $done++;
            break;
        }
    }
}
ok($done === 3 && $bad === 0, "boti dohrajú tri hry, krokov $steps, dve figúrky nikdy nestoja na jednom políčku");

// Počas hry sa počet miest meniť nesmie, od neho závisí, kde má kto štart.
[$t, $u] = clovece(2, [], 100, 2);
$clSet = fn(int $seats) => Clovece::run($t, fn(Clovece $e) => $e->configure(['id' => $u[1], 'role' => 'player'], ['name' => 'Cl nový', 'seats' => $seats, 'turn' => 20, 'stake' => 100, 'goal' => 4]));
ok(rejected(fn() => $clSet(4)), 'uprostred hry sa počet miest zmeniť nedá');
$clSet(2);
ok(Db::value('SELECT name FROM poker_game_tables WHERE id=?', [$t]) === 'Cl nový', 'ostatné nastavenia sa meniť dajú');
