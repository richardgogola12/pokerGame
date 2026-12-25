<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Zakladanie stolov, zoznam v lobby a prístup k súkromným stolom. */
final class Tables
{
    public const BLINDS = [5, 10, 25, 50, 100, 500];
    public const TURN_TIMES = [15, 20, 30, 60];
    private const IDLE_CLOSE = 1800;

    public static function create(array $user, array $in): string
    {
        $name = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 30) {
            throw new GameError('Názov stola musí mať 3 až 30 znakov.');
        }
        $sb = (int)($in['blind'] ?? 0);
        $seats = (int)($in['seats'] ?? 0);
        $turn = (int)($in['turn'] ?? 0);
        $private = !empty($in['private']);
        $password = (string)($in['password'] ?? '');
        if (!in_array($sb, self::BLINDS, true) || !in_array($turn, self::TURN_TIMES, true) || $seats < 2 || $seats > 9) {
            throw new GameError('Skontrolujte nastavenie stola.');
        }
        if (strlen($password) > 72) {
            throw new GameError('Heslo stola je príliš dlhé.');
        }
        if ((int)Db::value('SELECT COUNT(*) FROM poker_game_tables WHERE owner_id=? AND is_open=1', [$user['id']]) >= 5) {
            throw new GameError('Môžete mať najviac päť otvorených stolov.');
        }
        Security::throttle('create|' . $user['id'], 20, 3600);
        $code = Auth::randomCode(10);
        $id = Db::insert('tables', [
            'code' => $code, 'name' => $name, 'owner_id' => $user['id'], 'is_private' => $private ? 1 : 0,
            'pass_hash' => $private && $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : '',
            'max_seats' => $seats, 'small_blind' => $sb, 'big_blind' => $sb * 2,
            'min_buyin' => $sb * 2 * 20, 'max_buyin' => $sb * 2 * 200, 'turn_time' => $turn,
            'created_at' => time(), 'active_at' => time(),
        ]);
        if ($private) {
            self::addMember($id, $user['id']);
        }
        return $code;
    }

    public static function byCode(string $code): array
    {
        $t = preg_match('/^[A-Z0-9]{10}$/', $code)
            ? Db::one('SELECT * FROM poker_game_tables WHERE code=? AND is_open=1', [$code]) : null;
        return $t ?? throw new GameError('Tento stôl neexistuje alebo je už zatvorený.');
    }

    public static function needsPassword(array $t, array $user): bool
    {
        return $t['pass_hash'] !== '' && $t['owner_id'] !== $user['id'] && !self::isMember($t['id'], $user['id']);
    }

    /** Kód pozvánky je sám osebe náhodný a neuhádnuteľný, heslo je druhá vrstva. */
    public static function enter(array $t, array $user, string $password): void
    {
        Security::throttle("table-pass|{$t['id']}|{$user['id']}", 8, 900);
        if (!password_verify($password, $t['pass_hash'])) {
            throw new GameError('Heslo stola nesedí.');
        }
        self::addMember($t['id'], $user['id']);
    }

    public static function addMember(int $tableId, int $userId): void
    {
        Db::run('INSERT IGNORE INTO poker_game_members (table_id, user_id, joined_at) VALUES (?,?,?)', [$tableId, $userId, time()]);
    }

    private static function isMember(int $tableId, int $userId): bool
    {
        return (bool)Db::value('SELECT 1 FROM poker_game_members WHERE table_id=? AND user_id=?', [$tableId, $userId]);
    }

    public static function lobby(array $user): array
    {
        self::sweep();
        $rows = Db::all(
            'SELECT t.id, t.code, t.name, t.is_private, t.max_seats, t.small_blind, t.big_blind, t.min_buyin, t.max_buyin,
                    t.owner_id, u.username AS owner
             FROM poker_game_tables t JOIN poker_game_users u ON u.id=t.owner_id
             WHERE t.is_open=1 AND (t.is_private=0 OR t.owner_id=?
                OR EXISTS (SELECT 1 FROM poker_game_members m WHERE m.table_id=t.id AND m.user_id=?))
             ORDER BY t.active_at DESC LIMIT 60',
            [$user['id'], $user['id']]
        );
        $seats = [];
        if ($rows) {
            $marks = implode(',', array_fill(0, count($rows), '?'));
            foreach (Db::all(
                "SELECT s.table_id, s.seat_no, s.user_id, u.username, u.avatar FROM poker_game_seats s
                 JOIN poker_game_users u ON u.id=s.user_id WHERE s.table_id IN ($marks)", array_column($rows, 'id')) as $s) {
                $seats[$s['table_id']][] = $s;
            }
        }
        return array_map(static fn($t) => [
            'code' => $t['code'], 'name' => $t['name'], 'private' => (bool)$t['is_private'], 'seats' => $t['max_seats'],
            'sb' => $t['small_blind'], 'bb' => $t['big_blind'], 'min' => $t['min_buyin'], 'max' => $t['max_buyin'],
            'owner' => $t['owner'],
            'mine' => in_array($user['id'], array_column($seats[$t['id']] ?? [], 'user_id'), true),
            'players' => array_map(static fn($s) => ['no' => $s['seat_no'], 'name' => $s['username'], 'avatar' => $s['avatar']], $seats[$t['id']] ?? []),
        ], $rows);
    }

    /** Opustené stoly dohrajú a zatvoria sa, žetóny sa vrátia hráčom. */
    private static function sweep(): void
    {
        $now = time();
        $stale = Db::all(
            'SELECT t.id FROM poker_game_tables t WHERE t.is_open=1 AND t.active_at<?
             AND NOT EXISTS (SELECT 1 FROM poker_game_seats s JOIN poker_game_users u ON u.id=s.user_id
                             WHERE s.table_id=t.id AND u.is_bot=0 AND s.last_seen_at>=?) LIMIT 3',
            [$now - self::IDLE_CLOSE, $now - 300]
        );
        foreach ($stale as $t) {
            try {
                Engine::close($t['id']);
            } catch (GameError) {
                // Medzitým ho zatvoril niekto iný.
            }
        }
        $late = Db::all('SELECT id FROM poker_game_tables WHERE is_open=1 AND due_at>0 AND due_at<? LIMIT 3', [($now - 60) * 1000]);
        foreach ($late as $t) {
            try {
                Engine::run($t['id']);
            } catch (GameError) {
            }
        }
    }
}
