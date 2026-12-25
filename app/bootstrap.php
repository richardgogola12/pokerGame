<?php
declare(strict_types=1);

define('POKER', true);
define('ROOT', dirname(__DIR__));
define('APP', __DIR__);
define('VERSION', trim((string)@file_get_contents(APP . '/VERSION')) ?: '0');

// Niektoré hostingy majú output_buffering vypnutý. Vlastný buffer drží hlavičky otvorené
// a pri chybe dovolí zahodiť rozpísanú stránku.
if (PHP_SAPI !== 'cli') {
    ob_start();
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/** Chyba, ktorej text môže vidieť hráč. Všetko ostatné sa iba zaloguje. */
final class GameError extends RuntimeException {}

/** Príčina chyby pre toho, kto hru inštaluje. Bez hesiel, mien a ciest na serveri. */
function install_hint(Throwable $e): string
{
    if ($e instanceof PDOException) {
        return 'databáza odmietla príkaz (kód ' . ($e->errorInfo[1] ?? $e->getCode()) . ').';
    }
    $where = ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']';
    if (get_class($e) === RuntimeException::class) {
        return $e->getMessage() . $where;
    }
    return get_class($e) . $where;
}

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^[A-Za-z]+$/', $class) && is_file($file = APP . "/src/$class.php")) {
        require $file;
    }
});

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    error_log('[poker] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . "\n");
        exit(1);
    }
    while (ob_get_level() > 0 && @ob_end_clean());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="sk"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        . '<title>Hra je nedostupná</title><h1>Hra je momentálne nedostupná</h1>'
        . '<p>' . (defined('INSTALLING') ? 'Príčina: ' . e(install_hint($e)) : 'Skúste to o chvíľu znova. Správca nájde podrobnosti v logu servera.') . '</p></html>';
});

foreach (['pdo_mysql', 'openssl', 'mbstring'] as $ext) {
    if (!extension_loaded($ext)) {
        throw new RuntimeException("Na hostingu chýba rozšírenie PHP $ext. Zapnite ho v nastaveniach PHP.");
    }
}
date_default_timezone_set('Europe/Bratislava');
mb_internal_encoding('UTF-8');

if (!is_file(APP . '/config.php')) {
    throw new RuntimeException('V priečinku app chýba súbor config.php. Nahrajte ho z pôvodného ZIP balíka alebo ho vytvorte podľa config.example.php.');
}
if (!is_readable(APP . '/config.php')) {
    throw new RuntimeException('Súbor app/config.php sa nedá čítať. Nastavte mu na hostingu práva 644.');
}
$GLOBALS['config'] = require APP . '/config.php';
if (!is_array($GLOBALS['config'])) {
    throw new RuntimeException('Súbor app/config.php je poškodený alebo neúplný. Nahrajte ho znova.');
}

function config(string $key): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        $value = $value[$part] ?? null;
    }
    return $value;
}

if (!preg_match('/^[0-9a-f]{64}$/i', (string)config('app_key'))) {
    throw new RuntimeException('app_key v app/config.php musí mať 64 hex znakov.');
}

function e(string|int|float|null $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function chips(int|string $n): string
{
    return number_format((int)$n, 0, ',', "\u{00A0}");
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

function query(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? $v : '';
}
