<?php
declare(strict_types=1);

echo "Krížová sedma, pravidlá\n";
ok(SedmaRules::side(1) === SedmaRules::side(3) && SedmaRules::side(2) === SedmaRules::side(4) && SedmaRules::side(1) !== SedmaRules::side(2), 'dvojicu tvoria hráči oproti sebe');
ok(SedmaRules::beaters(['8c', '7g', 'Kz', '8l'], '8') === ['8c', '7g', '8l'], 'prebíja rovnaká hodnota a sedma');
ok(SedmaRules::beaters(['8c', '7g'], '7') === ['7g'], 'na vynesenú sedmu iba sedma');
ok(SedmaRules::points(['Ac', 'Tz', '7c', 'Kg']) === 20 && SedmaRules::points(FaraonRules::deck()) + SedmaRules::LAST === SedmaRules::TOTAL, 'eso a desiatka po 10, spolu s posledným štichom 90');
ok([SedmaRules::worth(40, 2), SedmaRules::worth(0, 1), SedmaRules::worth(0, 0)] === [1, 2, 3], 'body hry: väčšina, všetky body, všetky štichy');
$c0 = ['trick' => [], 'lead' => null, 'ours' => false, 'foes' => 0, 'mates' => false, 'used' => [], 'deck' => 0, 'choice' => false];
ok(SedmaRules::choose(['Ac', '8z'], ['trick' => ['Kc', 'Kz', '9c'], 'lead' => 'K', 'ours' => true] + $c0, 3)[0] === 'A', 'bot primastí istý štich spoluhráča');
ok(SedmaRules::choose(['Ac', '8z'], ['trick' => ['Kc', 'Kz', '9c'], 'lead' => 'K'] + $c0, 3) === '8z', 'súperovi body nedá');
ok(SedmaRules::choose(['7c', '8z'], ['trick' => ['Ac', 'Tz', 'Tc'], 'lead' => 'A'] + $c0, 3) === '7c', 'tučný štich vezme sedmou');
ok(SedmaRules::choose(['7c', '8z'], ['trick' => ['Kc', '9z', '8c'], 'lead' => 'K'] + $c0, 3) === '8z', 'na prázdny štich sedmu neminie');
ok(SedmaRules::choose(['8z'], ['trick' => ['8c', '9z', '8g', 'Kc'], 'lead' => '8', 'choice' => true, 'ours' => true, 'deck' => 8, 'foes' => 2] + $c0, 3) === null, 'čo už má, to nechá tak');

