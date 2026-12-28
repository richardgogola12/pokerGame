<?php
declare(strict_types=1);

/** Spoločné pomôcky a skúšky hier na základe PartyGame. */
function partyTable(string $kind, int $humans, array $more = [], int $bots = 0): array
{
    $class = Tables::ROOMS[$kind];
    $u = [];
    for ($no = 1; $no <= $humans; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'pa-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $form = array_map(fn($f) => $f[2], $class::FORM);
    $row = $more + $form + ['stake' => max($class::STAKES) ? 100 : 0, 'name' => 'Skúška', 'seats' => $class::MAX_SEATS, 'turn' => $class::TIME, 'fun' => 1];
    $owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
    $t = Tables::byCode(Tables::create($owner, ['kind' => $kind] + $row))['id'];
    $class::run($t, function ($e) use ($u, $bots, $owner): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
        for ($i = 0; $i < $bots; $i++) {
            $e->addBot($owner);
        }
    });
    return [$t, $u, $class];
}
/** Posunie čas hry tak, aby hneď uplynul termín. */
function partySkip(string $class, int $t): object
{
    $class::run($t, function ($e): void {
        if ($e->r) {
            $e->r['act_at'] = 0;
        }
    });
    return $class::run($t, fn($e) => $e);
}
function partyMove(string $class, int $t, int $uid, string $what, array $more = []): object
{
    return $class::run($t, function ($e) use ($uid, $what, $more) {
        $e->act($uid, $more + ['action' => $what, 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
        return $e;
    });
}
function partyChips(array $u): int
{
    return (int)Db::value('SELECT SUM(chips) FROM poker_game_users WHERE id IN (' . implode(',', array_map('intval', $u)) . ')');
}

/** Celá hra, v ktorej ľudia ťahajú náhodne podľa $play a boti sami. Vráti posledný stav a počet krokov. */
function partyPlay(string $kind, int $humans, int $bots, callable $play, array $more = [], int $max = 6000): array
{
    [$t, $u, $class] = partyTable($kind, $humans, $more, $bots);
    for ($i = 0; $i < $max; $i++) {
        $e = $class::run($t, fn($e) => $e);
        if (!$e->r || $e->r['stage'] === 'done') {
            break;
        }
        $moved = false;
        foreach ($u as $no => $id) {
            $view = $class::view($t, ['id' => $id, 'role' => 'player'], 0);
            if ($view['legal']) {
                $cmd = $play($view, $no);
                if ($cmd) {
                    partyMove($class, $t, $id, $cmd[0], $cmd[1] ?? []);
                    $moved = true;
                    break;
                }
            }
        }
        if (!$moved) {
            partySkip($class, $t);
        }
    }
    return [$e, $i, $t, $u, $class];
}
/** Hra sa dohrá, bank dostanú víťazi a žetóny sedia. */
function partyDone(string $what, array $out, int $stake = 100): void
{
    [$e, $i, $t, $u, $class] = $out;
    $win = $e->g['result']['win'] ?? [];
    $won = array_sum($e->g['result']['won'] ?? []);
    $human = 0;
    foreach ($u as $no => $id) {
        $human += $e->g['result']['won'][$no] ?? 0;
    }
    ok($win && $won === (int)$e->r['pot'] && partyChips($u) === count($u) * (10000 - $stake) + $human, "$what, krokov $i, víťaz " . implode(',', $win));
    $class::close($t);
}
$any = fn(array $a) => $a[array_rand($a)];

echo "Nové hry, pravidlá\n";

// ---- Posledná karta
[$t, $u, $c] = partyTable('uno', 3);
$set = function (array $g) use (&$c, &$t): void {
    $c::run($t, function ($e) use ($g): void {
        $e->g = $g + $e->g;
        $e->r['act_at'] = PHP_INT_MAX;
    });
};
$set(['turn' => 1, 'dir' => 1, 'color' => 'r', 'pile' => ['r5'], 'need' => 0, 'hands' => [1 => ['r7', 'b5', 'g1', 'wF', 'bD'], 2 => ['y1', 'yD', 'g2'], 3 => ['b1', 'b2', 'wF']]]);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'play', ['card' => 'g1'])) && rejected(fn() => partyMove($c, $t, $u[1], 'play', ['card' => 'wF', 'color' => 'r'])), 'posledná karta: nesprávna farba a +4 s kartou platnej farby neprejdú');
ok(rejected(fn() => partyMove($c, $t, $u[2], 'play', ['card' => 'y1'])), 'cudzí ťah neprejde');
$view = json_encode($c::view($t, ['id' => $u[2], 'role' => 'player'], 0));
ok(!str_contains($view, 'b5') && !str_contains($view, 'deck"') && str_contains($view, 'yD'), 'súper nevidí cudzie karty ani balíček');
partyMove($c, $t, $u[1], 'play', ['card' => 'b5']);
$set(['turn' => 1, 'color' => 'b', 'pile' => ['b5']]);
partyMove($c, $t, $u[1], 'play', ['card' => 'bD']);
$e = partyMove($c, $t, $u[2], 'play', ['card' => 'yD']);
ok($e->g['need'] === 4 && $e->g['turn'] === 3, 'karty +2 sa sčítavajú');
$e = partyMove($c, $t, $u[3], 'draw');
ok(count($e->g['hands'][3]) === 7 && $e->g['turn'] === 1 && !$e->g['need'], 'kto nemá čo priložiť, berie všetky trestné karty a nejde');
$set(['turn' => 1, 'color' => 'r', 'pile' => ['r1'], 'hands' => [1 => ['r7', 'r8'], 2 => ['y1', 'y2'], 3 => ['b1', 'wW']]]);
partyMove($c, $t, $u[1], 'play', ['card' => 'r7']);
$e = $c::run($t, function ($e) use ($u) { $e->act($u[3], ['action' => 'catch', 'hand' => $e->handId()]); return $e; });
ok(count($e->g['hands'][1]) === 3 && rejected(fn() => partyMove($c, $t, $u[2], 'catch')), 'kto neohlási poslednú kartu a nachytajú ho, berie dve');
$set(['turn' => 1, 'color' => 'r', 'pile' => ['r1'], 'hands' => [1 => ['rS'], 2 => ['y1', 'yR'], 3 => ['b9', 'wW']]]);
$e = partyMove($c, $t, $u[1], 'play', ['card' => 'rS']);
ok($e->r['stage'] === 'done' && $e->g['pts'][1] === 1 + 20 + 9 + 50 && partyChips($u) === 30000, 'víťaz dostane body za karty súperov a bank');
$c::close($t);
foreach ([[1, 5, 0], [2, 2, 1], [1, 1, 0]] as [$h, $b, $mode]) {
    partyDone('posledná karta s botmi', partyPlay('uno', $h, $b, fn($v) => $v['legal']['turn'] ? ($v['legal']['can'] ? ['play', ['card' => $any($v['legal']['can']), 'color' => 'g', 'say' => 1]] : ($v['hand']['drawn'] ? ['pass'] : ['draw'])) : null, ['mode' => $mode, 'goal' => 2]));
}

