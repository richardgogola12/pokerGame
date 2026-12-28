<?php
declare(strict_types=1);

echo "Opustené stoly\n";
$leave = static function (string $kind, int $private) : array {
    [$t, $u] = $kind === 'poker' ? (static function (): array {
        $id = Db::insert('users', ['username' => 'st-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
        $other = Db::insert('users', ['username' => 'st-' . Auth::randomCode(6), 'pass_hash' => '!', 'chips' => 10000, 'created_at' => time()]);
        $owner = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$id]);
        $t = Tables::byCode(Tables::create($owner, ['kind' => 'cash', 'name' => 'Opustený', 'blind' => 10, 'seats' => 4, 'turn' => 30, 'bots' => 1]))['id'];
        Engine::run($t, static function ($e) use ($id, $other): void {
            $e->sit($id, 1, 1000);
            $e->sit($other, 2, 1000);
        });
        return [$t, [1 => $id, 2 => $other]];
    })() : partyTable($kind, 2);
    Db::run('UPDATE poker_game_tables SET is_private=?, active_at=? WHERE id=?', [$private, time() - 7200, $t]);
    Db::run('UPDATE poker_game_seats SET last_seen_at=? WHERE table_id=?', [time() - 7200, $t]);
    for ($i = 0; $i < 40 && Db::value('SELECT COUNT(*) FROM poker_game_seats WHERE table_id=?', [$t]); $i++) {
        Tables::lobby(Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]), 'poker');
    }
    return [$t, $u];
};
foreach (['poker', 'uno', 'clovece'] as $kind) {
    [$t, $u] = $leave($kind, 0);
    $row = Db::one('SELECT * FROM poker_game_tables WHERE id=?', [$t]);
    ok($row['is_open'] === 1 && !Db::value('SELECT COUNT(*) FROM poker_game_seats WHERE table_id=?', [$t]), "$kind: verejný stôl po odchode hráčov ostane otvorený a prázdny");
    ok((int)Db::value('SELECT SUM(chips) FROM poker_game_users WHERE id IN (?,?)', array_values($u)) === 20000, "$kind: žetóny sa vrátili");
    $me = Db::one('SELECT * FROM poker_game_users WHERE id=?', [$u[1]]);
    ok(in_array($row['code'], array_column(Tables::lobby($me, $kind), 'code'), true), "$kind: stôl je v zozname");
    $class = Tables::engine($row);
    $class::run($t, static fn($e) => $kind === 'poker' ? $e->sit($u[1], 1, 1000) : $e->sit($u[1], 1));
    $class::run($t, static fn($e) => $kind === 'poker' ? $e->sit($u[2], 2, 1000) : $e->sit($u[2], 2));
    ok((int)Db::value('SELECT COUNT(*) FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id WHERE u.is_bot=0 AND s.table_id=?', [$t]) === 2, "$kind: k stolu si dá znova sadnúť");
    $class::close($t);
}
[$t] = $leave('uno', 1);
ok((int)Db::value('SELECT is_open FROM poker_game_tables WHERE id=?', [$t]) === 0, 'opustený súkromný stôl sa zatvorí');
