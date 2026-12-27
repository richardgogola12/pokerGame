<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Miesta pri stole, chat a hádzanie. Spoločné pre poker aj faraóna.
 * Trieda, ktorá to používa, má vlastnosti $t, $seats, $now, $changed a $pushes.
 */
trait Seating
{
    use Pranks;

    private function saveRow(string $table, array $row, array $before): void
    {
        $diff = [];
        foreach ($row as $k => $v) {
            if (!in_array($k, ['id', 'username', 'is_bot', 'has_push'], true) && (!array_key_exists($k, $before) || $before[$k] !== $v)) {
                $diff[$k] = $v;
            }
        }
        if ($diff) {
            Db::update($table, (int)$row['id'], $diff);
        }
    }

    private function away(array $s): bool
    {
        return !$s['is_bot'] && $s['last_seen_at'] < intdiv($this->now, 1000) - ($s['has_push'] ? Engine::AWAY_PUSH : Engine::AWAY);
    }

    /** Upozorní hráča, ktorý sa práve na stôl nepozerá. */
    private function notify(int $no, string $what, string $body): void
    {
        $s = $this->seats[$no];
        if ($s['has_push'] && $s['visible_at'] < intdiv($this->now, 1000) - Engine::UNSEEN) {
            $this->pushes[] = [$s['user_id'], "$what-{$this->t['id']}", $this->t['name'], $body, 'table.php?t=' . $this->t['code']];
        }
    }

    /** Najmenší počet obsadených miest: 60 %, zaokrúhlené nahor. */
    public static function botTarget(int $seats): int
    {
        return intdiv($seats * 6 + 9, 10);
    }