// ---- Prezident
[$t, $u, $c] = partyTable('prezident', 4);
$set(['turn' => 1, 'pile' => null, 'hands' => [1 => ['3c', '3d', '9s'], 2 => ['5c', '5h', '2s'], 3 => ['5d', '7h', '7c'], 4 => ['Ts', 'Td', 'As']]]);
$pr = fn(int $no, string $cards) => partyMove($c, $t, $u[$no], 'lay', ['cards' => $cards]);
ok(rejected(fn() => $pr(1, '3c,9s')) && rejected(fn() => partyMove($c, $t, $u[1], 'pass')), 'prezident: iba rovnaké karty a kto vynáša, nepasuje');
$pr(1, '3c,3d');
ok(rejected(fn() => $pr(2, '5c')) && rejected(fn() => $pr(2, '9s,9d')), 'treba rovnaký počet vlastných kariet');
$pr(2, '5c,5h');
$pr(3, '7h,7c');
$pr(4, 'Ts,Td');
partyMove($c, $t, $u[1], 'pass');
partyMove($c, $t, $u[2], 'pass');
$e = partyMove($c, $t, $u[3], 'pass');
ok($e->g['turn'] === 4 && $e->g['out'] === [] && !empty($e->g['pile']['old']), 'keď všetci pasujú, vynáša ten, kto dal najvyššie');
$e = $pr(4, 'As');
ok($e->g['order'] === [4] && $e->g['turn'] === 1, 'kto nemá karty, je prezident a hrá sa ďalej');
partyMove($c, $t, $u[1], 'pass');
$e = $pr(2, '2s');
ok($e->g['order'] === [4, 2] && $e->g['turn'] === 3 && !empty($e->g['pile']['old']), 'dvojka štich hneď ukončí');
$e = $pr(3, '5d');
ok($e->r['stage'] === 'show' && $e->g['shown']['gain'] === [4 => 3, 2 => 2, 3 => 1, 1 => 0], 'body podľa poradia');
$e = partySkip($c, $t);
ok($e->r['stage'] === 'swap' && $e->g['turn'] === 4 && count($e->g['hands'][4]) === 15 && count($e->g['hands'][1]) === 11, 'otrok odovzdá prezidentovi dve najlepšie karty');
$e = partyMove($c, $t, $u[4], 'swap', ['cards' => implode(',', array_slice($e->g['hands'][4], 0, 2))]);
ok($e->g['turn'] === 2 && $e->g['swaps'][0][2] === 1, 'viceprezident vracia jednu kartu');
$e = partySkip($c, $t);
ok($e->r['stage'] === 'play' && $e->g['turn'] === 4 && array_unique(array_map('count', $e->g['hands'])) === [1 => 13], 'po výmene majú všetci rovnako a vynáša prezident');
$c::close($t);
$lay = function (array $v) use ($any): array {
    $n = [];
    foreach ($v['hand']['mine'] as $x) {
        $n[$x[0]][] = $x;
    }
    if ($v['legal']['do'] === 'swap') {
        return ['swap', ['cards' => implode(',', array_slice($v['hand']['mine'], 0, $v['legal']['n']))]];
    }
    foreach ($n as $r => $x) {
        if (strpos(Prezident::RANKS, (string)$r) > $v['legal']['over'] && count($x) >= $v['legal']['n']) {
            return ['lay', ['cards' => implode(',', array_slice($x, 0, $v['legal']['n'] ?: count($x)))]];
        }
    }
    return ['pass'];
};
foreach ([[1, 2], [2, 4], [1, 6]] as [$h, $b]) {
    partyDone('prezident s botmi', partyPlay('prezident', $h, $b, $lay));
}

