<?php
/** Testy hry faraón, spúšťa ich tests/run.php. */
declare(strict_types=1);
defined('POKER') or exit;

echo "Faraón, pravidlá\n";
$g0 = ['top' => '9l', 'suit' => 'l', 'take' => 0, 'skip' => 0, 'any' => false];
ok(count(array_unique(FaraonRules::deck())) === 32, 'balíček má 32 rôznych kariet');
ok(FaraonRules::leads(['8l', '9c', 'Kz', 'Hg', 'Dz', 'Dc'], $g0) === ['8l', '9c', 'Hg', 'Dz'], 'sadne farba, hodnota, horník a zelený dolník');
ok(FaraonRules::leads(['7g', '9l', 'Hc', 'Dz', 'Al'], ['take' => 3] + $g0) === ['7g', 'Dz'], 'na sedmu iba sedma alebo zelený dolník');
ok(FaraonRules::leads(['7l', 'Ac', 'Hc', 'Dz'], ['skip' => 1] + $g0) === ['Ac'], 'na eso iba eso');
ok(count(FaraonRules::leads(['8c', 'Kg', 'Az'], ['any' => true] + $g0)) === 3, 'po zelenom dolníkovi sadne všetko');
ok(FaraonRules::leads(['8c', 'Dg', '9z', 'Hg', 'Hz', '7z'], ['green' => true, 'top' => 'Dz', 'suit' => 'z'] + $g0) === ['Dg', '9z', 'Hz', '7z'], 'pri prísnejšom nastavení naň sadne iba dolník a zelená');
ok(FaraonRules::order(['9c', '9l'], ['9l', '9c', 'Kz'], ['top' => 'Kl'] + $g0) === ['9l', '9c'], 'viac rovnakých: prvá je tá, čo sadne');
ok(rejected(fn() => FaraonRules::order(['9c', 'Kl'], ['9c', 'Kl'], $g0)), 'rôzne hodnoty naraz sa nedajú');
ok(rejected(fn() => FaraonRules::order(['8l', '8l'], ['8l'], $g0)), 'tú istú kartu dvakrát sa vyložiť nedá');
ok(rejected(fn() => FaraonRules::order(['8l'], ['9c'], $g0)), 'cudzia karta sa vyložiť nedá');

/** Stôl s ľuďmi a presne danými kartami. Začína miesto 1. */
function faraon(array $hands, string $top, int $stake = 100, bool $red = true, array $deck = []): array
{
    static $n = 0;
    $n++;
    $u = [];
    foreach ($hands as $i => $_) {
        $u[$i] = Db::insert('users', ['username' => "f$n-$i-" . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $id = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Faraón', 'kind' => 'faraon', 'entry' => $stake, 'red_seven' => (int)$red, 'owner_id' => $u[1], 'max_seats' => 5,
        'small_blind' => 0, 'big_blind' => 0, 'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 20, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    foreach ($u as $no => $uid) {
        Faraon::run($id, fn($e) => $e->sit($uid, $no));
    }
    // Prvá hra sa rozdala hneď po príchode druhého hráča, preto sa zruší a rozdá sa všetkým.
    Db::run("UPDATE poker_game_faraon SET stage='done', act_at=1 WHERE table_id=?", [$id]);
    Db::run('UPDATE poker_game_users SET chips=10000 WHERE id IN (' . implode(',', $u) . ')');
    Faraon::run($id, function (Faraon $e) use ($hands, $top, $deck): void {
        foreach ($hands as $no => $h) {
            $e->g['hands'][$no] = explode(' ', $h);
        }
        $e->g['deck'] = $deck ?: array_values(array_diff(FaraonRules::deck(), [$top], ...array_values($e->g['hands'])));
        $e->g['pile'] = [$top];
        $e->g['top'] = $top;
        $e->g['suit'] = $top[1];
        $e->g['turn'] = 1;
    });
    return [$id, $u];
}
function lay(int $t, string $cards, string $suit = ''): Faraon
{
    return Faraon::run($t, function (Faraon $e) use ($cards, $suit): Faraon {
        $e->act($e->seats[$e->g['turn']]['user_id'], str_replace(' ', ',', $cards), $suit, $e->handId(), $e->g['seq']);
        return $e;
    });
}
$count = fn(Faraon $e) => array_map('count', $e->g['hands']);
$purse = fn(int $uid) => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$uid]);

