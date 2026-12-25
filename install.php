<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();

// Po inštalácii sa podrobnosti chýb návštevníkom neukazujú. Kým sa stav nedá zistiť, hra nebeží.
define('INSTALLING', true);
foreach (['pdo_mysql', 'openssl', 'mbstring'] as $ext) {
    if (!extension_loaded($ext)) {
        throw new RuntimeException("Na hostingu chýba rozšírenie PHP $ext. Zapnite ho v nastaveniach PHP.");
    }
}
$installed = Settings::installed();
$error = '';
$key = (string)config('setup_key');
if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        if (strlen($key) < 16) {
            throw new GameError('V app/config.php nastavte setup_key s aspoň 16 znakmi.');
        }
        if (!hash_equals($key, trim(post('setup_key')))) {
            usleep(800_000);
            throw new GameError('Inštalačný kľúč nesedí. Nájdete ho v app/config.php ako setup_key.');
        }
        if (post('password') !== post('password2')) {
            throw new GameError('Heslá sa nezhodujú.');
        }
        Settings::migrate();
        [$id, $code] = Auth::register(post('username'), post('password'), 'sova', 'admin');
        Settings::set('installed', '1');
        Security::audit('install', VERSION, $id);
        Auth::startSession($id);
        Page::recoveryCode('Hra je nainštalovaná', $code, 'lobby.php');
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}
$checks = [
    'PHP 8.1 alebo novšie' => PHP_VERSION_ID >= 80100,
    'PDO MySQL' => extension_loaded('pdo_mysql'),
    'OpenSSL' => extension_loaded('openssl'),
    'mbstring' => extension_loaded('mbstring'),
    'cURL (pre aktualizácie)' => extension_loaded('curl'),
    'zip (pre aktualizácie)' => extension_loaded('zip'),
];
Page::head('Inštalácia', null);
?>
<main class="container narrow">
<?php if ($installed): ?>
  <h1>Hra je už nainštalovaná</h1>
  <p>Súbor install.php môžete z hostingu zmazať, druhýkrát sa použiť nedá.</p>
  <a class="btn btn-primary" href="index.php">Otvoriť hru</a>
<?php else: ?>
  <h1>Inštalácia pokru</h1>
  <p>Vytvoria sa tabuľky s predponou poker_game_ a účet správcu.</p>
  <ul class="checks"><?php foreach ($checks as $name => $ok): ?><li class="<?= $ok ? 'yes' : 'no' ?>"><?= e($name) ?>: <?= $ok ? 'v poriadku' : 'chýba' ?></li><?php endforeach ?></ul>
  <?php Page::alert($error) ?>
  <form method="post">
    <?= Security::csrfField() ?>
    <label class="form-label" for="k">Inštalačný kľúč (setup_key z app/config.php)</label>
    <input class="form-control" id="k" name="setup_key" type="password" autocomplete="off" required>
    <label class="form-label" for="u">Meno správcu</label>
    <input class="form-control" id="u" name="username" autocomplete="username" required minlength="3" maxlength="20" value="<?= e(post('username')) ?>">
    <label class="form-label" for="p">Heslo, aspoň 10 znakov</label>
    <input class="form-control" id="p" name="password" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
    <label class="form-label" for="p2">Heslo ešte raz</label>
    <input class="form-control" id="p2" name="password2" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
    <button class="btn btn-primary btn-lg w-100">Nainštalovať</button>
  </form>
<?php endif ?>
</main>
<?php Page::foot();