// ---- Kocky
ok(array_map(fn($x) => Kocky::score($x[0], $x[1]), [[2, [3, 3, 1, 3, 2]], [6, [4, 4, 4, 2, 1]], [6, [4, 4, 1, 2, 1]], [7, [2, 2, 2, 2, 5]], [8, [6, 6, 2, 2, 2]], [8, [6, 6, 6, 6, 6]], [9, [1, 3, 4, 5, 6]], [9, [1, 2, 3, 5, 6]], [10, [2, 3, 4, 5, 6]], [10, [1, 2, 3, 4, 6]], [11, [1, 1, 1, 1, 1]], [12, [1, 2, 3, 4, 6]]])
    === [9, 15, 0, 13, 25, 0, 30, 0, 40, 0, 50, 16], 'kocky: body za všetky kombinácie');
ok(Kocky::score(8, [4, 4, 4, 4, 4], true) === 25 && Kocky::score(10, [4, 4, 4, 4, 4], true) === 40, 'ďalších päť rovnakých sa dá použiť ako žolík');
[$t, $u, $c] = partyTable('kocky', 2);
$c::run($t, function ($e): void { $e->g['turn'] = 1; $e->r['act_at'] = PHP_INT_MAX; });
ok(rejected(fn() => partyMove($c, $t, $u[1], 'fill', ['cat' => 12])), 'bez hodu sa políčko nevyplní');
partyMove($c, $t, $u[1], 'roll');
$c::run($t, function ($e): void { $e->g['dice'] = [6, 6, 6, 1, 2]; });
$e = partyMove($c, $t, $u[1], 'roll', ['keep' => '012']);
ok(array_slice($e->g['dice'], 0, 3) === [6, 6, 6] && $e->g['rolls'] === 2, 'odložené kocky ostanú ležať');
partyMove($c, $t, $u[1], 'roll', ['keep' => '012']);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'roll', ['keep' => '012'])), 'viac ako tri hody nie');
$c::run($t, function ($e): void { $e->g['dice'] = [6, 6, 6, 6, 6]; $e->g['sheet'][1] = [11 => 50, 0 => 3, 1 => 6, 2 => 9, 3 => 12, 4 => 15]; });
ok(rejected(fn() => partyMove($c, $t, $u[1], 'fill', ['cat' => 10])), 'pri žolíkovi má prednosť vlastné číslo');
$e = partyMove($c, $t, $u[1], 'fill', ['cat' => 5]);
ok($e->g['pts'][1] === 95 + 30 + 100 + 35 && $e->g['turn'] === 2, 'bonus za päť rovnakých a za hornú polovicu');
$c::close($t);
partyDone('kocky s botmi', partyPlay('kocky', 1, 3, fn($v) => !$v['hand']['rolls'] ? ['roll'] : ['fill', ['cat' => array_key_first((array)$v['legal']['fill'])]]));