    private static function seatsTaken(int $userId): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM poker_game_seats WHERE user_id=?', [$userId]);
    }

    public function stopWaiting(int $userId): void
    {
        Db::run('DELETE FROM poker_game_queue WHERE table_id=? AND user_id=?', [$this->t['id'], $userId]);
        $this->changed = true;
    }

    private function humans(array $seatNos): bool
    {
        foreach ($seatNos as $no) {
            if (!$this->seats[$no]['is_bot']) {
                return true;
            }
        }
        return false;
    }

    /** Najbližšie miesto za $from v smere hry spomedzi $nos. */
    private static function after(int $from, array $nos): int
    {
        sort($nos);
        foreach ($nos as $n) {
            if ($n > $from) {
                return $n;
            }
        }
        return $nos[0];
    }

    private function post(int $no, string $kind, string $message): void
    {
        Db::insert('chat', ['table_id' => $this->t['id'], 'user_id' => $this->seats[$no]['user_id'], 'kind' => $kind, 'message' => $message, 'created_at' => intdiv($this->now, 1000)]);
        $this->changed = true;
    }

    private function botSays(int $no, string $event): void
    {
        $line = Bot::line($this->seats[$no]['username'], $event);
        $this->post($no, mb_strlen($line) < 3 ? 'emote' : 'bot', $line);
    }

    /** Hodí vec po inom hráčovi. Zasiahnutý bot sa občas ozve alebo hodí niečo naspäť. */
    public function throwAt(int $userId, int $no, string $item): void
    {
        $from = $this->mySeat($userId);
        if (!isset(Engine::ITEMS[$item])) {
            throw new GameError('Toto sa hodiť nedá.');
        }
        if (Level::of((int)Db::value('SELECT xp FROM poker_game_users WHERE id=?', [$userId])) < Engine::ITEMS[$item][1]) {
            throw new GameError('Toto získate až na úrovni ' . Engine::ITEMS[$item][1] . '.');
        }
        if (!isset($this->seats[$no]) || $no === $from) {
            throw new GameError('Na tomto mieste nie je po kom hádzať.');
        }
        $this->post($from, 'throw', "$item {$this->seats[$no]['username']}");
        $this->soil($no, $item);
        if (!$this->seats[$no]['is_bot']) {
            return;
        }
        $roll = random_int(1, 100);
        $kind = in_array($item, ['🍅', '🥚', '🥧', '🐔', '🐟'], true) ? 'hit' : 'gift';
        if ($roll <= 60) {
            $this->botSays($no, $kind);
        }
        if ($roll > 45) {
            $back = $kind === 'gift' ? $item : ['🍅', '🥚'][random_int(0, 1)];
            $this->post($no, 'throw', "$back {$this->seats[$from]['username']}");
            $this->soil($from, $back);
        }
    }

    public function seatOf(int $userId): ?int
    {
        foreach ($this->seats as $no => $s) {
            if ($s['user_id'] === $userId) {
                return $no;
            }
        }
        return null;
    }

    private function mySeat(int $userId): int
    {
        return $this->seatOf($userId) ?? throw new GameError('Pri tomto stole nesedíte.');
    }

    private function setSitOut(int $no, bool $out): void
    {
        $this->seats[$no]['sit_out'] = $out ? 1 : 0;
        $this->seats[$no]['sit_out_at'] = $out ? intdiv($this->now, 1000) : 0;
        $this->seats[$no]['missed'] = 0;
        $this->changed = true;
    }

    public function seen(int $userId, bool $visible = true): void
    {
        $no = $this->seatOf($userId);
        if ($no !== null) {
            $this->seats[$no]['last_seen_at'] = intdiv($this->now, 1000);
            $this->seats[$no]['visible_at'] = $visible ? intdiv($this->now, 1000) : 0;
        }
    }

    private function requireOwner(array $user): void
    {
        if ($this->t['owner_id'] !== $user['id'] && $user['role'] !== 'admin') {
            throw new GameError('Toto môže iba ten, kto stôl založil.');
        }
    }

    /** @return array<int,array> používatelia podľa id */
    private static function people(array $ids): array
    {
        $out = [];
        $ids = array_values(array_unique($ids));
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::all("SELECT id, username, avatar, is_bot, xp FROM poker_game_users WHERE id IN ($marks)", $ids) as $u) {
                $out[$u['id']] = $u;
            }
        }
        return $out;
    }

    private function chat(int $userId, int $since): array
    {
        $chat = array_reverse(Db::all(
            'SELECT c.id, c.kind, c.message, c.created_at AS at, c.user_id AS uid, u.username AS name FROM poker_game_chat c
             JOIN poker_game_users u ON u.id=c.user_id WHERE c.table_id=? AND c.id>? ORDER BY c.id DESC LIMIT 40',
            [$this->t['id'], $since]
        ));
        foreach ($chat as &$c) {
            $c['mine'] = $c['uid'] === $userId;
            unset($c['uid']);
        }
        return $chat;
    }

    /**
     * Uloží nové nastavenia stola. Bot na rušenom mieste odíde, človek nie.
     * @param int[] $busy miesta, ktoré patria do rozohranej hry
     */
    private function reshape(array $row, array $in, array $busy, bool $dropBots): void
    {
        foreach ($this->seats as $no => $s) {
            if ($no > $row['max_seats'] && $s['is_bot'] && $dropBots && !in_array($no, $busy, true)) {
                $this->removeSeat($no);
            }
        }
        $highest = max([0, ...array_keys($this->seats), ...$busy]);
        if ($row['max_seats'] < $highest) {
            if ($this->seats[$highest]['is_bot'] ?? false) {
                throw new GameError('Na rušenom mieste práve hrá bot. Skúste to po skončení tejto hry.');
            }
            throw new GameError("Na mieste číslo $highest niekto sedí, preto treba aspoň $highest miest.");
        }
        $password = (string)($in['password'] ?? '');
        if (!$row['is_private'] || !empty($in['nopass'])) {
            $row['pass_hash'] = '';
        } elseif ($password !== '') {
            $row['pass_hash'] = Tables::hashPassword($password);
        }
        foreach ($row as $k => $v) {
            $this->t[$k] = $v;
        }
        if ($row['is_private']) {
            // Kto už pri stole sedí, nesmie ostať vonku za novým heslom.
            foreach ($this->seats as $s) {
                Tables::addMember($this->t['id'], $s['user_id']);
            }
        }
        $this->changed = true;
    }
}
