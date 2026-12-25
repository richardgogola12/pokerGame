<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$before = max(0, (int)query('pred'));
$hands = Db::all(
    "SELECT h.*, p.hole_enc, p.seat_no AS my_seat, p.committed, p.won, p.folded, t.name, t.kind FROM poker_game_hand_players p
     JOIN poker_game_hands h ON h.id=p.hand_id JOIN poker_game_tables t ON t.id=h.table_id
     WHERE p.user_id=? AND h.stage='done' AND (?=0 OR h.id<?) ORDER BY h.id DESC LIMIT 20",
    [$user['id'], $before, $before]
);
$players = $actions = [];
if ($hands) {
    $ids = array_column($hands, 'id');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    foreach (Db::all("SELECT p.*, u.username FROM poker_game_hand_players p JOIN poker_game_users u ON u.id=p.user_id WHERE p.hand_id IN ($marks) ORDER BY p.seat_no", $ids) as $p) {
        $players[$p['hand_id']][$p['seat_no']] = $p;
    }
    foreach (Db::all("SELECT * FROM poker_game_actions WHERE hand_id IN ($marks) ORDER BY hand_id, seq", $ids) as $a) {
        $actions[$a['hand_id']][] = $a;
    }
}
$cards = static fn(string $s): string => implode(' ', str_split($s, 2));
$verbs = ['ante' => 'vklad', 'sb' => 'malý blind', 'bb' => 'veľký blind', 'fold' => 'zložené', 'check' => 'čaká', 'call' => 'dorovnané', 'bet' => 'stávka', 'raise' => 'navýšené na', 'allin' => 'all-in'];
$stages = ['preflop' => 'Pred flopom', 'flop' => 'Flop', 'turn' => 'Turn', 'river' => 'River'];
Page::head('Moje hry', $user, 'history');
?>
<main class="container">
  <div class="page-head"><h1>Moje hry</h1></div>
  <?php if (!$hands): ?><p class="muted">Zatiaľ ste neodohrali žiadnu hru. <a href="lobby.php">Vybrať si stôl</a></p><?php endif ?>
  <?php foreach ($hands as $h):
      $net = $h['won'] - $h['committed'];
      $cancelled = !empty(json_decode((string)$h['result'], true)['cancelled']); ?>
  <details class="hand">
    <summary>
      <span class="hand-cards" data-cards="<?= $cards(Security::decrypt($h['hole_enc'], "hole|{$h['id']}|{$h['my_seat']}")) ?>"></span>
      <span class="hand-board" data-cards="<?= $h['board'] ? $cards($h['board']) : '' ?>"></span>
      <?php if ($h['board2']): ?><span class="hand-board" data-cards="<?= $cards($h['board2']) ?>"></span><?php endif ?>
      <span class="hand-meta"><?= e($h['name']) ?><?= $h['kind'] === 'sng' ? ' (turnaj)' : '' ?>, hra <?= $h['hand_no'] ?><br><?= date('j. n. Y H:i', $h['started_at']) ?></span>
      <b class="hand-net <?= $net > 0 ? 'plus' : ($net < 0 ? 'minus' : '') ?>"><?= $cancelled ? 'zrušená' : ($net > 0 ? '+' : '') . chips($net) ?></b>
    </summary>
    <div class="hand-detail">
      <?php if (!$cancelled): ?><a class="btn btn-primary btn-sm mb-3" href="replay.php?h=<?= $h['id'] ?>">Prehrať ťah po ťahu</a><?php endif ?>
      <ul class="hand-players"><?php foreach ($players[$h['id']] as $p): ?>
        <li><?= e($p['username']) ?><?php if ($p['shown']): ?> <span data-cards="<?= $cards(Security::decrypt($p['hole_enc'], "hole|{$h['id']}|{$p['seat_no']}")) ?>"></span><?php endif ?>
          <?= e($p['hand_name']) ?><?= $p['won'] ? ' <b class="plus">berie ' . chips($p['won']) . '</b>' : '' ?></li><?php endforeach ?></ul>
      <?php $stage = '';
      foreach ($actions[$h['id']] ?? [] as $a) {
          if ($a['stage'] !== $stage) {
              echo ($stage ? '</p>' : '') . '<p><b>' . ($stages[$a['stage']] ?? '') . ':</b> ';
              $stage = $a['stage'];
          } else {
              echo ', ';
          }
          echo e($players[$h['id']][$a['seat_no']]['username']) . ' ' . ($verbs[$a['action']] ?? '') . ($a['amount'] ? ' ' . chips($a['amount']) : '');
      }
      echo $stage ? '</p>' : ''; ?>
    </div>
  </details>
  <?php endforeach ?>
  <?php if (count($hands) === 20): ?><a class="btn btn-outline-light mt-3" href="history.php?pred=<?= end($hands)['id'] ?>">Staršie hry</a><?php endif ?>
</main>
<?php Page::foot();