// ---- Pexeso
[$t, $u, $c] = partyTable('pexeso', 2, ['goal' => 12]);
$c::run($t, function ($e): void { $e->g['turn'] = 1; $e->r['act_at'] = PHP_INT_MAX; $e->g['cards'] = [...array_slice($e->g['cards'], 0, 0), ...array_map(fn($i) => 'x' . intdiv($i, 2), range(0, 23))]; });
partyMove($c, $t, $u[1], 'flip', ['i' => 0]);
$view = $c::view($t, ['id' => $u[2], 'role' => 'player'], 0)['hand'];
ok((array)$view['up'] === [0 => 'x0'] && rejected(fn() => partyMove($c, $t, $u[1], 'flip', ['i' => 0])), 'pexeso: vidno iba otočenú kartičku a tú istú druhý raz neotočíte');
$e = partyMove($c, $t, $u[1], 'flip', ['i' => 1]);
ok($e->g['pts'][1] === 1 && $e->g['turn'] === 1, 'kto nájde dvojicu, ide znova');
partyMove($c, $t, $u[1], 'flip', ['i' => 2]);
$e = partyMove($c, $t, $u[1], 'flip', ['i' => 5]);
ok($e->r['stage'] === 'show', 'nesprávnu dvojicu chvíľu vidno');
$e = partySkip($c, $t);
ok($e->g['turn'] === 2 && !$e->g['open'], 'potom ide ďalší');
$c::close($t);
partyDone('pexeso s botmi', partyPlay('pexeso', 1, 3, fn($v) => ['flip', ['i' => $any(array_values(array_diff(range(0, $v['hand']['size'] - 1), array_keys((array)$v['hand']['up']))))]]));

// ---- Piškvorky
[$t, $u, $c] = partyTable('piskvorky', 2, ['goal' => 2]);
$c::run($t, function ($e): void { $e->g['turn'] = $e->g['first'] = 1; $e->r['act_at'] = PHP_INT_MAX; });
foreach ([0, 1, 2, 3] as $k) {
    partyMove($c, $t, $u[1], 'put', ['i' => 14 + 14 * $k]);
    partyMove($c, $t, $u[2], 'put', ['i' => 200 + $k]);
}
ok(rejected(fn() => partyMove($c, $t, $u[1], 'put', ['i' => 200])), 'piškvorky: obsadené políčko neprejde');
$e = partyMove($c, $t, $u[1], 'put', ['i' => 14 + 56]);
ok(count($e->g['line']) === 5 && $e->g['pts'][1] === 1 && $e->r['stage'] === 'show', 'päť po uhlopriečke vyhráva partiu');
$e = partySkip($c, $t);
ok($e->g['turn'] === 2 && trim($e->g['cells'], '0') === '', 'ďalšiu partiu začína súper na čistej ploche');
$c::close($t);
foreach ([[1, 1, 0], [1, 3, 1]] as [$h, $b, $mode]) {
    partyDone('piškvorky s botmi', partyPlay('piskvorky', $h, $b, fn($v) => ['put', ['i' => $any(array_keys(str_split($v['hand']['cells']), '0', true))]], ['mode' => $mode]));
}