echo "Faraón, priebeh\n";
[$t, $u] = faraon([1 => '7c 8c Kc', 2 => '7z 9c', 3 => 'Kz 8g'], '9c');
ok($purse($u[1]) === 9900 && $purse($u[3]) === 9900, 'vklad sa odpočíta z účtu každému');
$e = lay($t, '7c');
ok($e->g['take'] === 3 && $e->g['turn'] === 2, 'sedma chystá tri karty');
$e = lay($t, '7z');
ok($e->g['take'] === 6, 'sedma na sedmu, spolu šesť');
$e = lay($t, '');
ok($count($e)[3] === 8 && $e->g['turn'] === 1 && $e->g['take'] === 0, 'kto nemá sedmu, ťahá šesť a ide ďalší');
ok(rejected(fn() => lay($t, 'Kc')), 'nesprávna karta sa odmietne');
$e = lay($t, '');
ok($count($e)[1] === 3 && $e->g['turn'] === 2, 'potiahnutím jednej karty sa ťah končí');
Faraon::close($t);
ok($purse($u[1]) === 10000 && $purse($u[2]) === 10000, 'zatvorenie stola vráti vklady');

[$t, $u] = faraon([1 => '7l 8c', 2 => 'Dz Kc', 3 => 'Kg 8g', 4 => '9l Tz'], '9l');
lay($t, '7l');
$e = lay($t, 'Dz');
ok($e->g['take'] === 0 && $e->g['any'], 'zelený dolník zruší sedmu');
$e = lay($t, 'Kg');
ok($e->g['top'] === 'Kg' && !$e->g['any'], 'na zeleného dolníka ide hocičo, potom už zasa podľa farby');
ok(rejected(fn() => lay($t, '9l')), 'ďalší už musí ctiť farbu alebo hodnotu');
Faraon::close($t);

[$t, $u] = faraon([1 => '7l 8c', 2 => 'Dz Dl Kc', 3 => 'Kg Hg 8z', 4 => '8g Tz'], '9l');
Db::run('UPDATE poker_game_tables SET green_jack=1 WHERE id=?', [$t]);
lay($t, '7l');
$e = lay($t, 'Dz Dl');
ok($e->g['take'] === 0 && !$e->g['any'] && $e->g['green'] && $e->g['suit'] === 'z', 'nastavenie stola: dolník zruší sedmu, ale hocičo naň nejde');
ok(rejected(fn() => lay($t, 'Kg')) && rejected(fn() => lay($t, 'Hg', 'g')), 'iná farba ani horník inej farby naň nejde');
$e = lay($t, '');
ok($e->g['green'] && $e->g['turn'] === 4, 'platí, kým naň niekto nevyloží');
ok(rejected(fn() => lay($t, '8g')), 'aj pre ďalšieho hráča');
$e = lay($t, 'Tz');
ok(!$e->g['green'] && $e->g['suit'] === 'z', 'po zelenej karte sa hrá zasa podľa bežných pravidiel');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Al Ac 8c', 2 => 'Kc Tg', 3 => 'Kg 8g', 4 => 'Ag Tz'], '9l');
$e = lay($t, 'Al Ac');
ok($e->g['skip'] === 2 && $e->g['turn'] === 2, 'dve esá zastavia dvoch hráčov');
ok(rejected(fn() => lay($t, 'Kc')), 'zastavený hráč iné nevyloží');
lay($t, '');
$e = lay($t, '');
ok($e->g['turn'] === 4 && $e->g['skip'] === 0 && $count($e)[2] === 2, 'zastavení nič neťahajú a štvrtý hrá');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Al 8c', 2 => 'Ac Tg', 3 => 'Kg 8g'], '9l');
lay($t, 'Al');
$e = lay($t, 'Ac');
ok($e->g['skip'] === 1 && $e->g['turn'] === 3, 'esom na eso sa zastavenie pošle ďalej');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Al Ac 8c', 2 => 'Kc Tg'], '9l');
lay($t, 'Al Ac');
$e = lay($t, '');
ok($e->g['turn'] === 1 && $e->g['skip'] === 0, 'vo dvojici esá nezastavia toho, kto ich vyložil');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Hg 8c', 2 => 'Kc Tz'], '9l');
$e = lay($t, 'Hg', 'z');
ok($e->g['suit'] === 'z', 'horník mení farbu');
ok(rejected(fn() => lay($t, 'Kc')), 'platí zvolená farba');
$e = lay($t, 'Tz');
ok($e->g['suit'] === 'z' && $e->g['out'] === [], 'zvolená farba sa dá priznať');
Faraon::close($t);

