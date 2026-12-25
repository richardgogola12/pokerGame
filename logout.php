<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Security::checkCsrf(post('csrf'));
        Auth::logout();
    } catch (GameError) {
        // Neplatná požiadavka nikoho neodhlási.
    }
}
redirect('index.php');