/** Stôl so štyrmi ľuďmi a presne danými kartami. Vynáša miesto 1. */
function sedma(array $hands, array $deck = [], int $stake = 100, int $goal = 3): array
{
    $u = [];
    for ($i = 1; $i <= 4; $i++) {
        $u[$i] = Db::insert('users', ['username' => "s$i-" . Auth::randomCode(8), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $id = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Sedma', 'kind' => 'sedma', 'entry' => $stake, 'goal' => $goal, 'owner_id' => $u[1], 'max_seats' => 4,
        'small_blind' => 0, 'big_blind' => 0, 'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    foreach ($u as $no => $uid) {
        Sedma::run($id, fn($e) => $e->sit($uid, $no));
    }
    sedmaCards($id, $hands, $deck);
    return [$id, $u];
}
function sedmaCards(int $t, array $hands, array $deck = []): void
{
    Sedma::run($t, function (Sedma $e) use ($hands, $deck): void {
        foreach ($hands as $no => $h) {
            $e->g['hands'][$no] = explode(' ', $h);
        }
        $e->g['deck'] = $deck;
        $e->g['turn'] = $e->g['leader'] = $e->g['best'] = 1;
    });
}
/** Karty idú za sebou tak, ako sú hráči na ťahu, "-" nechá štich tak. */
function sedmaPlay(int $t, string $cards): Sedma
{
    foreach (explode(' ', $cards) as $c) {
        $e = Sedma::run($t, function (Sedma $e) use ($c): Sedma {
            $e->act($e->seats[$e->g['turn']]['user_id'], $c === '-' ? '' : $c, $e->handId(), $e->g['seq']);
            return $e;
        });
    }
    return $e;
}
function sedmaLater(int $t): Sedma
{
    Db::run('UPDATE poker_game_sedma SET act_at=1 WHERE table_id=?', [$t]);
    return Sedma::run($t, fn($e) => $e);
}

echo "Krížová sedma, priebeh\n";
[$t, $u] = sedma([1 => '8c Kc 9c Ac', 2 => 'Tc 8z Dc Dz', 3 => '9z Hz Kz Tz', 4 => '7c 9l 9g Kg'], ['8l', '8g', '7z', '7l', 'Tl', 'Tg', 'Az', 'Al']);
$e = Sedma::run($t, fn($e) => $e);
ok($purse($u[1]) === 9900 && $e->r['pot'] === 400, 'každý zaplatí vklad');
ok(rejected(fn() => sedmaPlay($t, '-')), 'vynášajúci musí položiť kartu');
ok(rejected(fn() => sedmaPlay($t, 'Tc')), 'cudzia karta sa položiť nedá');
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->act($u[2], 'Tc', $e->handId(), $e->g['seq']))), 'ťah mimo poradia sa odmietne');
$e = sedmaPlay($t, '8c 8z');
ok($e->g['best'] === 2 && $e->g['turn'] === 3, 'rovnaká hodnota prebíja');
$e = sedmaPlay($t, 'Tz 9l');
ok($e->g['mode'] === 'show' && $e->g['turn'] === null, 'kto nemá čím pokračovať, toho sa hra nepýta');
$e = sedmaLater($t);
ok($e->g['points'] === [0, 10] && $e->g['tricks'] === [0, 1], 'štich s desiatkou berie dvojica 2 a 4');
ok($e->g['turn'] === 2 && array_map('count', $e->g['hands']) === [1 => 4, 2 => 4, 3 => 4, 4 => 4] && count($e->g['deck']) === 4, 'doberá sa do štyroch a vynáša víťaz');
ok(end($e->g['hands'][2]) === 'Al' && end($e->g['hands'][1]) === 'Tl', 'víťaz doberá prvý');
Sedma::close($t);
ok($purse($u[1]) === 10000 && $purse($u[4]) === 10000, 'zatvorenie stola vráti vklady');

[$t, $u] = sedma([1 => '8c 8l 7c Ac', 2 => '8z Dc Dz Hz', 3 => '9z Hc Kz Tz', 4 => '9l 9g Kg Tg'], ['8g', '7z', '7l', 'Tl', 'Tc', 'Az', 'Al', 'Ag', 'Kl', 'Kc', 'Dl', 'Dg', 'Hl', 'Hg', '9c', '7g']);
$e = sedmaPlay($t, '8c 8z 9z 9l');
ok($e->g['mode'] === 'choice' && $e->g['turn'] === 1, 'vynášajúci s osmičkou alebo sedmou sa rozhoduje');
ok(rejected(fn() => sedmaPlay($t, 'Ac')), 'pokračovať sa dá iba hodnotou štichu alebo sedmou');
$e = sedmaPlay($t, '8l Dc Tz 9g');
ok($e->g['best'] === 1 && $e->g['mode'] === 'choice', 'štich sa vrátil a možno pokračovať ešte raz');
$e = sedmaPlay($t, '-');
ok($e->g['points'] === [10, 0] && $e->g['turn'] === 1 && count($e->g['hands'][3]) === 4 && count($e->g['deck']) === 8, 'nechaný štich sa pripíše a doberú sa dve karty');
Sedma::close($t);

