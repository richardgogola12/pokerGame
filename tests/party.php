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

// ---- Zakázané slová
ok(count(Texty::tabu()) > 100 && !array_filter(Texty::tabu(), fn($b) => count($b) !== 5) && count(Texty::words()) > 70 && count(Texty::sentences()) > 75 && count(Texty::heroes()) > 100, 'texty hier sú úplné');
ok(Texty::caught('Je to pri mori', ['more']) === null && Texty::caught('mám veľa práce', ['práca']) === 'práca' && Texty::caught('snehový', ['sneh']) === 'sneh' && Texty::caught('biela guľa', ['mrkva']) === null, 'zakázané slovo sa spozná aj v inom tvare');
$bad = array_filter(array_keys(Texty::tabu()), fn($w) => !Texty::hit($w, $w) || !Texty::hit("je to $w", $w));
ok(!$bad && Texty::hit('dovolenku', 'dovolenka') && !Texty::hit('most', 'mast'), 'uhádnuté slovo sa spozná aj s preklepom');
[$t, $u, $c] = partyTable('tabu', 3);
$e = $c::run($t, fn($e) => $e);
$who = $e->g['who'];
$else = $who === 1 ? 2 : 1;
ok($e->g['teams'] === null && rejected(fn() => partyMove($c, $t, $u[$else], 'start')), 'tabu: traja hrajú každý za seba a začína opisujúci');
partyMove($c, $t, $u[$who], 'start');
$set(['word' => 'zubár', 'bans' => ['zub', 'vŕtať', 'bolesť', 'lekár', 'ústa']]);
$see = function (int $no) use (&$c, &$t, &$u): array {
    return $c::view($t, ['id' => $u[$no], 'role' => 'player'], 0);
};
ok($see($who)['hand']['word'] === 'zubár' && $see($else)['hand']['word'] === null, 'slovo vidí iba ten, kto opisuje');
ok(rejected(fn() => partyMove($c, $t, $u[$who], 'clue', ['text' => 'Chodí sa k nemu so zubmi'])) && rejected(fn() => partyMove($c, $t, $u[$else], 'clue', ['text' => 'ahoj'])), 'zakázané slovo ani cudzia nápoveda neprejdú');
partyMove($c, $t, $u[$who], 'clue', ['text' => 'Sedíte v kresle a bojíte sa']);
partyMove($c, $t, $u[$else], 'guess', ['text' => 'holič']);
$e = partyMove($c, $t, $u[$else], 'guess', ['text' => 'ZUBAR']);
ok($e->g['pts'][$who] === 1 && $e->g['pts'][$else] === 1 && $e->g['word'] !== 'zubár', 'bod má ten, kto uhádol, aj ten, kto opisoval');
for ($i = 0; $i < 3; $i++) {
    partyMove($c, $t, $u[$who], 'skip');
}
ok(rejected(fn() => partyMove($c, $t, $u[$who], 'skip')), 'preskočiť sa dá trikrát');
$c::close($t);
[$t, $u, $c] = partyTable('tabu', 5, ['mode' => 1]);
$e = $c::run($t, fn($e) => $e);
$who = $e->g['who'];
$foe = array_search(1 - $e->g['side'], $e->g['teams'], true);
$mate = array_values(array_diff(array_keys($e->g['teams'], $e->g['side'], true), [$who]))[0];
partyMove($c, $t, $u[$who], 'start');
ok($see($foe)['hand']['word'] !== null && $see($mate)['hand']['word'] === null, 'súperi kartu vidia a strážia, spoluhráč nie');
partyMove($c, $t, $u[$who], 'hit');
partyMove($c, $t, $u[$who], 'hit');
$e = partyMove($c, $t, $u[$foe], 'ban');
ok($e->g['pts'][$mate] === 1 && $e->g['pts'][$foe] === 0 && rejected(fn() => partyMove($c, $t, $u[$mate], 'ban')), 'bod má celé družstvo a zakázané slovo ho berie');
$c::close($t);
$tabu = fn($v) => ['start' => ['start'], 'describe' => $v['hand']['card'] < 4 ? ['hit', ['by' => 1 + $v['me']['seat'] % 2]] : null][$v['legal']['do'] ?? ''] ?? null;
partyDone('tabu dvaja', partyPlay('tabu', 2, 0, $tabu, ['mode' => 1]));
partyDone('tabu siedmi', partyPlay('tabu', 7, 0, $tabu, ['mode' => 1]));

