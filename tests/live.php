<?php
/** Čakanie na zmenu pri stole a mazanie starých údajov. */
declare(strict_types=1);

echo "Okamžité správy o zmene\n";
[$lt] = setup([1000, 1000]);
$m1 = Live::changed($lt);
ok($m1 !== '' && Live::mark($lt) === $m1, 'zmena nechá pri stole značku');
$from = microtime(true);
ok(Live::wait($lt, 'stará značka', 0, microtime(true) + 8) && microtime(true) - $from < 0.5, 'kto zmenu ešte nevidel, nečaká');
$from = microtime(true);
$due = (int)(microtime(true) * 1000) + 300;
Live::wait($lt, $m1, $due, microtime(true) + 8);
$took = microtime(true) - $from;
ok($took > 0.25 && $took < 0.8, 'čakanie sa skončí v čase, keď má niečo nastať');
$from = microtime(true);
$child = proc_open([PHP_BINARY, '-r', 'usleep(300000); file_put_contents($argv[1], "nova");', APP . "/storage/live/t$lt"], [], $pipes);
Live::wait($lt, $m1, 0, microtime(true) + 8);
$took = microtime(true) - $from;
ok($took > 0.2 && $took < 2, 'cudzia zmena čakanie hneď ukončí');
proc_close($child);
ok((int)Db::value('SELECT 1') === 1, 'po čakaní sa databáza znova pripojí');
$held = [];
for ($i = 0; $i < 8; $i++) {
    $held[$i] = fopen(APP . "/storage/live/cakaren$i", 'c');
    flock($held[$i], LOCK_EX | LOCK_NB);
}
ok(Live::wait($lt, $m1, 0, microtime(true) + 8) === false, 'pri plnej čakárni server odpovie hneď');
array_map('fclose', $held);

echo "Osobné údaje\n";
$typed = 'mojeTajneHeslo' . random_int(1, 1 << 30);
ok(rejected(fn() => Auth::login($typed, 'x')) && !Db::value('SELECT 1 FROM poker_game_audit WHERE detail=?', [$typed]), 'neznáme meno sa do denníka nezapíše');
