<?php
declare(strict_types=1);

echo "Meno, mesto, zviera, vec\n";
function mesto(int $n, int $stake = 100, int $mode = 0): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'me-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Me', 'kind' => 'mesto', 'entry' => $stake, 'goal' => 3, 'mode' => $mode, 'owner_id' => $u[1], 'max_seats' => 8, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 90, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Mesto::run($t, function (Mesto $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    Mesto::run($t, function (Mesto $e): void {
        if ($e->r) {
            $e->g['letter'] = 'K';
        }
    });
    return [$t, $u];
}
$me = fn(int $t, int $uid, string $what, array $more = []) => Mesto::run($t, function (Mesto $e) use ($uid, $what, $more): Mesto {
    $e->act($uid, $more + ['action' => $what, 'hand' => $e->handId()]);
    return $e;
});
$meTick = function (int $t): Mesto {
    Mesto::run($t, function (Mesto $e): void {
        $e->r['act_at'] = 0;
    });
    return Mesto::run($t, fn($e) => $e);
};
$meView = fn(int $t, int $uid) => Mesto::view($t, Db::one('SELECT * FROM poker_game_users WHERE id=?', [$uid]), 0);

[$t, $u] = mesto(1);
ok(Mesto::run($t, fn($e) => $e->r) === null, 'jeden hráč nestačí');
[$t, $u] = mesto(4);
ok($purse($u[1]) === 9900 && rejected(fn() => $me($t, $u[1], 'finish', ['text' => "Karol\nKošice\nkoza"])) && rejected(fn() => $me($t, $u[1], 'finish', ['text' => "Karol\nKošice\nkoza\nstôl"])), 'hotovo sa dá iba s úplným papierom na správne písmeno');
$me($t, $u[2], 'save', ['text' => "katka\nKOSICE\nKoza\nDrevo\nnavyše"]);
$v = $meView($t, $u[1]);
ok($v['hand']['sheet'] === null && !str_contains(json_encode($v), 'KOSICE') && $v['seats'][1]['filled'] === 4 && $meView($t, $u[2])['hand']['mine'] === ['katka', 'KOSICE', 'Koza', 'Drevo'], 'cudzie odpovede počas písania nevidno');
ok(rejected(fn() => $me($t, $u[2], 'object', ['seat' => 1, 'cat' => 0])), 'počas písania sa nenamieta');
$e = $me($t, $u[1], 'finish', ['text' => "Karol\nKošice\nkrokodíl\nkľúč"]);
ok($e->g['first'] === 1 && $e->r['act_at'] <= microtime(true) * 1000 + 10000 && rejected(fn() => $me($t, $u[1], 'save', ['text' => 'x'])), 'prvý hotový nechá ostatným 10 sekúnd a svoj papier už nemení');
$me($t, $u[3], 'save', ['text' => "Kamil\n\nkoza\n\x00\tkriedla  biela"]);
$e = $meTick($t);
ok($e->r['stage'] === 'check' && $e->g['sheet'][3][3] === 'kriedla biela' && $e->g['sheet'][4] === ['', '', '', ''], 'po čase idú na stôl uložené odpovede');
ok(rejected(fn() => $me($t, $u[1], 'object', ['seat' => 1, 'cat' => 0])) && rejected(fn() => $me($t, $u[1], 'object', ['seat' => 2, 'cat' => 3])) && rejected(fn() => $me($t, $u[1], 'object', ['seat' => 2, 'cat' => 9])), 'proti sebe, neplatnej ani neexistujúcej odpovedi sa nenamieta');
$me($t, $u[2], 'object', ['seat' => 1, 'cat' => 3]);
ok(!in_array('1:3', $meView($t, $u[2])['hand']['bad'], true), 'jedna námietka z troch nestačí');
$me($t, $u[3], 'object', ['seat' => 1, 'cat' => 3]);
ok(in_array('1:3', $meView($t, $u[2])['hand']['bad'], true), 'dve z troch odpoveď zamietnu');
$me($t, $u[4], 'object', ['seat' => 1, 'cat' => 0]);
$me($t, $u[4], 'object', ['seat' => 1, 'cat' => 0]);
foreach ([1, 2, 3] as $no) {
    $me($t, $u[$no], 'done');
}
$e = $me($t, $u[4], 'done');
ok($e->r['stage'] === 'show' && $e->g['shown']['points'] === [1 => [10, 5, 10, 0], 2 => [10, 5, 5, 0], 3 => [10, 0, 5, 15], 4 => [0, 0, 0, 0]] && $e->g['pts'] === [1 => 25, 2 => 20, 3 => 30, 4 => 0], 'body za jedinečné, rovnaké a jediné odpovede');
$e = $meTick($t);
ok($e->r['stage'] === 'write' && $e->g['round'] === 2 && $e->g['sheet'][1] === ['', '', '', ''] && strlen($e->g['letters']) === 2, 'ďalšie písmeno, prázdny papier');
$meTick($t);
$meTick($t);
$meTick($t);
$meTick($t);
$meTick($t);
$e = $meTick($t);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [3] && $purse($u[3]) === 10300 && $purse($u[1]) === 9900, 'najviac bodov berie bank');

[$t, $u] = mesto(2, 0, 1);
$seven = implode("\n", ['Karol', 'Košice', 'koza', 'kľúč', 'kapusta', 'koláč', 'kuchár']);
$me($t, $u[1], 'finish', ['text' => $seven]);
$e = $me($t, $u[2], 'finish', ['text' => $seven]);
ok($e->r['stage'] === 'check' && count($e->g['sheet'][1]) === 4, 'keď sú hotoví všetci, nečaká sa a kategórie sú vždy štyri, aj pri stole zo staršej verzie');
// Hra rozohratá pred verziou 2.9.0 môže mať na papieri ešte sedem odpovedí.
Mesto::run($t, function (Mesto $e): void { $e->g['cats'] = 7; $e->g['sheet'][1] = $e->g['sheet'][2] = [...$e->g['sheet'][1], 'kapusta', 'koláč', 'kuchár']; });
ok(Mesto::view($t, ['id' => $u[1], 'role' => 'player'], 0)['hand']['cats'] === ['Meno', 'Mesto', 'Zviera', 'Vec'], 'hráči vidia štyri kategórie');
$me($t, $u[1], 'object', ['seat' => 2, 'cat' => 0]);
$me($t, $u[1], 'done');
$e = $me($t, $u[2], 'done');
ok($e->g['shown']['gain'] === [1 => 30, 2 => 15], 'vo dvojici stačí námietka súpera');

[$t, $u] = mesto(3);
$me($t, $u[1], 'finish', ['text' => "Karol\nKošice\nkoza\nkľúč"]);
$me($t, $u[2], 'finish', ['text' => "Karol\nKošice\nkoza\nkľúč"]);
Mesto::run($t, fn($e) => $e->leave($u[3]));
$e = Mesto::run($t, fn($e) => $e);
ok($e->r['stage'] === 'check', 'na toho, kto odišiel, sa nečaká');
Mesto::run($t, fn($e) => $e->leave($u[1]));
$e = Mesto::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $purse($u[2]) === 10200, 'posledný hráč berie bank');
Mesto::close($t);
[$t, $u] = mesto(3);
Mesto::close($t);
ok($purse($u[1]) === 10000 && $purse($u[3]) === 10000, 'zatvorenie stola vráti vklady');
