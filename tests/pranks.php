<?php
declare(strict_types=1);

echo "Žarty pri stole\n";
$row = fn(int $t, int $no) => Db::one('SELECT * FROM poker_game_seats WHERE table_id=? AND seat_no=?', [$t, $no]);
[$t, $u] = sedma([1 => '8c', 2 => 'Kc', 3 => 'Tc', 4 => '9c']);
sedmaPlay($t, '8c Kc Tc 9c');
sedmaLater($t);
$two = $row($t, 2);
ok(isset(Prank::WEAR[$two['wear']]) && $two['pick_by'] === $u[3] && $row($t, 4)['pick_by'] === $u[1] && $row($t, 1)['wear'] === '', 'porazená dvojica dostane trest a vyberá ho súper');
$see = fn(int $viewer, int $no) => array_column(Sedma::view($t, ['id' => $u[$viewer], 'role' => 'player'], 0)['seats'], 'fun', 'no')[$no];
ok(($see(3, 2)['pick'] ?? false) && !isset($see(1, 2)['pick']) && !isset($see(2, 2)['pick']), 'výber ponúkne iba tomu, kto má právo');
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->punish($u[2], 2, 'nos'))), 'sám sebe trest nezmení');
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->punish($u[3], 2, '<b>'))), 'vymyslený trest sa odmietne');
Sedma::run($t, fn($e) => $e->punish($u[3], 2, 'usi'));
ok($row($t, 2)['wear'] === 'usi' && rejected(fn() => Sedma::run($t, fn($e) => $e->punish($u[3], 2, 'nos'))), 'trest sa vyberá raz');
Db::run('UPDATE poker_game_seats SET pick_until=1 WHERE table_id=? AND seat_no=4', [$t]);
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->punish($u[1], 4, 'nos'))), 'po čase už nie');
ok($row($t, 2)['losses'] === 1 && $see(1, 2)['wear'] === 'usi' && !isset($see(1, 2)['drunk']), 'jedna prehra ešte neopije');
Db::run('UPDATE poker_game_seats SET losses=3 WHERE table_id=? AND seat_no=2', [$t]);
ok($see(1, 2)['drunk'] ?? false, 'tretia prehra za sebou zakrúti hlavou');
Sedma::run($t, fn($e) => $e->water($u[2]));
ok($row($t, 2)['losses'] === 0, 'voda pomôže');

Sedma::run($t, fn($e) => $e->throwAt($u[1], 2, '🥚'));
Sedma::run($t, fn($e) => $e->throwAt($u[1], 4, '🍅'));
Sedma::run($t, fn($e) => $e->throwAt($u[1], 3, '🌹'));
ok($row($t, 2)['dirt'] === '🥚' && $row($t, 4)['dirt'] === '🍅' && $row($t, 3)['dirt'] === '', 'vajce a paradajka zafúľajú, ruža nie');
Db::run('UPDATE poker_game_seats SET dirt_at=dirt_at-60 WHERE table_id=? AND dirt_at>0', [$t]);
sedmaLater($t);
ok($row($t, 2)['dirt'] === '🥚' && $row($t, 4)['dirt'] === '', 'pri novom rozdaní paradajka zmizne, vajce čaká na zotretie');
Sedma::run($t, fn($e) => $e->wipe($u[2]));
ok($row($t, 2)['dirt'] === '', 'vajce sa dá zotrieť');

$hen = static function (int $id, int $in) use ($t): void {
    Db::run('UPDATE poker_game_tables SET hen_id=?, hen_at=?, hen_prize=40, hen_by=NULL WHERE id=?', [$id, (int)(microtime(true) * 1000) + $in, $t]);
};
$hen(77, 5000);
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[2], 77))), 'sliepku nemožno chytiť, kým nevybehla');
$hen(78, -1000);
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[2], 77))), 'ani cudzím číslom');
$was = $purse($u[2]);
Sedma::run($t, fn($e) => $e->hen($u[2], 78));
ok($purse($u[2]) === $was + 40 && rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[1], 78))) && rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[2], 78))), 'odmenu dostane iba prvý a iba raz');
$hen(79, -Prank::HEN_RUN - 100);
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[2], 79))), 'ušlú sliepku už nie');
$hen(80, -1000);
$out = Db::insert('users', ['username' => 'divak-' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 0, 'created_at' => time()]);
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->hen($out, 80))), 'kto nesedí, nechytá');

Db::run('UPDATE poker_game_tables SET fun=0 WHERE id=?', [$t]);
ok($see(1, 2) === null && Sedma::view($t, ['id' => $u[1], 'role' => 'player'], 0)['table']['hen'] === null && rejected(fn() => Sedma::run($t, fn($e) => $e->hen($u[2], 80))), 'vypnuté žarty nevidno');
Sedma::run($t, fn($e) => $e->throwAt($u[1], 2, '🥚'));
ok($row($t, 2)['dirt'] === '', 'a nič nezafúľajú');
Sedma::close($t);

[$t, $u] = faraon([1 => '9c', 2 => '8c Kz', 3 => 'Kg Tz'], '9l');
Faraon::run($t, function (Faraon $e): void {
    foreach ([2, 3] as $no) {
        $e->seats[$no]['wear'] = 'nos';
    }
    $m = new ReflectionMethod($e, 'prankResult');
    $m->invoke($e, [2], [3], [3 => 2]);
});
ok($row($t, 2)['wear'] === '' && $row($t, 3)['wear'] !== '' && $row($t, 3)['pick_by'] === $u[2], 'výhra trest zruší, faraón trestá porazeného v kole');
Faraon::close($t);

$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
$t = Tables::byCode(Tables::create($owner, ['name' => 'Žarty', 'blind' => 25, 'seats' => 2, 'turn' => 20, 'fun' => 1]))['id'];
Engine::run($t, fn($e) => $e->sit($u[1], 1, 2000));
Engine::run($t, fn($e) => $e->sit($u[2], 2, 2000));
$e = Engine::run($t, function (Engine $e): Engine {
    $e->hp[1]['committed'] = $e->hp[2]['committed'] = 1000;
    $e->hp[1]['won'] = 2000;
    (new ReflectionMethod($e, 'pranks'))->invoke($e);
    $e->hp[1]['won'] = 0;
    return $e;
});
ok($row($t, 2)['wear'] !== '' && $row($t, 2)['pick_by'] === $u[1] && $row($t, 1)['wear'] === '', 'v pokri trestá veľká prehra');