echo "Krížová sedma, koniec rozdania a hry\n";
[$t, $u] = sedma([1 => '8c', 2 => 'Kc', 3 => 'Tc', 4 => '9c']);
sedmaPlay($t, '8c Kc Tc 9c');
$e = sedmaLater($t);
ok($e->g['points'] === [20, 0] && $e->g['score'] === [3, 0] && $e->g['result']['worth'] === 3, 'všetky štichy sú tri body hry');
ok($e->r['stage'] === 'done' && $e->r['winner_side'] === 0 && $purse($u[1]) === 10100 && $purse($u[3]) === 10100 && $purse($u[2]) === 9900, 'bank si delí víťazná dvojica');
ok(Db::one('SELECT sedma_played AS p, sedma_won AS w, sedma_net AS n, xp FROM poker_game_users WHERE id=?', [$u[3]]) === ['p' => 1, 'w' => 1, 'n' => 100, 'xp' => 20], 'štatistika a body víťaza');
Sedma::close($t);

[$t, $u] = sedma([1 => '8c', 2 => '8z', 3 => 'Tc', 4 => '9c']);
Sedma::run($t, function (Sedma $e): void { $e->g['points'] = [50, 10]; $e->g['tricks'] = [3, 1]; });
sedmaPlay($t, '8c 8z Tc 9c');
$e = sedmaLater($t);
ok($e->r['stage'] === 'pause' && $e->g['points'] === [50, 30] && $e->g['score'] === [1, 0] && $e->g['result']['worth'] === 1, 'posledný štich má desať bodov navyše a väčšina je jeden bod');
ok((int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$u[1]]) === 9900, 'bank sa delí až na konci hry');
$dealer = $e->g['dealer'];
$e = sedmaLater($t);
ok($e->r['stage'] === 'play' && $e->g['round'] === 2 && $e->g['score'] === [1, 0] && $e->g['points'] === [0, 0] && $e->g['dealer'] !== $dealer && $purse($u[1]) === 9900, 'ďalšie rozdanie bez nového vkladu');
Sedma::close($t);