// ---- Klamár a Doplň vetu
[$t, $u, $c] = partyTable('klamar', 3);
$set(['word' => 'geleta', 'truth' => 'drevená nádoba, do ktorej sa na salaši dojí']);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'write', ['text' => 'Drevená nádoba do ktorej sa na salaši dojí.'])) && !str_contains(json_encode($see(1)), 'dojí'), 'klamár: pravda sa napísať nedá a pred hlasovaním ju nevidno');
partyMove($c, $t, $u[1], 'write', ['text' => 'Taliansky dezert']);
$c::run($t, function ($e) use ($u): void { $e->act($u[2], ['action' => 'write', 'text' => 'taliansky dezert.', 'hand' => $e->handId()]); });
$e = partyMove($c, $t, $u[3], 'write', ['text' => 'druh tanca']);
ok($e->r['stage'] === 'pick' && count($e->g['list']) === 3, 'rovnaké výmysly sa spoja');
$at = fn(string $x) => array_search($x, array_column($e->g['list'], 0), true);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'pick', ['i' => $at('taliansky dezert')])) && !str_contains(json_encode($see(1)['hand']['list']), '"by"'), 'za vlastný význam sa nehlasuje a autorov nevidno');
partyMove($c, $t, $u[1], 'pick', ['i' => $at($e->g['truth'])]);
partyMove($c, $t, $u[2], 'pick', ['i' => $at('druh tanca')]);
$e = partyMove($c, $t, $u[3], 'pick', ['i' => $at('taliansky dezert')]);
ok($e->g['pts'] === [1 => 3, 2 => 1, 3 => 1], 'dva body za pravdu a bod za každého nachytaného');
$c::close($t);
$write = fn($v, $no) => $v['legal']['do'] === 'write' ? ($v['hand']['my'] ? null : ['write', ['text' => 'pokus ' . str_repeat(chr(96 + $no), 9)]]) : ($v['hand']['vote'] !== null ? null : ['pick', ['i' => $any(array_keys(array_filter($v['hand']['list'], fn($x) => !$x['mine'])))]]);
partyDone('klamár', partyPlay('klamar', 5, 0, $write));
partyDone('klamár, nikto nepíše', partyPlay('klamar', 3, 0, fn() => null));
[$t, $u, $c] = partyTable('vety', 3);
foreach ([1, 2, 3] as $no) {
    $e = partyMove($c, $t, $u[$no], 'write', ['text' => "vtip $no"]);
}
$at = fn(int $no) => array_search($no, array_column($e->g['list'], 1), true);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'pick', ['i' => $at(1)])), 'vety: za seba sa nehlasuje');
partyMove($c, $t, $u[1], 'pick', ['i' => $at(2)]);
partyMove($c, $t, $u[2], 'pick', ['i' => $at(3)]);
$e = partyMove($c, $t, $u[3], 'pick', ['i' => $at(2)]);
ok($e->g['pts'] === [1 => 0, 2 => 3, 3 => 1], 'bod za hlas a bod navyše pre najlepšiu vetu');
$c::close($t);
partyDone('doplň vetu', partyPlay('vety', 6, 0, $write));

