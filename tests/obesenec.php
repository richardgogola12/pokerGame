<?php
declare(strict_types=1);

echo "Obesenec, slová\n";
$bad = [];
foreach (Words::all() as $cat => $list) {
    foreach ($list as $w) {
        if (Words::clean($w, 45) === null || count(array_keys($list, $w, true)) > 1) {
            $bad[] = $w;
        }
    }
}
ok($bad === [], 'všetky slová majú iba písmená a medzery ' . implode(', ', $bad));
ok(Words::plain('Žltý kôň, ľad') === 'ZLTY KON, LAD' && Words::same('bryndzove HALUSKY', 'Bryndzové halušky') && !Words::same('', ' '), 'diakritika nerozhoduje');
ok(Words::clean('ab') === null && Words::clean('x1y2z3') === null && Words::clean('<b>tri</b>') === null && Words::clean('straße') === null && Words::clean('  dva   duby ') === 'dva duby', 'kontrola vymysleného slova');

/** Stôl s ľuďmi na miestach 1 až $n, hru začína miesto 1. */
function obesenec(int $n, string $word, int $stake = 100, array $more = []): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'ob-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', $more + ['code' => Auth::randomCode(10), 'name' => 'Ob', 'kind' => 'obesenec', 'entry' => $stake, 'goal' => 3, 'mode' => 0, 'owner_id' => $u[1], 'max_seats' => 6, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    // Všetci si sadnú naraz, aby hra začala s celým stolom.
    Obesenec::run($t, function (Obesenec $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    obWord($t, $word);
    return [$t, $u];
}
function obWord(int $t, string $word): void
{
    Obesenec::run($t, function (Obesenec $e) use ($word): void {
        $e->g['word'] = $word;
        $e->g['cat'] = 'Test';
        $e->g['turn'] = $e->g['first'] = $e->g['setter'] === 1 ? 2 : 1;
    });
}
$ob = fn(int $t, int $uid, string $what, string $text = '', int $to = 0) => Obesenec::run($t, function (Obesenec $e) use ($uid, $what, $text, $to): Obesenec {
    $e->act($uid, ['action' => $what, 'text' => $text, 'to' => $to, 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e;
});
$obLate = fn(int $t) => Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]) && Obesenec::run($t);

echo "Obesenec, priebeh\n";
[$t, $u] = obesenec(3, 'Ľalia žltá');
$view = Obesenec::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($view['hand']['word'] === [null, null, null, null, null, ' ', null, null, null, null] && !str_contains(json_encode($view, JSON_UNESCAPED_UNICODE), 'alia'), 'slovo hráči nevidia');
ok($purse($u[1]) === 9900 && $view['hand']['pot'] === 300, 'vklad ide do banku');
ok(rejected(fn() => $ob($t, $u[2], 'letter', 'A')), 'mimo poradia sa hádať nedá');
ok(rejected(fn() => $ob($t, $u[1], 'letter', 'AB')) && rejected(fn() => $ob($t, $u[1], 'letter', 'á')) && rejected(fn() => $ob($t, $u[1], 'cut')), 'iba jedno písmeno bez diakritiky');
$e = $ob($t, $u[1], 'letter', 'X');
ok($e->g['parts'][1] === 1 && $e->g['turn'] === 2, 'vedľa pridá časť postavy a ide ďalší');
$e = $ob($t, $u[2], 'letter', 'I');
ok($e->g['gain'][2] === 1 && $e->g['turn'] === 2 && $e->g['streak'] === 1, 'trafená samohláska je za bod a ide sa znova');
$e = $ob($t, $u[2], 'letter', 'L');
ok($e->g['gain'][2] === 7 && $e->r['stage'] === 'cut', 'tri spoluhlásky sú za šesť bodov a dávajú výber');
$view = Obesenec::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($view['hand']['word'][0] === 'Ľ' && $view['hand']['word'][1] === null && $view['legal'] === ['do' => 'cut', 'own' => false, 'to' => [1, 3]], 'odkryté písmená sú aj s mäkčeňom');
ok(rejected(fn() => $ob($t, $u[2], 'cut')) && rejected(fn() => $ob($t, $u[2], 'cut', '', 2)) && rejected(fn() => $ob($t, $u[2], 'cut', '', 5)), 'nemá čo odrezať a sebe ani prázdnemu miestu priviazať nemôže');
$e = $ob($t, $u[2], 'cut', '', 1);
ok($e->g['parts'][1] === 2 && $e->g['turn'] === 2, 'časť dostane súper');
$e = $ob($t, $u[2], 'letter', 'T');
ok($e->g['turn'] === 3 && $e->g['streak'] === 0, 'po troch písmenách ide ďalší');
ok(rejected(fn() => $ob($t, $u[3], 'letter', 'L')), 'to isté písmeno druhý raz nie');
$e = $ob($t, $u[3], 'solve', 'lalia zlata');
ok($e->g['parts'][3] === 2 && $e->g['turn'] === 1, 'zlé slovo stojí dve časti');
$e = $ob($t, $u[1], 'solve', 'LALIA ZLTA');
ok($e->g['pts'] === [1 => 8, 2 => 9, 3 => 0] && $e->r['stage'] === 'show', 'celé slovo dáva dva body za každé skryté písmeno');
ok(Obesenec::view($t, ['id' => $u[3], 'role' => 'player'], 0)['hand']['shown']['word'] === 'Ľalia žltá', 'po uhádnutí slovo vidia všetci');
$obLate($t);
obWord($t, 'husle');
$e = Obesenec::run($t, function (Obesenec $e): Obesenec { $e->g['parts'][1] = 5; $e->g['gain'][1] = 4; return $e; });
$e = $ob($t, $u[1], 'letter', 'Q');
ok($e->g['dead'] === [1] && $e->g['gain'][1] === 0 && $e->g['hung'][1] === 1 && $e->g['turn'] === 2, 'obesený príde o body z tohto slova');
$e = Obesenec::run($t, function (Obesenec $e): Obesenec { $e->g['parts'] = [1 => 6, 2 => 5, 3 => 5]; return $e; });
$ob($t, $u[2], 'letter', 'W');
$e = $ob($t, $u[3], 'letter', 'X');
ok($e->r['stage'] === 'show' && $e->g['shown']['by'] === null && count($e->g['dead']) === 3, 'keď visia všetci, slovo sa ukáže');
$obLate($t);
obWord($t, 'fujara');
$ob($t, $u[1], 'solve', 'fujara');
$obLate($t);
$e = Obesenec::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [1] && $purse($u[1]) === 10200 && $purse($u[2]) === 9900, 'po treťom slove berie bank ten s najviac bodmi');
ok(Db::one("SELECT played, won, net FROM poker_game_stats WHERE user_id=? AND game='obesenec'", [$u[1]]) === ['played' => 1, 'won' => 1, 'net' => 200], 'štatistika');
Obesenec::close($t);
ok($purse($u[1]) === 10200, 'zavretie po hre nič nepridá');

echo "Obesenec, vymyslené slová, časy a odchody\n";
[$t, $u] = obesenec(2, 'x', 0, ['mode' => 1]);
$e = Obesenec::run($t, function (Obesenec $e): Obesenec { $e->g['setter'] = $e->g['turn'] = $e->g['first'] = 1; return $e; });
ok($e->r['stage'] === 'set' && $e->g['total'] === 4, 'každý vymyslí rovnako veľa slov');
ok(rejected(fn() => $ob($t, $u[1], 'word', 'a1')) && rejected(fn() => $ob($t, $u[2], 'word', 'kocka')), 'zlé slovo a cudzie slovo sa odmietne');
$hint = fn(string $word, string $hint) => Obesenec::run($t, fn(Obesenec $e) => $e->act($u[1], ['action' => 'word', 'text' => $word, 'hint' => $hint, 'hand' => $e->handId(), 'seq' => $e->g['seq']]));
ok(rejected(fn() => $hint('Čmeliak', 'Veľký CMELIAK')) && rejected(fn() => $hint('veterný mlyn', 'melie ako mlyn')) && rejected(fn() => $hint('Čmeliak', 'č-m-e-l-i-a-k')), 'nápoveda nesmie prezradiť slovo');
$hint('Čmeliak', "  Bzučí\n<b>a je chlpatý</b> " . str_repeat('x', 90));
$v1 = Obesenec::view($t, ['id' => $u[1], 'role' => 'player'], 0);
$v2 = Obesenec::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($v1['hand']['secret'] === 'Čmeliak' && $v2['hand']['secret'] === '' && !str_contains(json_encode($v2, JSON_UNESCAPED_UNICODE), 'meliak') && $v2['hand']['turn'] === 2, 'slovo vidí iba ten, kto ho vymyslel, a sám neháda');
ok(str_starts_with($v2['hand']['hint'], 'Bzučí <b>a je chlpatý</b> xxx') && mb_strlen($v2['hand']['hint']) === Obesenec::HINT, 'nápovedu vidia všetci, najviac 60 znakov');
Obesenec::run($t, function (Obesenec $e): void { $e->g['parts'][2] = 5; });
$obLate($t);
$e = Obesenec::run($t, fn($e) => $e);
ok($e->r['stage'] === 'show' && $e->g['pts'][1] === Obesenec::SETTER, 'vypršaný čas pridá časť a za obeseného má body ten, kto slovo vymyslel');
$new = Db::insert('users', ['username' => 'ob-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10, 'created_at' => time()]);
Obesenec::run($t, fn($e) => $e->sit($new, 3));
$obLate($t);
$e = Obesenec::run($t, fn($e) => $e);
ok($e->g['pts'][3] === 0 && $e->g['setter'] === 2, 'bez žetónov sa dá pridať medzi slovami');
Obesenec::run($t, fn($e) => $e->leave($u[2]));
$e = Obesenec::run($t, fn($e) => $e);
ok($e->r['stage'] === 'play' && $e->g['setter'] === null && $e->g['hint'] === '' && count($e->g['players']) === 2, 'keď odíde ten, kto vymýšľa, slovo vyberie hra');
Obesenec::run($t, fn($e) => $e->leave($new));
$e = Obesenec::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [1], 'posledný pri stole vyhráva');
Obesenec::close($t);

[$t, $u] = obesenec(3, 'pes');
Obesenec::run($t, fn($e) => $e->leave($u[1]));
Obesenec::run($t, fn($e) => $e->kick(['id' => $u[1], 'role' => 'admin'], 2));
ok($purse($u[1]) === 9900 && $purse($u[2]) === 10000 && $purse($u[3]) === 10100, 'kto odíde, príde o vklad, odobratému sa vráti');
Obesenec::close($t);
[$t, $u] = obesenec(2, 'pes');
Obesenec::close($t);
ok($purse($u[1]) === 10000 && $purse($u[2]) === 10000, 'zavretie stola vráti vklady');

echo "Obesenec, boti\n";
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
foreach ([0, 1] as $mode) {
    $t = Tables::byCode(Tables::create($owner, ['kind' => 'obesenec', 'name' => 'Boti', 'stake' => 0, 'goal' => 5, 'mode' => $mode, 'seats' => 6, 'turn' => 20, 'bots' => 1, 'fun' => 1]))['id'];
    Obesenec::run($t, fn($e) => $e->sit($u[1], 1));
    $games = $solved = $words = 0;
    for ($i = 0; $i < 4000 && $games < 8; $i++) {
        Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]);
        Obesenec::run($t, function (Obesenec $e) use ($u, &$games, &$solved, &$words): void {
            if ($e->seats[1]['sit_out']) {
                $e->sitOut($u[1], false);
            }
            if ($e->r && $e->r['stage'] === 'show' && $e->g['seq'] !== ($GLOBALS['obSeen'] ?? 0)) {
                $GLOBALS['obSeen'] = $e->g['seq'];
                $words++;
                $solved += $e->g['shown']['by'] !== null;
            }
            $games += $e->r && $e->r['stage'] === 'done';
        });
    }
    ok($games >= 8 && $solved > $words / 2, "hry s botmi sa dohrávajú, uhádnuté $solved zo $words slov");
    Obesenec::close($t);
}
Obesenec::run($t = Tables::byCode(Tables::create($owner, ['kind' => 'obesenec', 'name' => 'Výmena', 'stake' => 0, 'goal' => 3, 'mode' => 0, 'seats' => 3, 'turn' => 20, 'bots' => 1]))['id'], fn($e) => $e->sit($u[1], 1));
$e = Obesenec::run($t, fn($e) => $e);
$swap = $e->g['turn'] === 1 || !isset($e->seats[3]) ? (isset($e->seats[2]) ? 2 : 3) : ($e->g['turn'] === 2 ? 3 : 2);
$swap = isset($e->seats[$swap]) ? $swap : 5 - $swap;
Obesenec::run($t, function (Obesenec $e) use ($new, $swap): void { $e->g['turn'] = 1; $e->g['pts'][$swap] = 7; $e->sit($new, $swap); });
$e = Obesenec::run($t, fn($e) => $e);
ok($e->g['players'][$swap] === $new && $e->g['pts'][$swap] === 7, 'človek prevezme miesto bota aj s bodmi');
Obesenec::close($t);

// Zmena stola uprostred hry nezmení, kto vymýšľa slová.
[$t, $u] = obesenec(2, 'mama', 0);
Obesenec::run($t, fn(Obesenec $e) => $e->configure(['id' => $u[1], 'role' => 'player'], ['name' => 'Ob nový', 'seats' => 6, 'turn' => 20, 'stake' => 0, 'goal' => 3, 'mode' => 1]));
Obesenec::run($t, function (Obesenec $e): void { $e->r['stage'] = 'show'; $e->r['act_at'] = 1; $e->g['done'] = 1; });
$e = Obesenec::run($t, fn($e) => $e);
ok($e->r['stage'] === 'play' && $e->g['setter'] === null, 'rozohraná hra dobehne podľa pôvodného nastavenia');
