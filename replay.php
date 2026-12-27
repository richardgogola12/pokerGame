<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$h = Db::one(
    "SELECT h.*, p.seat_no AS my_seat, t.name, t.max_seats FROM poker_game_hand_players p
     JOIN poker_game_hands h ON h.id=p.hand_id JOIN poker_game_tables t ON t.id=h.table_id
     WHERE h.id=? AND p.user_id=? AND h.stage='done'", [(int)query('h'), $user['id']]);
$result = $h ? json_decode((string)$h['result'], true) : null;
if (!$h || !empty($result['cancelled'])) {
    redirect('history.php');
}
$players = [];
foreach (Db::all('SELECT p.*, u.username, u.avatar, u.is_bot FROM poker_game_hand_players p JOIN poker_game_users u ON u.id=p.user_id WHERE p.hand_id=? ORDER BY p.seat_no', [$h['id']]) as $p) {
    $mine = $p['user_id'] === $user['id'];
    $players[] = [
        'no' => $p['seat_no'], 'name' => $p['username'], 'avatar' => $p['avatar'], 'bot' => (bool)$p['is_bot'],
        'start' => $p['start_stack'], 'committed' => $p['committed'], 'won' => $p['won'], 'handName' => $p['shown'] ? $p['hand_name'] : '',
        'shown' => (bool)$p['shown'],
        // Karty súperov, ktoré neboli vyložené, sa do stránky vôbec nedostanú.
        'cards' => $mine || $p['shown'] ? str_split(Security::decrypt($p['hole_enc'], "hole|{$h['id']}|{$p['seat_no']}"), 2) : null,
    ];
}
$data = [
    'hand' => $h['id'], 'no' => $h['hand_no'], 'table' => $h['name'], 'seats' => max($h['max_seats'], max(array_column($players, 'no'))),
    'sb' => $h['small_blind'], 'bb' => $h['big_blind'], 'dealer' => $h['dealer_seat'], 'sbSeat' => $h['sb_seat'], 'bbSeat' => $h['bb_seat'],
    'me' => $h['my_seat'], 'board' => $h['board'] === '' ? [] : str_split($h['board'], 2), 'players' => $players, 'result' => $result,
    'board2' => $h['board2'] === '' ? [] : str_split($h['board2'], 2), 'runAt' => $h['twice'] ? $h['twice'] - 1 : null, 'bomb' => (bool)$h['bomb'],
    'actions' => Db::all('SELECT seq, seat_no AS seat, action, amount, stage FROM poker_game_actions WHERE hand_id=? ORDER BY seq', [$h['id']]),
];
Page::head('Prehrávanie hry', $user, '', 'at-table');
?>
<div class="room" id="room" data-replay="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
  <header class="table-bar">
    <a class="icon-btn" href="history.php" aria-label="Späť na moje hry"><?= Page::icon('i-back') ?></a>
    <div class="table-title"><b><?= e($h['name']) ?>, hra <?= $h['hand_no'] ?></b><span><?= date('j. n. Y H:i', $h['started_at']) ?>, blindy <?= chips($h['small_blind']) ?>/<?= chips($h['big_blind']) ?></span></div>
    <button class="icon-btn" id="btn-chat" aria-label="Priebeh hry"><?= Page::icon('i-chat') ?></button>
  </header>
  <?php Room::stage() ?>
  <footer class="controls"><div class="inner">
    <input type="range" class="form-range" id="r-range" min="0" value="0" aria-label="Krok hry">
    <div class="replay-row">
      <button class="step" id="r-first" aria-label="Na začiatok">«</button><button class="step" id="r-prev" aria-label="Krok späť">‹</button>
      <button class="mv r" id="r-play">Prehrať</button>
      <button class="step" id="r-next" aria-label="Krok vpred">›</button><button class="step" id="r-last" aria-label="Na koniec">»</button>
    </div></div></footer>
  <aside class="side" id="side" aria-label="Priebeh hry"><div class="side-head"><h2>Priebeh hry</h2><button class="btn-close" id="side-close" aria-label="Zavrieť"></button></div><div class="log" id="log" tabindex="0"></div></aside>
</div>
<?php Page::foot('diler.js', 'stage.js', 'replay.js');
