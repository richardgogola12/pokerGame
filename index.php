<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();

$next = Auth::safeNext(query('next') ?: post('next'));
if (Auth::token() !== '' && Auth::user()) {
    redirect($next);
}
if (!Settings::installed()) {
    redirect('install.php');
}

$error = '';
$tab = post('do') === 'register' ? 'register' : 'login';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        if ($tab === 'register') {
            Security::throttle('register|' . Security::ip(), 6, 3600, 'Z tejto siete vzniklo priveľa účtov. Skúste to o hodinu.');
            if (post('password') !== post('password2')) {
                throw new GameError('Heslá sa nezhodujú.');
            }
            [$id, $code] = Auth::register(post('username'), post('password'), post('avatar'));
            Auth::startSession($id);
            Page::recoveryCode('Účet je pripravený', $code, $next);
        }
        Auth::login(post('username'), post('password'), post('remember') === '1');
        redirect($next);
    } catch (GameError $e) {
        $error = $e->getMessage();
    }
}
$invited = $next !== 'lobby.php';
Page::head($invited ? 'Pozvánka k stolu' : 'Prihlásenie', null, '', 'landing');
?>
<main class="container landing-grid">
  <section class="landing-show" aria-hidden="true">
    <div class="demo-felt">
      <div class="demo-hand demo-top" data-cards="Kh Kd"></div>
      <div class="demo-board" data-cards="Ks 9h 4c Th Jh"></div>
      <div class="demo-pot" data-chips="7685"></div>
      <div class="demo-hand demo-bottom" data-cards="Qh Ah"></div>
    </div>
  </section>
  <section class="landing-form">
    <h1><?= $invited ? 'Kamarát vás čaká pri stole' : 'Poker a faraón s kamarátmi' ?></h1>
    <p class="lead"><?= $invited ? '' : 'Texas Hold\'em aj sedmové karty o hracie žetóny. ' ?><?= $invited ? 'Prihláste sa a rovno si k nemu prisadnete.' : 'Založte stôl, pošlite odkaz a hrajte.' ?></p>
    <?php Page::alert($error, ['heslo' => 'Heslo je zmenené. Prihláste sa.', 'zmazane' => 'Účet je zmazaný.'][query('m')] ?? '') ?>
    <ul class="nav nav-pills nav-fill mb-3" role="tablist">
      <li class="nav-item" role="presentation"><button class="nav-link<?= $tab === 'login' ? ' active' : '' ?>" id="t1" data-bs-toggle="pill" data-bs-target="#p1" type="button" role="tab" aria-controls="p1" aria-selected="<?= $tab === 'login' ? 'true' : 'false' ?>">Prihlásiť sa</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link<?= $tab === 'register' ? ' active' : '' ?>" id="t2" data-bs-toggle="pill" data-bs-target="#p2" type="button" role="tab" aria-controls="p2" aria-selected="<?= $tab === 'register' ? 'true' : 'false' ?>">Vytvoriť účet</button></li>
    </ul>
    <div class="tab-content">
      <form method="post" class="tab-pane<?= $tab === 'login' ? ' show active' : '' ?>" id="p1" role="tabpanel" aria-labelledby="t1">
        <?= Security::csrfField() ?><input type="hidden" name="do" value="login"><input type="hidden" name="next" value="<?= e($next) ?>">
        <label class="form-label" for="u1">Meno</label>
        <input class="form-control" id="u1" name="username" autocomplete="username" autocapitalize="none" required maxlength="20" value="<?= $tab === 'login' ? e(post('username')) : '' ?>">
        <label class="form-label" for="h1">Heslo</label>
        <input class="form-control" id="h1" name="password" type="password" autocomplete="current-password" required maxlength="72">
        <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" role="switch" id="r1" name="remember" value="1" checked><label class="form-check-label" for="r1">Zapamätať si ma na tomto zariadení</label></div>
        <button class="btn btn-primary btn-lg w-100">Prihlásiť sa</button>
        <p class="mt-3"><a href="recover.php">Nepamätám si heslo</a></p>
      </form>
      <form method="post" class="tab-pane<?= $tab === 'register' ? ' show active' : '' ?>" id="p2" role="tabpanel" aria-labelledby="t2">
        <?= Security::csrfField() ?><input type="hidden" name="do" value="register"><input type="hidden" name="next" value="<?= e($next) ?>">
        <label class="form-label" for="u2">Meno, ktoré uvidia ostatní</label>
        <input class="form-control" id="u2" name="username" autocomplete="username" autocapitalize="none" required minlength="3" maxlength="20" value="<?= $tab === 'register' ? e(post('username')) : '' ?>">
        <?php Page::avatarPicker(in_array(post('avatar'), Auth::AVATARS, true) ? post('avatar') : 'liska') ?>
        <label class="form-label" for="h2">Heslo, aspoň 4 znaky</label>
        <input class="form-control" id="h2" name="password" type="password" autocomplete="new-password" required minlength="4" maxlength="72">
        <label class="form-label" for="h3">Heslo ešte raz</label>
        <input class="form-control" id="h3" name="password2" type="password" autocomplete="new-password" required minlength="4" maxlength="72">
        <button class="btn btn-primary btn-lg w-100">Vytvoriť účet a dostať <?= chips(Auth::START_CHIPS) ?> žetónov</button>
        <p class="fine">Vytvorením účtu súhlasíte s <a href="legal.php?p=podmienky" target="_blank">podmienkami používania</a>. Ako narábame s údajmi, opisuje <a href="legal.php?p=sukromie" target="_blank">ochrana osobných údajov</a>. Ak máte menej ako 16 rokov, potrebujete súhlas rodiča.</p>
      </form>
    </div>
    <p class="fine">Hrá sa iba o hracie žetóny. Nedajú sa kúpiť ani vymeniť za peniaze.</p>
  </section>
</main>
<?php Page::foot();
