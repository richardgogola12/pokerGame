<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$faraon = Page::game($user) === 'faraon';
$rows = Db::all(
    'SELECT u.id, u.username, u.avatar, u.hands_played, u.hands_won, u.net_chips, u.faraon_played, u.faraon_won, u.faraon_net, u.xp,
            u.chips + COALESCE((SELECT SUM(s.stack+s.pending) FROM poker_game_seats s JOIN poker_game_tables t ON t.id=s.table_id AND t.kind=\'cash\' WHERE s.user_id=u.id),0) AS total
     FROM poker_game_users u WHERE u.is_bot=0 AND u.is_banned=0' . ($faraon ? ' AND u.faraon_played>0 ORDER BY u.faraon_won DESC, u.faraon_net DESC, u.id' : ' ORDER BY total DESC, u.id') . ' LIMIT 50'
);
Page::head('Rebríček', $user, 'leaderboard');
?>
<main class="container">
  <div class="page-head"><h1>Rebríček</h1></div>
  <?php Page::gameSwitch('leaderboard.php', $faraon ? 'faraon' : 'poker') ?>
  <?php if ($faraon && !$rows): ?><p class="muted">Faraóna ešte nikto nedohral. <a href="lobby.php?hra=faraon">Zahrať si prvý</a></p><?php else: ?>
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th class="num">#</th><th>Hráč</th><th class="num">Úroveň</th><?= $faraon ? '<th class="num">Výhry</th>' : '<th class="num">Žetóny</th>' ?><th class="num">Hry</th><th class="num">Zisk z hry</th></tr></thead><tbody>
  <?php foreach ($rows as $i => $r): ?>
    <tr<?= $r['id'] === $user['id'] ? ' class="me"' : '' ?>><td class="num"><?= $i + 1 ?></td><td class="nowrap"><?= Page::avatar($r['avatar']) ?> <?= e($r['username']) ?></td><td class="num"><?= Level::of($r['xp']) ?></td><td class="num"><b><?= chips($faraon ? $r['faraon_won'] : $r['total']) ?></b></td><td class="num"><?= chips($faraon ? $r['faraon_played'] : $r['hands_played']) ?></td><td class="num"><?php $net = $faraon ? $r['faraon_net'] : $r['net_chips']; echo ($net > 0 ? '+' : '') . chips($net) ?></td></tr>
  <?php endforeach ?>
  </tbody></table></div><?php endif ?>
</main>
<?php Page::foot();