[$t, $u] = faraon([1 => '8c 8z 8l 8g Kc 9c', 2 => 'Kz Tz Ac'], '9l');
$e = lay($t, '8c 8z 8g 8l');
ok($e->g['turn'] === 1 && $e->g['any'], 'štyri rovnaké sú spálené a hráč ide ešte raz');
$e = lay($t, 'Kc');
ok($e->g['turn'] === 2 && $e->g['top'] === 'Kc', 'po spálení sa dá vyložiť čokoľvek');
Faraon::close($t);

echo "Faraón, koniec hry a červená sedma\n";
[$t, $u] = faraon([1 => '9c', 2 => '7c Kz 8g', 3 => 'Kg 8z'], '9l');
$e = lay($t, '9c');
ok($e->g['out'] === [1] && $e->r['stage'] === 'play', 'kto nemá karty, čaká jedno kolo');
$e = lay($t, '7c');
ok($count($e)[1] === 3 && $e->g['out'] === [] && $e->g['take'] === 0 && $e->g['turn'] === 3, 'červená sedma ho vráti s troma kartami a ďalší neťahá');
Faraon::close($t);

/** Nastaví, koľko kariet komu patrí v kole. */
function sizes(int $t, array $size): void
{
    Faraon::run($t, function (Faraon $e) use ($size): void { $e->g['size'] = $size + $e->g['size']; });
}
/** Preskočí prestávku medzi kolami. */
function skipPause(int $t): Faraon
{
    Db::run("UPDATE poker_game_faraon SET act_at=1 WHERE table_id=? AND stage<>'play'", [$t]);
    return Faraon::run($t, fn($e) => $e);
}
[$t, $u] = faraon([1 => '9c', 2 => '8c Kz', 3 => 'Kg Tz'], '9l');
lay($t, '9c');
lay($t, '8c');
$e = lay($t, '');
ok($e->g['safe'] === [1] && $e->r['stage'] === 'play' && $e->g['turn'] === 2, 'kto minul karty prvý, dohral a ostatní dvaja hrajú ďalej');
Faraon::run($t, function (Faraon $e): void { $e->g['top'] = 'Kl'; $e->g['suit'] = 'l'; });
$e = lay($t, 'Kz');
ok($e->g['out'] === [2] && $e->g['turn'] === 3, 'druhý minul karty, tretí ho ešte môže vrátiť');
$old = $e->handId();
$e = lay($t, '');
ok($e->r['stage'] === 'pause' && $e->g['safe'] === [1, 2] && $e->g['result'] === ['seat' => 1, 'round' => true, 'loser' => 3, 'left' => 4], 'kolo končí, keď má karty už iba jeden');
ok($e->g['size'] === [1 => 5, 2 => 5, 3 => 4] && $purse($u[1]) === 9900, 'komu karty ostali, tomu jedna ubudne a bank sa ešte neplatí');
$v = Faraon::view($t, ['id' => $u[2], 'role' => 'player'], 0);
ok($v['hand']['stage'] === 'done' && !$v['hand']['over'] && $v['seats'][2]['size'] === 4 && $v['seats'][0]['place'] === 1 && !$v['seats'][0]['won'], 'pohľad: kolo skončilo, hra nie');
$e = skipPause($t);
ok($e->r['stage'] === 'play' && $count($e) === [1 => 5, 2 => 5, 3 => 4] && $e->g['round'] === 2 && $e->handId() === $old + 1, 'v ďalšom kole dostane porazený o kartu menej');
ok($purse($u[2]) === 9900 && (int)$e->r['pot'] === 300, 'vklad sa platí raz za celú hru');
ok((int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$u[1]]) === Level::HAND + Level::WIN, 'body do úrovne sú za každé kolo');
Faraon::close($t);

