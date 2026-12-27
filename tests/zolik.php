<?php
declare(strict_types=1);

echo "Žolík, pravidlá\n";
/** "7h 8h X 7h*" na čísla kariet, hviezdička je karta z druhého balíčka. */
$zc = static function (string $s): array {
    $j = 104;
    return array_map(static function ($x) use (&$j) {
        return $x === 'X' ? $j++ : Cards::parse(substr($x, 0, 2))[0] + (str_ends_with($x, '*') ? 52 : 0);
    }, $s === '' ? [] : explode(' ', $s));
};
$zm = fn(string $s) => ZolikRules::build($zc($s));
$zt = fn(?array $m) => $m ? $m['t'] . ' ' . ($m['from'] ?? '') . ' ' . implode(' ', array_map(ZolikRules::code(...), $m['c'])) . ' ' . ZolikRules::points($m) : null;
ok($zt($zm('9h 7h 8h')) === 'run 7 7h 8h 9h 24' && $zt($zm('Ah Kh Qh')) === 'run 12 Qh Kh Ah 31' && $zt($zm('2c Ac 3c')) === 'run 1 Ac 2c 3c 6', 'postupky a eso na oboch koncoch');
ok($zm('Kh Ah 2h') === null && $zm('7h 8h') === null && $zm('7h 8h 9d') === null && $zm('7h 7h* 7d') === null && $zm('7h 7h* 8h 9h') === null, 'čo kombinácia nie je');
ok($zt($zm('Ks Kh Kd')) === 'set  Ks Kh Kd 30' && $zt($zm('As Ah Ad Ac')) === 'set  As Ah Ad Ac 44' && $zm('X X 7h') === null, 'skupiny');
ok($zt($zm('7h X 9h')) === 'run 7 7h X 9h 24' && $zt($zm('7h 8h X')) === 'run 7 7h 8h X 24' && $zt($zm('Kh Ah X')) === 'run 12 X Kh Ah 31' && $zt($zm('Ks Kh X')) === 'set  Ks Kh X 30' && $zm('7h X Jh') === null, 'žolík vypĺňa medzeru alebo koniec');
ok($zm('Ks Kh Kd Kc X') === null && $zt($zm('Ac 2c X')) === 'run 1 Ac 2c X 6' && $zt($zm('5h X X 8h')) === 'run 5 5h X X 8h 26', 'žolík v skupine a pri ese');
ok(ZolikRules::opens([$zm('Qh Kh Ah'), $zm('4s 4h 4d')]) && !ZolikRules::opens([$zm('Qh Kh Ah'), $zm('3s 3h 3d')]) && !ZolikRules::opens([$zm('Qh Kh X'), $zm('Ks Kh Kd')]) && !ZolikRules::opens([$zm('As Ah Ad Ac')]), '42 bodov a čistá postupka');
$za = fn(string $m, string $c) => $zt(ZolikRules::add($zm($m), $zc($c)));
ok($za('7h 8h 9h', 'Th') === 'run 7 7h 8h 9h Th 34' && $za('7h 8h 9h', '5h 6h') === 'run 5 5h 6h 7h 8h 9h 35' && $za('7h 8h 9h', 'Jh') === null && $za('7h 8h 9h', '6d') === null && $za('7h 8h 9h', '8h*') === null, 'prikladanie k postupke');
ok($za('Jh Qh Kh', 'Ah') === 'run 11 Jh Qh Kh Ah 41' && $za('2h 3h 4h', 'Ah') === 'run 1 Ah 2h 3h 4h 10' && $za('Qh Kh Ah', '2h') === null && $za('7h 8h 9h', 'Jh X') === 'run 7 7h 8h 9h X Jh 44' && $za('7h 8h 9h', '5h X') === 'run 5 5h X 7h 8h 9h 35' && $za('Qh Kh Ah', 'X') === 'run 11 X Qh Kh Ah 41', 'eso a žolík pri prikladaní');
ok($za('7h 7s 7d', '7c') === 'set  7h 7s 7d 7c 28' && $za('7h 7s 7d', '7h*') === null && $za('7h 7s X', '7d') === 'set  7h 7s X 7d 28' && $za('7h 7s X', '7d 7c') === null, 'prikladanie k skupine');
[$zs, $zj] = ZolikRules::swap($zm('7h X 9h'), $zc('8h*')[0]);
ok($zt($zs) === 'run 7 7h 8h 9h 24' && $zj === 104 && ZolikRules::swap($zm('7h X 9h'), $zc('8d')[0]) === null && ZolikRules::swap($zm('7h X 9h'), $zc('Th')[0]) === null && ZolikRules::swap($zm('7h 7s X'), $zc('7d')[0]) !== null && ZolikRules::swap($zm('7h 7s X'), $zc('7h*')[0]) === null && ZolikRules::swap($zm('X 2h 3h X'), $zc('Ah')[0]) === null, 'výmena žolíka');
ok(ZolikRules::cost($zc('2h Th Kh Ah X')) === 58, 'trestné body');
$zb = ZolikRules::best($zc('Qh Kh Ah 4s 4h 4d 9c 2d'), true);
ok(count($zb) === 2 && ZolikRules::opens($zb) && ZolikRules::best($zc('Qh Kh 4s 4h 4d 9c 2d'), true) === [] && count(ZolikRules::best($zc('7h 8h 9h'), false)) === 0, 'bot nájde vyloženie a nechá si kartu na odhodenie');