echo "Krížová sedma, odchody a striedanie\n";
[$t, $u] = sedma([1 => '8c 8l 9c Kc', 2 => '8z Dc Dz Hz', 3 => '9z Hc Kz Tz', 4 => '9l 9g Kg Tg'], ['Ac', '7z', '7l', 'Tl']);
sedmaPlay($t, '8c');
Sedma::run($t, fn($e) => $e->leave($u[2]));
$e = Sedma::run($t, fn($e) => $e);
ok((bool)$e->seats[2]['is_bot'] && $e->g['hands'][2] === ['8z', 'Dc', 'Dz', 'Hz'] && $e->g['turn'] === 2, 'za toho, kto odíde, hrá bot s jeho kartami');
ok($purse($u[2]) === 9900 && $e->r['pot'] === 400, 'vklad ostáva v banku');
$new = Db::insert('users', ['username' => 'novy-' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
Sedma::run($t, fn($e) => $e->sit($u[2], 2));
ok((int)Db::value('SELECT amount FROM poker_game_queue WHERE table_id=? AND user_id=?', [$t, $u[2]]) === 2, 'kto odišiel, vráti sa až do ďalšej hry');
$e = Sedma::run($t, function (Sedma $e) use ($new): Sedma { $e->sit($new, 2); return $e; });
ok($e->seats[2]['user_id'] === $new && $e->g['players'][2] === $new && $purse($new) === 9900, 'človek vystrieda bota hneď, kým nepadol prvý štich');
Sedma::run($t, fn($e) => $e->leave($new));
Sedma::run($t, function (Sedma $e): void { $e->g['score'] = [0, 1]; });
$late = Db::insert('users', ['username' => 'neskory-' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
$e = Sedma::run($t, function (Sedma $e) use ($late): Sedma { $e->sit($late, 2); return $e; });
ok((bool)$e->seats[2]['is_bot'] && $purse($late) === 10000, 'do vedúcej dvojice sa prisadnúť nedá');
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->kick(['id' => $u[1], 'role' => 'player'], 2))), 'hrajúceho bota odobrať nejde');
Sedma::run($t, fn($e) => $e->kick(['id' => $u[1], 'role' => 'player'], 3));
$e = Sedma::run($t, fn($e) => $e);
ok($purse($u[3]) === 10000 && (bool)$e->seats[3]['is_bot'] && $e->r['pot'] === 400, 'odobratý hráč dostane vklad späť a nahradí ho bot');
ok(rejected(fn() => Sedma::run($t, fn($e) => $e->kick(['id' => $u[4], 'role' => 'player'], 1))), 'odoberať môže iba zakladateľ');
Sedma::run($t, fn($e) => $e->leave($u[1]));
$e = Sedma::run($t, fn($e) => $e);
ok($e->r['stage'] === 'play' && !$e->seats[4]['is_bot'], 'posledný človek dohráva s botmi');
Sedma::run($t, fn($e) => $e->leave($u[4]));
$left = Sedma::run($t, fn($e) => $e);
ok($left->r['stage'] === 'done' && ($left->g['result']['cancelled'] ?? false), 'bez ľudí sa hra zruší');
sedmaLater($t);
ok(!(int)Db::value('SELECT COUNT(*) FROM poker_game_seats s JOIN poker_game_users x ON x.id=s.user_id WHERE s.table_id=? AND x.is_bot=1 AND EXISTS (SELECT 1 FROM poker_game_seats y JOIN poker_game_users z ON z.id=y.user_id WHERE y.table_id=s.table_id AND z.is_bot=0)=0', [$t]), 'boti sami pri stole neostanú');
Sedma::close($t);

echo "Krížová sedma, časy a pohľad\n";
[$t, $u] = sedma([1 => '8c 8l 9c Kc', 2 => '8z Dc Dz Hz', 3 => '9z Hc Kz Tz', 4 => '9l 9g Kg Tg'], ['Ac', '7z', '7l', 'Tl']);
$view = Sedma::view($t, ['id' => $u[2], 'role' => 'player'], 0);
$text = json_encode([$view['seats'], $view['hand']]);
ok($view['seats'][1]['cards'] === ['8z', 'Dc', 'Dz', 'Hz'] && $view['seats'][3]['cards'] === null && $view['legal'] === null, 'hráč vidí iba svoje karty');
ok(!array_filter(['8l', 'Kz', 'Tg', 'Ac', '7z'], fn($c) => str_contains($text, "\"$c\"")) && $view['hand']['deck'] === 4, 'ani spoluhráčove, ani balíček');
ok(!str_contains((string)Db::value('SELECT state_enc FROM poker_game_sedma WHERE table_id=?', [$t]), 'hands'), 'stav hry je v databáze zašifrovaný');
$e = sedmaLater($t);
ok(count($e->g['trick']) === 1 && $e->seats[1]['missed'] === 1, 'po vypršaní času sa zahrá samo');
Sedma::run($t, fn($e) => $e->sitOut($u[2], true));
$e = Sedma::run($t, fn($e) => $e);
ok(count($e->g['trick']) === 2 && $e->g['turn'] === 3, 'pauza ťah hneď dokončí');
Sedma::close($t);

echo "Krížová sedma, celé hry\n";
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
foreach ([['stake' => 7], ['goal' => 2], ['turn' => 1]] as $bad) {
    ok(rejected(fn() => Tables::create($owner, $bad + ['kind' => 'sedma', 'name' => 'Zlý', 'turn' => 20, 'stake' => 100, 'goal' => 3])), 'odmietne nastavenie ' . json_encode($bad));
}
$t = Tables::byCode(Tables::create($owner, ['kind' => 'sedma', 'name' => 'S botmi', 'seats' => 9, 'turn' => 20, 'stake' => 100, 'goal' => 3, 'bots' => 1]))['id'];
$sum = fn() => (int)Db::value('SELECT SUM(chips) FROM poker_game_users WHERE is_bot=0');
$before = $purse($u[1]);
Sedma::run($t, fn($e) => $e->sit($u[1], 2));
$games = 0;
$bad = [];
for ($i = 0; $i < 3000 && $games < 6; $i++) {
    Db::run('UPDATE poker_game_sedma SET act_at=1 WHERE table_id=?', [$t]);
    Db::run('UPDATE poker_game_seats SET last_seen_at=?, sit_out=0, missed=0 WHERE table_id=?', [time(), $t]);
    $e = Sedma::run($t, fn($e) => $e);
    if ($e->r && $e->r['stage'] === 'play') {
        $all = [...$e->g['deck'], ...$e->g['used'], ...array_column($e->g['trick'], 1), ...array_merge(...array_values($e->g['hands']))];
        count($all) === 32 && count(array_unique($all)) === 32 || $bad[] = 'karty';
    } elseif ($e->r) {
        array_sum($e->g['points']) === 90 || $bad[] = 'body ' . json_encode($e->g['points']);
        $games += $e->r['stage'] === 'done' ? 1 : 0;
    }
}
ok($games === 6 && !$bad, 'šesť hier s botmi: vždy 32 kariet a 90 bodov ' . implode(',', array_unique($bad)));
Sedma::close($t);
$st = Db::one('SELECT sedma_won AS w, xp FROM poker_game_users WHERE id=?', [$u[1]]);
$level = (int)Db::value("SELECT COALESCE(SUM(amount),0) FROM poker_game_transactions WHERE user_id=? AND kind='level'", [$u[1]]);
$flow = (int)Db::value("SELECT COALESCE(SUM(amount),0) FROM poker_game_transactions WHERE user_id=? AND kind LIKE 'sedma%' AND table_id=?", [$u[1], $t]);
ok($purse($u[1]) === $before + $flow + $level && $flow % 100 === 0, 'žetóny sedia s účtovnou knihou');

echo "Krížová sedma, sila botov\n";
/** Odohrá rozdanie, ruky A a C hrajú s obtiažnosťou $a, ostatní s $b. */
$duel = static function (int $a, int $b, int $first): int {
    $deck = FaraonRules::deck();
    for ($i = 0; $i < 4; $i++) {
        $h[$i] = array_splice($deck, 0, 4);
    }
    $pts = [0, 0];
    $used = [];
    $lead = $first;
    while ($h[0]) {
        $trick = [];
        $rank = null;
        $best = $lead;
        while (true) {
            for ($k = 0; $k < 4; $k++) {
                $no = ($lead + $k) % 4;
                $ctx = ['trick' => $trick, 'lead' => $rank, 'ours' => $rank !== null && $best % 2 === $no % 2, 'foes' => intdiv(4 - $k, 2) + ($k % 2 && count($h[$no]) > 1 ? 1 : 0),
                    'mates' => $k < 2, 'used' => $used, 'deck' => count($deck), 'choice' => $k === 0 && $trick];
                $c = SedmaRules::choose($h[$no], $ctx, $no % 2 ? $b : $a);
                if ($c === null) {
                    break 2;
                }
                $h[$no] = array_values(array_diff($h[$no], [$c]));
                $rank ??= $c[0];
                $trick[] = $c;
                $best = SedmaRules::beats($c, $rank) ? $no : $best;
            }
            if (!SedmaRules::beaters($h[$lead], $rank)) {
                break;
            }
        }
        array_push($used, ...$trick);
        $pts[$best % 2] += SedmaRules::points($trick);
        while ($deck && count($h[0]) < 4) {
            for ($i = 0; $i < 4; $i++) {
                $h[($best + $i) % 4][] = array_pop($deck);
            }
        }
        $lead = $best;
    }
    $pts[$lead % 2] += 10;
    return $pts[0] > $pts[1] ? 1 : 0;
};
$wins = 0;
for ($i = 0; $i < 600; $i++) {
    $wins += $duel(3, 1, $i % 4);
}
echo "  silní boti vyhrali $wins zo 600 rozdaní\n";
ok($wins > 320, 'silná dvojica botov poráža slabú');
