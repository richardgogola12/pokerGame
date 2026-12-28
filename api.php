<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

Security::start();
header('Content-Type: application/json; charset=utf-8');

function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof GameError) {
        reply(['error' => $e->getMessage()], 400);
    }
    error_log('[poker api] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    reply(['error' => 'Server má problém. Skúste to o chvíľu znova.'], 500);
});

$user = Auth::user();
if (!$user) {
    reply(['error' => 'Prihláste sa znova.', 'login' => true], 401);
}
$uid = $user['id'];
$do = query('do');

$openTable = static function (string $code) use ($user): array {
    $t = Tables::byCode($code);
    if (Tables::needsPassword($t, $user)) {
        reply(['error' => 'Tento stôl je chránený heslom.', 'locked' => true], 403);
    }
    return $t;
};

// ---------------------------------------------------------------- čítanie
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($do === 'lobby') {
        reply(['tables' => Tables::lobby($user, isset(Tables::GAMES[query('hra')]) ? query('hra') : 'poker'), 'chips' => $user['chips'], 'invites' => Friends::invitesFor($uid), 'jackpot' => Jackpot::info()]);
    }
    if ($do === 'friends') {
        reply(['friends' => array_values(array_map(
            static fn($f) => ['name' => $f['name'], 'avatar' => $f['avatar'], 'online' => $f['online'], 'playing' => $f['playing']],
            array_filter(Friends::all($uid), static fn($f) => $f['accepted'])
        ))]);
    }
    if ($do === 'pushkey') {
        reply(['key' => Push::publicKey()]);
    }
    if ($do !== 'state') {
        reply(['error' => 'Neznáma požiadavka.'], 404);
    }
    $visible = query('h') !== '1';
    // S parametrom w prehliadač počká na odpoveď, kým sa pri stole niečo nezmení. Po každom zobudení sa stav overí znova.
    $wait = $visible && query('w') === '1';
    for ($until = microtime(true) + Live::HOLD, $waited = null; ; ) {
        $code = query('t');
        $t = $openTable($code);
        $mark = Live::mark($t['id']);
        $t = $openTable($code);
        $seat = Db::one('SELECT id, last_seen_at, visible_at FROM poker_game_seats WHERE table_id=? AND user_id=?', [$t['id'], $uid]);
        if (!$seat) {
            Db::run('UPDATE poker_game_queue SET seen_at=? WHERE table_id=? AND user_id=?', [time(), $t['id'], $uid]);
        }
        $idle = $seat ? time() - $seat['last_seen_at'] : 0;
        if ($idle > 25 || ($t['due_at'] > 0 && $t['due_at'] <= microtime(true) * 1000)) {
            $before = $t['version'];
            Tables::engine($t)::run($t['id'], static fn(object $e) => $e->seen($uid, $visible));
            if ($idle > 25) {
                Db::run('UPDATE poker_game_tables SET version=version+1 WHERE id=?', [$t['id']]);
            }
            // Značka vždy pred čítaním stola, inak by sa medzitým mohla stratiť zmena od iného hráča.
            if ((int)Db::value('SELECT version FROM poker_game_tables WHERE id=?', [$t['id']]) !== $before) {
                $mark = Live::changed($t['id']);
            }
            $t = $openTable($code);
        } elseif ($seat && ($idle > 8 || ($visible ? $seat['visible_at'] < time() - 5 : $seat['visible_at'] > 0))) {
            Db::run('UPDATE poker_game_seats SET last_seen_at=?, visible_at=? WHERE id=?', [time(), $visible ? time() : 0, $seat['id']]);
        }
        // Pri kreslení prehliadač posiela, po ktorý kúsok kresbu má.
        $since = max(0, (int)query('ink'));
        $ink = $t['kind'] === 'kreslenie' && query('ink') !== '' ? ['ink' => Kreslenie::sheet($t['id'], (int)query('hand'), $since)] : [];
        if (query('v') !== (string)$t['version']) {
            reply(Tables::engine($t)::view($t['id'], $user, max(0, (int)query('chat'))) + $ink + ['waited' => $waited]);
        }
        if (!$wait || ($ink && $ink['ink']['last'] > $since)) {
            reply(['same' => true, 'waited' => $waited] + $ink);
        }
        $from = microtime(true);
        // Termín, ktorý už uplynul a hra ho neposunula, by čakanie hneď končil dookola.
        $due = $t['due_at'] > $from * 1000 ? (int)$t['due_at'] : 0;
        $wait = Live::wait($t['id'], $mark, $due, $until);
        if ($wait) {
            $waited += (int)round((microtime(true) - $from) * 1000);
            $wait = microtime(true) < $until;
        }
    }
}

