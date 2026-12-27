<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$game = Page::game($user);
$own = $game !== 'poker';
$room = isset(Tables::ROOMS[$game]); // novšie hry majú štatistiku v poker_game_stats, faraón a sedma vlastné stĺpce
$cols = $room ? 'z.played, z.won, z.net' : ($own ? "u.{$game}_played AS played, u.{$game}_won AS won, u.{$game}_net AS net" : 'u.hands_played AS played, u.hands_won AS won, u.net_chips AS net');
$rows = Db::all(
    'SELECT u.id, u.username, u.avatar, ' . $cols . ', u.xp,
            u.chips + COALESCE((SELECT SUM(s.stack+s.pending) FROM poker_game_seats s JOIN poker_game_tables t ON t.id=s.table_id AND t.kind=\'cash\' WHERE s.user_id=u.id),0) AS total
     FROM poker_game_users u' . ($room ? ' JOIN poker_game_stats z ON z.user_id=u.id AND z.game=?' : '') . ' WHERE u.is_bot=0 AND u.is_banned=0' . ($own ? ' AND ' . ($room ? 'z.played' : "u.{$game}_played") . ">0 ORDER BY won DESC, net DESC, u.id" : ' ORDER BY total DESC, u.id') . ' LIMIT 50',
    $room ? [$game] : []
);
Page::head('Rebríček', $user, 'leaderboard');
?>
<main class="container">
  <div class="page-head"><h1>Rebríček</h1></div>
  <?php Page::gameSwitch('leaderboard.php', $game) ?>
  <?php if ($own && !$rows): ?><p class="muted"><?= mb_convert_case(mb_substr(Tables::WHAT[$game], 0, 1), MB_CASE_UPPER) . mb_substr(Tables::WHAT[$game], 1) ?> ešte nikto nedohral. <a href="lobby.php?hra=<?= $game ?>">Zahrať si prvý</a></p><?php else: ?>
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th class="num">#</th><th>Hráč</th><th class="num">Úroveň</th><?= $own ? '<th class="num">Výhry</th>' : '<th class="num">Žetóny</th>' ?><th class="num">Hry</th><th class="num">Zisk z hry</th></tr></thead><tbody>
  <?php foreach ($rows as $i => $r): ?>
    <tr<?= $r['id'] === $user['id'] ? ' class="me"' : '' ?>><td class="num"><?= $i + 1 ?></td><td class="nowrap"><?= Page::avatar($r['avatar']) ?> <?= e($r['username']) ?></td><td class="num"><?= Level::of($r['xp']) ?></td><td class="num"><b><?= chips($own ? $r['won'] : $r['total']) ?></b></td><td class="num"><?= chips($r['played']) ?></td><td class="num"><?php $net = $r['net']; echo ($net > 0 ? '+' : '') . chips($net) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div><?php endif ?>
</main>
<?php Page::foot();
