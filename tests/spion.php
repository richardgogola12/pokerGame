<?php
declare(strict_types=1);

echo "Kto je špión\n";
ok(count(Miesta::names()) >= 40 && !array_filter(Miesta::names(), fn($p) => count(Miesta::roles($p)) !== 7 || !str_contains($p, ' ')), 'každé miesto má sedem rol');

/** Špiónom bude miesto 2, jeho rolu dostane pôvodný špión. */
function spyTwo(Spion $e): void
{
    if ($e->g['spy'] !== 2) {
        $e->g['roles'][$e->g['spy']] = $e->g['roles'][2];
        unset($e->g['roles'][2]);
        $e->g['spy'] = 2;
    }
}

function spion(int $n, int $stake = 100, int $mode = 0): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'sp-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Sp', 'kind' => 'spion', 'entry' => $stake, 'goal' => 3, 'mode' => $mode, 'owner_id' => $u[1], 'max_seats' => 8, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 300, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Spion::run($t, function (Spion $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    Spion::run($t, function (Spion $e): void {
        if (!$e->r) {
            return; // dvaja hru nezačnú
        }
        $e->g['turn'] = 1;
        spyTwo($e);
    });
    return [$t, $u];
}
$sp = fn(int $t, int $uid, string $what, array $more = []) => Spion::run($t, function (Spion $e) use ($uid, $what, $more): Spion {
    $e->act($uid, $more + ['action' => $what, 'hand' => $e->handId(), 'seq' => $e->g['seq']]);
    return $e;
});
$spTick = function (int $t, bool $end = false): Spion {
    Spion::run($t, function (Spion $e) use ($end): void {
        $e->r['act_at'] = 0;
        if ($end) {
            $e->g['until'] = 0;
        }
    });
    return Spion::run($t, fn($e) => $e);
};
$spView = fn(int $t, int $uid) => Spion::view($t, Db::one('SELECT * FROM poker_game_users WHERE id=?', [$uid]), 0);

[$t, $u] = spion(2);
ok(Spion::run($t, fn($e) => $e->r) === null, 'dvaja nestačia');
[$t, $u] = spion(8);
$roles = Spion::run($t, fn($e) => $e->g['roles']);
ok(count($roles) === 7 && count(array_unique($roles)) === 7 && !isset($roles[2]), 'pri ôsmich hráčoch má každý okrem špióna inú rolu');
[$t, $u] = spion(4);
$a = $spView($t, $u[1])['hand'];
$b = $spView($t, $u[2])['hand'];
$loc = Spion::run($t, fn($e) => $e->g['loc']);
ok($a['mine']['loc'] === $loc && $a['mine']['role'] !== '' && $b['mine'] === ['spy' => true] && in_array($loc, $b['list'], true) && count($b['list']) === Spion::PLACES, 'miesto vidia všetci okrem špióna');
$x = Db::insert('users', ['username' => 'sp-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
$c = $spView($t, $x)['hand'];
ok($c['mine'] === null && !isset($c['spy']) && $c['shown'] === null, 'divák nevidí nič tajné');
ok(rejected(fn() => $sp($t, $u[3], 'ask', ['seat' => 1, 'text' => 'Ako?'])) && rejected(fn() => $sp($t, $u[1], 'ask', ['seat' => 1, 'text' => 'Ako?'])) && rejected(fn() => $sp($t, $u[1], 'ask', ['seat' => 3, 'text' => ' '])), 'pýta sa iba hráč na rade, nie seba a nie naprázdno');
$sp($t, $u[1], 'ask', ['seat' => 3, 'text' => 'Je tu teplo?']);
ok(rejected(fn() => $sp($t, $u[4], 'answer', ['text' => 'Áno'])), 'odpovedá iba opýtaný');
$e = $sp($t, $u[3], 'answer', ['text' => 'Ako kedy.']);
ok($e->g['turn'] === 3 && $e->r['stage'] === 'ask' && rejected(fn() => $sp($t, $u[3], 'ask', ['seat' => 1, 'text' => 'A vám?'])), 'pýta sa ďalej ten, kto odpovedal, a nie späť');
ok(rejected(fn() => $sp($t, $u[1], 'guess', ['place' => 0])), 'miesto háda iba špión');
$sp($t, $u[1], 'accuse', ['seat' => 4]);
ok(rejected(fn() => $sp($t, $u[4], 'vote', ['yes' => 1])) && rejected(fn() => $sp($t, $u[2], 'guess', ['place' => 0])), 'obvinený nehlasuje a počas hlasovania sa neháda');
$e = $sp($t, $u[3], 'vote', ['yes' => 0]);
ok($e->r['stage'] === 'ask' && $e->g['vote'] === null && $e->g['turn'] === 3 && $e->g['until'] > microtime(true) * 1000 + 290000, 'jeden nesúhlas obvinenie zastaví a čas ostane');
ok(rejected(fn() => $sp($t, $u[1], 'accuse', ['seat' => 2])), 'obviniť sa dá raz za kolo');
$sp($t, $u[3], 'accuse', ['seat' => 2]);
$sp($t, $u[1], 'vote', ['yes' => 1]);
$e = $sp($t, $u[4], 'vote', ['yes' => 1]);
ok($e->r['stage'] === 'show' && $e->g['shown']['how'] === 'caught' && $e->g['pts'] === [1 => 1, 2 => 0, 3 => 2, 4 => 1], 'odhalený špión, žalobca má bod navyše');
$e = $spTick($t);
ok($e->g['round'] === 2 && $e->g['loc'] !== $loc && $e->g['used'] === [], 'nové kolo má iné miesto');
Spion::run($t, spyTwo(...));
$e = $sp($t, $u[2], 'guess', ['place' => array_search($e->g['loc'], $e->g['list'], true)]);
ok($e->g['shown']['how'] === 'guessed' && $e->g['pts'][2] === 4, 'uhádnuté miesto dá špiónovi 4 body');
$spTick($t);
Spion::run($t, spyTwo(...));
$e = $spTick($t, true);
ok($e->r['stage'] === 'final', 'po čase všetci hlasujú');
$sp($t, $u[1], 'suspect', ['seat' => 2]);
ok(!in_array(2, $spView($t, $u[3])['hand'], true) && $spView($t, $u[3])['legal']['pick'] === null, 'cudzí hlas nevidno');
$sp($t, $u[2], 'suspect', ['seat' => 1]);
$sp($t, $u[3], 'suspect', ['seat' => 1]);
$sp($t, $u[3], 'suspect', ['seat' => 2]);
$e = $sp($t, $u[4], 'suspect', ['seat' => 2]);
ok($e->g['shown']['how'] === 'voted' && $e->g['pts'] === [1 => 3, 2 => 4, 3 => 4, 4 => 3], 'väčšina odsúdi špióna, kto ukázal správne, má bod navyše');
$e = $spTick($t);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [2, 3] && $purse($u[2]) === 10100 && $purse($u[3]) === 10100 && $purse($u[1]) === 9900, 'pri rovnosti sa bank delí');

[$t, $u] = spion(4);
$spTick($t, true);
$sp($t, $u[1], 'suspect', ['seat' => 2]);
$sp($t, $u[2], 'suspect', ['seat' => 1]);
$sp($t, $u[3], 'suspect', ['seat' => 2]);
$e = $sp($t, $u[4], 'suspect', ['seat' => 3]);
ok($e->g['shown']['how'] === 'hidden' && $e->g['pts'][2] === 2, 'polovica hlasov nestačí a špión má 2 body');

[$t, $u] = spion(5);
Spion::run($t, fn($e) => $e->leave($u[2]));
$e = Spion::run($t, fn($e) => $e);
ok($e->g['shown']['how'] === 'left' && $e->g['pts'] === [1 => 1, 3 => 1, 4 => 1, 5 => 1], 'odchod špióna ukončí kolo');
[$t, $u] = spion(4);
$sp($t, $u[3], 'accuse', ['seat' => 1]);
Spion::run($t, fn($e) => $e->leave($u[1]));
$e = Spion::run($t, fn($e) => $e);
ok($e->r['stage'] === 'ask' && in_array($e->g['turn'], [2, 3, 4], true), 'odchod obvineného hráča na rade');
Spion::run($t, fn($e) => $e->leave($u[3]));
$e = Spion::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $purse($u[2]) + $purse($u[4]) === 20200, 'dvaja už hrať nemôžu, bank si rozdelia');
[$t, $u] = spion(3, 0, 1);
$e = Spion::run($t, fn($e) => $e);
ok($e->r['stage'] === 'talk' && rejected(fn() => $sp($t, $u[1], 'ask', ['seat' => 3, 'text' => 'Ako?'])), 'naživo sa otázky nepíšu');
$sp($t, $u[1], 'accuse', ['seat' => 3]);
$e = $sp($t, $u[2], 'vote', ['yes' => 1]);
ok($e->g['shown']['how'] === 'innocent' && $e->g['pts'][2] === 4, 'odsúdený nevinný dá špiónovi 4 body');
Spion::run($t, function (Spion $e) use ($u): void {
    foreach ($u as $id) {
        $e->sitOut($id, true);
    }
});
$e = $spTick($t);
ok($e->r['stage'] === 'done', 'keď majú všetci pauzu, hra sa skončí');
[$t, $u] = spion(3);
Spion::close($t);
ok($purse($u[1]) === 10000 && $purse($u[3]) === 10000, 'zatvorenie stola vráti vklady');
