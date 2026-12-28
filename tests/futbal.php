<?php
declare(strict_types=1);

echo "Slovný futbal s bombou\n";
ok(Slova::plain('Čučoriedka') === 'cucoriedka' && Slova::plain('dve slová') === null && Slova::plain('ab') === null && Slova::plain("dom\n") === null, 'úprava slova');
ok(Slova::known('cucoriedka') && Slova::known('dom') && Slova::known('zirafa') && !Slova::known('xyzzy') && !Slova::known('do.'), 'slovník pozná bežné slová');
ok(Slova::next('mech') === ['ch', 'h'] && Slova::next('kos') === ['s'] && Slova::next('novy') === ['i', 'y'] && Slova::follows('ihla', ['i', 'y']) && !Slova::follows('cesta', ['ch', 'h']), 'nadväzovanie');
ok(!array_filter(array_keys(Slova::bots()), fn($w) => !Slova::known((string)$w)), 'slová botov sú v slovníku');

function futbal(int $n, int $stake = 100, int $lives = 3): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'fu-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Fu', 'kind' => 'futbal', 'entry' => $stake, 'goal' => $lives, 'owner_id' => $u[1], 'max_seats' => 5, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 45, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Futbal::run($t, function (Futbal $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    Futbal::run($t, function (Futbal $e): void {
        $e->g['turn'] = 1;
        $e->g['word'] = $e->g['last'] = 'hrad';
    });
    return [$t, $u];
}
$fu = fn(int $t, int $uid, string $text) => Futbal::run($t, function (Futbal $e) use ($uid, $text): Futbal {
    $e->act($uid, ['action' => 'word', 'text' => $text, 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e;
});
$fuBoom = function (int $t): Futbal {
    Futbal::run($t, function (Futbal $e): void {
        $e->g['bomb'] = $e->r['act_at'] = 0;
    });
    return Futbal::run($t, fn($e) => $e);
};
$fuNext = fn(int $t) => Futbal::run($t, function (Futbal $e): void {
    $e->r['act_at'] = 0;
});

[$t, $u] = futbal(3);
ok($purse($u[1]) === 9900 && rejected(fn() => $fu($t, $u[2], 'dom')), 'píše iba ten, kto má bombu');
ok(rejected(fn() => $fu($t, $u[1], 'strom')) && rejected(fn() => $fu($t, $u[1], 'dxqz')) && rejected(fn() => $fu($t, $u[1], 'dobrý deň')), 'zlé písmeno, neznáme slovo a dve slová sa odmietnu');
$e = $fu($t, $u[1], 'Ďateľ');
ok($e->g['turn'] === 2 && $e->g['word'] === 'ďateľ' && $e->g['lives'][1] === 3, 'slovo prihrá bombu ďalej, život navyše sa nad začiatok nepridáva');
$fu($t, $u[2], 'ľad');
ok(rejected(fn() => $fu($t, $u[3], 'datel')), 'slovo sa nesmie zopakovať');
$left = Futbal::run($t, function (Futbal $e): int {
    $e->g['bomb'] = 0;
    $e->r['act_at'] = PHP_INT_MAX;
    $e->g['turn'] = 3;
    $e->g['lives'][3] = 1;
    $now = (int)(microtime(true) * 1000);
    $e->g['last'] = 'hrad';
    $e->act($e->g['players'][3], ['action' => 'word', 'text' => 'dobrodružstvo', 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e->g['bomb'] - $now;
});
$e = Futbal::run($t, fn($e) => $e);
ok($left >= Futbal::GRACE - 50 && $left < Futbal::GRACE + 500, 'kto bombu chytí na poslednú chvíľu, má ešte čas');
ok($e->g['lives'][3] === 2 && $e->g['turn'] === 1, 'dlhé slovo vráti život');
$view = array_map(fn($no) => Futbal::view($t, Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[$no]]), 0)['hand'], [1, 2]);
$real = $e->g['bomb'] - (int)(microtime(true) * 1000);
ok(abs($view[0]['left'] - $real) < 300 && abs($view[1]['left'] - $real) < 300 && $view[0]['span'] > 0, 'všetci vidia, koľko ešte bude bomba tikať');
$e = $fuBoom($t);
ok($e->g['lives'][1] === 2 && $e->r['stage'] === 'boom' && $e->g['turn'] === null, 'výbuch zoberie život');
ok(Futbal::view($t, Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]), 0)['hand']['left'] === null, 'po výbuchu nič netiká');
$fuNext($t);
$e = Futbal::run($t, fn($e) => $e);
ok($e->r['stage'] === 'play' && $e->g['turn'] === 1 && $e->g['bomb'] - $e->g['lit'] >= 15000 && $e->g['bomb'] - $e->g['lit'] <= 45000, 'nová bomba začína u toho, komu vybuchla');

[$t, $u] = futbal(3, 100, 1);
$fuBoom($t);
$fuNext($t);
$e = Futbal::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && rejected(fn() => $e->act($u[1], ['action' => 'word', 'text' => 'dom', 'hand' => $e->handId(), 'seq' => $e->g['seq']])), 'vyradený hráč už nehrá');
$e = $fuBoom($t);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === 3 && $purse($u[3]) === 10200 && $purse($u[1]) === 9900, 'posledný živý berie bank');

[$t, $u] = futbal(3);
Futbal::run($t, fn($e) => $e->leave($u[1]));
$e = Futbal::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && count($e->g['players']) === 2, 'po odchode má bombu ďalší hráč');
Futbal::run($t, fn($e) => $e->leave($u[2]));
$e = Futbal::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $purse($u[3]) === 10200 && $purse($u[1]) === 9900, 'kto ostane sám, vyhráva');

// Celá hra s botmi: človek nič nepíše, hra musí skončiť a žetóny sedieť.
[$t, $u] = futbal(1, 0);
Futbal::run($t, function (Futbal $e) use ($u): void {
    $o = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
    for ($i = 0; $i < 4; $i++) {
        $e->addBot($o);
    }
});
$words = 0;
for ($i = 0, $done = false; $i < 3000 && !$done; $i++) {
    $done = Futbal::run($t, function (Futbal $e) use (&$words): bool {
        if ($e->r && $e->r['stage'] === 'done') {
            $words = array_sum($e->g['words']);
            return true;
        }
        if ($e->r) {
            $skip = max(0, $e->r['act_at'] - (int)(microtime(true) * 1000)) + 1;
            $e->r['act_at'] -= $skip;
            foreach (['bomb', 'lit'] as $k) {
                $e->g[$k] -= $skip;
            }
        }
        return false;
    });
}
ok($done && $words > 5, "hra s botmi sa dohrá, slov $words");