// ---- Lodičky
[$t, $u, $c] = partyTable('lodicky', 2);
$good = '0,20v,22v,24v,26v,28v,59,79,99,95';
ok(rejected(fn() => partyMove($c, $t, $u[1], 'ready', ['fleet' => '0,10,30,50,53,56,70,72,74,76'])) && rejected(fn() => partyMove($c, $t, $u[1], 'ready', ['fleet' => str_replace('0,20v', '8,20v', $good)])), 'lodičky: lode sa nedotýkajú a nevyčnievajú');
partyMove($c, $t, $u[1], 'ready', ['fleet' => $good]);
$e = partyMove($c, $t, $u[2], 'ready', ['fleet' => $good]);
ok($e->r['stage'] === 'play', 'keď sú všetci pripravení, strieľa sa');
$c::run($t, function ($e): void { $e->g['turn'] = 1; $e->r['act_at'] = PHP_INT_MAX; });
$view = $c::view($t, ['id' => $u[2], 'role' => 'player'], 0)['hand']['sea'];
ok(isset($view->{2}['fleet']) && !isset($view->{1}['fleet']), 'cudziu flotilu nevidno');
$e = partyMove($c, $t, $u[1], 'fire', ['to' => 2, 'i' => 59]);
ok($e->g['turn'] === 1 && $e->g['shots'][2][48] === 0 && $e->g['log'][count($e->g['log']) - 1]['sunk'] === 1, 'potopená loď odkryje vodu okolo a po zásahu sa ide znova');
$e = partyMove($c, $t, $u[1], 'fire', ['to' => 2, 'i' => 9]);
ok($e->g['turn'] === 2 && rejected(fn() => partyMove($c, $t, $u[2], 'fire', ['to' => 2, 'i' => 0])), 'po vode ide súper a na seba sa nestrieľa');
$c::close($t);
$shoot = fn($v, $no) => $v['legal']['do'] === 'place' ? ['ready', ['fleet' => implode(',', array_map(fn($s) => $s[0] . (count($s) > 1 && $s[1] - $s[0] > 1 ? 'v' : ''), $v['legal']['fleet']))]]
    : ['fire', ['to' => $v['legal']['to'][0], 'i' => $any(array_values(array_diff(range(0, 99), array_keys((array)$v['hand']['sea']->{$v['legal']['to'][0]}['shots']))))]];
partyDone('lodičky s botmi', partyPlay('lodicky', 1, 1, $shoot));
partyDone('lodičky štyria', partyPlay('lodicky', 2, 2, $shoot, ['mode' => 1]));

// ---- Postreh
[$t, $u, $c] = partyTable('postreh', 3, ['goal' => 5]);
$tap = fn(int $no, int $ms) => $c::run($t, function ($e) use ($u, $no, $ms) { $e->act($u[$no], ['action' => 'tap', 'ms' => $ms, 'hand' => $e->handId()]); return $e; });
$e = $tap(3, 200);
ok($e->g['times'][3] === -1, 'postreh: ťuknutie pred zelenou je ukvapené');
$c::run($t, function ($e): void { $e->r['act_at'] = $e->g['go'] = 0; });
$tap(1, 310);
ok(rejected(fn() => $tap(1, 100)), 'druhé ťuknutie sa neráta');
$e = $tap(2, 250);
ok($e->r['stage'] === 'show' && $e->g['pts'] === [1 => 2, 2 => 3, 3 => 0], 'najrýchlejší má tri body');
$c::close($t);
partyDone('postreh s botmi', partyPlay('postreh', 1, 4, fn($v) => $v['hand']['stage'] === 'go' ? ['tap', ['ms' => 333]] : null), 0);
