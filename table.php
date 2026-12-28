<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$error = '';
$t = null;
$locked = false;
try {
    $t = Tables::byCode(query('t'));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Security::checkCsrf(post('csrf'));
        Tables::enter($t, $user, post('password'));
        redirect('table.php?t=' . $t['code']);
    }
} catch (GameError $e) {
    $error = $e->getMessage();
}
if ($t) {
    $locked = Tables::needsPassword($t, $user);
    if (!$locked && $t['is_private']) {
        Tables::addMember($t['id'], $user['id']);
    }
}
if (!$t || $locked) {
    Page::head($t ? 'Heslo stola' : 'Stôl sa nenašiel', $user);
    ?>
<main class="container narrow">
  <h1><?= $t ? e($t['name']) : 'Stôl sa nenašiel' ?></h1>
  <?php Page::alert($error) ?>
  <?php if ($t): ?>
  <form method="post">
    <?= Security::csrfField() ?>
    <label class="form-label" for="p">Heslo stola vám povie ten, kto vás pozval</label>
    <input class="form-control" id="p" name="password" type="password" required maxlength="72" autocomplete="off" autofocus>
    <button class="btn btn-primary btn-lg w-100">Vstúpiť k stolu</button>
  </form>
  <?php else: ?><a class="btn btn-primary" href="lobby.php">Zobraziť otvorené stoly</a><?php endif ?>
</main>
    <?php
    Page::foot();
    exit;
}
$game = $user['game'] = Tables::remember($user, Tables::gameOf($t['kind']));
Page::head($t['name'], $user, '', 'at-table' . (['poker' => '', 'faraon' => ' at-sevens at-faraon', 'sedma' => ' at-sevens at-sedma'][$game] ?? " at-room at-$game" . (in_array($game, ['blackjack', 'obesenec'], true) ? '' : ' strip') . (in_array($game, Tables::PARTY, true) ? ' party-game' : '')));
?>
<div class="room" id="room" data-code="<?= e($t['code']) ?>" data-me="<?= e($user['username']) ?>" data-items="<?= e(json_encode(Engine::ITEMS, JSON_UNESCAPED_UNICODE)) ?>" data-unlocks="<?= e(json_encode(Level::unlocks(), JSON_UNESCAPED_UNICODE)) ?>">
  <header class="table-bar">
    <a class="icon-btn" href="lobby.php?hra=<?= $user['game'] ?>" aria-label="Späť na stoly"><?= Page::icon('i-back') ?></a>
    <div class="table-title"><b id="table-name"><?= e($t['name']) ?></b><span id="blinds"></span></div>
    <button class="icon-btn" id="btn-invite" aria-label="Pozvať kamaráta"><?= Page::icon('i-invite') ?></button>
    <button class="icon-btn" id="btn-chat" aria-label="Chat a priebeh hry"><?= Page::icon('i-chat') ?><span class="dot" id="unread" hidden></span></button>
    <div class="dropdown">
      <button class="icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Možnosti stola"><?= Page::icon('i-menu') ?></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><button class="dropdown-item" id="m-topup">Dokúpiť žetóny</button></li>
        <li><button class="dropdown-item" id="m-sitout">Dať si pauzu</button></li>
        <li><button class="dropdown-item" id="m-config">Nastavenia stola</button></li>
        <li><button class="dropdown-item" id="m-bot">Pridať bota</button></li>
        <li><hr class="dropdown-divider"></li>
        <li><button class="dropdown-item" id="m-casino">Zmeniť kasíno</button></li>
        <li><button class="dropdown-item" id="m-sound" aria-pressed="true">Zvuk je zapnutý</button></li>
        <li><button class="dropdown-item" id="m-four" aria-pressed="false">Štvorfarebné karty</button></li>
        <li><hr class="dropdown-divider"></li>
        <li><button class="dropdown-item text-danger" id="m-leave">Odísť od stola</button></li>
      </ul>
    </div>
  </header>

  <?php Room::stage($user['game']) ?>

  <div class="react" id="react" hidden>
    <div class="react-list" id="react-list" hidden><p>Ťuknutím na hráča ho spoznáte a môžete po ňom niečo hodiť.</p></div>
    <button class="react-btn" id="btn-react" type="button" aria-expanded="false" aria-controls="react-list" aria-label="Poslať reakciu">😂</button>
  </div>

  <section class="person" id="person" aria-label="Hráč" hidden></section>
  <section class="person prank" id="prank" aria-label="Trest pre porazeného" hidden></section>

  <footer class="controls" id="controls"></footer>

  <aside class="side" id="side" aria-label="Chat a priebeh hry">
    <div class="side-head"><h2>Chat a priebeh</h2><button class="btn-close" id="side-close" aria-label="Zavrieť"></button></div>
    <div class="log" id="log" tabindex="0"></div>
    <div class="emotes" id="emotes"></div>
    <form id="chat-form" class="chat-form"><input class="form-control" id="chat-input" maxlength="160" placeholder="Napísať správu" aria-label="Správa" autocomplete="off"><button class="btn btn-primary">Poslať</button></form>
  </aside>
  <div class="offline" id="offline" role="status" hidden>Spojenie vypadlo, pripájam sa znova…</div>
