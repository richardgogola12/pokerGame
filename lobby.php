<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$game = query('hra');
if (!isset(Tables::GAMES[$game])) {
    // Bez vybranej hry sa ukáže výber. Sem vedie prihlásenie aj ikona na ploche telefónu.
    $busy = Tables::busy();
    Page::head('Výber hry', $user, 'mode');
    ?>
<main class="container choose">
  <div id="invites"></div>
  <h1>Čo si dnes zahráte?</h1>
  <fieldset class="howmany" id="howmany">
    <legend>Koľko vás bude hrať?</legend>
    <?php foreach (range(1, 8) as $n): ?><button type="button" value="<?= $n ?>" aria-pressed="false"><?= $n === 8 ? '8+' : $n ?></button><?php endforeach ?>
    <p id="howmany-note" role="status"></p>
  </fieldset>
  <?php Guide::tiles($busy) ?>
  <p class="muted">Žetóny, priateľov aj úroveň máte vo všetkých hrách spoločné.</p>
</main>
    <?php
    Page::foot('lobby.js');
    exit;
}
$user['game'] = Tables::remember($user, $game);
$bonusLeft = max(0, $user['bonus_at'] + Wallet::BONUS_EVERY - time());
$update = $user['role'] === 'admin' ? Updater::status(6 * 3600) : null;
Page::head('Stoly', $user, 'lobby');
?>
<main class="container">
  <?php if ($update && $update['available']): ?>
  <div class="alert alert-info">Je dostupná nová verzia hry <?= e($update['version']) ?>. <a href="admin.php">Otvoriť správu</a></div>
  <?php endif ?>
  <div class="page-head game-head <?= Guide::group($game) ?>">
    <?= Guide::art($game) ?>
    <h1><?= Tables::GAMES[$game] ?></h1>
    <div class="page-actions">
      <button class="btn btn-outline-light" id="bonus" data-left="<?= $bonusLeft ?>" data-amount="<?= Wallet::BONUS ?>"></button>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#create">Založiť stôl</button>
    </div>
  </div>
  <div id="install-hint" class="install-hint" hidden>
    <span>Pridajte si hru na plochu telefónu a hrajte na celú obrazovku.</span>
    <button class="btn btn-sm btn-primary" id="install">Pridať</button>
  </div>
  <div id="invites"></div>
  <div id="push-hint" class="install-hint" hidden>
    <span>Zapnite si upozornenia a hra vás zavolá, keď ste na ťahu alebo vás pozve kamarát.</span>
    <button class="btn btn-sm btn-primary" data-push>Zapnúť</button>
  </div>
  <?php if ($game === 'poker'): ?><a class="jackpot-box" href="rules.php#jackpot"><span>Jackpot</span><b id="jackpot-sum"><?= chips(Jackpot::amount()) ?></b><small id="jackpot-last"></small></a><?php endif ?>
  <?php Level::bar($user) ?>
  <div id="tables" class="tables" data-game="<?= $game ?>" aria-live="polite"><p class="muted">Načítavam stoly…</p></div>
</main>

<div class="modal fade" id="create" tabindex="-1" aria-labelledby="create-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down"><form class="modal-content" id="create-form">
    <div class="modal-header"><h2 class="modal-title" id="create-h">Založiť stôl</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body">
      <?php if ($game !== 'poker'): ?><input type="hidden" name="kind" value="<?= $game ?>"><p class="muted"><?= Guide::intro($game) ?> <a href="rules.php?hra=<?= $game ?>">Pravidlá</a></p><?php else: ?>
      <div class="kind" role="group" aria-label="Typ hry">
        <input type="radio" class="btn-check" name="kind" id="k-cash" value="cash" checked><label class="btn btn-outline-light" for="k-cash">Hra o žetóny</label>
        <input type="radio" class="btn-check" name="kind" id="k-sng" value="sng"><label class="btn btn-outline-light" for="k-sng">Turnaj</label>
      </div>
      <p class="muted" id="kind-note"></p>
      <?php endif ?>
      <?php Tables::fields(null, mb_substr('Stôl ' . $user['username'], 0, 30), $game) ?>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100">Založiť stôl</button></div>
  </form></div>
</div>
<?php Page::foot('lobby.js');