// ---------------------------------------------------------------- zmeny
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(['error' => 'Nepovolená metóda.'], 405);
}
Security::checkCsrf((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 8192), true);
if (!is_array($in)) {
    reply(['error' => 'Neplatná požiadavka.'], 400);
}
foreach ($in as $v) {
    if (!is_scalar($v)) {
        reply(['error' => 'Neplatná požiadavka.'], 400);
    }
}
if ($do === 'ink') {
    Security::throttle("ink|$uid", 100, 20, 'Kreslíte príliš rýchlo.');
    $t = $openTable((string)($in['t'] ?? ''));
    if ($t['kind'] !== 'kreslenie') {
        throw new GameError('Pri tomto stole sa nekreslí.');
    }
    Kreslenie::ink($t['id'], $uid, (int)($in['hand'] ?? 0), (string)($in['data'] ?? ''));
    Live::changed($t['id']);
    reply(['ok' => true]);
}
Security::throttle("api|$uid", 60, 20, 'Príliš veľa ťahov naraz. Chvíľu počkajte.');

if ($do === 'create') {
    reply(['code' => Tables::create($user, $in)]);
}
if ($do === 'bonus') {
    reply(['bonus' => Wallet::bonus($uid), 'chips' => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$uid])]);
}

if ($do === 'casino') {
    Looks::save($user, ['casino' => (string)($in['casino'] ?? '')]);
    reply(['ok' => true]);
}
if ($do === 'push') {
    Push::subscribe($uid, (string)($in['endpoint'] ?? ''), (string)($in['p256dh'] ?? ''), (string)($in['auth'] ?? ''));
    if (!empty($in['test'])) {
        Push::later($uid, 'test', 'Upozornenia fungujú', 'Takto vám hra dá vedieť, že ste na ťahu.', 'lobby.php');
    }
    reply(['ok' => true]);
}
if ($do === 'unpush') {
    Push::unsubscribe($uid, (string)($in['endpoint'] ?? ''));
    reply(['ok' => true]);
}
if ($do === 'hideinvite') {
    Db::run('DELETE FROM poker_game_invites WHERE id=? AND to_id=?', [(int)($in['id'] ?? 0), $uid]);
    reply(['ok' => true]);
}

$t = $openTable((string)($in['t'] ?? ''));
$game = Tables::engine($t);
$amount = max(0, (int)($in['amount'] ?? 0));
$result = null;

if ($do === 'invite') {
    Friends::invite($user, $t, (string)($in['name'] ?? ''));
    reply(['ok' => true]);
}
if ($do === 'close') {
    if ($t['owner_id'] !== $uid && $user['role'] !== 'admin') {
        throw new GameError('Stôl môže zatvoriť iba ten, kto ho založil.');
    }
    $game::close($t['id']);
    Live::changed($t['id']);
    reply(['closed' => true]);
}

