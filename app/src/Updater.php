<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Aktualizácia hry z GitHub repozitára uvedeného v app/config.php.
 * Prepisuje iba súbory hry z pevného zoznamu ciest. Konfiguráciu, zálohy ani iné súbory na hostingu sa nedotkne.
 */
final class Updater
{
    private const MAX_ZIP = 30 * 1024 * 1024;
    private const MAX_TOTAL = 60 * 1024 * 1024;
    private const REQUIRED = ['index.php', 'api.php', 'table.php', 'admin.php', 'app/bootstrap.php', 'app/VERSION', 'app/src/Updater.php', 'app/src/Engine.php'];
    /** Priečinky, z ktorých sa odstránia súbory, ktoré nová verzia už nemá. */
    private const MANAGED = ['app/src', 'app/migrations', 'assets'];

    /** Stav aktualizácie. GitHub sa pýta najviac raz za $maxAge sekúnd. */
    public static function status(int $maxAge): array
    {
        $cached = json_decode(Settings::get('update_check'), true);
        if (is_array($cached) && time() - ($cached['at'] ?? 0) < $maxAge) {
            $info = $cached;
        } else {
            try {
                $info = self::fetchLatest() + ['at' => time(), 'error' => ''];
            } catch (GameError $e) {
                $info = ['at' => time(), 'error' => $e->getMessage(), 'sha' => '', 'version' => '', 'message' => '', 'date' => ''];
            }
            Settings::set('update_check', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $installed = Settings::get('installed_sha');
        $info['available'] = $info['sha'] !== '' && ($installed !== ''
            ? $installed !== $info['sha']
            : version_compare($info['version'], VERSION, '>'));
        return $info;
    }

    private static function fetchLatest(): array
    {
        $repo = self::repo();
        $c = json_decode(self::http("https://api.github.com/repos/$repo/commits/" . rawurlencode((string)config('update.branch')), 2_000_000), true);
        $sha = (string)($c['sha'] ?? '');
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new GameError('GitHub vrátil neočakávanú odpoveď.');
        }
        $version = trim(self::http("https://api.github.com/repos/$repo/contents/app/VERSION?ref=$sha", 1000, 'application/vnd.github.raw+json'));
        return [
            'sha' => $sha,
            'version' => preg_match('/^\d+(\.\d+){0,3}$/', $version) ? $version : '0',
            'message' => mb_substr((string)($c['commit']['message'] ?? ''), 0, 600),
            'date' => (string)($c['commit']['committer']['date'] ?? ''),
        ];
    }

    /** Nainštaluje presne tú verziu, ktorú správca videl na obrazovke. */
    public static function install(string $sha, int $userId): string
    {
        if (!class_exists('ZipArchive')) {
            throw new GameError('Na serveri chýba rozšírenie PHP zip. Zapnite ho v nastaveniach hostingu.');
        }
        $seen = self::status(86400);
        if ($seen['sha'] === '' || !hash_equals($seen['sha'], $sha)) {
            throw new GameError('Medzitým pribudla iná verzia. Obnovte stránku a skúste to znova.');
        }
        if ((int)Db::value("SELECT GET_LOCK('poker_game_update', 0)") !== 1) {
            throw new GameError('Aktualizácia už prebieha.');
        }
        try {
            // Hostingy tieto funkcie občas zakazujú, aktualizácia sa zaobíde aj bez nich.
            if (function_exists('ignore_user_abort')) {
                ignore_user_abort(true);
            }
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }
            $files = self::download($sha);
            self::replace($files);
            $migrations = Settings::migrate();
            Settings::set('installed_sha', $sha);
            $version = trim($files['app/VERSION']);
            Security::audit('update', "$version ($sha) " . implode(',', $migrations), $userId);
            return $version;
        } finally {
            Db::value("SELECT RELEASE_LOCK('poker_game_update')");
        }
    }

