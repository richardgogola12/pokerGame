<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Upozornenia Web Push (VAPID, RFC 8291) bez cudzej knižnice.
 * Odosielajú sa až po odpovedi hráčovi a ich zlyhanie nikdy neovplyvní hru.
 */
final class Push
{
    /** Server posiela iba na známe služby, aby sa cez odber nedal osloviť iný počítač v sieti hostingu. */
    private const HOSTS = '/^(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|[a-z0-9.-]+\.push\.apple\.com|[a-z0-9.-]+\.notify\.windows\.com)$/D';
    private const CURVE_DER = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private static array $queue = [];

    /** Zaradí správu. Rovnaká značka pre toho istého hráča sa pošle iba raz. */
    public static function later(int $userId, string $tag, string $title, string $body, string $url): void
    {
        if (!self::$queue) {
            register_shutdown_function([self::class, 'flush']);
        }
        self::$queue["$userId|$tag"] = [$userId, ['tag' => $tag, 'title' => $title, 'body' => $body, 'url' => $url]];
    }

    public static function flush(): void
    {
        $queue = self::$queue;
        self::$queue = [];
        if (!$queue) {
            return;
        }
        try {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } else {
                while (ob_get_level() > 0 && @ob_end_flush());
                flush();
            }
            self::send($queue);
        } catch (Throwable $e) {
            error_log('[poker push] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }

    private static function send(array $queue): void
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($queue as [$userId, $payload]) {
            // Odber žije iba s prihlásením, po odhlásení na zariadenie nič nechodí.
            $subs = Db::all(
                'SELECT p.* FROM poker_game_push p JOIN poker_game_sessions s ON s.token_hash=p.session_hash
                 JOIN poker_game_users u ON u.id=p.user_id
                 WHERE p.user_id=? AND s.expires_at>? AND u.is_banned=0 ORDER BY p.id DESC LIMIT 6',
                [$userId, time()]
            );
            foreach ($subs as $s) {
                $body = self::encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), self::unb64($s['p256dh']), self::unb64($s['auth']));
                $host = (string)parse_url($s['endpoint'], PHP_URL_HOST);
                $ch = curl_init($s['endpoint']);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 300', 'Urgency: high',
                        'Topic: ' . substr(self::b64(hash('sha256', $payload['tag'], true)), 0, 32),
                        'Authorization: vapid t=' . self::token("https://$host") . ', k=' . self::publicKey(),
                    ],
                ]);
                curl_multi_add_handle($multi, $ch);
                $handles[] = [$ch, $s['id']];
            }
        }
        do {
            $state = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 0.5);
            }
        } while ($running && $state === CURLM_OK);
        foreach ($handles as [$ch, $id]) {
            $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($code === 404 || $code === 410) {
                Db::run('DELETE FROM poker_game_push WHERE id=?', [$id]); // odber na zariadení zanikol
            } elseif ($code < 200 || $code >= 300) {
                error_log("[poker push] odpoveď $code " . curl_error($ch));
            }
        }
    }

    public static function subscribe(int $userId, string $endpoint, string $p256dh, string $auth): void
    {
        $u = parse_url($endpoint);
        if (strlen($endpoint) > 1000 || ($u['scheme'] ?? '') !== 'https' || isset($u['port']) || isset($u['user'])
            || !preg_match(self::HOSTS, $u['host'] ?? '') || preg_match('/[\s\x00-\x1f]/', $endpoint)) {
            throw new GameError('Tento prehliadač používa službu upozornení, ktorú hra nepodporuje.');
        }
        $key = self::unb64($p256dh);
        if (strlen($key) !== 65 || $key[0] !== "\x04" || strlen(self::unb64($auth)) !== 16 || !openssl_pkey_get_public(self::pem($key))) {
            throw new GameError('Odber upozornení je poškodený. Skúste ho zapnúť znova.');
        }
        Db::run(
            'INSERT INTO poker_game_push (user_id, session_hash, endpoint_hash, endpoint, p256dh, auth, created_at) VALUES (?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), session_hash=VALUES(session_hash), p256dh=VALUES(p256dh), auth=VALUES(auth)',
            [$userId, hash('sha256', Auth::token()), hash('sha256', $endpoint), $endpoint, $p256dh, $auth, time()]
        );
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        Db::run('DELETE FROM poker_game_push WHERE user_id=? AND endpoint_hash=?', [$userId, hash('sha256', $endpoint)]);
    }

    /** Verejný kľúč pre prehliadač. Pár vznikne pri prvom použití, súkromná časť je v databáze zašifrovaná. */
    public static function publicKey(): string
    {
        $pub = Settings::get('vapid_public');
        if ($pub !== '') {
            return $pub;
        }
        return Db::tx(static function (): string {
            Db::run("INSERT IGNORE INTO poker_game_settings (name, value, updated_at) VALUES ('vapid_public', '', ?)", [time()]);
            $pub = (string)Db::value("SELECT value FROM poker_game_settings WHERE name='vapid_public' FOR UPDATE");
            if ($pub !== '') {
                return $pub;
            }
            $key = self::newKey();
            openssl_pkey_export($key, $pem);
            Settings::set('vapid_private', Security::encrypt($pem, 'vapid'));
            Settings::set('vapid_public', $pub = self::b64(self::point($key)));
            return $pub;
        });
    }

    /** Podpísaný token, ktorým sa server preukáže službe upozornení. */
    public static function token(string $audience): string
    {
        static $cache = [];
        if (isset($cache[$audience])) {
            return $cache[$audience];
        }
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        $data = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64(json_encode([
            'aud' => $audience, 'exp' => time() + 6 * 3600,
            'sub' => 'https://' . (preg_match('/^[a-z0-9.-]+$/i', $host) ? $host : 'example.com'),
        ], JSON_UNESCAPED_SLASHES));
        self::publicKey();
        openssl_sign($data, $der, Security::decrypt(Settings::get('vapid_private'), 'vapid'), OPENSSL_ALGO_SHA256);
        // DER podpis (dve čísla s dĺžkami) treba prepísať na dve 32-bajtové polovice.
        $sig = '';
        for ($i = 0, $at = 2; $i < 2; $i++) {
            $len = ord($der[$at + 1]);
            $sig .= str_pad(ltrim(substr($der, $at + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $len;
        }
        return $cache[$audience] = $data . '.' . self::b64($sig);
    }

    public static function encrypt(string $text, string $client, string $auth): string
    {
        $own = self::newKey();
        $ownPub = self::point($own);
        $secret = openssl_pkey_derive(openssl_pkey_get_public(self::pem($client)), $own, 32);
        if ($secret === false) {
            throw new RuntimeException('Výmena kľúčov pre upozornenie zlyhala.');
        }
        $ikm = hash_hkdf('sha256', str_pad($secret, 32, "\0", STR_PAD_LEFT), 32, "WebPush: info\0" . $client . $ownPub, $auth);
        $salt = random_bytes(16);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $ct = openssl_encrypt($text . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        return $salt . pack('N', 4096) . chr(65) . $ownPub . $ct . $tag;
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key) {
            throw new RuntimeException('OpenSSL na hostingu nevie vytvoriť kľúč pre upozornenia.');
        }
        return $key;
    }

    private static function point(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function pem(string $point): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::CURVE_DER) . $point), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        return (string)base64_decode(strtr($s, '-_', '+/'));
    }
}