[$t, $u] = faraon([1 => '9c', 2 => '8c Kz', 3 => 'Kg Tz'], '9l');
sizes($t, [3 => 1]);
lay($t, '9c');
lay($t, '8c');
lay($t, '');
Faraon::run($t, function (Faraon $e): void { $e->g['top'] = 'Kl'; $e->g['suit'] = 'l'; });
lay($t, 'Kz');
$e = lay($t, '');
ok($e->r['stage'] === 'pause' && $e->g['result']['left'] === 0, 'kto prehrá kolo s jednou kartou, vypadáva');
$e = skipPause($t);
ok($count($e) === [1 => 5, 2 => 5] && $e->g['lost'] === [$u[3]] && $e->g['round'] === 2, 'ostatní dvaja hrajú ďalej');
$v = Faraon::view($t, ['id' => $u[3], 'role' => 'player'], 0);
ok($v['seats'][2]['lost'] && !$v['seats'][2]['inHand'] && $v['legal'] === null, 'kto vypadol, iba sa pozerá');
Faraon::run($t, function (Faraon $e): void {
    $e->g = ['hands' => [1 => ['9c'], 2 => ['Kz', '8z']], 'top' => '9l', 'suit' => 'l', 'turn' => 1, 'take' => 0, 'skip' => 0, 'any' => false, 'size' => [1 => 5, 2 => 1]] + $e->g;
});
lay($t, '9c');
$e = lay($t, '');
ok($e->r['stage'] === 'done' && $e->g['result'] === ['seat' => 1, 'amount' => 300], 'posledný, komu patria karty, vyhráva hru a berie bank');
ok($purse($u[1]) === 10200 && $purse($u[2]) === 9900, 'výhra je na účte');
ok(Db::one('SELECT faraon_played AS p, faraon_won AS w, faraon_net AS n, xp FROM poker_game_users WHERE id=?', [$u[1]]) === ['p' => 1, 'w' => 1, 'n' => 200, 'xp' => 40], 'štatistika a body víťaza');
Faraon::close($t);
ok($purse($u[1]) === 10200, 'zatvorenie po skončení hry nič nepripíše');

[$t, $u] = faraon([1 => '7c', 2 => 'Kz 8g', 3 => 'Kg Tz'], '9c');
lay($t, '7c');
$e = lay($t, '');
ok($count($e)[2] === 5 && $e->g['turn'] === 3, 'poslednou sedmou ešte potrestá ďalšieho');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Ac Az Al', 2 => 'Kz 8g', 3 => 'Kg Tz'], '9c');
lay($t, 'Ac Az Al');
lay($t, '');
$e = lay($t, '');
ok($e->g['safe'] === [1] && $e->g['skip'] === 0 && $e->g['turn'] === 2, 'posledné esá prestanú platiť, keď kolo obehne stôl');
Faraon::close($t);