if ($do === 'chat') {
    Security::throttle("chat|$uid", 6, 10, 'Píšete príliš rýchlo.');
    $kind = ($in['kind'] ?? '') === 'emote' ? 'emote' : 'text';
    $msg = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['message'] ?? '')));
    if ($msg === '' || mb_strlen($msg) > 160
        || ($kind === 'emote' && !in_array($msg, ['👍', '👏', '😂', '😮', '😎', '😡', '🍀', '🤔'], true))) {
        throw new GameError('Správa musí mať 1 až 160 znakov.');
    }
    if ($t['kind'] === 'kreslenie') {
        Kreslenie::hush($t['id'], $msg);
    } elseif ($t['kind'] === 'mafia' && $kind === 'text') {
        Mafia::hush($t['id'], $uid);
    }
    Db::insert('chat', ['table_id' => $t['id'], 'user_id' => $uid, 'kind' => $kind, 'message' => $msg, 'created_at' => time()]);
    Db::run('UPDATE poker_game_tables SET version=version+1 WHERE id=?', [$t['id']]);
} else {
    if ($do === 'throw') {
        Security::throttle("throw|$uid", 5, 10, 'Došli vám veci na hádzanie. Chvíľu počkajte.');
    }
    $prank = match ($do) {
        'punish' => static fn(object $e) => $e->punish($uid, (int)($in['seat'] ?? 0), (string)($in['wear'] ?? '')),
        'wipe'   => static fn(object $e) => $e->wipe($uid),
        'water'  => static fn(object $e) => $e->water($uid),
        'hen'    => static fn(object $e) => $e->hen($uid, (int)($in['hen'] ?? 0)),
        default  => null,
    };
    $command = $game !== Engine::class ? match ($do) {
        'act'    => static fn(object $e) => $e instanceof Faraon
            ? $e->act($uid, (string)($in['cards'] ?? ''), (string)($in['suit'] ?? ''), (int)($in['hand'] ?? 0), (int)($in['seq'] ?? 0))
            : ($e instanceof Sedma ? $e->act($uid, (string)($in['card'] ?? ''), (int)($in['hand'] ?? 0), (int)($in['seq'] ?? 0)) : $e->act($uid, $in)),
        'sit'    => static fn(object $e) => $e->sit($uid, (int)($in['seat'] ?? 0)),
        'unwait' => static fn(object $e) => $e->stopWaiting($uid),
        'sitout' => static fn(object $e) => $e->sitOut($uid, !empty($in['out'])),
        'throw'  => static fn(object $e) => $e->throwAt($uid, (int)($in['seat'] ?? 0), (string)($in['item'] ?? '')),
        'leave'  => static fn(object $e) => $e->leave($uid),
        'config' => static fn(object $e) => $e->configure($user, $in),
        'bot'    => static fn(object $e) => $e->addBot($user),
        'kick'   => static fn(object $e) => $e->kick($user, (int)($in['seat'] ?? 0)),
        'punish', 'wipe', 'water', 'hen' => $prank,
        default  => throw new GameError('Neznáma požiadavka.'),
    } : match ($do) {
        'act'    => static fn(Engine $e) => $e->act($uid, (string)($in['action'] ?? ''), $amount, (int)($in['hand'] ?? 0), (int)($in['seq'] ?? 0)),
        'sit'    => static fn(Engine $e) => $e->sit($uid, (int)($in['seat'] ?? 0), $amount),
        'unwait' => static fn(Engine $e) => $e->stopWaiting($uid),
        'topup'  => static fn(Engine $e) => $e->topUp($uid, $amount),
        'sitout' => static fn(Engine $e) => $e->sitOut($uid, !empty($in['out'])),
        'throw'  => static fn(Engine $e) => $e->throwAt($uid, (int)($in['seat'] ?? 0), (string)($in['item'] ?? '')),
        'show'   => static fn(Engine $e) => $e->show($uid),
        'leave'  => static fn(Engine $e) => $e->leave($uid),
        'start'  => static fn(Engine $e) => $e->start($user),
        'again'  => static fn(Engine $e) => $e->again($user),
        'config' => static fn(Engine $e) => $e->configure($user, $in),
        'bot'    => static fn(Engine $e) => $e->addBot($user),
        'kick'   => static fn(Engine $e) => $e->kick($user, (int)($in['seat'] ?? 0)),
        'punish', 'wipe', 'water', 'hen' => $prank,
        default  => throw new GameError('Neznáma požiadavka.'),
    };
    $result = $game::run($t['id'], static function (object $e) use ($command, $uid) {
        $r = $command($e);
        $e->seen($uid);
        return $r;
    });
}
Live::changed($t['id']);
$state = $game::view($t['id'], $user, max(0, (int)($in['chat'] ?? 0)));
if ($do === 'leave') {
    $state['left'] = $result;
}
reply($state);
