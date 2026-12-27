<?php
declare(strict_types=1);

echo "Kreslenie, slová a kresba\n";
$bad = [];
foreach (Sketch::all() as $list) {
    $bad = array_merge($bad, array_filter($list, static fn($w) => Words::clean($w, 40) === null));
}
ok($bad === [], 'slová majú iba písmená a medzery ' . implode(', ', $bad));
ok(Sketch::near('kocka', 'mačka') === false && Sketch::near('macky', 'mačka') && Sketch::near('hrad', 'hradba') && !Sketch::near('ma', 'mačka'), 'tesne vedľa');
ok(Sketch::leaks('no predsa M A Č K A!', 'mačka') && !Sketch::leaks('neviem', 'mačka'), 'slovo v správe');
ok(Sketch::valid('N3,1:0,0,999,999;C:1,2;U;X;N11,3:5,5') && !Sketch::valid('N3,1:0,0,9') && !Sketch::valid('X;') && !Sketch::valid("X\n") && !Sketch::valid('N3,9:1,1') && !Sketch::valid('<b>') && !Sketch::valid('') && !Sketch::valid('C:' . str_repeat('1,1,', 3000) . '1,1'), 'kresba prejde iba v dohodnutom tvare');

function kreslenie(int $n, int $stake = 100, int $goal = 1): array
{
    $u = [];
    for ($no = 1; $no <= $n; $no++) {
        $u[$no] = Db::insert('users', ['username' => 'kr-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
    }
    $t = Db::insert('tables', ['code' => Auth::randomCode(10), 'name' => 'Kr', 'kind' => 'kreslenie', 'entry' => $stake, 'goal' => $goal, 'owner_id' => $u[1], 'max_seats' => 8, 'small_blind' => 0, 'big_blind' => 0,
        'min_buyin' => 0, 'max_buyin' => 0, 'turn_time' => 60, 'auto_bots' => 0, 'created_at' => time(), 'active_at' => time()]);
    Kreslenie::run($t, function (Kreslenie $e) use ($u): void {
        foreach ($u as $no => $id) {
            $e->sit($id, $no);
        }
    });
    // Poradie je náhodné, pre test ho zoradíme.
    Kreslenie::run($t, function (Kreslenie $e) use ($n, $goal): void {
        $all = array_merge(...array_fill(0, $goal, range(1, $n)));
        $e->g['turn'] = array_shift($all);
        $e->g['queue'] = $all;
        $e->g['offer'] = ['mačka', 'veterný mlyn', 'láska'];
    });
    return [$t, $u];
}
$kr = fn(int $t, int $uid, string $what, array $more = []) => Kreslenie::run($t, function (Kreslenie $e) use ($uid, $what, $more): Kreslenie {
    $e->act($uid, ['action' => $what, 'hand' => $e->handId()] + $more);
    return $e;
});
$late = fn(int $t) => Kreslenie::run($t, function (Kreslenie $e): void { $e->g['until'] = 1; $e->r['act_at'] = 1; });
$kv = fn(int $t, int $uid) => Kreslenie::view($t, ['id' => $uid, 'role' => 'player'], 0);

echo "Kreslenie, priebeh\n";
[$t, $u] = kreslenie(3);
ok($kv($t, $u[1])['legal']['words'][1] === ['veterný mlyn', 'stredné', 2] && $kv($t, $u[2])['legal'] === null && !str_contains(json_encode($kv($t, $u[2]), JSON_UNESCAPED_UNICODE), 'mačka'), 'slová na výber vidí iba ten, kto kreslí');
ok(rejected(fn() => $kr($t, $u[2], 'pick', ['level' => 0])) && rejected(fn() => $kr($t, $u[1], 'pick', ['level' => 3])), 'cudzí výber sa odmietne');
$e = $kr($t, $u[1], 'pick', ['level' => 1]);
$hand = $e->handId();
$v = $kv($t, $u[2]);
ok($v['hand']['stage'] === 'draw' && $v['hand']['word'][0] === null && $v['hand']['word'][7] === ' ' && !str_contains(json_encode($v, JSON_UNESCAPED_UNICODE), 'mlyn') && $kv($t, $u[1])['hand']['word'][0] === 'V', 'hádajúci vidia iba dĺžku slova');
Kreslenie::ink($t, $u[1], $hand, 'N0,1:10,10,20,20');
Kreslenie::ink($t, $u[1], $hand, 'C:30,30');
ok(rejected(fn() => Kreslenie::ink($t, $u[2], $hand, 'X')) && rejected(fn() => Kreslenie::ink($t, $u[1], $hand + 1, 'X')) && rejected(fn() => Kreslenie::ink($t, $u[1], $hand, 'DROP')), 'kresliť môže iba ten, kto je na rade');
$s = Kreslenie::sheet($t, $hand, 0);
ok($s['data'] === 'N0,1:10,10,20,20;C:30,30' && Kreslenie::sheet($t, $hand, $s['last'])['data'] === '', 'kresba sa posiela po kúskoch');
ok(rejected(fn() => Kreslenie::hush($t, 'je to VETERNY mlyn')) && Kreslenie::hush($t, 'pekné') === null, 'slovo sa do chatu napísať nedá');
$e = $kr($t, $u[2], 'guess', ['text' => 'zámok']);
ok(end($e->g['log'])['text'] === 'zámok', 'zlý tip vidia všetci');
$e = $kr($t, $u[2], 'guess', ['text' => 'veterny mly']);
ok(!isset(end($e->g['log'])['text']) && $kv($t, $u[2])['hand']['near'] === 'veterny mly' && $kv($t, $u[3])['hand']['near'] === '', 'tip tesne vedľa sa povie iba tomu, kto ho napísal');
ok(rejected(fn() => $kr($t, $u[1], 'guess', ['text' => 'veterný mlyn'])), 'kto kreslí, nehádá');
$e = $kr($t, $u[2], 'guess', ['text' => 'VETERNÝ MLYN']);
ok($e->g['gain'] === [2 => 12] && $e->r['stage'] === 'draw' && $e->g['until'] - (int)(microtime(true) * 1000) <= 30100, 'prvý má 10 bodov a 2 za náročnosť, ostatným ostane polovica času');
ok(rejected(fn() => $kr($t, $u[2], 'guess', ['text' => 'veterný mlyn'])), 'druhý raz sa body nedajú získať');
$e = $kr($t, $u[3], 'guess', ['text' => 'veterný mlyn']);
ok($e->r['stage'] === 'show' && $e->g['pts'] === [1 => 12, 2 => 12, 3 => 10], 'keď uhádnu všetci, má plný počet aj ten, kto kreslil');
$late($t);
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->r['stage'] === 'pick' && $e->g['turn'] === 2 && Kreslenie::sheet($t, $hand, 0)['data'] === '', 'kreslí ďalší na čistý papier');
$late($t);
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->r['stage'] === 'draw' && $e->g['level'] === 0, 'kto si nevyberie, kreslí ľahké slovo');
Kreslenie::run($t, function (Kreslenie $e): void { $e->g['word'] = 'korytnačka'; $e->r['act_at'] = 1; });
$e = Kreslenie::run($t, fn($e) => $e);
ok(count($e->g['hints']) === 1 && count(array_filter($kv($t, $u[1])['hand']['word'])) === 1 && $e->r['stage'] === 'draw', 'v polovici času sa odkryje písmeno');
$late($t);
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->r['stage'] === 'show' && $e->g['pts'][2] === 12, 'keď nikto neuhádne, body nie sú');
$late($t);
Kreslenie::run($t, fn($e) => $e->sitOut($u[3], true));
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [1, 2] && $purse($u[1]) === 10050 && $purse($u[3]) === 9900, 'pri pauze sa kresba preskočí a rovnaké body si bank delia');
Kreslenie::close($t);