</div>

<div class="modal fade" id="buyin" tabindex="-1" aria-labelledby="buyin-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="buyin-form">
    <div class="modal-header"><h2 class="modal-title" id="buyin-h"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body text-center">
      <div class="buyin-chips" id="buyin-chips"></div>
      <output class="buyin-amount" id="buyin-amount" for="buyin-range"></output>
      <input type="range" class="form-range" id="buyin-range" aria-label="Počet žetónov">
      <p class="muted" id="buyin-note"></p>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100" id="buyin-go"></button></div>
  </form></div>
</div>
<div class="modal fade" id="invite" tabindex="-1" aria-labelledby="invite-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title" id="invite-h">Pozvať kamaráta</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body">
      <h3>Priatelia</h3>
      <ul class="people" id="invite-friends"></ul>
      <p class="muted" id="invite-none" hidden>Nikoho ďalšieho nemáte. <a href="friends.php">Pridať priateľa</a></p>
      <h3 class="mt-4">Odkaz</h3>
      <p>Pošlite tento odkaz. Kto ho otvorí, vytvorí si účet a prisadne si k vám.<?= $t['pass_hash'] !== '' ? ' Nezabudnite mu povedať aj heslo stola.' : '' ?></p>
      <input class="form-control" id="invite-url" readonly aria-label="Odkaz na stôl">
    </div>
    <div class="modal-footer"><button class="btn btn-outline-light" data-copy="#invite-url">Kopírovať odkaz</button><button class="btn btn-primary" id="invite-share" hidden>Zdieľať</button></div>
  </div></div>
</div>
<div class="modal fade" id="casino" tabindex="-1" aria-labelledby="casino-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title" id="casino-h">Kde chcete hrať?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body"><p id="casino-level"></p><?php Looks::casinos($user) ?><p class="muted mt-3 mb-0">Prostredie vidíte iba vy, ostatní pri stole majú svoje.</p></div>
  </div></div>
</div>
<?php if ($t['owner_id'] === $user['id'] || $user['role'] === 'admin'): ?>
<div class="modal fade" id="config" tabindex="-1" aria-labelledby="config-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" id="config-form">
    <div class="modal-header"><h2 class="modal-title" id="config-h">Nastavenia stola</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body"><?php Tables::fields($t, '', $user['game']) ?></div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100">Uložiť nastavenia</button><button type="button" class="btn btn-outline-danger w-100 mt-3" id="config-close">Zatvoriť stôl</button></div>
  </form></div>
</div>
<?php endif ?>
<?php Page::foot('diler.js', 'stage.js', ...(['poker' => [], 'faraon' => ['sevens.js', 'faraon.js'], 'sedma' => ['sevens.js', 'sedma.js']][$game] ?? ['room.js', ...(in_array($game, Tables::PARTY, true) ? ['party.js'] : []), "$game.js"]), ...['fun.js', 'table.js']);
