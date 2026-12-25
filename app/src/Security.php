<?php
declare(strict_types=1);
defined('POKER') or exit;

final class Security
{
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function start(): void
    {
        header_remove('X-Powered-By');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
            . "font-src 'self'; connect-src 'self'; manifest-src 'self'; worker-src 'self'; "
            . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header('Cache-Control: no-store');

        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=15552000');
            return;
        }
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        $local = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host) === 1;
        // Parameter _s bráni slučke, ak server za proxy nevie, že beží na https.
        if (config('force_https') && !$local && !isset($_GET['_s'])
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
            $uri .= (str_contains($uri, '?') ? '&' : '?') . '_s=1';
            header('Location: https://' . preg_replace('/:\d+$/', '', $host) . '/' . ltrim($uri, '/'), true, 302);
            exit;
        }
    }

    public static function cookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, [
            'expires'  => $expires,
            'path'     => rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/') . '/',
            'secure'   => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function mac(string $purpose, string $data): string
    {
        return hash_hmac('sha256', $purpose . '|' . $data, hex2bin((string)config('app_key')));
    }

    /** Token viazaný na prihlásenie, pred ním na náhodnú cookie návštevníka. */
    public static function csrf(): string
    {
        $seed = Auth::token();
        if ($seed === '') {
            $seed = $_COOKIE['pg_anon'] ?? '';
            if (!is_string($seed) || !preg_match('/^[0-9a-f]{32}$/', $seed)) {
                $seed = bin2hex(random_bytes(16));
                $_COOKIE['pg_anon'] = $seed;
                self::cookie('pg_anon', $seed, 0);
            }
        }
        return self::mac('csrf', $seed);
    }

    public static function checkCsrf(string $given): void
    {
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
        if (!hash_equals(self::csrf(), $given) || !in_array($site, ['same-origin', 'none'], true)) {
            throw new GameError('Platnosť stránky vypršala. Obnovte ju a skúste to znova.');
        }
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::csrf() . '">';
    }

    public static function encrypt(string $plain, string $context): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $key = hex2bin(self::mac('cards', ''));
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $data, string $context): string
    {
        $raw = (string)base64_decode($data, true);
        $key = hex2bin(self::mac('cards', ''));
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);
        if ($plain === false) {
            throw new RuntimeException('Dešifrovanie kariet zlyhalo. Nezmenil sa app_key?');
        }
        return $plain;
    }

    public static function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
    }

    public static function ipHash(): string
    {
        return self::mac('ip', self::ip());
    }

    /** Vyhodí chybu, ak kľúč prekročí limit pokusov v okne. */
    public static function throttle(string $key, int $max, int $seconds, string $message = 'Priveľa pokusov. Chvíľu počkajte a skúste to znova.'): void
    {
        $hash = self::mac('throttle', $key);
        $now = time();
        $cut = $now - $seconds;
        Db::run(
            'INSERT INTO poker_game_throttle (key_hash, hits, window_start) VALUES (?, 1, ?)
             ON DUPLICATE KEY UPDATE hits = IF(window_start < ?, 1, hits + 1), window_start = IF(window_start < ?, ?, window_start)',
            [$hash, $now, $cut, $cut, $now]
        );
        if ((int)Db::value('SELECT hits FROM poker_game_throttle WHERE key_hash=?', [$hash]) > $max) {
            throw new GameError($message);
        }
    }

    public static function throttleReset(string $key): void
    {
        Db::run('DELETE FROM poker_game_throttle WHERE key_hash=?', [self::mac('throttle', $key)]);
    }

    public static function audit(string $event, string $detail = '', ?int $userId = null): void
    {
        Db::insert('audit', [
            'user_id' => $userId, 'event' => $event, 'detail' => mb_substr($detail, 0, 255),
            'ip_hash' => self::ipHash(), 'created_at' => time(),
        ]);
    }
}
