<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireAdmin();
$error = '';
Settings::migrate(); // dokončí zmeny databázy, ak sa aktualizácia prerušila

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        $do = post('do');
        if ($do === 'check') {
            Updater::status(0);
            redirect('admin.php');
        }
        // Aktualizácia ide jedným ťuknutím. Nainštaluje sa iba verzia, ktorú server sám našiel vo vlastnom repozitári.
        if ($do === 'update') {
            Updater::install(post('sha'), $user['id']);
            redirect('admin.php?m=update');
        }
        if ($do === 'operator') {
            Legal::saveOperator($_POST);
            Security::audit('operator', '', $user['id']);
            redirect('admin.php?m=operator');
        }
        // Zásahy do účtov a stolov si vyžiadajú heslo, ukradnutá relácia na ne nestačí.
        Auth::confirmPassword($user, post('confirm'));
        if ($do === 'close') {
            $table = Db::one('SELECT id, kind FROM poker_game_tables WHERE id=?', [(int)post('id')]) ?? throw new GameError('Tento stôl neexistuje.');
            Tables::engine($table)::close($table['id']);
            Live::changed($table['id']);
            Security::audit('table_close', post('id'), $user['id']);
            redirect('admin.php?m=close');
        }
        $target = Db::one('SELECT * FROM poker_game_users WHERE username=? AND is_bot=0', [trim(post('username'))]);
        if (!$target) {
            throw new GameError('Hráč s týmto menom neexistuje.');
        }
        $tid = $target['id'];
        if ($do === 'ban') {
            if ($target['role'] === 'admin') {
                throw new GameError('Správcu zablokovať nemožno.');
            }
            Db::update('users', $tid, ['is_banned' => $target['is_banned'] ? 0 : 1]);
            Auth::logoutEverywhere($tid);
        } elseif ($do === 'chips') {
            $n = (int)post('amount');
            if ($n === 0 || abs($n) > 10_000_000) {
                throw new GameError('Zadajte počet žetónov od −10 000 000 do 10 000 000 okrem nuly.');
            }
            Db::tx(static fn() => $n > 0 ? Wallet::add($tid, $n, 'admin') : Wallet::take($tid, -$n, 'admin'));
        } elseif ($do === 'reset') {
            $temp = strtolower(Auth::newRecoveryCode());
            Db::update('users', $tid, ['pass_hash' => password_hash($temp, PASSWORD_DEFAULT)]);
            Auth::logoutEverywhere($tid);
            Security::audit('admin_reset', $target['username'], $user['id']);
            $newPassword = $temp;
        } else {
            throw new GameError('Neznáma požiadavka.');
        }
        if ($do !== 'reset') {
            Security::audit("admin_$do", $target['username'] . ' ' . post('amount'), $user['id']);
            redirect('admin.php?m=user');
        }
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}

$update = Updater::status(600);
$tables = Db::all('SELECT t.id, t.name, t.kind, t.entry, t.small_blind, t.big_blind, t.hand_no, t.active_at, u.username, (SELECT COUNT(*) FROM poker_game_seats s WHERE s.table_id=t.id) AS seated FROM poker_game_tables t JOIN poker_game_users u ON u.id=t.owner_id WHERE t.is_open=1 ORDER BY t.active_at DESC LIMIT 100');
$users = Db::all('SELECT username, chips, hands_played, is_banned, role, created_at, last_seen_at FROM poker_game_users WHERE is_bot=0 ORDER BY last_seen_at DESC LIMIT 100');
$audit = Db::all('SELECT a.*, u.username FROM poker_game_audit a LEFT JOIN poker_game_users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 40');
$events = ['login_fail' => 'Neúspešné prihlásenie', 'password_change' => 'Zmena hesla', 'password_recover' => 'Obnova hesla kódom', 'update' => 'Aktualizácia', 'install' => 'Inštalácia',
    'table_close' => 'Zatvorenie stola', 'admin_ban' => 'Zablokovanie alebo odblokovanie', 'admin_chips' => 'Úprava žetónov', 'admin_reset' => 'Nové heslo hráčovi', 'account_delete' => 'Zmazanie účtu', 'operator' => 'Zmena údajov prevádzkovateľa'];
