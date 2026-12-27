<?php
declare(strict_types=1);
defined('POKER') or exit;

final class Auth
{
    private const COOKIE = 'pg_session';
    /** Prihlásenie platí toľko od poslednej návštevy a každou návštevou sa predĺži. */
    private const REMEMBER = 180 * 86400;
    private const SHORT = 12 * 3600;
    public const AVATARS = ['liska', 'medved', 'macka', 'sova', 'zaba', 'panda', 'zajac', 'jazvec'];
    public const START_CHIPS = 10000;

    private static ?array $user = null;
    private static ?string $token = null;

    public static function token(): string
    {
        if (self::$token === null) {
            $t = $_COOKIE[self::COOKIE] ?? '';
            self::$token = is_string($t) && preg_match('/^[0-9a-f]{64}$/', $t) ? $t : '';
        }
        return self::$token;
    }

    public static function user(): ?array
    {
        if (self::$user !== null || self::token() === '') {
            return self::$user;
        }
        $hash = hash('sha256', self::token());
        $now = time();
        $row = Db::one(
            'SELECT u.*, s.last_seen_at AS session_seen, s.expires_at AS session_end FROM poker_game_sessions s
             JOIN poker_game_users u ON u.id = s.user_id
             WHERE s.token_hash=? AND s.expires_at>? AND u.is_banned=0 AND u.is_bot=0',
            [$hash, $now]
        );
        if (!$row) {
            self::$token = ''; // neplatná cookie nesmie slúžiť ani ako základ CSRF tokenu
            return null;
        }
        if ($now - $row['session_seen'] > 60) {
            $remember = $row['session_end'] - $row['session_seen'] > 86400;
            $end = $now + ($remember ? self::REMEMBER : self::SHORT);
            Db::run('UPDATE poker_game_sessions SET last_seen_at=?, expires_at=? WHERE token_hash=?', [$now, $end, $hash]);
            if ($remember && !headers_sent()) {
                Security::cookie(self::COOKIE, self::token(), $end);
            }
            Db::run('UPDATE poker_game_users SET last_seen_at=? WHERE id=?', [$now, $row['id']]);
        }
        unset($row['session_seen'], $row['session_end']);
        return self::$user = $row;
    }

