<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        $other = (int)post('id');
        switch (post('do')) {
            case 'add':
                redirect('friends.php?m=' . (Friends::add($user, post('username')) ? '2' : '1'));
            case 'accept':
                Friends::accept($user, $other);
                redirect('friends.php?m=2');
            case 'remove':
                Friends::remove($user['id'], $other);
                redirect('friends.php?m=3');
        }
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}
$all = Friends::all($user['id']);
$friends = array_filter($all, static fn($f) => $f['accepted']);
$incoming = array_filter($all, static fn($f) => !$f['accepted'] && $f['requested_by'] !== $user['id']);
$sent = array_filter($all, static fn($f) => !$f['accepted'] && $f['requested_by'] === $user['id']);
$scores = Friends::scores($user['id']);
$form = static function (string $do, int $id, string $label, string $class): void {
    echo '<form method="post">' . Security::csrfField() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-sm ' . $class . '">' . $label . '</button></form>';
};
Page::head('Priatelia', $user, 'friends');
?>
<main class="container friends">
  <div class="page-head"><h1>Priatelia</h1></div>
  <?php Page::alert($error, ['1' => 'Žiadosť je odoslaná.', '2' => 'Ste priatelia.', '3' => 'Hotovo, odstránené.'][query('m')] ?? '') ?>
  <form method="post" class="add-friend"><?= Security::csrfField() ?><input type="hidden" name="do" value="add">
    <label class="form-label" for="f">Pridať podľa mena v hre</label>
    <div class="d-flex gap-2"><input class="form-control" id="f" name="username" required maxlength="20" autocomplete="off" autocapitalize="none"><button class="btn btn-primary mt-0">Pridať</button></div></form>

  <?php if ($incoming): ?><h2>Chcú si vás pridať</h2><ul class="people"><?php foreach ($incoming as $f): ?>
    <li><?= Page::avatar($f['avatar']) ?><span><?= e($f['name']) ?></span><div class="acts"><?php $form('accept', $f['id'], 'Prijať', 'btn-primary'); $form('remove', $f['id'], 'Odmietnuť', 'btn-outline-light') ?></div></li><?php endforeach ?></ul><?php endif ?>

  <?php if (!$friends): ?><p class="muted">Zatiaľ tu nikto nie je. Pridajte kamaráta podľa mena a potom ho k stolu pozvete jedným ťuknutím.</p>
  <?php else: ?><ul class="people"><?php foreach ($friends as $f): $s = $scores[$f['id']] ?? null ?>
    <li><?= Page::avatar($f['avatar']) ?>
      <span><b><?= e($f['name']) ?></b><small class="<?= $f['online'] ? 'on' : '' ?>"><?= $f['playing'] ? 'hrá pri stole' : ($f['online'] ? 'online' : 'naposledy ' . date('j. n. H:i', $f['last_seen_at'])) ?></small></span>
      <div class="score"><?php if ($s): ?><b title="Vyhrané hry: vy a <?= e($f['name']) ?>"><?= $s[1] ?> : <?= $s[2] ?></b><small>spoločných hier: <?= $s[0] ?><?= $s[3] + $s[4] ? ", turnaje $s[3] : $s[4]" : '' ?></small><?php else: ?><small>zatiaľ ste spolu nehrali</small><?php endif ?></div>
      <details class="more"><summary aria-label="Možnosti"><?= Page::icon('i-menu') ?></summary><?php $form('remove', $f['id'], 'Odstrániť z priateľov', 'btn-outline-danger') ?></details></li><?php endforeach ?></ul>
    <p class="muted">Skóre ukazuje, koľko spoločných hier skončil v pluse každý z vás. K stolu pozvete priateľov cez ikonu pozvánky priamo pri stole.</p><?php endif ?>

  <?php if ($sent): ?><h2>Čaká na potvrdenie</h2><ul class="people"><?php foreach ($sent as $f): ?>
    <li><?= Page::avatar($f['avatar']) ?><span><?= e($f['name']) ?></span><div class="acts"><?php $form('remove', $f['id'], 'Zrušiť žiadosť', 'btn-outline-light') ?></div></li><?php endforeach ?></ul><?php endif ?>
</main>
<?php Page::foot();
