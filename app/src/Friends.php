<?php
declare(strict_types=1);
defined('POKER') or exit;

final class Friends
{
    private const ONLINE = 150;

    private static function pair(int $a, int $b): array
    {
        return [min($a, $b), max($a, $b)];
    }

    public static function areFriends(int $a, int $b): bool
    {
        return (bool)Db::value('SELECT accepted FROM poker_game_friends WHERE user_a=? AND user_b=?', self::pair($a, $b));
    }

    /** @return bool true, ak je priateľstvo rovno potvrdené, lebo žiadosť už prišla z druhej strany */
    public static function add(array $user, string $name): bool
    {
        Security::throttle("friend|{$user['id']}", 30, 3600);
        $o = Db::one('SELECT id, username FROM poker_game_users WHERE username=? AND is_bot=0 AND is_banned=0', [trim($name)]);
        if (!$o) {
            throw new GameError('Hráč s týmto menom neexistuje.');
        }
        if ($o['id'] === $user['id']) {
            throw new GameError('Seba si pridať nemôžete.');
        }
        [$a, $b] = self::pair($user['id'], $o['id']);
        $row = Db::one('SELECT requested_by, accepted FROM poker_game_friends WHERE user_a=? AND user_b=?', [$a, $b]);
        if ($row && ($row['accepted'] || $row['requested_by'] === $user['id'])) {
            throw new GameError($row['accepted'] ? 'Tohto hráča už medzi priateľmi máte.' : 'Žiadosť ste už poslali, čaká sa na potvrdenie.');
        }
        if ($row) {
            self::accept($user, $o['id']);
            return true;
        }
        Db::run('INSERT IGNORE INTO poker_game_friends (user_a, user_b, requested_by, created_at) VALUES (?,?,?,?)', [$a, $b, $user['id'], time()]);
        Push::later($o['id'], 'friend', $user['username'], 'Chce si vás pridať medzi priateľov.', 'friends.php');
        return false;
    }

    public static function accept(array $user, int $otherId): void
    {
        [$a, $b] = self::pair($user['id'], $otherId);
        $st = Db::run('UPDATE poker_game_friends SET accepted=1 WHERE user_a=? AND user_b=? AND accepted=0 AND requested_by=?', [$a, $b, $otherId]);
        if ($st->rowCount() !== 1) {
            throw new GameError('Táto žiadosť už neplatí.');
        }
        Push::later($otherId, 'friend', $user['username'], 'Potvrdené, ste priatelia.', 'friends.php');
    }

    /** Odstráni priateľa, odmietne alebo stiahne žiadosť. */
    public static function remove(int $userId, int $otherId): void
    {
        Db::run('DELETE FROM poker_game_friends WHERE user_a=? AND user_b=?', self::pair($userId, $otherId));
    }