    public static function requireUser(): array
    {
        $u = self::user();
        if (!$u) {
            $next = basename((string)$_SERVER['SCRIPT_NAME']) === 'table.php' ? '?next=' . urlencode('table.php?t=' . query('t')) : '';
            redirect('index.php' . $next);
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::requireUser();
        if ($u['role'] !== 'admin') {
            redirect('lobby.php');
        }
        return $u;
    }

    /** Po prihlásení sa vracia iba na pozvánku k stolu, nikdy na cudziu adresu. */
    public static function safeNext(string $next): string
    {
        return preg_match('/^table\.php\?t=[A-Z0-9]{10}$/', $next) ? $next : 'lobby.php';
    }

    public static function checkPassword(string $password, string $username): void
    {
        if (mb_strlen($password) < 4) {
            throw new GameError('Heslo musí mať aspoň 4 znaky.');
        }
        if (strlen($password) > 72) {
            throw new GameError('Heslo je príliš dlhé. Použite najviac 72 znakov bez diakritiky.');
        }
        if (mb_strtolower($password) === mb_strtolower($username)) {
            throw new GameError('Heslo nemôže byť rovnaké ako meno.');
        }
    }

    /** @return array{0:int,1:string} id používateľa a záchranný kód, ktorý sa zobrazí iba raz */
    public static function register(string $username, string $password, string $avatar, string $role = 'player'): array
    {
        $username = trim($username);
        if (!preg_match('/^[\p{L}\p{N}_\-]{3,20}$/u', $username)) {
            throw new GameError('Meno musí mať 3 až 20 znakov: písmená, číslice, pomlčku alebo podčiarkovník.');
        }
        self::checkPassword($password, $username);
        $code = self::newRecoveryCode();
        try {
            $id = Db::tx(static function () use ($username, $password, $avatar, $role, $code): int {
                $id = Db::insert('users', [
                    'username' => $username,
                    'pass_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'recovery_hash' => password_hash(self::normalizeCode($code), PASSWORD_DEFAULT),
                    'role' => $role,
                    'avatar' => in_array($avatar, self::AVATARS, true) ? $avatar : self::AVATARS[0],
                    'created_at' => time(),
                    'last_seen_at' => time(),
                ]);
                Wallet::add($id, self::START_CHIPS, 'start');
                return $id;
            });
        } catch (PDOException $e) {
            if (Db::isDuplicate($e)) {
                throw new GameError('Toto meno už niekto používa. Vyberte si iné.');
            }
            throw $e;
        }
        return [$id, $code];
    }

    public static function login(string $username, string $password, bool $remember = true): int
    {
        $username = trim($username);
        $lower = mb_strtolower($username);
        $pair = 'login|' . Security::ip() . '|' . $lower;
        Security::throttle('login-ip|' . Security::ip(), 40, 900);
        Security::throttle($pair, 8, 900, 'Priveľa neúspešných pokusov. Skúste to znova o 15 minút.');
        // Heslá smú byť krátke, preto má každý účet aj spoločný strop pokusov zo všetkých adries.
        Security::throttle('login-user|' . $lower, 20, 900, 'Priveľa neúspešných pokusov. Skúste to znova o 15 minút.');
        Security::throttle('login-day|' . $lower, 100, 86400, 'Priveľa neúspešných pokusov. Skúste to znova zajtra.');

        $u = Db::one('SELECT id, pass_hash, is_banned FROM poker_game_users WHERE username=? AND is_bot=0', [$username]);
        if (!self::verify($password, $u['pass_hash'] ?? null)) {
            // Do mena sa dá omylom napísať heslo, preto sa neznáme meno neukladá.
            Security::audit('login_fail', $u ? $username : '');
            throw new GameError('Meno alebo heslo nesedí.');
        }
        if ($u['is_banned']) {
            throw new GameError('Tento účet zablokoval správca.');
        }
        if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) {
            Db::update('users', (int)$u['id'], ['pass_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }
        foreach ([$pair, 'login-user|' . $lower, 'login-day|' . $lower] as $key) {
            Security::throttleReset($key);
        }
        self::startSession((int)$u['id'], $remember);
        return (int)$u['id'];
    }

    /** Pri neznámom mene trvá rovnako dlho, aby čas odpovede neprezradil, či účet existuje. */
    private static function verify(string $secret, ?string $hash): bool
    {
        if ($hash === null) {
            password_hash($secret, PASSWORD_DEFAULT);
            return false;
        }
        return password_verify($secret, $hash);
    }

    public static function startSession(int $userId, bool $remember = true): void
    {
        if (self::token() !== '') {
            Db::run('DELETE FROM poker_game_sessions WHERE token_hash=?', [hash('sha256', self::token())]);
        }
        $token = bin2hex(random_bytes(32));
        $now = time();
        Db::insert('sessions', [
            'token_hash' => hash('sha256', $token), 'user_id' => $userId, 'ip_hash' => '',
            'created_at' => $now, 'last_seen_at' => $now, 'expires_at' => $now + ($remember ? self::REMEMBER : self::SHORT),
        ]);
        // Bez zapamätania cookie zanikne zatvorením prehliadača.
        Security::cookie(self::COOKIE, $token, $remember ? $now + self::REMEMBER : 0);
        self::$token = $token;
        self::$user = null;
        // Priebežné upratovanie, cron netreba.
        Db::run('DELETE FROM poker_game_sessions WHERE expires_at<?', [$now]);
        Db::run('DELETE FROM poker_game_throttle WHERE window_start<?', [$now - 86400]);
        Db::run('DELETE FROM poker_game_audit WHERE created_at<?', [$now - 180 * 86400]);
        Db::run('DELETE FROM poker_game_chat WHERE created_at<?', [$now - 30 * 86400]);
        Db::run('DELETE FROM poker_game_invites WHERE created_at<?', [$now - 7 * 86400]);
        Live::clean();
    }

    public static function logout(): void
    {
        if (self::token() !== '') {
            Db::run('DELETE FROM poker_game_sessions WHERE token_hash=?', [hash('sha256', self::token())]);
        }
        Security::cookie(self::COOKIE, '', 1);
        self::$token = '';
        self::$user = null;
    }

    public static function logoutEverywhere(int $userId): void
    {
        Db::run('DELETE FROM poker_game_sessions WHERE user_id=?', [$userId]);
    }

    public static function confirmPassword(array $user, string $password): void
    {
        Security::throttle('confirm|' . $user['id'], 8, 900);
        if (!password_verify($password, $user['pass_hash'])) {
            throw new GameError('Súčasné heslo nesedí.');
        }
        Security::throttleReset('confirm|' . $user['id']);
    }

    public static function changePassword(array $user, string $old, string $new): void
    {
        self::confirmPassword($user, $old);
        self::checkPassword($new, $user['username']);
        Db::update('users', (int)$user['id'], ['pass_hash' => password_hash($new, PASSWORD_DEFAULT)]);
        self::logoutEverywhere((int)$user['id']);
        self::startSession((int)$user['id']);
        Security::audit('password_change', '', (int)$user['id']);
    }

    /** Osobné údaje zmiznú, riadok účtu ostane bez mena, lebo naň ukazujú odohrané hry ostatných hráčov. */
    public static function deleteAccount(array $user, string $password): void
    {
        self::confirmPassword($user, $password);
        $id = (int)$user['id'];
        if ($user['role'] === 'admin') {
            throw new GameError('Účet správcu sa zmazať nedá.');
        }
        $name = $user['username'];
        Db::tx(static function () use ($id, $name): void {
            Db::one('SELECT id FROM poker_game_users WHERE id=? FOR UPDATE', [$id]);
            if (Db::value('SELECT 1 FROM poker_game_seats WHERE user_id=? LIMIT 1', [$id])) {
                throw new GameError('Najprv odíďte od všetkých stolov, pri ktorých sedíte.');
            }
            foreach (['sessions', 'push', 'members', 'queue', 'chat', 'transactions', 'stats'] as $table) {
                Db::run("DELETE FROM poker_game_$table WHERE user_id=?", [$id]);
            }
            // Pri hádzaní po hráčovi je jeho meno v správe toho, kto hodil.
            Db::run("DELETE FROM poker_game_chat WHERE kind='throw' AND SUBSTRING_INDEX(message, ' ', -1)=?", [$name]);
            Db::run("UPDATE poker_game_audit SET detail='' WHERE detail=? OR LEFT(detail, CHAR_LENGTH(?) + 1)=CONCAT(?, ' ')", [$name, $name, $name]);
            Db::run("UPDATE poker_game_round_players SET note='' WHERE user_id=?", [$id]);
            Db::run('DELETE FROM poker_game_friends WHERE user_a=? OR user_b=?', [$id, $id]);
            Db::run('DELETE FROM poker_game_invites WHERE from_id=? OR to_id=?', [$id, $id]);
            Db::run("UPDATE poker_game_tables SET name='Stôl', version=version+1 WHERE owner_id=?", [$id]);
            // Medzery v mene registrácia nedovolí, preto si takéto meno nikto iný nevytvorí.
            Db::update('users', $id, [
                'username' => "Zmazaný hráč $id", 'pass_hash' => '!', 'recovery_hash' => '!', 'is_banned' => 1, 'avatar' => self::AVATARS[0],
                'chips' => 0, 'bonus_at' => 0, 'hands_played' => 0, 'hands_won' => 0, 'biggest_pot' => 0, 'net_chips' => 0, 'best_score' => 0, 'best_hand' => '',
                'xp' => 0, 'faraon_played' => 0, 'faraon_won' => 0, 'faraon_net' => 0, 'sedma_played' => 0, 'sedma_won' => 0, 'sedma_net' => 0,
                'created_at' => 0, 'last_seen_at' => 0,
            ]);
        });
        Security::audit('account_delete', '', $id);
        self::logout();
    }

    /** Obnova hesla. Vracia nový záchranný kód, starý prestane platiť. */
    public static function recover(string $username, string $code, string $new): string
    {
        $username = trim($username);
        Security::throttle('recover-ip|' . Security::ip(), 15, 3600);
        Security::throttle('recover|' . mb_strtolower($username), 10, 3600);
        $u = Db::one('SELECT * FROM poker_game_users WHERE username=? AND is_bot=0 AND is_banned=0', [$username]);
        if (!self::verify(self::normalizeCode($code), $u['recovery_hash'] ?? null)) {
            throw new GameError('Meno alebo záchranný kód nesedí.');
        }
        self::checkPassword($new, $username);
        $next = self::newRecoveryCode();
        Db::update('users', (int)$u['id'], [
            'pass_hash' => password_hash($new, PASSWORD_DEFAULT),
            'recovery_hash' => password_hash(self::normalizeCode($next), PASSWORD_DEFAULT),
        ]);
        self::logoutEverywhere((int)$u['id']);
        Security::audit('password_recover', '', (int)$u['id']);
        return $next;
    }

    public static function newRecoveryCode(): string
    {
        return implode('-', str_split(self::randomCode(20), 5));
    }

    private static function normalizeCode(string $code): string
    {
        return (string)preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
    }

    /** Bez znakov, ktoré sa pletú (0/O, 1/I/L). */
    public static function randomCode(int $length): string
    {
        $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $abc[random_int(0, strlen($abc) - 1)];
        }
        return $out;
    }
}
