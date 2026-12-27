<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$before = max(0, (int)query('pred'));
$game = Page::game($user);
if (isset(Tables::ROOMS[$game])) {
    $rounds = Db::all(
        "SELECT r.*, p.paid, p.won, p.note AS mine, t.name, (SELECT username FROM poker_game_users w WHERE w.id=r.winner_id) AS winner,
                (SELECT GROUP_CONCAT(u.username ORDER BY q.seat_no SEPARATOR ', ') FROM poker_game_round_players q JOIN poker_game_users u ON u.id=q.user_id WHERE q.round_id=r.id AND q.user_id<>p.user_id) AS others
         FROM poker_game_round_players p JOIN poker_game_rounds r ON r.id=p.round_id JOIN poker_game_tables t ON t.id=r.table_id
         WHERE p.user_id=? AND r.kind=? AND r.stage='done' AND (?=0 OR r.id<?) ORDER BY r.id DESC LIMIT 30", [$user['id'], $game, $before, $before]);
    Page::head('Moje hry', $user, 'history');
    echo '<main class="container"><div class="page-head"><h1>Moje hry</h1></div>';
    Page::gameSwitch('history.php', $game);
    if (!$rounds) {
        echo '<p class="muted">Zatiaľ ste tu nehrali. <a href="lobby.php?hra=' . $game . '">Vybrať si stôl</a></p>';
    }
    foreach ($rounds as $r) {
        $net = $r['won'] - $r['paid'];
        $what = $r['note'] ?: ($r['winner'] === null ? 'Zrušená hra' : ($r['winner_id'] === $user['id'] ? 'Výhra' : 'Vyhráva ' . $r['winner']));
        echo '<div class="round"><span><b>' . e($what) . '</b><small>' . e($r['name']) . ', hra ' . $r['round_no'] . ', ' . date('j. n. Y H:i', $r['started_at'])
            . ($r['mine'] !== '' ? '<br>' . e($r['mine']) : '') . ($r['others'] ? '<br>Pri stole: ' . e((string)$r['others']) : '') . '</small></span>'
            . '<b class="hand-net ' . ($net > 0 ? 'plus' : ($net < 0 ? 'minus' : '')) . '">' . ($net > 0 ? '+' : '') . chips($net) . '</b></div>';
    }
    if (count($rounds) === 30) {
        echo '<a class="btn btn-outline-light mt-3" href="history.php?hra=' . $game . '&amp;pred=' . end($rounds)['id'] . '">Staršie hry</a>';
    }
    echo '</main>';
    Page::foot();
    exit;
}
if ($game === 'faraon') {
    $rounds = Db::all(
        "SELECT r.*, p.won, t.name, (SELECT username FROM poker_game_users w WHERE w.id=r.winner_id) AS winner,
                (SELECT GROUP_CONCAT(u.username ORDER BY q.seat_no SEPARATOR ', ') FROM poker_game_faraon_players q JOIN poker_game_users u ON u.id=q.user_id WHERE q.round_id=r.id AND q.user_id<>p.user_id) AS others
         FROM poker_game_faraon_players p JOIN poker_game_faraon r ON r.id=p.round_id JOIN poker_game_tables t ON t.id=r.table_id
         WHERE p.user_id=? AND r.stage='done' AND (?=0 OR r.id<?) ORDER BY r.id DESC LIMIT 30", [$user['id'], $before, $before]);
    Page::head('Moje hry', $user, 'history');
    echo '<main class="container"><div class="page-head"><h1>Moje hry</h1></div>';
    Page::gameSwitch('history.php', 'faraon');
    if (!$rounds) {
        echo '<p class="muted">Faraóna ste zatiaľ nehrali. <a href="lobby.php?hra=faraon">Vybrať si stôl</a></p>';
    }
    foreach ($rounds as $r) {
        $cancelled = $r['winner_id'] === null;
        $net = $cancelled ? 0 : $r['won'] - $r['stake'];
        $won = $r['winner_id'] === $user['id'];
        echo '<div class="round"><span><b>' . ($cancelled ? 'Zrušená hra' : ($won ? 'Výhra' : 'Vyhráva ' . e((string)$r['winner']))) . '</b>'
            . '<small>' . e($r['name']) . ', hra ' . $r['round_no'] . ', ' . date('j. n. Y H:i', $r['started_at']) . '<br>Súperi: ' . e((string)$r['others']) . '</small></span>'
            . '<b class="hand-net ' . ($net > 0 ? 'plus' : ($net < 0 ? 'minus' : '')) . '">' . ($net > 0 ? '+' : '') . chips($net) . '</b></div>';
    }
    if (count($rounds) === 30) {
        echo '<a class="btn btn-outline-light mt-3" href="history.php?hra=faraon&amp;pred=' . end($rounds)['id'] . '">Staršie hry</a>';
    }
    echo '</main>';
    Page::foot();
    exit;
}
if (Page::game($user) === 'sedma') {
    $rounds = Db::all(
        "SELECT r.*, p.won, p.gone, p.seat_no, t.name,
                (SELECT GROUP_CONCAT(CONCAT(q.seat_no, ':', u.username) ORDER BY q.seat_no) FROM poker_game_sedma_players q JOIN poker_game_users u ON u.id=q.user_id WHERE q.round_id=r.id AND q.gone=0 AND q.user_id<>p.user_id) AS others
         FROM poker_game_sedma_players p JOIN poker_game_sedma r ON r.id=p.round_id JOIN poker_game_tables t ON t.id=r.table_id
         WHERE p.user_id=? AND r.stage='done' AND (?=0 OR r.id<?) ORDER BY r.id DESC LIMIT 30", [$user['id'], $before, $before]);
    Page::head('Moje hry', $user, 'history');
    echo '<main class="container"><div class="page-head"><h1>Moje hry</h1></div>';
    Page::gameSwitch('history.php', 'sedma');
    if (!$rounds) {
        echo '<p class="muted">Krížovú sedmu ste zatiaľ nehrali. <a href="lobby.php?hra=sedma">Vybrať si stôl</a></p>';
    }
    foreach ($rounds as $r) {
        $side = SedmaRules::side($r['seat_no']);
        $team = [[], []];
        foreach (array_filter(explode(',', (string)$r['others'])) as $o) {
            [$no, $name] = explode(':', $o, 2);
            if ((int)$no !== $r['seat_no']) {
                $team[SedmaRules::side((int)$no)][] = $name;
            }
        }
        $cancelled = $r['winner_side'] === null;
        $won = !$r['gone'] && $r['winner_side'] === $side;
        $net = $cancelled && !$r['gone'] ? 0 : $r['won'] - $r['stake'];
        $score = $side ? "{$r['score_b']} : {$r['score_a']}" : "{$r['score_a']} : {$r['score_b']}";
        echo '<div class="round"><span><b>' . ($r['gone'] ? 'Odchod počas hry' : ($cancelled ? 'Zrušená hra' : ($won ? 'Výhra ' : 'Prehra ') . $score)) . '</b>'
            . '<small>' . e($r['name']) . ', hra ' . $r['round_no'] . ', ' . date('j. n. Y H:i', $r['started_at'])
            . ($cancelled || $r['gone'] ? '' : '<br>S hráčom ' . e(implode('', $team[$side])) . ' proti ' . e(implode(' a ', $team[1 - $side]))) . '</small></span>'
            . '<b class="hand-net ' . ($net > 0 ? 'plus' : ($net < 0 ? 'minus' : '')) . '">' . ($net > 0 ? '+' : '') . chips($net) . '</b></div>';
    }
    if (count($rounds) === 30) {
        echo '<a class="btn btn-outline-light mt-3" href="history.php?hra=sedma&amp;pred=' . end($rounds)['id'] . '">Staršie hry</a>';
    }
    echo '</main>';
    Page::foot();
    exit;
}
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
  <?php Page::gameSwitch('history.php', 'poker') ?>
  <?php if (!$hands): ?><p class="muted">Zatiaľ ste neodohrali žiadnu hru. <a href="lobby.php?hra=poker">Vybrať si stôl</a></p><?php endif ?>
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
