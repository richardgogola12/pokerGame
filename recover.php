<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        $code = Auth::recover(post('username'), post('code'), post('password'));
        Page::recoveryCode('Heslo je zmenené', $code, 'index.php?m=heslo');
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}
Page::head('Obnova hesla', null);
?>
<main class="container narrow">
  <h1>Nastaviť nové heslo</h1>
  <p>Zadajte záchranný kód, ktorý ste dostali pri vytvorení účtu. Ak ho nemáte, nové heslo vám nastaví správca hry.</p>
  <?php Page::alert($error) ?>
  <form method="post">
    <?= Security::csrfField() ?>
    <label class="form-label" for="u">Meno</label>
    <input class="form-control" id="u" name="username" autocomplete="username" required maxlength="20" value="<?= e(post('username')) ?>">
    <label class="form-label" for="c">Záchranný kód</label>
    <input class="form-control" id="c" name="code" autocomplete="off" required maxlength="40">
    <label class="form-label" for="p">Nové heslo, aspoň 10 znakov</label>
    <input class="form-control" id="p" name="password" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
    <button class="btn btn-primary btn-lg w-100">Zmeniť heslo</button>
  </form>
  <p class="mt-3"><a href="index.php">Späť na prihlásenie</a></p>
</main>
<?php Page::foot();