Page::head('Správa', $user, 'admin');
$confirm = static fn(string $id) => '<label class="form-label" for="' . $id . '">Vaše heslo správcu</label><input class="form-control" id="' . $id . '" name="confirm" type="password" autocomplete="current-password" required maxlength="72">';
?>
<main class="container">
  <div class="page-head"><h1>Správa hry</h1></div>
  <?php Page::alert($error, ['update' => 'Hra je aktualizovaná na verziu ' . VERSION . '.', 'close' => 'Stôl je zatvorený a žetóny sú vrátené.', 'user' => 'Zmena je uložená.', 'operator' => 'Údaje prevádzkovateľa sú uložené a zobrazujú sa v právnych stránkach.'][query('m')] ?? '') ?>
  <?php if (isset($newPassword)): ?><div class="alert alert-success">Dočasné heslo pre hráča <?= e($target['username']) ?>: <b class="user-select-all"><?= e($newPassword) ?></b>. Po prihlásení si ho má zmeniť.</div><?php endif ?>
  <div class="row g-4">
    <section class="col-lg-6">
      <h2>Aktualizácia</h2>
      <p>Nainštalovaná verzia je <?= e(VERSION) ?>. Nové verzie sa sťahujú z <a href="https://github.com/<?= e((string)config('update.repo')) ?>" rel="noreferrer noopener" target="_blank">github.com/<?= e((string)config('update.repo')) ?></a>, vetva <?= e((string)config('update.branch')) ?>.</p>
      <?php if ($update['error']): ?><div class="alert alert-warning"><?= e($update['error']) ?></div>
      <?php elseif ($update['available']): ?>
      <div class="update-box">
        <h3>Verzia <?= e($update['version']) ?></h3>
        <p class="pre"><?= e($update['message']) ?></p>
        <p class="muted">Zmena <?= e(substr($update['sha'], 0, 7)) ?>, <?= e(date('j. n. Y H:i', strtotime($update['date']) ?: 0)) ?></p>
        <form method="post" data-once="Aktualizujem…"><?= Security::csrfField() ?><input type="hidden" name="do" value="update"><input type="hidden" name="sha" value="<?= e($update['sha']) ?>">
          <button class="btn btn-primary">Aktualizovať na <?= e($update['version']) ?></button></form>
      </div>
      <?php else: ?><p>Máte najnovšiu verziu.</p><?php endif ?>
      <form method="post" class="mt-3"><?= Security::csrfField() ?><input type="hidden" name="do" value="check"><button class="btn btn-outline-light">Skontrolovať teraz</button> <span class="muted">Naposledy <?= date('j. n. H:i', $update['at']) ?></span></form>
    </section>
    <section class="col-lg-6">
      <h2>Upraviť hráča</h2>
      <form method="post"><?= Security::csrfField() ?>
        <div class="row g-3"><div class="col-7"><label class="form-label" for="a-u">Meno hráča</label><input class="form-control" id="a-u" name="username" list="names" required maxlength="20" autocomplete="off"><datalist id="names"><?php foreach ($users as $u): ?><option value="<?= e($u['username']) ?>"><?php endforeach ?></datalist></div>
        <div class="col-5"><label class="form-label" for="a-n">Žetóny (+/−)</label><input class="form-control" id="a-n" name="amount" type="number" step="1"></div></div>
        <?= $confirm('c-us') ?>
        <div class="btn-row"><button class="btn btn-primary" name="do" value="chips">Pridať alebo ubrať žetóny</button><button class="btn btn-outline-light" name="do" value="reset">Nastaviť dočasné heslo</button><button class="btn btn-outline-danger" name="do" value="ban">Zablokovať / odblokovať</button></div></form>
    </section>
    <section class="col-12" id="prevadzkovatel"><h2>Prevádzkovateľ webu</h2>
      <?php if (!Legal::complete()): ?><div class="alert alert-warning">V právnych stránkach chýba meno, adresa alebo e-mail prevádzkovateľa. Doplňte ich tu, dovtedy je na ich mieste označené prázdne miesto.</div><?php endif ?>
      <p class="muted">Údaje uvidí každý návštevník na stránkach <a href="legal.php?p=prevadzkovatel">Prevádzkovateľ</a>, Podmienky používania a Ochrana osobných údajov.</p>
      <form method="post"><?= Security::csrfField() ?><input type="hidden" name="do" value="operator">
        <div class="row gx-3"><?php $op = Legal::operator(); foreach (Legal::FIELDS as $key => $label): ?><div class="col-md-6"><label class="form-label" for="op-<?= $key ?>"><?= $label ?></label><input class="form-control" id="op-<?= $key ?>" name="op_<?= $key ?>" type="<?= $key === 'email' ? 'email' : 'text' ?>" maxlength="200" value="<?= e(post("op_$key") ?: $op[$key]) ?>"></div><?php endforeach ?></div>
        <button class="btn btn-primary">Uložiť údaje</button></form></section>
    <section class="col-12"><h2>Otvorené stoly</h2>
      <?php if (!$tables): ?><p class="muted">Nikto práve nehrá.</p><?php else: ?>
      <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Stôl</th><th>Založil</th><th class="num">Blindy</th><th class="num">Hráči</th><th class="num">Hry</th><th>Zatvoriť</th></tr></thead><tbody>
      <?php foreach ($tables as $t): ?><tr><td><?= e($t['name']) ?></td><td><?= e($t['username']) ?></td><td class="num"><?= Tables::gameOf($t['kind']) !== 'poker' ? mb_strtolower(Tables::GAMES[$t['kind']]) . ' ' . $t['entry'] : $t['small_blind'] . '/' . $t['big_blind'] ?></td><td class="num"><?= $t['seated'] ?></td><td class="num"><?= $t['hand_no'] ?></td>
        <td><form method="post" class="inline-form"><?= Security::csrfField() ?><input type="hidden" name="do" value="close"><input type="hidden" name="id" value="<?= $t['id'] ?>"><input class="form-control form-control-sm" name="confirm" type="password" placeholder="Vaše heslo" aria-label="Vaše heslo správcu" required maxlength="72" autocomplete="current-password"><button class="btn btn-sm btn-outline-danger">Zatvoriť</button></form></td></tr><?php endforeach ?>
      </tbody></table></div><?php endif ?></section>
    <section class="col-lg-6"><h2>Hráči</h2><div class="table-responsive"><table class="table"><thead><tr><th>Meno</th><th class="num">Žetóny</th><th class="num">Hry</th><th>Naposledy</th></tr></thead><tbody>
      <?php foreach ($users as $u): ?><tr><td><?= e($u['username']) ?><?= $u['role'] === 'admin' ? ' (správca)' : '' ?><?= $u['is_banned'] ? ' (zablokovaný účet)' : '' ?></td><td class="num"><?= chips($u['chips']) ?></td><td class="num"><?= $u['hands_played'] ?></td><td><?= date('j. n. H:i', $u['last_seen_at']) ?></td></tr><?php endforeach ?></tbody></table></div></section>
    <section class="col-lg-6"><h2>Bezpečnostný denník</h2><div class="table-responsive"><table class="table"><thead><tr><th>Kedy</th><th>Udalosť</th><th>Podrobnosti</th></tr></thead><tbody>
      <?php foreach ($audit as $a): ?><tr><td><?= date('j. n. H:i', $a['created_at']) ?></td><td><?= e($events[$a['event']] ?? $a['event']) ?></td><td><?= e(trim(($a['username'] ?? '') . ' ' . $a['detail'])) ?></td></tr><?php endforeach ?></tbody></table></div></section>
  </div>
</main>
<?php Page::foot();
