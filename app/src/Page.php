<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Spoločná hlavička a pätička stránok. */
final class Page
{
    private static bool $atTable = false;

    public static function asset(string $path): string
    {
        return 'assets/' . $path . '?v=' . rawurlencode(VERSION);
    }

    public static function icon(string $id, string $class = ''): string
    {
        return '<svg class="' . e($class) . '" aria-hidden="true"><use href="' . self::asset('img/sprite.svg') . '#' . e($id) . '"></use></svg>';
    }

    /** Znak farby sedmových kariet: c, z, l alebo g. */
    public static function suit(string $s, string $class = ''): string
    {
        return '<img class="' . e($class) . '" src="' . e(self::asset('img/karty/' . $s . '.png')) . '" alt="">';
    }

    /** Hra, ktorej sa stránka týka: z adresy, inak posledná vybraná. */
    public static function game(array $user): string
    {
        return isset(Tables::GAMES[query('hra')]) ? query('hra') : $user['game'];
    }

    public static function gameSwitch(string $page, string $game): void
    {
        echo '<nav class="game-switch" aria-label="Hra">';
        foreach (Tables::GAMES as $id => $label) {
            echo '<a href="' . $page . '?hra=' . $id . '"' . ($id === $game ? ' aria-current="page"' : '') . '>' . $label . '</a>';
        }
        echo '</nav>';
    }

    public static function avatar(string $id): string
    {
        return self::icon('a-' . $id, 'avatar');
    }