// ---- Písmenká
[$t, $u, $c] = partyTable('scrabble', 2);
$set(['turn' => 1, 'racks' => [1 => 'KNIHA?A', 2 => 'STOLYBE']]);
$put = fn(int $no, string $cells) => partyMove($c, $t, $u[$no], 'lay', ['cells' => $cells]);
ok(array_sum(array_column(Scrabble::TILES, 0)) === 100 && rejected(fn() => $put(1, '0K,1N,2I,3H,4A')) && rejected(fn() => $put(1, '110H,111K,112N,113I,114A')) && rejected(fn() => $put(1, '110K,111O,112S,113A')), 'písmenká: prvé slovo cez stred, zo slovníka a z vlastných písmen');
$e = $put(1, '108K,109N,110I,111H,112A');
ok($e->g['pts'][1] === 2 * (4 + 1 + 1 + 3 + 1) && strlen($e->g['racks'][1]) === 7, 'body s násobkom písmena aj slova');
ok(rejected(fn() => $put(2, '0S,1T,2O,3L')) && rejected(fn() => $put(2, '113S,114T')), 'slovo musí nadviazať a predĺženie musí dávať zmysel');
$set(['racks' => [1 => 'STOLYBE', 2 => 'LSTOYBE']]);
$e = $put(2, '95L,125S,140T');
ok($e->g['pts'][2] === 7 && $e->g['last']['words'] === ['LIST'], 'nové slovo cez písmeno na ploche');
$see(1)['hand']['rack'] === 'STOLYBE' && ok(!str_contains(json_encode($see(1)), json_encode($e->g['racks'][2])), 'cudzie písmená nevidno');
$e = partyMove($c, $t, $u[1], 'swap', ['letters' => 'YB']);
ok(strlen($e->g['racks'][1]) === 7 && $e->g['turn'] === 2, 'výmena písmen stojí ťah');
$set(['turn' => 2, 'bag' => '', 'racks' => [1 => 'KO', 2 => 'Y']]);
$e = $put(2, '155Y');
ok($e->r['stage'] === 'done' && $e->g['pts'][2] === 7 + 7 + 3 && $e->g['pts'][1] === 17, 'kto minie posledné písmeno, dostane hodnotu zvyšných');
$c::close($t);
$t0 = microtime(true);
partyDone('písmenká s botmi', partyPlay('scrabble', 1, 3, fn($v) => ['pass']));
partyDone('krátke písmenká', partyPlay('scrabble', 1, 1, fn($v) => $v['legal']['swap'] ? ['swap', ['letters' => $v['hand']['rack'][0]]] : ['pass'], ['goal' => 1]));
echo '    čas ' . round(microtime(true) - $t0, 1) . " s\n";

// ---- Kto som
[$t, $u, $c] = partyTable('ktosom', 3);
$set(['turn' => 1, 'hero' => [1 => 'Homer Simpson', 2 => 'Krtko', 3 => 'Drakula']]);
$h = (array)$see(1)['hand']['hero'];
ok($h[1] === null && $h[2] === 'Krtko' && $h[3] === 'Drakula' && !str_contains(json_encode($see(1)), 'Homer'), 'kto som: vlastnú postavu nevidno');
partyMove($c, $t, $u[1], 'ask', ['text' => 'Som človek?']);
partyMove($c, $t, $u[2], 'answer', ['say' => 'y']);
$e = partyMove($c, $t, $u[3], 'answer', ['say' => 'y']);
ok($e->g['turn'] === 1 && $e->g['notes'][1] === [['Som človek?', 'y']], 'po áno sa pýta ďalej');
partyMove($c, $t, $u[1], 'ask', ['text' => 'Som žena?']);
partyMove($c, $t, $u[2], 'answer', ['say' => 'n']);
$e = partyMove($c, $t, $u[3], 'answer', ['say' => 'n']);
ok($e->g['turn'] === 2, 'po nie ide ďalší');
$e = partyMove($c, $t, $u[2], 'guess', ['text' => 'krtek']);
ok($e->g['done'] === [] && $e->g['turn'] === 3, 'zlý tip stojí ťah');
$e = partyMove($c, $t, $u[3], 'guess', ['text' => 'dracula']);
ok($e->g['done'] === [3] && $e->g['turn'] === 1, 'preklep v mene nevadí');
$e = partyMove($c, $t, $u[1], 'guess', ['text' => 'homer simpson']);
ok($e->r['stage'] === 'show' && $e->g['pts'] === [1 => 2, 2 => 0, 3 => 3], 'skorší má viac bodov');
$c::close($t);
$names = Texty::heroes();
ok(!array_filter($names, fn($n) => !Texty::person(explode('/', $n)[0], $n)) && !Texty::person('Peter', 'Peter Sagan') && Texty::person('Sagan', 'Peter Sagan'), 'mená postáv sa spoznajú, krstné meno nestačí');
$who = fn($v) => match (true) {
    $v['legal']['do'] === 'answer' => ($v['hand']['say'] ?? null) === null ? ['answer', ['say' => $any(['y', 'n', 'n', 'x'])]] : null,
    random_int(0, 3) === 0 => ['guess', ['text' => 'ktosi']],
    default => ['ask', ['text' => 'Som to ja?']],
};
partyDone('kto som', partyPlay('ktosom', 4, 0, $who));
partyDone('kto som naživo', partyPlay('ktosom', 2, 0, fn($v) => ['told', ['say' => $any(['y', 'n'])]], ['mode' => 1, 'goal' => 2]));

