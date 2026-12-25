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
  <div id="tables" class="tables" aria-live="polite"><p class="muted">Načítavam stoly…</p></div>
</main>

<div class="modal fade" id="create" tabindex="-1" aria-labelledby="create-h" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><form class="modal-content" id="create-form">
    <div class="modal-header"><h2 class="modal-title" id="create-h">Založiť stôl</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div>
    <div class="modal-body">
      <label class="form-label" for="f-name">Názov stola</label>
      <input class="form-control" id="f-name" name="name" required minlength="3" maxlength="30" value="<?= e(mb_substr('Stôl ' . $user['username'], 0, 30)) ?>">
      <div class="row g-3">
        <div class="col-12 col-sm-6">
          <label class="form-label" for="f-blind">Blindy</label>
          <select class="form-select" id="f-blind" name="blind"><?php foreach (Tables::BLINDS as $b): ?><option value="<?= $b ?>"<?= $b === 10 ? ' selected' : '' ?>><?= chips($b) ?> / <?= chips($b * 2) ?>, vklad od <?= chips($b * 40) ?></option><?php endforeach ?></select>
        </div>
        <div class="col-6 col-sm-3">
          <label class="form-label" for="f-seats">Miest</label>
          <select class="form-select" id="f-seats" name="seats"><?php for ($i = 2; $i <= 9; $i++): ?><option<?= $i === 6 ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select>
        </div>
        <div class="col-6 col-sm-3">
          <label class="form-label" for="f-turn">Čas na ťah</label>
          <select class="form-select" id="f-turn" name="turn"><?php foreach (Tables::TURN_TIMES as $s): ?><option value="<?= $s ?>"<?= $s === 30 ? ' selected' : '' ?>><?= $s ?> s</option><?php endforeach ?></select>
        </div>
      </div>
      <div class="form-check form-switch mt-4">
        <input class="form-check-input" type="checkbox" role="switch" id="f-private" name="private" checked>
        <label class="form-check-label" for="f-private">Súkromný stôl, príde iba ten, komu pošlem odkaz</label>
      </div>
      <div id="f-pass-box">
        <label class="form-label" for="f-pass">Heslo stola (nepovinné)</label>
        <input class="form-control" id="f-pass" name="password" maxlength="40" autocomplete="off">
      </div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100">Založiť stôl</button></div>
  </form></div>
</div>
<?php Page::foot('lobby.js');