    public static function pending(int $userId): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM poker_game_friends WHERE (user_a=? OR user_b=?) AND accepted=0 AND requested_by<>?', [$userId, $userId, $userId]);
    }

    /** Všetky priateľstvá aj žiadosti, prihlásení priatelia prví. */
    public static function all(int $userId): array
    {
        $rows = Db::all(
            'SELECT u.id, u.username AS name, u.avatar, u.last_seen_at, f.accepted, f.requested_by
             FROM poker_game_friends f JOIN poker_game_users u ON u.id = IF(f.user_a=?, f.user_b, f.user_a)
             WHERE (f.user_a=? OR f.user_b=?) AND u.is_banned=0 ORDER BY u.last_seen_at DESC, u.username',
            [$userId, $userId, $userId]
        );
        $playing = Db::run(
            'SELECT DISTINCT s.user_id FROM poker_game_seats s JOIN poker_game_tables t ON t.id=s.table_id
             WHERE t.is_open=1 AND s.last_seen_at>?', [time() - self::ONLINE])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as &$r) {
            $r['online'] = $r['last_seen_at'] > time() - self::ONLINE;
            $r['playing'] = in_array($r['id'], $playing, true);
        }
        return $rows;
    }

    /** Vzájomné skóre: [id => [spoločné hry, moje výhry, jeho výhry, moje turnaje, jeho turnaje]] */
    public static function scores(int $userId): array
    {
        $out = [];
        foreach (Db::all(
            'SELECT b.user_id AS id, COUNT(*) AS n, SUM(a.won>a.committed) AS mine, SUM(b.won>b.committed) AS theirs
             FROM poker_game_hand_players a JOIN poker_game_hand_players b ON b.hand_id=a.hand_id AND b.user_id<>a.user_id
             JOIN poker_game_friends f ON f.user_a=LEAST(a.user_id,b.user_id) AND f.user_b=GREATEST(a.user_id,b.user_id) AND f.accepted=1
             WHERE a.user_id=? GROUP BY b.user_id', [$userId]) as $r) {
            $out[$r['id']] = [(int)$r['n'], (int)$r['mine'], (int)$r['theirs'], 0, 0];
        }
        foreach (Db::all(
            'SELECT b.user_id AS id, SUM(a.place<b.place) AS mine, SUM(b.place<a.place) AS theirs
             FROM poker_game_results a JOIN poker_game_results b ON b.table_id=a.table_id AND b.round_no=a.round_no AND b.user_id<>a.user_id
             WHERE a.user_id=? GROUP BY b.user_id', [$userId]) as $r) {
            if (isset($out[$r['id']])) {
                $out[$r['id']][3] = (int)$r['mine'];
                $out[$r['id']][4] = (int)$r['theirs'];
            }
        }
        return $out;
    }

    /** Pozve priateľa k stolu. Pozvaný sa dostane aj k stolu s heslom, lebo pozývajúci prístup má. */
    public static function invite(array $user, array $table, string $name): void
    {
        $o = Db::one('SELECT id FROM poker_game_users WHERE username=? AND is_bot=0', [$name]);
        if (!$o || !self::areFriends($user['id'], $o['id'])) {
            throw new GameError('Pozvať môžete iba potvrdených priateľov.');
        }
        if (Db::value('SELECT 1 FROM poker_game_seats WHERE table_id=? AND user_id=?', [$table['id'], $o['id']])) {
            throw new GameError('Tento hráč už pri stole sedí.');
        }
        Security::throttle("invite|{$user['id']}|{$o['id']}", 2, 60, 'Pozvánku ste práve poslali. Dajte mu chvíľu.');
        Db::run('INSERT INTO poker_game_invites (table_id, from_id, to_id, created_at) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE from_id=VALUES(from_id), created_at=VALUES(created_at)', [$table['id'], $user['id'], $o['id'], time()]);
        if ($table['is_private']) {
            Tables::addMember($table['id'], $o['id']);
        }
        Push::later($o['id'], 'invite-' . $table['id'], $user['username'] . ' vás pozýva', 'Poďte si zahrať k stolu ' . $table['name'] . '.', 'table.php?t=' . $table['code']);
    }

    public static function invitesFor(int $userId): array
    {
        $rows = Db::all(
            'SELECT i.id, t.code, t.name, t.kind, u.username AS sender, u.avatar FROM poker_game_invites i
             JOIN poker_game_tables t ON t.id=i.table_id JOIN poker_game_users u ON u.id=i.from_id
             WHERE i.to_id=? AND i.created_at>? AND t.is_open=1 AND t.finished_at=0
             AND NOT EXISTS (SELECT 1 FROM poker_game_seats s WHERE s.table_id=t.id AND s.user_id=i.to_id)
             ORDER BY i.id DESC LIMIT 5', [$userId, time() - 7200]
        );
        return array_map(static fn($i) => $i + ['what' => Tables::WHAT[Tables::gameOf($i['kind'])]], $rows);
    }
}
