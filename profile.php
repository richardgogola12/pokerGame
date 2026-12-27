<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        switch (post('do')) {
            case 'avatar':
                if (in_array(post('avatar'), Auth::AVATARS, true)) {
                    Db::update('users', $user['id'], ['avatar' => post('avatar')]);
                }
                redirect('profile.php?m=1');
            case 'looks':
                Looks::save($user, $_POST);
                redirect('profile.php?m=4');
            case 'password':
                if (post('password') !== post('password2')) {
                    throw new GameError('Nové heslá sa nezhodujú.');
                }
                Auth::changePassword($user, post('old'), post('password'));
                redirect('profile.php?m=2');
            case 'code':
                Auth::confirmPassword($user, post('old'));
                $code = Auth::newRecoveryCode();
                Db::update('users', $user['id'], ['recovery_hash' => password_hash(str_replace('-', '', $code), PASSWORD_DEFAULT)]);
                Page::recoveryCode('Nový záchranný kód', $code, 'profile.php');
            case 'everywhere':
                Auth::logoutEverywhere($user['id']);
                Auth::startSession($user['id']);
                redirect('profile.php?m=3');
            case 'delete':
                Auth::deleteAccount($user, post('old'));
                redirect('index.php?m=zmazane');
        }
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}
$atTables = (int)Db::value('SELECT COALESCE(SUM(s.stack+s.pending),0) FROM poker_game_seats s JOIN poker_game_tables t ON t.id=s.table_id AND t.kind=\'cash\' WHERE s.user_id=?', [$user['id']]);
$moves = Db::all('SELECT x.*, t.name FROM poker_game_transactions x LEFT JOIN poker_game_tables t ON t.id=x.table_id WHERE x.user_id=? ORDER BY x.id DESC LIMIT 25', [$user['id']]);
$sessions = (int)Db::value('SELECT COUNT(*) FROM poker_game_sessions WHERE user_id=?', [$user['id']]);
$played = $user['hands_played'];
Page::head('Môj účet', $user);
?>
<main class="container">
  <div class="page-head"><h1><?= e($user['username']) ?></h1>
    <form method="post" action="logout.php"><?= Security::csrfField() ?><button class="btn btn-outline-light">Odhlásiť sa</button></form></div>
  <?php Page::alert($error, ['1' => 'Postavička je zmenená.', '2' => 'Heslo je zmenené a ostatné zariadenia sú odhlásené.', '3' => 'Ostatné zariadenia sú odhlásené.', '4' => 'Vzhľad je uložený.'][query('m')] ?? '') ?>
  <div class="row g-4">
    <section class="col-lg-7">
      <div class="purse"><div data-chips="<?= $user['chips'] ?>"></div><div><b><?= chips($user['chips']) ?></b> žetónov na účte<?= $atTables ? '<br>a ' . chips($atTables) . ' pri stoloch' : '' ?></div></div>
      <?php Level::bar($user) ?>
      <dl class="stats">
        <dt>Odohrané hry</dt><dd><?= chips($played) ?></dd>
        <dt>Vyhrané</dt><dd><?= chips($user['hands_won']) ?><?= $played ? ' (' . round($user['hands_won'] / $played * 100) . ' %)' : '' ?></dd>
        <dt>Najväčší bank</dt><dd><?= chips($user['biggest_pot']) ?></dd>
        <dt>Najlepšia kombinácia</dt><dd><?= e($user['best_hand'] ?: 'zatiaľ žiadna') ?></dd>
        <dt>Zisk z hry</dt><dd><?= ($user['net_chips'] > 0 ? '+' : '') . chips($user['net_chips']) ?></dd>
      </dl>
      <h2>Pohyby žetónov</h2>
      <div class="table-responsive"><table class="table"><thead><tr><th>Kedy</th><th>Čo</th><th class="num">Zmena</th><th class="num">Zostatok</th></tr></thead><tbody>
        <?php foreach ($moves as $m): ?><tr><td><?= date('j. n. H:i', $m['created_at']) ?></td><td><?= e(Wallet::label($m['kind'])) ?><?= $m['name'] ? ', ' . e($m['name']) : '' ?></td><td class="num"><?= ($m['amount'] > 0 ? '+' : '') . chips($m['amount']) ?></td><td class="num"><?= chips($m['balance']) ?></td></tr><?php endforeach ?>
      </tbody></table></div>
    </section>
    <section class="col-lg-5">
      <h2 id="vzhlad">Vzhľad stola</h2>
      <?php Looks::form($user) ?>
      <h2 class="mt-5">Upozornenia na tomto zariadení</h2>
      <p class="muted" id="push-state">Upozornia vás na ťah, pozvánku aj začiatok turnaja, aj keď je hra zatvorená.</p>
      <button class="btn btn-outline-light mb-5" data-push>Zapnúť upozornenia</button>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="avatar">
        <?php Page::avatarPicker($user['avatar']) ?><button class="btn btn-outline-light">Zmeniť postavičku</button></form>
      <h2 class="mt-5">Zmeniť heslo</h2>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="password">
        <label class="form-label" for="o">Súčasné heslo</label><input class="form-control" id="o" name="old" type="password" autocomplete="current-password" required maxlength="72">
        <label class="form-label" for="n">Nové heslo, aspoň 4 znaky</label><input class="form-control" id="n" name="password" type="password" autocomplete="new-password" required minlength="4" maxlength="72">
        <label class="form-label" for="n2">Nové heslo ešte raz</label><input class="form-control" id="n2" name="password2" type="password" autocomplete="new-password" required minlength="4" maxlength="72">
        <button class="btn btn-outline-light">Zmeniť heslo</button></form>
      <h2 class="mt-5">Záchranný kód</h2>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="code">
        <label class="form-label" for="o2">Súčasné heslo</label><input class="form-control" id="o2" name="old" type="password" autocomplete="current-password" required maxlength="72">
        <button class="btn btn-outline-light">Vytvoriť nový kód</button></form>
      <h2 class="mt-5">Prihlásené zariadenia: <?= $sessions ?></h2>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="everywhere"><button class="btn btn-outline-light">Odhlásiť ostatné zariadenia</button></form>
      <h2 class="mt-5" id="zmazat">Zmazať účet</h2>
      <?php if ($user['role'] === 'admin'): ?><p class="muted">Účet správcu sa zmazať nedá, hra by ostala bez správy.</p><?php else: ?>
      <p class="muted">Zmaže sa meno, heslo, žetóny, štatistiky, priatelia aj správy v chate. Odohrané hry ostanú ostatným hráčom bez vášho mena. Vrátiť sa to nedá.</p>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="delete">
        <label class="form-label" for="o3">Súčasné heslo</label><input class="form-control" id="o3" name="old" type="password" autocomplete="current-password" required maxlength="72">
        <button class="btn btn-outline-danger">Natrvalo zmazať účet</button></form><?php endif ?>
    </section>
  </div>
</main>
<?php Page::foot();