// ---- Dve pravdy a lož
[$t, $u, $c] = partyTable('pravdy', 3);
$three = ['a' => 'Mám psa.', 'b' => 'Bol som v Peru.', 'c' => 'Viem hrať na husle.', 'lie' => 1];
ok(rejected(fn() => partyMove($c, $t, $u[1], 'write', ['c' => 'mám psa.'] + $three)), 'pravdy: vety musia byť rôzne');
foreach ([1, 2, 3] as $no) {
    $e = partyMove($c, $t, $u[$no], 'write', $three);
}
$who = $e->g['who'];
[$texts, $lie] = $e->g['sets'][$who];
[$a, $b] = array_values(array_diff([1, 2, 3], [$who]));
ok($texts[$lie] === 'Bol som v Peru.' && $see($a)['hand']['shown'] === null && rejected(fn() => partyMove($c, $t, $u[$who], 'pick', ['i' => 0])), 'lož nevidno a o sebe sa nehlasuje');
partyMove($c, $t, $u[$a], 'pick', ['i' => $lie]);
$e = partyMove($c, $t, $u[$b], 'pick', ['i' => ($lie + 1) % 3]);
ok($e->r['stage'] === 'show' && $e->g['pts'][$a] === 1 && $e->g['pts'][$b] === 0 && $e->g['pts'][$who] === 1, 'bod za odhalenie aj za nachytaného');
$c::close($t);
partyDone('dve pravdy a lož', partyPlay('pravdy', 5, 0, fn($v) => $v['legal']['do'] === 'write' ? ['write', $three] : ($v['hand']['vote'] === null ? ['pick', ['i' => random_int(0, 2)]] : null), ['goal' => 2]));