echo "Kreslenie, odchody\n";
[$t, $u] = kreslenie(3, 0, 2);
$e = Kreslenie::run($t, fn($e) => $e->leave($u[1]));
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->g['turn'] === 2 && $e->r['stage'] === 'pick' && count($e->g['players']) === 2 && $e->g['total'] === 4 && !isset($e->seats[1]), 'odíde ten, kto vyberal slovo');
$new = Db::insert('users', ['username' => 'kr-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10, 'created_at' => time()]);
Kreslenie::run($t, fn($e) => $e->sit($new, 5));
$kr($t, $u[2], 'pick', ['level' => 0]);
$kr($t, $u[2], 'done');
$late($t);
$e = Kreslenie::run($t, fn($e) => $e);
ok(isset($e->g['players'][5]) && in_array(5, $e->g['queue'], true), 'nový hráč sa pridá pri ďalšej kresbe');
ok(rejected(fn() => Kreslenie::run($t, fn($e) => $e->addBot(['id' => $u[1], 'role' => 'admin']))), 'bota pridať nejde');
Kreslenie::run($t, fn($e) => $e->leave($new));
Kreslenie::run($t, fn($e) => $e->leave($u[3]));
$e = Kreslenie::run($t, fn($e) => $e);
ok($e->r['stage'] === 'done' && $e->g['result']['win'] === [2], 'posledný pri stole vyhráva');
Kreslenie::close($t);
[$t, $u] = kreslenie(2);
Kreslenie::close($t);
ok($purse($u[1]) === 10000 && $purse($u[2]) === 10000, 'zavretie stola vráti vklady');