    public static function head(string $title, ?array $user, string $active = '', string $bodyClass = ''): void
    {
        // Token môže nastavovať cookie, preto musí vzniknúť skôr, než odíde prvý znak stránky.
        $csrf = Security::csrf();
        self::$atTable = str_starts_with($bodyClass, 'at-table');
        $allowed = Consent::allowed();
        header('Content-Type: text/html; charset=utf-8');
        // Na Androide by stránka cez celý displej zasahovala pod systémové tlačidlá, okraje tam nechávame na prehliadač.
        $cover = str_contains((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'Android') ? '' : ', viewport-fit=cover';
        ?>
<!doctype html>
<html lang="sk" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1<?= $cover ?>">
  <title><?= e($title) ?> | <?= Tables::GAMES[$user['game'] ?? 'poker'] ?> s kamarátmi</title>
  <meta name="description" content="Poker, faraón, krížová sedma, blackjack a ďalšie hry o hracie žetóny. Založte stôl a pošlite kamarátom odkaz.">
  <meta name="theme-color" content="#2a111b">
  <meta name="csrf" content="<?= $csrf ?>">
  <meta name="version" content="<?= e(VERSION) ?>">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="Poker">
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="icon" href="<?= self::asset('img/icon-192.png') ?>">
  <link rel="apple-touch-icon" href="<?= self::asset('img/icon-180.png') ?>">
  <link rel="stylesheet" href="<?= self::asset('vendor/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= self::asset('css/app.css') ?>">
  <?php if (str_starts_with($bodyClass, 'at-table') && is_file(ROOT . "/assets/css/{$user['game']}.css")): ?><link rel="stylesheet" href="<?= self::asset("css/{$user['game']}.css") ?>"><?php endif ?>
  <script src="<?= self::asset('vendor/bootstrap.bundle.min.js') ?>" defer></script>
  <script src="<?= self::asset('js/ui.js') ?>" defer></script>
</head>
<body class="<?= e(trim($bodyClass . ' ' . ($user ? Looks::classes($user) : ''))) ?>"<?= $user ? ' data-user="' . e($user['username']) . '"' : '' ?><?= $allowed === null ? '' : ' data-prefs="' . (int)$allowed . '"' ?>>
        <?php
        if ($user && !self::$atTable) {
            self::nav($user, $active);
        }
    }

    private static function nav(array $user, string $active): void
    {
        $links = ['lobby' => 'Stoly', 'friends' => 'Priatelia', 'history' => 'Moje hry', 'leaderboard' => 'Rebríček', 'rules' => 'Pravidlá', 'mode' => 'Zmeniť hru'];
        if ($user['role'] === 'admin') {
            $links['admin'] = 'Správa';
        }
        $pending = Friends::pending($user['id']);
        ?>
<nav class="navbar navbar-expand-lg topbar" aria-label="Hlavná navigácia">
  <div class="container">
    <a class="navbar-brand" href="lobby.php"><?= (in_array($user['game'], ['faraon', 'sedma'], true) ? self::suit($user['game'] === 'faraon' ? 'z' : 'c', 'brand-mark') : self::icon('s-s', 'brand-mark')) . ' ' . (['kreslenie' => 'Kreslenie', 'clovece' => 'Človeče', 'futbal' => 'Futbal', 'mesto' => 'Meno, mesto'][$user['game']] ?? Tables::GAMES[$user['game']]) ?></a>
    <a class="wallet order-lg-3" href="profile.php" title="Môj účet">
      <?= self::avatar($user['avatar']) ?>
      <span><span class="wallet-name"><?= e($user['username']) ?></span><b data-wallet><?= chips($user['chips']) ?></b></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false" aria-label="Menu"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="menu">
      <ul class="navbar-nav me-auto">
        <?php foreach ($links as $key => $label): ?>
        <li class="nav-item"><a class="nav-link<?= $key === $active ? ' active" aria-current="page' : '' ?>" href="<?= ['lobby' => 'lobby.php?hra=' . $user['game'], 'mode' => 'lobby.php'][$key] ?? "$key.php" ?>"><?= $label ?><?php if ($key === 'friends' && $pending): ?> <span class="count"><?= $pending ?></span><?php endif ?></a></li>
        <?php endforeach ?>
        <li class="nav-item dropdown">
          <button class="nav-link dropdown-toggle<?= $active === 'legal' ? ' active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">Právne info</button>
          <ul class="dropdown-menu"><?php foreach (Legal::PAGES as $id => $label): ?><li><a class="dropdown-item" href="legal.php?p=<?= $id ?>"><?= $label ?></a></li><?php endforeach ?></ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
        <?php
    }

    public static function foot(string ...$scripts): void
    {
        // Pri stole by pätička aj lišta prekryli ovládanie. Kým voľba nepadne, nič nepovinné sa neukladá.
        if (!self::$atTable) {
            echo '<footer class="site-foot"><div class="container">';
            foreach (Legal::PAGES as $id => $label) {
                echo '<a href="legal.php?p=' . $id . '">' . $label . '</a>';
            }
            echo '</div></footer>';
            if (Consent::allowed() === null && basename((string)$_SERVER['SCRIPT_NAME']) !== 'install.php') {
                Consent::bar();
            }
        }
        foreach ($scripts as $s) {
            echo '<script src="' . self::asset("js/$s") . '" defer></script>';
        }
        echo '<div id="toasts" class="toasts" role="status" aria-live="polite"></div></body></html>';
    }

    public static function alert(string $error, string $ok = ''): void
    {
        if ($error !== '') {
            echo '<div class="alert alert-danger" role="alert">' . e($error) . '</div>';
        }
        if ($ok !== '') {
            echo '<div class="alert alert-success" role="status">' . e($ok) . '</div>';
        }
    }

    public static function avatarPicker(string $selected): void
    {
        echo '<fieldset class="avatar-picker"><legend>Postavička</legend>';
        foreach (Auth::AVATARS as $a) {
            echo '<label><input type="radio" name="avatar" value="' . $a . '"' . ($a === $selected ? ' checked' : '') . ' aria-label="' . $a . '">' . self::avatar($a) . '</label>';
        }
        echo '</fieldset>';
    }

    /** Záchranný kód sa ukáže iba raz, v databáze je len jeho odtlačok. */
    public static function recoveryCode(string $title, string $code, string $next): never
    {
        self::head($title, null);
        ?>
<main class="container narrow">
  <h1><?= e($title) ?></h1>
  <p>Toto je váš záchranný kód. Ak zabudnete heslo, iba s ním si nastavíte nové. Odložte si ho, znova sa už nezobrazí.</p>
  <p class="recovery" id="code"><?= e($code) ?></p>
  <button class="btn btn-outline-light" data-copy="#code">Kopírovať kód</button>
  <a class="btn btn-primary" href="<?= e($next) ?>">Kód mám odložený, pokračovať</a>
</main>
        <?php
        self::foot();
        exit;
    }
}
