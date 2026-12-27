<?php
declare(strict_types=1);

echo "Blackjack, pravidlá\n";
$v = BlackjackRules::value(...);
ok($v(['As', 'Kd']) === [21, true] && $v(['As', 'Ad', '9c']) === [21, true] && $v(['As', '9d', '5c']) === [15, false] && $v(['Ts', '9d', '5c']) === [24, false], 'súčet s esami');
ok(BlackjackRules::natural(['Ah', 'Tc']) && !BlackjackRules::natural(['7h', '7c', '7d']), 'blackjack sú iba dve karty');
$a = fn(string $c, string $up, bool $d = true, bool $s = true) => BlackjackRules::advice(explode(' ', $c), $up, $d, $s);
ok([$a('8s 8d', 'Tc'), $a('Ts 6d', 'Tc'), $a('Ts 6d', '6c'), $a('6s 5d', '6c'), $a('As 7d', '9c'), $a('Ts Kd', '6c')] === ['split', 'hit', 'stand', 'double', 'hit', 'stand'], 'základná stratégia bota');

/** Stôl s ľuďmi a pevnými kartami. $deck sa berie od začiatku v poradí rozdávania. */
function blackjack(array $bets, array $deck, int $min = 100): array
{
    static $n = 0;
    $n++;
    $u = [];
    foreach ($bets as $no => $_) {
        $u[$no] = Db::insert('users', ['username' => "bj$n-$no-" . Auth::randomCode(4), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'BJ', 'kind' => 'blackjack', 'entry' => $min, 'owner_id' => $u[1], 'max_seats' => 6, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    foreach ($u as $no => $id) {
        Blackjack::run($t, fn($e) => $e->sit($id, $no));
    }
    blackjackRound($t, $u, $bets, $deck);
    return [$t, $u];
}
function blackjackRound(int $t, array $u, array $bets, array $deck): void
{
    $last = array_key_last($bets);
    foreach ($bets as $no => $b) {
        // Posledná stávka karty hneď rozdá, preto sa balíček podstrčí v tej istej transakcii.
        Blackjack::run($t, function (Blackjack $e) use ($u, $no, $b, $last, $deck): void {
            $e->act($u[$no], ['action' => 'bet', 'amount' => $b, 'hand' => $e->handId()]);
            if ($no === $last) {
                $e->rig = array_reverse($deck);
            }
        });
    }
}
$bj = fn(int $t, int $uid, string $what, array $more = []) => Blackjack::run($t, function (Blackjack $e) use ($uid, $what, $more): Blackjack {
    $e->act($uid, ['action' => $what, 'hand' => $e->handId(), 'seq' => $e->g['seq']] + $more);
    return $e;
});
$purse = fn(int $id): int => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$id]);

echo "Blackjack, priebeh\n";
[$t, $u] = blackjack([1 => 200, 2 => 100], explode(' ', 'Ts 9d 7c Ks 5d Td 8h 4c'));
$view = Blackjack::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($view['hand']['dealer'] === ['7c', null] && !str_contains(json_encode($view), 'Td"') && $view['hand']['sum'][0] === 7, 'druhú kartu krupiéra nevidno');
ok($purse($u[1]) === 9800 && $view['hand']['turn'] === 1 && $view['legal'] === null, 'stávka sa zaplatí hneď a hrá sa po poradí');
ok(rejected(fn() => $bj($t, $u[2], 'hit')), 'mimo poradia sa ťahať nedá');
$bj($t, $u[1], 'stand');
ok(rejected(fn() => $bj($t, $u[2], 'split')), 'rozdeliť sa dá iba pár');
$e = $bj($t, $u[2], 'hit');
ok($e->g['turn'] === null && $e->g['hands'][2][0]['st'] === 'bust', '9 + 5 + 8 je priveľa');
ok($e->g['dealer'] === ['7c', 'Td'] && $e->g['result']['net'] === [1 => 200, 2 => -100], 'krupiér stojí na 17 a dvadsiatka vyhráva');
ok($purse($u[1]) === 10200 && $purse($u[2]) === 9900, 'výplata 1 : 1');
ok($e->g['hearts'] === 2 && $e->g['result']['was'] === 3, 'stôl v pluse uberie krupiérovi srdce');
ok(Db::one("SELECT played, won, net FROM poker_game_stats WHERE user_id=? AND game='blackjack'", [$u[1]]) === ['played' => 1, 'won' => 1, 'net' => 200], 'štatistika');
Blackjack::close($t);
ok($purse($u[1]) === 10200, 'zavretie po kole nič nepridá');

[$t, $u] = blackjack([1 => 100], explode(' ', '8s 6c 8d Tc 3h 2s 9d Ts 9c'));
$e = $bj($t, $u[1], 'split');
ok(count($e->g['hands'][1]) === 2 && $purse($u[1]) === 9800 && $e->g['hands'][1][0]['c'] === ['8s', '3h'], 'rozdelenie páru na dve ruky');
$e = $bj($t, $u[1], 'double');
ok($e->g['hands'][1][0]['bet'] === 200 && $e->g['at'] === 1 && $purse($u[1]) === 9700, 'zdvojnásobenie po rozdelení');
$e = $bj($t, $u[1], 'stand');
ok($e->g['dealer'] === ['6c', 'Tc', 'Ts'] && $e->g['result']['net'][1] === 300 && $purse($u[1]) === 10300, 'krupiér preťahol, obe ruky vyhrali');
Blackjack::close($t);

[$t, $u] = blackjack([1 => 100, 2 => 100], explode(' ', 'As 9d Ac Ks 9c Kd'));
$view = Blackjack::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($view['hand']['stage'] === 'safe' && $view['legal'] === ['safe' => 50], 'pri ese sa ponúkne poistenie');
$bj($t, $u[1], 'safe', ['amount' => 0]);
ok(rejected(fn() => $bj($t, $u[1], 'safe', ['amount' => 1])), 'o poistení sa rozhoduje raz');
$e = $bj($t, $u[2], 'safe', ['amount' => 1]);
ok($e->g['result']['net'] === [1 => 0, 2 => 0] && $purse($u[1]) === 10000 && $purse($u[2]) === 10000, 'proti blackjacku je blackjack remíza a poistka kryje stávku');
Blackjack::close($t);

[$t, $u] = blackjack([1 => 100], explode(' ', 'As 9d Ks 9c'));
$e = Blackjack::run($t, fn($e) => $e);
ok($e->g['result']['net'][1] === 150 && $purse($u[1]) === 10150, 'blackjack platí 3 : 2');
Blackjack::run($t, function (Blackjack $e): void { $e->g['hearts'] = 1; $e->r['act_at'] = 1; });
blackjackRound($t, $u, [1 => 500], explode(' ', 'As 9d Ks 9c'));
$e = Blackjack::run($t, fn($e) => $e);
ok($e->g['result']['bonus'] === 500 && $purse($u[1]) === 9650 + 500 + 750 + 500 && $e->g['hearts'] === 3, 'krupiér bez sŕdc platí prémiu');

// Zakladateľ zdvihne najnižšiu stávku uprostred kola, prémia sa ráta z tej, s ktorou sa kolo začalo.
[$t2, $u2] = blackjack([1 => 100], explode(' ', 'As 9d Ks 9c'));
Blackjack::run($t2, function (Blackjack $e): void { $e->g['hearts'] = 1; $e->r['act_at'] = 1; });
Blackjack::run($t2, fn(Blackjack $e) => $e->configure(['id' => $u2[1], 'role' => 'player'], ['name' => 'Bj nový', 'seats' => 5, 'turn' => 20, 'stake' => 1000]));
blackjackRound($t2, $u2, [1 => 100], explode(' ', 'As 9d Ks 9c'));
$e = Blackjack::run($t2, fn($e) => $e);
ok($e->r['stake'] === 100 && $e->g['result']['bonus'] === 500, 'zmena stola uprostred kola prémiu nezvýši');

echo "Blackjack, odchody a časy\n";
Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]);
Blackjack::run($t);
$was = $purse($u[1]);
ok(rejected(fn() => $bj($t, $u[1], 'bet', ['amount' => 150])) && rejected(fn() => $bj($t, $u[1], 'bet', ['amount' => -100])), 'iné stávky sa odmietnu');
$new = Db::insert('users', ['username' => 'bjn-' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
Blackjack::run($t, fn($e) => $e->sit($new, 2));
$bj($t, $u[1], 'bet', ['amount' => 200]);
Blackjack::run($t, fn($e) => $e->leave($u[1]));
ok($purse($u[1]) === $was, 'odchod pred rozdaním stávku vráti');
Blackjack::run($t, function (Blackjack $e) use ($new): void { $e->act($new, ['action' => 'bet', 'amount' => 100, 'hand' => $e->handId()]); $e->rig = array_reverse(explode(' ', '9s 9d 5s 9c')); });
Blackjack::run($t, fn($e) => $e->leave($new));
ok($purse($new) === 9900, 'odchod počas kola stávku nechá krupiérovi');
Blackjack::close($t);

[$t, $u] = blackjack([1 => 100, 2 => 100], explode(' ', '9s 9d 9h 5s 5c 9c'));
Blackjack::run($t, fn($e) => $e->kick(['id' => $u[1], 'role' => 'player'], 2));
ok($purse($u[2]) === 10000, 'odobratému sa stávka vráti');
Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=?', [$t]);
$e = Blackjack::run($t, fn($e) => $e);
ok($e->g['result'] !== null && $e->g['hands'][1][0]['st'] === 'stand', 'kto nestihne ťah, stojí');
Blackjack::close($t);
[$t, $u] = blackjack([1 => 100], explode(' ', '9s 9d 5s 9c'));
Blackjack::close($t);
ok($purse($u[1]) === 10000, 'zavretie stola vráti stávku');

echo "Blackjack, boti\n";
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
$t = Tables::byCode(Tables::create($owner, ['kind' => 'blackjack', 'name' => 'Boti', 'stake' => 10, 'seats' => 6, 'turn' => 20, 'bots' => 1, 'fun' => 1]))['id'];
Blackjack::run($t, fn($e) => $e->sit($u[1], 1));
$rounds = 0;
$left = 0;
for ($i = 0; $i < 3000 && $rounds < 40; $i++) {
    Db::run('UPDATE poker_game_rounds SET act_at=1 WHERE table_id=? AND stage<>?', [$t, 'bet']);
    Blackjack::run($t, function (Blackjack $e) use ($u, &$rounds): void {
        if ($e->r && $e->r['stage'] === 'bet' && !isset($e->g['bets'][1])) {
            $e->act($u[1], ['action' => 'bet', 'amount' => 10, 'hand' => $e->handId()]);
            $rounds++;
        }
        if ($e->seats[1]['sit_out']) {
            $e->sitOut($e->seats[1]['user_id'], false);
        }
    });
}
$sum = Db::one("SELECT COALESCE(SUM(amount),0) AS s FROM poker_game_transactions WHERE user_id=? AND table_id=? AND kind LIKE 'blackjack%'", [$u[1], $t])['s'];
ok($rounds === 40 && count(Blackjack::run($t, fn($e) => $e->seats)) === 4, 'štyridsať kôl s botmi bez zaseknutia');
Blackjack::close($t);
ok($purse($u[1]) >= 10000 - 40 * 10, 'žetóny sedia');
ok(!str_contains((string)Db::value("SELECT GROUP_CONCAT(state_enc) FROM poker_game_rounds"), 'dealer'), 'stav je v databáze zašifrovaný');