    /** @return array<string,string> overené súbory: cesta => obsah */
    private static function download(string $sha): array
    {
        if (!is_dir(APP . '/storage') || !is_writable(APP . '/storage')) {
            throw new GameError('PHP nemôže zapisovať do app/storage. Upravte práva priečinka na hostingu. Nič sa nezmenilo.');
        }
        $tmp = APP . '/storage/stiahnute-' . bin2hex(random_bytes(12)) . '.zip';
        try {
            file_put_contents($tmp, self::http('https://api.github.com/repos/' . self::repo() . "/zipball/$sha", self::MAX_ZIP));
            return self::readZip($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    public static function readZip(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new GameError('Stiahnutý balík sa nedá otvoriť.');
        }
        $files = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles && $i < 3000; $i++) {
            $st = $zip->statIndex($i);
            $name = (string)preg_replace('#^[^/]+/#', '', $st['name']); // GitHub balí všetko do jedného priečinka
            if (!self::allowed($name)) {
                continue;
            }
            $total += $st['size'];
            if ($total > self::MAX_TOTAL) {
                throw new GameError('Balík aktualizácie je príliš veľký.');
            }
            $data = $zip->getFromIndex($i);
            if ($data === false) {
                throw new GameError('Balík aktualizácie je poškodený.');
            }
            if (str_ends_with($name, '.php')) {
                try {
                    token_get_all($data, TOKEN_PARSE);
                } catch (ParseError) {
                    throw new GameError("Nová verzia má chybu v súbore $name. Nič sa nezmenilo.");
                }
            }
            $files[$name] = $data;
        }
        $zip->close();
        foreach (self::REQUIRED as $must) {
            if (!isset($files[$must])) {
                throw new GameError("V balíku chýba $must. Nič sa nezmenilo.");
            }
        }
        return $files;
    }

    public static function allowed(string $path): bool
    {
        if (str_contains($path, '..') || str_contains($path, '//') || $path === 'app/config.php') {
            return false;
        }
        return preg_match('#^(
            [a-z0-9_-]+\.(php|js|webmanifest|html) | \.htaccess
            | app/(bootstrap\.php|config\.example\.php|VERSION|\.htaccess)
            | app/(src|migrations)/[A-Za-z0-9_-]+\.(php|sql)
            | assets/([A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(css|js|woff2|svg|png|txt)
        )$#xD', $path) === 1;
    }

    private static function replace(array $files): void
    {
        // Najprv triedy a statické súbory, číslo verzie úplne nakoniec.
        uksort($files, static fn($a, $b) => [$a === 'app/VERSION', $a] <=> [$b === 'app/VERSION', $b]);
        $obsolete = [];
        foreach (self::MANAGED as $dir) {
            if (!is_dir(ROOT . "/$dir")) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . "/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(ROOT) + 1));
                if (!isset($files[$rel]) && self::allowed($rel)) {
                    $obsolete[] = $rel;
                }
            }
        }
        $old = [];
        foreach ([...array_keys($files), ...$obsolete] as $rel) {
            $full = ROOT . "/$rel";
            if (is_link($full) || (is_file($full) && !is_writable($full))) {
                throw new GameError("PHP nemôže zapisovať do $rel. Upravte práva súborov na hostingu. Nič sa nezmenilo.");
            }
            $old[$rel] = is_file($full) ? (string)file_get_contents($full) : null;
        }
        self::backup(array_filter($old, 'is_string'));
        try {
            foreach ($files as $rel => $data) {
                if ($old[$rel] !== $data) {
                    self::write($rel, $data);
                }
            }
            foreach ($obsolete as $rel) {
                unlink(ROOT . "/$rel");
            }
        } catch (Throwable $e) {
            foreach ($old as $rel => $data) {
                try {
                    $data === null ? (is_file(ROOT . "/$rel") && unlink(ROOT . "/$rel")) : self::write($rel, $data);
                } catch (Throwable) {
                    // Zvyšok sa obnoví ďalej, úplná záloha je v app/storage.
                }
            }
            error_log('[poker update] ' . $e->getMessage());
            throw new GameError('Zápis súborov zlyhal, vrátila sa pôvodná verzia. Skontrolujte práva a voľné miesto na hostingu.');
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private static function write(string $rel, string $data): void
    {
        $full = ROOT . "/$rel";
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0755, true);
        }
        $tmp = $full . '.new';
        if (file_put_contents($tmp, $data) !== strlen($data) || !rename($tmp, $full)) {
            throw new RuntimeException("Zápis $rel zlyhal");
        }
        if (function_exists('opcache_invalidate') && str_ends_with($rel, '.php')) {
            @opcache_invalidate($full, true);
        }
    }

    private static function backup(array $files): void
    {
        $dir = APP . '/storage';
        if ((!is_dir($dir) && !@mkdir($dir, 0755)) || !is_writable($dir)) {
            throw new GameError('PHP nemôže zapisovať do app/storage, kam patrí záloha. Nič sa nezmenilo.');
        }
        // Náhodná časť názvu chráni zálohu aj na serveroch, ktoré ignorujú .htaccess.
        $zip = new ZipArchive();
        $path = "$dir/zaloha-" . date('Ymd-His') . '-' . VERSION . '-' . bin2hex(random_bytes(12)) . '.zip';
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new GameError('Zálohu sa nepodarilo vytvoriť. Nič sa nezmenilo.');
        }
        foreach ($files as $rel => $data) {
            $zip->addFromString($rel, $data);
        }
        if (!$zip->close()) {
            throw new GameError('Zálohu sa nepodarilo uložiť. Nič sa nezmenilo.');
        }
        $all = glob("$dir/zaloha-*.zip") ?: [];
        sort($all);
        foreach (array_slice($all, 0, -3) as $f) {
            @unlink($f);
        }
    }

    private static function repo(): string
    {
        $repo = (string)config('update.repo');
        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            throw new GameError('V app/config.php chýba správny repozitár (update.repo).');
        }
        return $repo;
    }

    private static function http(string $url, int $limit, string $accept = 'application/vnd.github+json'): string
    {
        $headers = ["Accept: $accept", 'X-GitHub-Api-Version: 2022-11-28'];
        if ((string)config('update.token') !== '') {
            $headers[] = 'Authorization: Bearer ' . config('update.token');
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'poker-updater',
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => $limit > 5_000_000 ? 120 : 12,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $part) use (&$body, $limit): int {
                $body .= $part;
                return strlen($body) > $limit ? -1 : strlen($part);
            },
        ]);
        $ok = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if (!$ok || $code !== 200) {
            error_log("[poker update] $url: HTTP $code " . curl_error($ch));
            throw new GameError(match ($code) {
                401, 403, 429 => 'GitHub odmietol prístup alebo ste vyčerpali hodinový limit. Skúste to neskôr, prípadne skontrolujte token.',
                404, 409, 422 => 'Repozitár, vetva alebo súbor app/VERSION sa na GitHube nenašli.',
                default => 'GitHub sa nepodarilo kontaktovať. Skontrolujte, či hosting povoľuje odchádzajúce spojenia.',
            });
        }
        return $body;
    }
}
