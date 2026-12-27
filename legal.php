<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::token() !== '' ? Auth::user() : null;
$page = isset(Legal::PAGES[query('p')]) ? query('p') : 'podmienky';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quiet = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    try {
        Security::checkCsrf(post('csrf'));
        if (!in_array(post('allow'), ['0', '1'], true)) {
            throw new GameError('Vyberte jednu z možností.');
        }
        Consent::save(post('allow') === '1');
        if ($quiet) {
            http_response_code(204);
            exit;
        }
        redirect('legal.php?p=cookies&m=1');
    } catch (GameError $e) {
        if ($quiet) {
            http_response_code(400);
            exit;
        }
        $error = $e->getMessage();
    }
}
Page::head(Legal::PAGES[$page], $user, 'legal');
?>
<main class="container rules legal">
  <?php if (!$user): ?><p><a href="index.php">Späť na prihlásenie</a></p><?php endif ?>
  <h1><?= Legal::PAGES[$page] ?></h1>
  <?php Legal::menu($page) ?>
  <?php Page::alert($error, query('m') === '1' ? 'Vaša voľba je uložená.' : '') ?>
  <?php Legal::show($page) ?>
  <p class="fine">Znenie platné od <?= Legal::UPDATED ?>.</p>
</main>
<?php Page::foot();
