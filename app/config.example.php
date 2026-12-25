<?php
/**
 * Skopírujte tento súbor ako app/config.php a doplňte vlastné údaje.
 * app/config.php je v .gitignore a aktualizácia ho nikdy neprepíše.
 */
defined('POKER') or exit;

return [
    'db' => [
        'host'    => 'localhost',
        'name'    => 'databaza',
        'user'    => 'pouzivatel',
        'pass'    => 'heslo',
        'charset' => 'utf8mb4',
    ],

    // 64 náhodných hex znakov: php -r "echo bin2hex(random_bytes(32));"
    // Šifruje karty v databáze a podpisuje formuláre. Po spustení hry ho nemeňte.
    'app_key'   => '',

    // Heslo pre install.php. Zadáte ho raz pri vytváraní administrátora. Aspoň 16 znakov.
    'setup_key' => '',

    // Presmerovanie na https. Vypnite iba vtedy, ak doména nemá certifikát.
    'force_https' => true,

    // Odkiaľ si admin sťahuje aktualizácie
    'update' => [
        'repo'   => 'richardgogola12/pokerGame',
        'branch' => 'main',
        'token'  => '', // iba ak je repozitár súkromný (fine-grained token, Contents: read-only)
    ],
];
