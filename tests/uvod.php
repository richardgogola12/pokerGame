<?php
/** Úvodná stránka: každá hra má škatuľu s obrázkom, skupinou a počtom hráčov. Spúšťa sa z run.php. */
declare(strict_types=1);
defined('POKER') or exit;

echo "Úvodná stránka\n";
$listed = array_merge(...array_values(Guide::groups()));
$missing = array_diff(array_keys(Tables::GAMES), $listed);
ok(!$missing, 'každá hra je v niektorej skupine' . ($missing ? ', chýba ' . implode(', ', $missing) : ''));
$noArt = array_filter($listed, static fn($g) => !is_file(ROOT . "/assets/img/hry/$g.png"));
ok(!$noArt, 'každá hra má obrázok' . ($noArt ? ', chýba ' . implode(', ', $noArt) : ''));
ob_start();
Guide::tiles(Tables::busy());
$html = ob_get_clean();
ok(substr_count($html, 'class="game ') === count(Tables::GAMES), 'na stránke je každá hra práve raz');