// ---- Mafia
[$t, $u, $c] = partyTable('mafia', 7);
$set(['roles' => [1 => 'mafia', 2 => 'mafia', 3 => 'doktor', 4 => 'detektiv', 5 => 'obcan', 6 => 'obcan', 7 => 'obcan']]);
$night = fn(array $p) => array_map(fn($no, $to) => $c::run($t, function ($e) use ($u, $no, $to): void { $e->act($u[$no], ['action' => 'pick', 'to' => $to, 'hand' => $e->handId()]); }), array_keys($p), $p);
partySkip($c, $t);
ok((array)$see(1)['hand']['roles'] === [1 => 'mafia', 2 => 'mafia'] && (array)$see(5)['hand']['roles'] === [5 => 'obcan'], 'mafia sa pozná, občan pozná iba seba');
ok(rejected(fn() => Mafia::hush($t, $u[5])), 'v noci sa nepíše');
$night([1 => 5, 2 => 5, 3 => 5, 4 => 1, 5 => 1, 6 => 1, 7 => 1]);
$e = $c::run($t, fn($e) => $e);
ok($e->r['stage'] === 'dawn' && !$e->g['dead'] && $e->g['news']['kind'] === 'saved' && (array)$see(4)['hand']['known'] === [1 => true] && !(array)$see(5)['hand']['known'], 'doktor zachránil a detektív vie svoje');
partySkip($c, $t);
$night2 = fn() => array_map(fn($no) => $c::run($t, function ($e) use ($u, $no): void { $e->act($u[$no], ['action' => 'ready', 'hand' => $e->handId()]); }), [1, 2, 3, 4, 5, 6, 7]);
$night2();
$night([1 => 3, 2 => 3, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 0]);
$e = $c::run($t, fn($e) => $e);
ok($e->r['stage'] === 'verdict' && isset($e->g['dead'][1]) && $e->g['news']['role'] === 'mafia', 'mesto vyhlasovalo mafiu');
ok(rejected(fn() => Mafia::hush($t, $u[1])) && count((array)$see(1)['hand']['roles']) === 7 && $see(1)['legal'] === null, 'vyradený mlčí a vidí všetko');
partySkip($c, $t);
ok(!in_array(5, $see(3)['legal']['to'], true), 'doktor nechráni dvakrát po sebe toho istého');
$night([2 => 4, 3 => 3, 4 => 2, 5 => 2, 6 => 2, 7 => 2]);
partySkip($c, $t);
partySkip($c, $t);
$night([2 => 0, 3 => 2, 5 => 2, 6 => 2, 7 => 0]);
$e = $c::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [3, 4, 5, 6, 7] && array_sum($e->g['result']['won']) === 700, 'mesto vyhráva, delí sa aj s vyradenými');
$c::close($t);
$maf = fn($v) => $v['hand']['pick'] !== null ? null : ($v['legal']['do'] === 'day' ? ['ready'] : ($v['legal']['to'] ? ['pick', ['to' => $any($v['legal']['to'])]] : null));
foreach ([4, 5, 7, 9] as $n) {
    partyDone("mafia $n", partyPlay('mafia', $n, 0, $maf));
}

// ---- Kvíz
$q = Otazky::all();
ok(count($q) > 130 && !array_filter($q, fn($x) => count($x[1]) !== 4 || count(array_unique($x[1])) !== 4) && count(array_unique(array_column($q, 0))) === count($q), 'kvíz: otázok ' . count($q));
[$t, $u, $c] = partyTable('kviz', 2);
$e = $c::run($t, fn($e) => $e);
$good = $e->g['good'];
ok(!str_contains(json_encode($see(1)['hand']), 'good'), 'správnu odpoveď vopred nevidno');
partyMove($c, $t, $u[1], 'pick', ['i' => $good]);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'pick', ['i' => $good])), 'odpoveď sa nemení');
$e = partyMove($c, $t, $u[2], 'pick', ['i' => ($good + 1) % 4]);
ok($e->g['pts'] === [1 => 10, 2 => 0] && $see(2)['hand']['shown']['good'] === $good, 'rýchla správna odpoveď má desať bodov');
$c::close($t);
partyDone('kvíz s botmi', partyPlay('kviz', 1, 5, fn($v) => ['pick', ['i' => 0]]));