/** Stôl s ľuďmi na miestach 1 až $n, začína miesto 1. $hands: miesto => karty. */
function zolik(int $n, array $hands, int $stake = 100, int $goal = 1): array
{
    global $zc;
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'zo-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Zo', 'kind' => 'zolik', 'entry' => $stake, 'goal' => $goal, 'owner_id' => $u[1], 'max_seats' => 4, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 60, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Zolik::run($t, function (Zolik $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    Zolik::run($t, function (Zolik $e) use ($hands, $zc): void {
        $e->g['first'] = $e->g['turn'] = 1;
        foreach ($hands as $no => $h) {
            $e->g['hands'][$no] = $zc($h);
        }
        $used = array_merge(...$e->g['hands']);
        $e->g['stock'] = array_values(array_diff(range(0, 107), $used));
        $e->g['snap']['hand'] = $e->g['hands'][1];
    });
    return [$t, $u];
}
$zo = fn(int $t, int $uid, string $what, string $cards = '', array $more = []) => Zolik::run($t, function (Zolik $e) use ($uid, $what, $cards, $more, $zc): Zolik {
    $e->act($uid, $more + ['action' => $what, 'cards' => implode(',', $zc($cards)), 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e;
});
$zLate = fn(int $t) => Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]) && Zolik::run($t);
$zn = fn(Zolik $e) => count(array_merge($e->g['stock'], $e->g['pile'], ...$e->g['hands'], ...array_column($e->g['melds'], 'c'), ...array_column($e->g['draft'], 'c')));

echo "Žolík, priebeh\n";
[$t, $u] = zolik(3, [1 => 'Qh Kh Ah 4s 4h 4d 9c 2d', 2 => '5s 8s 9s 2c', 3 => 'Kc Kd']);
$v = Zolik::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($v['hand']['turn'] === 1 && $v['legal'] === null && count($v['hand']['cards']) === 4 && $v['seats'][0]['n'] === 8 && !isset($v['seats'][0]['cards']) && $v['seats'][0]['rest'] === null, 'cudzie karty nevidno');
ok($purse($u[1]) === 9900 && $v['hand']['pot'] === 300, 'vklad ide do banku');
ok(rejected(fn() => $zo($t, $u[1], 'draw')) && rejected(fn() => $zo($t, $u[2], 'draw')) && rejected(fn() => $zo($t, $u[1], 'lay', '5s 8s 9s')) && rejected(fn() => $zo($t, $u[1], 'undo')), 'prvý hráč neťahá, cudzie karty nevyloží');
$e = $zo($t, $u[1], 'lay', '4s 4h 4d');
$v = Zolik::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok(count($e->g['draft']) === 1 && !$e->g['open'][1] && $v['hand']['draft'] === [] && $v['seats'][0]['n'] === 8, 'nedokončené vyloženie súperi nevidia');
ok(rejected(fn() => $zo($t, $u[1], 'throw', '9c')), 'bez 42 bodov sa ťah neukončí');
$e = $zo($t, $u[1], 'undo');
ok(count($e->g['hands'][1]) === 8 && !$e->g['draft'], 'vyloženie sa dá vziať späť');
$zo($t, $u[1], 'lay', '4s 4h 4d');
$e = $zo($t, $u[1], 'lay', 'Qh Kh Ah');
ok($e->g['open'][1] && count($e->g['melds']) === 2 && !$e->g['draft'], 'prvé vyloženie za 43 bodov platí');
ok(rejected(fn() => $zo($t, $u[1], 'throw', '9c 2d')) && rejected(fn() => $zo($t, $u[1], 'throw')), 'odhadzuje sa jedna karta');
$e = $zo($t, $u[1], 'throw', '9c');
ok($e->g['turn'] === 2 && $e->r['stage'] === 'draw' && count($e->g['hands'][1]) === 1, 'po odhodení ide ďalší');
ok(rejected(fn() => $zo($t, $u[2], 'throw', '5s')), 'najprv treba ťahať');
$e = $zo($t, $u[2], 'take');
ok(count($e->g['hands'][2]) === 5 && rejected(fn() => $zo($t, $u[2], 'throw', '5s')), 'karta z kôpky sa musí použiť');
$e = $zo($t, $u[2], 'undo');
ok($e->r['stage'] === 'draw' && count($e->g['pile']) === 1 && count($e->g['hands'][2]) === 4, 'aj kartu z kôpky možno vrátiť');
$e = $zo($t, $u[2], 'draw');
ok($e->r['stage'] === 'play' && rejected(fn() => $zo($t, $u[2], 'undo')) && $zn($e) === 108, 'potiahnutie z balíčka sa vrátiť nedá');
ok(rejected(fn() => $zo($t, $u[2], 'add', '5s', ['meld' => $e->g['melds'][0]['id']])), 'bez vyloženia sa neprikladá');
$zo($t, $u[2], 'throw', '5s');
$zo($t, $u[3], 'draw');
$zo($t, $u[3], 'throw', 'Kc');
Zolik::run($t, function (Zolik $e) use ($zc): void {
    $e->g['hands'][1] = $zc('2d X');
    $e->g['hands'][2] = $zc('Kd');
    $e->g['hands'][3] = $zc('Jc 3c');
});
$zo($t, $u[1], 'draw');
$e = $zo($t, $u[1], 'add', 'X', ['meld' => 0 + Zolik::run($t, fn($e) => $e->g['melds'][1]['id'])]);
ok($zt($e->g['melds'][1]) === 'run 11 X Qh Kh Ah 41', 'priloženie žolíka');
Zolik::run($t, function (Zolik $e): void { $e->g['hands'][1] = [array_values(array_diff(range(26, 38), array_merge(...array_column($e->g['melds'], 'c'))))[0]]; });
$card = Zolik::run($t, fn($e) => $e->g['hands'][1][0]);
Zolik::run($t, fn($e) => $e->act($u[1], ['action' => 'throw', 'cards' => (string)$card, 'hand' => $e->handId(), 'seq' => $e->g['seq']]));
$e = Zolik::run($t, fn($e) => $e);
ok($e->r['stage'] === 'show' && $e->g['pts'] === [1 => 0, 2 => 10, 3 => 13] && !$e->g['shown']['double'], 'zatvorenie a trestné body');
$zLate($t);
$e = Zolik::run($t, fn($e) => $e);
ok($purse($u[1]) === 10200 && $purse($u[2]) === 9900 && Db::one("SELECT played, won, net FROM poker_game_stats WHERE user_id=? AND game='zolik'", [$u[1]]) === ['played' => 1, 'won' => 1, 'net' => 200], 'víťaz berie bank a štatistika sedí');

[$t, $u] = zolik(2, [1 => 'Qh Kh Ah 4s 4h 4d 9c', 2 => 'Kc Kd X']);
$zo($t, $u[1], 'lay', '4s 4h 4d');
$zo($t, $u[1], 'lay', 'Qh Kh Ah');
$e = $zo($t, $u[1], 'throw', '9c');
ok($e->r['stage'] === 'show' && $e->g['shown']['double'] && $e->g['pts'][2] === 90, 'zatvorenie z ruky počíta dvojnásobok');

echo "Žolík, výmena žolíka, časy a odchody\n";
[$t, $u] = zolik(2, [1 => '7h X 9h Qh Kh Ah 8h 5c 6c', 2 => 'Kc Kd 8s 9s']);
$zo($t, $u[1], 'lay', '7h X 9h');
$e = $zo($t, $u[1], 'lay', 'Qh Kh Ah');
$id = $e->g['melds'][0]['id'];
$e = $zo($t, $u[1], 'add', '8h', ['meld' => $id]);
ok($zt($e->g['melds'][0]) === 'run 7 7h 8h 9h 24' && in_array(104, $e->g['hands'][1], true), 'karta nahradí žolíka');
ok(rejected(fn() => $zo($t, $u[1], 'throw', '5c')) && rejected(fn() => $zo($t, $u[1], 'throw', 'X')), 'žolíka zo stola treba hneď použiť');
ok(rejected(fn() => $zo($t, $u[1], 'lay', '5c 6c X')), 'posledná karta ostáva na odhodenie');
$e = $zo($t, $u[1], 'add', 'X', ['meld' => $id]);
ok($zt($e->g['melds'][0]) === 'run 7 7h 8h 9h X 34' && $zn($e) === 108, 'žolík sa dá priložiť inde');
$zo($t, $u[1], 'throw', '5c');
$zLate($t);
$e = Zolik::run($t, fn($e) => $e);
ok($e->g['turn'] === 1 && count($e->g['hands'][2]) === 4 && $e->seats[2]['missed'] === 1 && $zn($e) === 108, 'po vypršaní času hra potiahne a odhodí');
$zo($t, $u[1], 'take');
$zLate($t);
$e = Zolik::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && count($e->g['hands'][1]) === 1 && $zn($e) === 108, 'nedokončený ťah sa po čase vráti');
Zolik::run($t, function (Zolik $e): void { $e->g['pile'] = [...$e->g['pile'], ...$e->g['stock']]; $e->g['stock'] = []; });
$e = $zo($t, $u[2], 'draw');
ok(count($e->g['pile']) === 1 && $zn($e) === 108, 'minutý balíček sa zamieša z odhodených');
Zolik::run($t, fn($e) => $e->leave($u[2]));
$e = Zolik::run($t, fn($e) => $e);
ok($purse($u[1]) === 10100 && $purse($u[2]) === 9900, 'kto odíde, príde o vklad');

[$t, $u] = zolik(3, [1 => '7h 8h 9h 2c', 2 => 'Kc Kd', 3 => 'Qc Qd'], 0, 3);
$zo($t, $u[1], 'lay', '7h 8h 9h');
$e = Zolik::run($t, function (Zolik $e) use ($u): Zolik { $e->leave($u[1]); return $e; });
ok($e->g['turn'] === 2 && $e->r['stage'] === 'draw' && $zn($e) === 108 && !$e->g['draft'], 'odchod uprostred ťahu vráti karty do balíčka');
Zolik::run($t, function (Zolik $e): void { $e->g['pts'] = [2 => 5, 3 => 40]; $e->g['stock'] = $e->g['pile'] = []; });
$e = $zo($t, $u[2], 'draw');
ok($e->r['stage'] === 'show' && $e->g['shown']['by'] === null && $e->g['pts'] === [2 => 25, 3 => 60], 'keď niet čo ťahať, rozdanie sa skončí');
$x = Db::insert('users', ['username' => 'zo-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
Zolik::run($t, fn($e) => $e->sit($x, 4));
$zLate($t);
$e = Zolik::run($t, fn($e) => $e);
ok($e->g['round'] === 2 && $e->g['pts'][4] === 60 && count($e->g['hands']) === 3 && array_sum(array_map('count', $e->g['hands'])) === 43, 'pridanie pred ďalším rozdaním');

echo "Žolík, boti\n";
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [Db::insert('users', ['username' => 'zo-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()])]);
$rounds = $closed = $turns = $bad = 0;
$slow = 0.0;
for ($k = 0; $k < 3; $k++) {
    $t = Tables::byCode(Tables::create($owner, ['kind' => 'zolik', 'name' => 'Boti', 'stake' => 0, 'goal' => 3, 'seats' => 4, 'turn' => 60, 'bots' => 1, 'fun' => 1]))['id'];
    Zolik::run($t, function (Zolik $e) use ($owner): void {
        $e->sit($owner['id'], 1);
        foreach ([2, 3] as $_) {
            $e->addBot($owner);
        }
    });
    for ($i = 0; $i < 1500; $i++) {
        $a = microtime(true);
        Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]);
        Db::run('UPDATE poker_game_seats SET missed=0, last_seen_at=? WHERE table_id=?', [time(), $t]);
        $e = Zolik::run($t, fn($e) => $e);
        $slow = max($slow, microtime(true) - $a);
        $turns++;
        $s = $e->r['stage'];
        if (in_array($s, ['draw', 'play'], true) && ($zn($e) !== 108 || min(array_map('count', $e->g['hands'])) < 1)) {
            $bad++;
        }
        if ($s === 'show') {
            $rounds++;
            $closed += $e->g['shown']['by'] !== null ? 1 : 0;
        }
        if ($s === 'done') {
            break;
        }
    }
}
ok($bad === 0 && $rounds === 9 && $closed >= 7, "boti dohrajú: $rounds rozdaní, zatvorených $closed, krokov $turns, najdlhší " . round($slow * 1000) . ' ms');
