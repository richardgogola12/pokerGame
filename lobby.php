<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$bonusLeft = max(0, $user['bonus_at'] + Wallet::BONUS_EVERY - time());
$update = $user['role'] === 'admin' ? Updater::status(6 * 3600) : null;
Page::head('Stoly', $user, 'lobby');
?>
<main class="container">
  <?php if ($update && $update['available']): ?>
  <div class="alert alert-info">Je dostupná nová verzia hry <?= e($update['version']) ?>. <a href="admin.php">Otvoriť správu</a></div>
  <?php endif ?>
  <div class="page-head">
    <h1>Stoly</h1>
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
  <a class="jackpot-box" href="rules.php#jackpot"><span>Jackpot</span><b id="jackpot-sum"><?= chips(Jackpot::amount()) ?></b><small id="jackpot-last"></small></a>
  <?php Level::bar($user) ?>
  <div id="tables" class="tables" aria-live="polite"><p class="muted">Načítavam stoly…</p></div>
</main>

<div class="modal fade" id="create" tabindex="-1" aria-labelledby="create-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down"><form class="modal-content" id="create-form">
    <div class="modal-header"><h2 class="modal-title" id="create-h">Založiť stôl</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body">
      <div class="kind" role="group" aria-label="Typ hry">
        <input type="radio" class="btn-check" name="kind" id="k-cash" value="cash" checked><label class="btn btn-outline-light" for="k-cash">Hra o žetóny</label>
        <input type="radio" class="btn-check" name="kind" id="k-sng" value="sng"><label class="btn btn-outline-light" for="k-sng">Turnaj</label>
      </div>
      <p class="muted" id="kind-note"></p>
      <?php Tables::fields(null, mb_substr('Stôl ' . $user['username'], 0, 30)) ?>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100">Založiť stôl</button></div>
  </form></div>
</div>
<?php Page::foot('lobby.js');