// ---- Magnát
[$t, $u, $c] = partyTable('monopoly', 3);
$set(['turn' => 1, 'cash' => [1 => 1000, 2 => 500, 3 => 60], 'own' => [1 => 1, 3 => 2, 23 => 1, 22 => 1], 'homes' => [22 => 1, 23 => 2]]);
ok(rejected(fn() => partyMove($c, $t, $u[1], 'home', ['i' => 1])) && rejected(fn() => partyMove($c, $t, $u[1], 'home', ['i' => 23])), 'magnát: stavia sa iba na celej farbe a rovnomerne');
$e = partyMove($c, $t, $u[1], 'home', ['i' => 22]);
ok($e->g['homes'][22] === 2 && $e->g['cash'][1] === 1000 - 180, 'dom stojí polovicu ceny mesta');
$e = partyMove($c, $t, $u[1], 'offer', ['i' => 3, 'sum' => 200]);
ok($e->g['turn'] === 2 && $e->r['stage'] === 'offer', 'ponuka ide majiteľovi');
$e = partyMove($c, $t, $u[2], 'yes');
ok($e->g['own'][3] === 1 && $e->g['cash'][2] === 700 && $e->g['turn'] === 1 && rejected(fn() => partyMove($c, $t, $u[1], 'offer', ['i' => 3, 'sum' => 20])), 'obchod prebehne a ťah pokračuje');
$rent = (fn(int $i) => $this->rent($i));
ok($rent->call($e, 1) === 12 && $rent->call($e, 23) === 40 * 9, 'nájom za celú farbu a s domami');
(fn() => $this->pay(2, 2000, 1))->call($e);
ok($e->g['out'] === [2] && $e->g['cash'][2] === 0 && !in_array(2, $e->g['own'], true), 'kto nemá na zaplatenie, končí a mestá sa vrátia banke');
$c::close($t);
$mono = fn($v) => match ($v['legal']['do']) { 'buy' => ['buy'], 'offer' => [$any(['yes', 'no'])], default => (array)$v['legal']['sites'] ? ['home', ['i' => array_key_first((array)$v['legal']['sites'])]] : ['roll'] };
foreach ([[1, 1, 60], [2, 4, 25], [1, 3, 10]] as [$h, $b, $goal]) {
    partyDone('magnát s botmi', partyPlay('monopoly', $h, $b, $mono, ['goal' => $goal]));
}

// ---- Odchody, pauzy a náhradníci uprostred hry
echo "Nové hry, odchody uprostred hry\n";
foreach (Tables::PARTY as $kind) {
    $trouble = null;
    $bots = !defined(Tables::ROOMS[$kind] . '::BOTLESS');
    for ($try = 0; $try < 6 && !$trouble; $try++) {
        $class = Tables::ROOMS[$kind];
        $n = max($class::MIN_SEATS + 1, min($class::MAX_SEATS, 4));
        $n = min($n, $class::MAX_SEATS);
        [$t, $u, $c] = partyTable($kind, $n, $try % 2 ? ['stake' => 0] : []);
        try {
            $steps = random_int(1, 40);
            for ($i = 0; $i < $steps + 60; $i++) {
                partySkip($c, $t);
                $no = array_rand($u);
                if ($i >= $steps && $i % 6 === 0) {
                    $c::run($t, function ($e) use ($u, $no, $i): void {
                        if (isset($e->seats[$no])) {
                            $i % 4 ? $e->leave($u[$no]) : $e->sitOut($u[$no], (bool)random_int(0, 1));
                        } else {
                            $e->sit($u[$no], $no);
                        }
                    });
                }
                foreach ($u as $id) {
                    $c::view($t, ['id' => $id, 'role' => 'player'], 0);
                }
            }
        } catch (GameError $x) {
            // odmietnuté sadnutie alebo pauza nie je chyba
        } catch (Throwable $x) {
            $trouble = get_class($x) . ' ' . $x->getMessage() . ' ' . basename($x->getFile()) . ':' . $x->getLine();
        }
        $c::close($t);
        $sum = partyChips($u) - (int)Db::value("SELECT COALESCE(SUM(amount),0) FROM poker_game_transactions WHERE kind='level' AND user_id IN (" . implode(',', $u) . ')');
        if ($sum !== 10000 * count($u) && $try % 2) {
            $trouble = "žetóny $sum";
        } elseif ($sum > 10000 * count($u)) {
            $trouble = "pribudli žetóny $sum";
        }
    }
    ok(!$trouble, $kind . ($trouble ? ": $trouble" : ''));
}