[$t, $u] = faraon([1 => '9c', 2 => '8c Kl', 3 => 'Kg Tz'], '9l', 0, false);
$e = lay($t, '9c');
ok($e->g['safe'] === [1] && $e->r['stage'] === 'play', 'bez červenej sedmy je prvý hneď vonku a ostatní dohrávajú');
lay($t, '8c');
lay($t, '');
Faraon::run($t, function (Faraon $e): void { $e->g['top'] = 'Kg'; $e->g['suit'] = 'g'; });
$e = lay($t, 'Kl');
ok($e->r['stage'] === 'pause' && $e->g['size'][3] === 4 && $purse($u[1]) === 10000, 'kolo skončí, hra bez žetónov účet nemení');
Faraon::close($t);

[$t, $u] = faraon([1 => '9c', 2 => '8c Kz', 3 => 'Kg Tz'], '9l');
lay($t, '9c'); lay($t, '8c'); lay($t, '');
Faraon::run($t, fn($e) => $e->leave($u[3]));
$e = Faraon::run($t, fn($e) => $e);
ok($e->r['stage'] === 'pause' && $e->g['size'] === [1 => 5, 2 => 4], 'keď odíde predposledný, kolo sa uzavrie');
$new = Db::insert('users', ['username' => 'nov' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
Faraon::run($t, fn($e) => $e->sit($new, 4));
Faraon::run($t, fn($e) => $e->sit($u[3], 5));
$e = skipPause($t);
ok($e->g['size'] === [1 => 5, 2 => 4, 4 => 4] && $purse($new) === 9900 && (int)$e->r['pot'] === 400, 'nový hráč zaplatí vklad a začne s toľkými kartami ako najhorší');
ok(!isset($e->g['players'][5]) && $purse($u[3]) === 9900, 'kto z hry odišiel, čaká na ďalšiu hru');
Faraon::close($t);
ok($purse($new) === 10000 && $purse($u[3]) === 9900, 'zatvorenie vráti vklady iba tým, čo hrajú');

[$t, $u] = faraon([1 => '9c 8c', 2 => '7c 8z', 3 => 'Kg Tz'], '9l');
sizes($t, [2 => 2]);
Db::run("UPDATE poker_game_faraon SET stage='pause', act_at=? WHERE table_id=? AND stage='play'", [(time() + 60) * 1000, $t]);
$new = Db::insert('users', ['username' => 'nov' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
Faraon::run($t, fn($e) => $e->sit($new, 4));
ok(rejected(fn() => lay($t, '9c')), 'v prestávke sa nehrá');
$e = skipPause($t);
ok(count($e->g['players']) === 3 && $purse($new) === 10000, 'keď je niekto blízko konca, nový hráč čaká a neplatí');
Db::run("UPDATE poker_game_faraon SET stage='pause', act_at=? WHERE table_id=? AND stage='play'", [(time() + 60) * 1000, $t]);
Faraon::run($t, fn($e) => $e->leave($new));
Faraon::run($t, fn($e) => $e->leave($u[1]));
Faraon::run($t, fn($e) => $e->leave($u[2]));
$e = skipPause($t);
ok($purse($u[3]) === 10200, 'kto v hre ostane sám, berie bank');
Faraon::close($t);

echo "Faraón, odchody, časy a balíček\n";
[$t, $u] = faraon([1 => '9c 8c', 2 => '7c 8z', 3 => 'Kg Tz'], '9l');
Faraon::run($t, fn($e) => $e->leave($u[1]));
$e = Faraon::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && count($e->g['players']) === 2 && $purse($u[1]) === 9900, 'kto odíde počas hry, príde o vklad a hrá sa ďalej');
Faraon::run($t, fn($e) => $e->leave($u[2]));
ok($purse($u[3]) === 10200, 'posledný pri stole berie bank');
Faraon::close($t);

[$t, $u] = faraon([1 => '9c 8c', 2 => '7c 8z', 3 => 'Kg Tz'], '9l');
Faraon::run($t, fn($e) => $e->kick(['id' => $u[1], 'role' => 'player'], 3));
$e = Faraon::run($t, fn($e) => $e);
ok($purse($u[3]) === 10000 && $e->r['pot'] === 200, 'odobratému hráčovi sa vklad vráti');
ok(rejected(fn() => Faraon::run($t, fn($e) => $e->kick(['id' => $u[2], 'role' => 'player'], 1))), 'odoberať môže iba zakladateľ');
$late = static function () use ($t): Faraon {
    Db::run('UPDATE poker_game_faraon SET act_at=1 WHERE table_id=? AND stage=\'play\'', [$t]);
    return Faraon::run($t, fn($e) => $e);
};
$e = $late();
ok($count($e)[1] === 3 && $e->g['turn'] === 2, 'po vypršaní času sa potiahne karta');
$late();
$e = $late();
ok((bool)$e->seats[1]['sit_out'], 'po dvoch zmeškaných ťahoch má hráč pauzu');
ok(rejected(fn() => Faraon::run($t, fn($e) => $e->act($u[1], '', '', $e->handId(), $e->g['seq']))), 'ťah mimo poradia sa odmietne');
ok(rejected(fn() => Engine::run($t, fn($e) => $e->topUp($u[1], 100))), 'pokrové príkazy na stôl faraóna neplatia');
Faraon::close($t);

[$t, $u] = faraon([1 => 'Kg Kz 8z', 2 => '8c 9z'], '9l', 100, true, ['Tz']);
lay($t, '');
$e = lay($t, '');
ok($count($e) === [1 => 4, 2 => 2], 'keď niet čo ťahať, hra pokračuje');
Faraon::run($t, function (Faraon $e): void { $e->g['pile'] = ['9l', 'Tc', 'Tl', 'Tg']; $e->g['top'] = 'Tg'; $e->g['suit'] = 'g'; });
$e = lay($t, '');
ok(count($e->g['pile']) === 1 && $e->g['top'] === 'Tg' && $count($e)[1] === 5 && count($e->g['deck']) === 2, 'minutý balíček sa zamieša z kôpky, vrchná karta ostáva');
Faraon::close($t);

echo "Faraón, pohľad a boti\n";
[$t, $u] = faraon([1 => '9c 8c', 2 => '7c 8z'], '9l');
$view = Faraon::view($t, ['id' => $u[1], 'role' => 'player'], 0);
$seat = array_column($view['seats'], null, 'no');
ok($seat[1]['cards'] === ['9c', '8c'] && $seat[2]['cards'] === null && $seat[2]['count'] === 2, 'cudzie karty nevidno, iba ich počet');
ok(!str_contains(json_encode($view), '7c'), 'v odpovedi nie je žiadna cudzia karta');
ok($view['legal'] === ['leads' => ['9c']], 'hráč na ťahu vie, čo môže vyložiť');
ok(!str_contains((string)Db::value('SELECT state_enc FROM poker_game_faraon WHERE id=?', [$view['hand']['id']]), 'hands'), 'stav hry je v databáze zašifrovaný');
Faraon::close($t);

[$b] = [Db::insert('users', ['username' => 'fb' . Auth::randomCode(5), 'pass_hash' => '!', 'chips' => 1000000, 'created_at' => time()])];
$owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$b]);
ok(rejected(fn() => Tables::create($owner, ['kind' => 'faraon', 'name' => 'Zlý', 'seats' => 6, 'turn' => 20, 'stake' => 100])), 'viac než päť miest sa nedá');
ok(rejected(fn() => Tables::create($owner, ['kind' => 'faraon', 'name' => 'Zlý', 'seats' => 4, 'turn' => 20, 'stake' => 7])), 'vymyslený vklad sa odmietne');
$t = Tables::byCode(Tables::create($owner, ['kind' => 'faraon', 'name' => 'S botmi', 'seats' => 5, 'turn' => 20, 'stake' => 100, 'red' => 1, 'green' => 1, 'bots' => 1]))['id'];
Faraon::run($t, fn($e) => $e->sit($b, 1));
$e = Faraon::run($t, fn($e) => $e);
ok(count($e->seats) === 3 && $e->r['stage'] === 'play', 'boti doplnia stôl na 60 % a hra sa začne');
Faraon::run($t, fn($e) => $e->addBot($owner));
$rounds = $games = $wins = $turns = $bad = $wrong = 0;
$last = $people = null;
$won = [];
for ($i = 0; $i < 14000 && $games < 12; $i++) {
    Db::run('UPDATE poker_game_faraon SET act_at=1 WHERE table_id=? AND stage=\'play\'', [$t]);
    Db::run('UPDATE poker_game_seats SET last_seen_at=? WHERE table_id=?', [time(), $t]);
    $e = Faraon::run($t, function (Faraon $e) use ($b): Faraon {
        if ($e->r['stage'] === 'play' && $e->g['turn'] === $e->seatOf($b)) {
            [$c, $s] = FaraonRules::choose($e->g['hands'][$e->g['turn']], $e->g, 3, 3, (bool)$e->g['out']);
            $e->act($b, implode(',', $c), $s, $e->handId(), $e->g['seq']);
        }
        return $e;
    });
    $turns++;
    if ($e->r['stage'] === 'play') {
        $all = [...$e->g['deck'], ...$e->g['pile'], ...array_merge(...array_values($e->g['hands']))];
        $bad += count($all) === 32 && count(array_unique($all)) === 32 ? 0 : 1;
    } else {
        $rounds++;
        $sum = array_sum($e->g['size']);
        $wrong += $e->g['round'] === 1 || count(array_filter($e->g['size'])) !== $people || $sum === $last - 1 ? 0 : 1; // každým kolom ubudne práve jedna karta
        $last = $sum;
        $people = count($e->g['size']);
        if ($e->r['stage'] === 'done') {
            $games++;
            $alive = array_filter($e->g['size']);
            $wrong += isset($alive[$e->g['result']['seat']]) && (count($alive) === 1 || !isset($alive[$e->seatOf($b)])) ? 0 : 1;
            $wins += $e->g['result']['seat'] === $e->seatOf($b) ? 1 : 0;
        }
        Db::run('UPDATE poker_game_faraon SET act_at=1 WHERE table_id=?', [$t]);
    }
}
ok($games === 12, "12 hier s botmi sa dohralo ($wins výhier, " . round($rounds / 12, 1) . ' kola a ' . round($turns / 12) . ' ťahov na hru)');
ok($wrong === 0, 'každé kolo uberie porazenému jednu kartu a vyhráva ten, kto v hre ostane');
ok($bad === 0, 'v hre je po každom ťahu presne 32 rôznych kariet');
$st = Db::one('SELECT faraon_played AS p, faraon_net AS n, chips FROM poker_game_users WHERE id=?', [$b]);
$other = (int)Db::value("SELECT COALESCE(SUM(amount),0) FROM poker_game_transactions WHERE user_id=? AND kind='level'", [$b]);
$open = (int)Db::value("SELECT COUNT(*)*100 FROM poker_game_faraon WHERE table_id=? AND stage<>'done'", [$t]);
ok($st['chips'] === 1000000 + $st['n'] + $other - $open, 'žetóny na účte presne sedia so štatistikou');
Faraon::run($t, fn($e) => $e->leave($b));
$e = Faraon::run($t, fn($e) => $e);
ok($e->r === null || $e->r['stage'] === 'done', 'boti sami medzi sebou nehrajú');
Faraon::close($t);
