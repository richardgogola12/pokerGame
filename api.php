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
        reply(['tables' => Tables::lobby($user), 'chips' => $user['chips']]);
    }
    if ($do !== 'state') {
        reply(['error' => 'Neznáma požiadavka.'], 404);
    }
    $t = $openTable(query('t'));
    $seat = Db::one('SELECT id, last_seen_at FROM poker_game_seats WHERE table_id=? AND user_id=?', [$t['id'], $uid]);
    $idle = $seat ? time() - $seat['last_seen_at'] : 0;
    if ($idle > 25 || ($t['due_at'] > 0 && $t['due_at'] <= microtime(true) * 1000)) {
        Engine::run($t['id'], static fn(Engine $e) => $e->seen($uid));
        if ($idle > 25) {
            Db::run('UPDATE poker_game_tables SET version=version+1 WHERE id=?', [$t['id']]);
        }
        $t = $openTable($t['code']);
    } elseif ($idle > 8) {
        Db::run('UPDATE poker_game_seats SET last_seen_at=? WHERE id=?', [time(), $seat['id']]);
    }
    if (query('v') === (string)$t['version']) {
        reply(['same' => true]);
    }
    reply(Engine::view($t['id'], $user, max(0, (int)query('chat'))));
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
Security::throttle("api|$uid", 60, 20, 'Príliš veľa ťahov naraz. Chvíľu počkajte.');

if ($do === 'create') {
    reply(['code' => Tables::create($user, $in)]);
}
if ($do === 'bonus') {
    reply(['bonus' => Wallet::bonus($uid), 'chips' => (int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$uid])]);
}

$t = $openTable((string)($in['t'] ?? ''));
$amount = max(0, (int)($in['amount'] ?? 0));
$result = null;

if ($do === 'chat') {
    Security::throttle("chat|$uid", 6, 10, 'Píšete príliš rýchlo.');
    $kind = ($in['kind'] ?? '') === 'emote' ? 'emote' : 'text';
    $msg = trim((string)preg_replace('/[\p{C}\s]+/u', ' ', (string)($in['message'] ?? '')));
    if ($msg === '' || mb_strlen($msg) > 160
        || ($kind === 'emote' && !in_array($msg, ['👍', '👏', '😂', '😮', '😎', '😡', '🍀', '🤔'], true))) {
        throw new GameError('Správa musí mať 1 až 160 znakov.');
    }
    Db::insert('chat', ['table_id' => $t['id'], 'user_id' => $uid, 'kind' => $kind, 'message' => $msg, 'created_at' => time()]);
    Db::run('UPDATE poker_game_tables SET version=version+1 WHERE id=?', [$t['id']]);
} else {
    $command = match ($do) {
        'act'    => static fn(Engine $e) => $e->act($uid, (string)($in['action'] ?? ''), $amount, (int)($in['hand'] ?? 0), (int)($in['seq'] ?? 0)),
        'sit'    => static fn(Engine $e) => $e->sit($uid, (int)($in['seat'] ?? 0), $amount),
        'topup'  => static fn(Engine $e) => $e->topUp($uid, $amount),
        'sitout' => static fn(Engine $e) => $e->sitOut($uid, !empty($in['out'])),
        'show'   => static fn(Engine $e) => $e->show($uid),
        'leave'  => static fn(Engine $e) => $e->leave($uid),
        'bot'    => static fn(Engine $e) => $e->addBot($user),
        'kick'   => static fn(Engine $e) => $e->kick($user, (int)($in['seat'] ?? 0)),
        default  => throw new GameError('Neznáma požiadavka.'),
    };
    $result = Engine::run($t['id'], static function (Engine $e) use ($command, $uid) {
        $r = $command($e);
        $e->seen($uid);
        return $r;
    });
}
$state = Engine::view($t['id'], $user, max(0, (int)($in['chat'] ?? 0)));
if ($do === 'leave') {
    $state['left'] = $result;
}
reply($state);
