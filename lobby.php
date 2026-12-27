<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$game = query('hra');
if (!isset(Tables::GAMES[$game])) {
    // Bez vybranej hry sa ukáže výber. Sem vedie prihlásenie aj ikona na ploche telefónu.
    $busy = Tables::busy();
    $now = static fn(array $b) => $b['tables'] ? 'Otvorené stoly: ' . $b['tables'] . ($b['people'] ? ', hráči: ' . $b['people'] : '') : 'Zatiaľ bez verejného stola';
    Page::head('Výber hry', $user, 'mode');
    ?>
<main class="container choose">
  <div id="invites"></div>
  <h1>Čo si dnes zahráte?</h1>
  <div class="games">
    <a class="game poker" href="lobby.php?hra=poker"><span class="game-cards" data-cards="Ks Qh As" aria-hidden="true"></span>
      <span class="game-text"><b>Poker</b><span>Texas Hold'em o žetóny alebo turnaj, 2 až 9 hráčov</span><small><?= $now($busy['poker']) ?></small></span></a>
    <a class="game faraon" href="lobby.php?hra=faraon"><span class="game-cards" data-seven="7c Hg Dz" aria-hidden="true"></span>
      <span class="game-text"><b>Faraón</b><span>Sedmové karty, kto prehrá kolo, má o kartu menej, 2 až 5 hráčov</span><small><?= $now($busy['faraon']) ?></small></span></a>
    <a class="game sedma" href="lobby.php?hra=sedma"><span class="game-cards" data-seven="Ac 7z Tg" aria-hidden="true"></span>
      <span class="game-text"><b>Krížová sedma</b><span>Štyria hráči v dvojiciach, spoluhráč sedí oproti</span><small><?= $now($busy['sedma']) ?></small></span></a>
  </div>
  <p class="muted">Žetóny, priateľov aj úroveň máte vo všetkých hrách spoločné. Hru zmeníte kedykoľvek v ponuke.</p>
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
  <div class="page-head">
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
      <?php if ($game === 'faraon'): ?><input type="hidden" name="kind" value="faraon"><p class="muted">Každý vloží do banku rovnako a berie ho celkový víťaz hry. Kto prehrá kolo, dostane nabudúce o kartu menej, a kto nemá dostať žiadnu, vypadáva. <a href="rules.php?hra=faraon">Pravidlá</a></p><?php elseif ($game === 'sedma'): ?><input type="hidden" name="kind" value="sedma"><p class="muted">Hrajú štyria, dvaja proti dvom. Každý vloží rovnako a bank si rozdelí dvojica, ktorá prvá nazbiera dohodnutý počet bodov hry. <a href="rules.php?hra=sedma">Pravidlá</a></p><?php else: ?>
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
