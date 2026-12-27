<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Priebeh krížovej sedmy pri jednom stole. Hrajú vždy štyria, oproti sebe sediaci sú dvojica: miesta 1 a 3 proti 2 a 4.
 * Jeden riadok poker_game_sedma je celá hra. Má viac rozdaní a vyhrá ju dvojica, ktorá prvá nazbiera dohodnutý počet bodov hry.
 *
 * Karty a miesto patria dvojici, nie človeku: za toho, kto odíde, dohrá bot, a človek môže bota počas hry vystriedať.
 * Celý stav hry vrátane kariet je jeden zašifrovaný JSON v poker_game_sedma.state_enc.
 */
final class Sedma
{
    use CardGame;

    private const KIND = 'sedma';
    public const STAKES = Faraon::STAKES;
    public const GOALS = [1, 3, 5, 10];
    public const SEATS = 4;
    private const REMOVE_AWAY = 120;       // bez štvrtého sa hrať nedá, preto miesto dlho neblokuje
    private const REMOVE_SITOUT = 180;
    private const WAIT_GONE = 90;
    private const MAX_MISSED = 2;
    private const LOG = 24;
    private const SHOW = 1900;             // dohraný štich ostane chvíľu ležať
    private const PAUSE = 6500;            // medzi rozdaniami

    /** Hlášky botov: vyhrané rozdanie alebo hra, tučný štich sedmou, spoluhráč vzal štich. */
    private const LINES = [
        'win' => ['Dobre sme to zohrali!', 'Tak sa hrá do kríža!', 'Ešte jednu?', '😎', '👏'],
        'seven' => ['Sedma berie!', 'Presne na toto bola odložená.', 'Prepáčte, toto je naše.', '😂'],
        'fat' => ['Pekne, to sa oplatilo!', 'Tento bol tučný.', '👍', '👏'],
    ];

    /**
     * Stav hry v $g: players (miesto => používateľ), hands, deck, used (odohraté karty rozdania), trick ([miesto, karta], …),
     * lead (hodnota prvej karty štichu), leader (kto vynášal), best (kto má štich zatiaľ), mode (card = treba položiť kartu,
     * choice = vynášajúci sa rozhoduje, či pokračuje, show = štich je dohraný a ešte leží), turn, seq, n, dealer, log, result,
     * round (číslo rozdania), points a tricks (za rozdanie), score (body hry), goal, gone (kto z hry odišiel).
     */
    private function restored(): void
    {
    }

    // ------------------------------------------------------------------ pohľad hráča

    private function render(array $user, int $chatSince): array
    {
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $over = $r && $r['stage'] === 'done';
        $seats = [];
        foreach ($this->seats as $no => $s) {
            $in = $this->dealt($no);
            $row = $this->seatRow($no, $people[$s['user_id']], $in, $user['id']);
            if ($in) {
                $row += [
                    'count' => count($g['hands'][$no]), 'cards' => $no === $me ? $g['hands'][$no] : null,
                    'won' => $over && ($g['result']['side'] ?? null) === SedmaRules::side($no),
                ];
            }
            $seats[] = $row;
        }
        $hand = $legal = null;
        if ($r) {
            $done = $r['stage'] !== 'play';
            $turn = $g['turn'];
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'round' => $g['round'], 'stage' => $done ? 'done' : 'play', 'over' => $over,
                'pot' => $r['pot'], 'stake' => $r['stake'], 'goal' => $g['goal'], 'score' => $g['score'], 'points' => $g['points'], 'tricks' => $g['tricks'],
                'trick' => $g['trick'], 'lead' => $g['lead'], 'leader' => $g['leader'], 'best' => $g['best'], 'mode' => $g['mode'],
                'deck' => count($g['deck']), 'dealer' => $g['dealer'], 'turn' => $turn, 'seq' => $g['seq'],
                'left' => $turn !== null && !($this->seats[$turn]['is_bot'] ?? true) ? max(0, $r['act_at'] - $this->now) : null,
                'result' => $g['result'], 'events' => $g['log'],
            ];
            if (!$done && $turn !== null && $turn === $me) {
                $legal = ['mode' => $g['mode'], 'cards' => $this->playable($me)];
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal']],
            'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Hádže karty podľa nálady a tučné štichy si často nevšimne.', 'Vie, kedy pridať eso a kedy prebiť, no čo už odišlo, si nepamätá.',
            'Pamätá si odohraté karty, šetrí si sedmy a spoluhráčovi mastí v pravú chvíľu.'][$stars];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 80; $i++) {
            if (!$this->r || $this->r['stage'] !== 'play') {
                if ($this->r && $this->r['act_at'] > $this->now) {
                    return;
                }
                $this->between();
                if ($this->r && $this->r['stage'] === 'pause') {
                    $this->deal();
                } elseif (!$this->start()) {
                    if ($this->r) {
                        $this->storeRound();
                        $this->forget();
                    }
                    return;
                }
                continue;
            }
            if ($this->r['act_at'] > $this->now) {
                return;
            }
            $no = $this->g['turn'];
            if ($no === null) {
                $this->collect();
                continue;
            }
            $s = $this->seats[$no];
            if (!$s['is_bot'] && !$s['sit_out'] && ++$this->seats[$no]['missed'] >= self::MAX_MISSED) {
                $this->setSitOut($no, true);
            }
            $this->auto($no);
        }
    }

    private function between(): void
    {
        $running = $this->r && $this->r['stage'] !== 'done';
        $sec = intdiv($this->now, 1000);
        foreach ($running ? [] : $this->seats as $no => $s) {
            if (!$s['is_bot'] && ($s['last_seen_at'] < $sec - self::REMOVE_AWAY || ($s['sit_out'] && $s['sit_out_at'] < $sec - self::REMOVE_SITOUT))) {
                $this->removeSeat($no);
            }
        }
        $this->seatWaiting();
        if ($running) {
            return;
        }
        $humans = $this->humans(array_keys($this->seats));
        foreach ($this->seats as $no => $s) {
            if (!$humans || ($s['auto_bot'] && !$this->t['auto_bots'])) {
                $this->removeSeat($no);
            }
        }
        if ($this->t['auto_bots'] && $this->humans($this->ready())) {
            while (count($this->seats) < self::SEATS && $this->seatBot(true)) {
                // miesto sa obsadilo
            }
        }
    }

    // ------------------------------------------------------------------ rozdanie

    private function start(): bool
    {
        $stake = (int)$this->t['entry'];
        $nos = $this->payers($stake);
        if (count($nos) < self::SEATS || !$this->humans($nos)) {
            return false;
        }
        if ($this->r) {
            $this->storeRound();
            $this->forget();
        }
        $this->t['hand_no']++;
        $this->r = [
            'table_id' => $this->t['id'], 'round_no' => $this->t['hand_no'], 'stage' => 'play', 'state_enc' => '', 'stake' => $stake,
            'pot' => $stake * self::SEATS, 'winner_side' => null, 'score_a' => 0, 'score_b' => 0, 'act_at' => 0,
            'started_at' => intdiv($this->now, 1000), 'ended_at' => null,
        ];
        $this->r = ['id' => Db::insert('sedma', $this->r)] + $this->r;
        $this->g = ['players' => [], 'score' => [0, 0], 'goal' => $this->t['goal'], 'gone' => [], 'round' => 0];
        foreach ($nos as $no) {
            $this->enter($no);
        }
        $this->deal();
        return true;
    }

    /** Zapíše hráča na miesto v hre a vyberie od neho vklad. Vklad bota nie je od nikoho. */
    private function enter(int $no): void
    {
        $uid = $this->seats[$no]['user_id'];
        Db::insert('sedma_players', ['round_id' => $this->r['id'], 'user_id' => $uid, 'seat_no' => $no]);
        if ($this->r['stake'] && !$this->seats[$no]['is_bot']) {
            Wallet::take($uid, (int)$this->r['stake'], 'sedma', $this->t['id']);
        }
        $this->g['players'][$no] = $uid;
        ksort($this->g['players']);
    }

    private function deal(): void
    {
        $nos = array_keys($this->g['players']);
        $dealer = $this->t['dealer_seat'] = self::after($this->t['dealer_seat'], $nos);
        $deck = FaraonRules::deck();
        $hands = [];
        foreach ($nos as $no) {
            $hands[$no] = array_splice($deck, 0, SedmaRules::HAND);
        }
        $this->g = [
            'hands' => $hands, 'deck' => $deck, 'used' => [], 'points' => [0, 0], 'tricks' => [0, 0], 'n' => 0, 'seq' => 0,
            'dealer' => $dealer, 'log' => [], 'result' => null, 'round' => $this->g['round'] + 1,
        ] + $this->g;
        $this->r['stage'] = 'play';
        $this->prankDeal();
        $this->lead(self::after($dealer, $nos), 1900);
    }

    /** Začne nový štich. */
    private function lead(int $no, int $delay): void
    {
        $this->g['trick'] = [];
        $this->g['lead'] = null;
        $this->g['leader'] = $this->g['best'] = $no;
        $this->giveTurn($no, 'card', $delay);
    }

    // ------------------------------------------------------------------ ťahy

    private function giveTurn(int $no, string $mode, int $delay = 0): void
    {
        $this->g['turn'] = $no;
        $this->g['mode'] = $mode;
        $this->g['seq']++;
        $s = $this->seats[$no];
        if ($s['is_bot']) {
            $wait = random_int(900, 1700);
        } elseif ($s['sit_out']) {
            $wait = 1500;
        } else {
            $wait = $this->t['turn_time'] * 1000;
            $this->notify($no, 'turn', 'Ste na ťahu, hrá sa krížová sedma.');
        }
        $this->r['act_at'] = $this->now + $delay + $wait;
        $this->changed = true;
    }

    /** @return string[] karty, ktoré môže hráč na ťahu položiť */
    private function playable(int $no): array
    {
        $hand = $this->g['hands'][$no];
        return $this->g['mode'] === 'choice' ? SedmaRules::beaters($hand, $this->g['lead']) : $hand;
    }

    private function put(int $no, string $card): void
    {
        $g = &$this->g;
        if (!in_array($card, $this->playable($no), true)) {
            throw new GameError($g['mode'] === 'choice' ? 'Pokračovať sa dá iba rovnakou hodnotou alebo sedmou.' : 'Túto kartu v ruke nemáte.');
        }
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], [$card]));
        $g['lead'] ??= $card[0];
        $g['trick'][] = [$no, $card];
        $this->log($no, 'play', ['card' => $card]);
        if (SedmaRules::beats($card, $g['lead'])) {
            $steals = SedmaRules::side($g['best']) !== SedmaRules::side($no);
            $g['best'] = $no;
            if ($steals && $card[0] === '7' && SedmaRules::points(array_column($g['trick'], 1)) >= 20) {
                $this->say($no, 'seven', 40);
            }
        }
        if (count($g['trick']) % self::SEATS) {
            $this->giveTurn(self::after($no, array_keys($g['players'])), 'card');
        } elseif (SedmaRules::beaters($g['hands'][$g['leader']], $g['lead'])) {
            $this->giveTurn($g['leader'], 'choice', 500);
        } else {
            $g['turn'] = null;
            $g['mode'] = 'show';
            $g['seq']++;
            $this->r['act_at'] = $this->now + self::SHOW;
        }
    }

    /** Štich berie posledný, kto prebil. Potom si všetci doberú do štyroch, víťaz prvý. */
    private function collect(): void
    {
        $g = &$this->g;
        $no = $g['best'];
        $side = SedmaRules::side($no);
        $cards = array_column($g['trick'], 1);
        $points = SedmaRules::points($cards);
        array_push($g['used'], ...$cards);
        $g['tricks'][$side]++;
        while ($g['deck'] && count($g['hands'][$no]) < SedmaRules::HAND) {
            for ($i = 0, $to = $no; $i < self::SEATS; $i++, $to = self::after($to, array_keys($g['players']))) {
                $g['hands'][$to][] = array_pop($g['deck']);
            }
        }
        $last = !$g['hands'][$no];
        $points += $last ? SedmaRules::LAST : 0;
        $g['points'][$side] += $points;
        $this->log($no, 'take', ['points' => $points, 'last' => $last]);
        if ($last) {
            $this->endDeal();
            return;
        }
        $this->lead($no, 900);
        if ($points >= 20) {
            $this->say(self::after(self::after($no, array_keys($g['players'])), array_keys($g['players'])), 'fat', 35);
        }
    }

    private function endDeal(): void
    {
        $g = &$this->g;
        $side = $g['points'][0] > $g['points'][1] ? 0 : 1;
        $worth = SedmaRules::worth($g['points'][1 - $side], $g['tricks'][1 - $side]);
        $g['score'][$side] += $worth;
        [$this->r['score_a'], $this->r['score_b']] = $g['score'];
        $g['trick'] = [];
        $g['turn'] = null;
        foreach ($g['players'] as $no => $uid) {
            if (!$this->seats[$no]['is_bot']) {
                Level::grant($uid, Level::HAND + (SedmaRules::side($no) === $side ? Level::WIN : 0), $this->t['id']);
            }
        }
        $result = ['side' => $side, 'worth' => $worth, 'points' => $g['points'], 'round' => true];
        $over = $g['score'][$side] >= $g['goal'];
        [$won, $lost] = [[$side + 1, $side + 3], [2 - $side, 4 - $side]];
        // Trest dostane až dvojica, ktorá prehrá celú hru, každému ho vyberá súper po ľavici.
        $this->prankResult($won, $lost, $over ? array_combine($lost, array_map(static fn($no) => $no % self::SEATS + 1, $lost)) : []);
        if ($over) {
            $this->finish($side, $result);
            return;
        }
        $g['result'] = $result;
        $this->r['stage'] = 'pause';
        $this->r['act_at'] = $this->now + self::PAUSE;
        $this->changed = true;
        $this->say($side + 1, 'win', 30);
    }

    private function finish(int $side, array $result): void
    {
        $stake = (int)$this->r['stake'];
        $share = intdiv((int)$this->r['pot'], 2);
        foreach ($this->g['players'] as $no => $uid) {
            $won = SedmaRules::side($no) === $side;
            if ($won) {
                Db::run('UPDATE poker_game_sedma_players SET won=? WHERE round_id=? AND user_id=?', [$share, $this->r['id'], $uid]);
            }
            if ($this->seats[$no]['is_bot']) {
                continue;
            }
            if ($won && $share) {
                Wallet::add($uid, $share, 'sedma_win', $this->t['id']);
            }
            Db::run('UPDATE poker_game_users SET sedma_played=sedma_played+1, sedma_won=sedma_won+?, sedma_net=sedma_net+? WHERE id=?', [$won ? 1 : 0, ($won ? $share : 0) - $stake, $uid]);
        }
        $this->r['winner_side'] = $side;
        $this->end(['round' => false, 'amount' => $share] + $result, 9000);
        $this->say($side + 1, 'win', 45);
    }

    /** Vráti vklady ľuďom, ktorí ešte hrajú, a hru ukončí bez víťaza. */
    private function cancel(): void
    {
        foreach ($this->g['players'] as $no => $uid) {
            if ($this->r['stake'] && !$this->seats[$no]['is_bot']) {
                Wallet::add($uid, (int)$this->r['stake'], 'sedma_back', $this->t['id']);
            }
        }
        $this->g['trick'] = [];
        $this->end(['cancelled' => true], 500);
    }

    /** Zahrá za bota aj za človeka, ktorý má pauzu alebo nestihol ťah. */
    private function auto(int $no): void
    {
        $g = $this->g;
        $side = SedmaRules::side($no);
        $played = count($g['trick']) % self::SEATS;
        $foes = 0;
        for ($i = $played + 1, $k = $no; $i < self::SEATS; $i++) {
            $k = self::after($k, array_keys($g['players']));
            $foes += SedmaRules::side($k) !== $side ? 1 : 0;
        }
        // Súper, ktorý vynášal, môže v štichu ešte pokračovať.
        $foes += SedmaRules::side($g['leader']) !== $side && count($g['hands'][$no]) > 1 ? 1 : 0;
        $card = SedmaRules::choose($g['hands'][$no], [
            'trick' => array_column($g['trick'], 1), 'lead' => $g['lead'], 'ours' => $g['lead'] !== null && SedmaRules::side($g['best']) === $side,
            'foes' => $foes, 'mates' => $played < 2, 'used' => $g['used'], 'deck' => count($g['deck']), 'choice' => $g['mode'] === 'choice',
        ], $this->seats[$no]['is_bot'] ? Bot::style($this->seats[$no]['username'])['stars'] : 2);
        $card === null ? $this->collect() : $this->put($no, $card);
    }

    // ------------------------------------------------------------------ príkazy hráčov

    /** @param string $card karta, prázdne = vynášajúci nechá štich tak */
    public function act(int $userId, string $card, int $roundId, int $seq): void
    {
        $no = $this->mySeat($userId);
        if (!$this->r || $this->r['stage'] !== 'play' || $this->handId() !== $roundId || $this->g['turn'] !== $no || $this->g['seq'] !== $seq) {
            throw new GameError('Tento ťah už neplatí, hra medzitým pokročila.');
        }
        if ($card === '' && $this->g['mode'] !== 'choice') {
            throw new GameError('Musíte položiť kartu.');
        }
        $card === '' ? $this->collect() : $this->put($no, $card);
        $this->seats[$no]['missed'] = 0;
    }

    public function sit(int $userId, int $no): void
    {
        if ($this->seatOf($userId) !== null) {
            throw new GameError('Pri tomto stole už sedíte.');
        }
        $bot = (bool)($this->seats[$no]['is_bot'] ?? false);
        if ($no < 1 || $no > self::SEATS || (isset($this->seats[$no]) && !$bot)) {
            throw new GameError('Toto miesto je obsadené. Vyberte si iné.');
        }
        if ((int)Db::value('SELECT chips FROM poker_game_users WHERE id=?', [$userId]) < $this->t['entry']) {
            throw new GameError('Na vklad treba ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        if (self::seatsTaken($userId) >= 3) {
            throw new GameError('Naraz môžete sedieť najviac pri troch stoloch.');
        }
        if (!$this->open($no, $userId)) {
            $sec = intdiv($this->now, 1000);
            Db::run('INSERT INTO poker_game_queue (table_id, user_id, amount, created_at, seen_at) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE amount=VALUES(amount), seen_at=VALUES(seen_at)', [$this->t['id'], $userId, $no, $sec, $sec]);
            $this->changed = true;
            return;
        }
        $this->stopWaiting($userId);
        $this->take($no, $userId);
        foreach (array_keys($this->seats) as $k) {
            if ($k !== $no) {
                $this->notify($k, 'join', "{$this->seats[$no]['username']} si k vám prisadol. Čaká na hru.");
            }
        }
    }

    /**
     * Dá sa na miesto sadnúť hneď? V rozohranej hre iba namiesto bota, kým v rozdaní nikto nemá štich,
     * a jeho dvojica nesmie viesť, inak by sa dalo za vklad prisadnúť k istej výhre.
     */
    private function open(int $no, int $userId): bool
    {
        if (!$this->playing($no)) {
            return empty($this->seats[$no]) || $this->seats[$no]['is_bot'];
        }
        $side = SedmaRules::side($no);
        return $this->seats[$no]['is_bot'] && !in_array($userId, $this->g['gone'], true) && $this->g['score'][$side] <= $this->g['score'][1 - $side]
            && ($this->r['stage'] === 'pause' || !array_sum($this->g['tricks']))
            && (int)Db::value('SELECT chips FROM poker_game_users WHERE id=? FOR UPDATE', [$userId]) >= $this->r['stake'];
    }

    /** Posadí človeka na voľné miesto alebo namiesto bota. V rozohranej hre prevezme jeho karty. */
    private function take(int $no, int $userId): void
    {
        $swap = $this->playing($no);
        if (isset($this->seats[$no])) {
            Db::run('DELETE FROM poker_game_seats WHERE id=?', [$this->seats[$no]['id']]);
            unset($this->seats[$no]);
        }
        if ($swap) {
            Db::run('DELETE FROM poker_game_sedma_players WHERE round_id=? AND user_id=?', [$this->r['id'], $this->g['players'][$no]]);
        }
        $this->addSeat($userId, $no);
        if ($swap) {
            $this->enter($no);
            $this->log($no, 'join');
            if ($this->g['turn'] === $no) {
                $this->giveTurn($no, $this->g['mode']);
            }
        }
    }

    private function seatWaiting(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach (Db::all('SELECT * FROM poker_game_queue WHERE table_id=? ORDER BY created_at, user_id', [$this->t['id']]) as $q) {
            $uid = $q['user_id'];
            if ($q['seen_at'] < $sec - self::WAIT_GONE || $this->seatOf($uid) !== null || self::seatsTaken($uid) >= 3) {
                $this->stopWaiting($uid);
                continue;
            }
            // Najprv miesto, ktoré si vybral. Iné iba vtedy, keď ho medzitým obsadil človek.
            $wish = (int)$q['amount'];
            $wished = isset($this->seats[$wish]) && !$this->seats[$wish]['is_bot'] ? range(1, self::SEATS) : [$wish];
            foreach ($wished as $no) {
                if ($this->open($no, $uid)) {
                    $this->stopWaiting($uid);
                    $this->take($no, $uid);
                    break;
                }
            }
        }
    }

    /** Uvoľní miesto. V rozohranej hre naň sadne bot a hrá ďalej s tými istými kartami. */
    private function removeSeat(int $no): void
    {
        $s = $this->seats[$no];
        $playing = $this->playing($no);
        Db::run('DELETE FROM poker_game_seats WHERE id=?', [$s['id']]);
        unset($this->seats[$no]);
        $this->changed = true;
        if (!$playing) {
            return;
        }
        $g = &$this->g;
        unset($g['players'][$no]);
        $g['gone'][] = $s['user_id'];
        Db::run('UPDATE poker_game_sedma_players SET gone=1 WHERE round_id=? AND user_id=?', [$this->r['id'], $s['user_id']]);
        Db::run('UPDATE poker_game_users SET sedma_played=sedma_played+1, sedma_net=sedma_net-? WHERE id=?', [$this->r['stake'], $s['user_id']]);
        $this->log($no, 'leave', ['name' => $s['username']]);
        if (!$this->humans(array_keys($g['players'])) || !$this->seatBot(true, $no)) {
            $this->cancel();
            return;
        }
        $this->enter($no);
        $this->log($no, 'join');
        if ($g['turn'] === $no) {
            $this->giveTurn($no, $g['mode']);
        }
    }

    public function sitOut(int $userId, bool $out): void
    {
        $no = $this->mySeat($userId);
        if (!$out && !$this->playing($no) && $this->chipsOf($no) < $this->t['entry']) {
            throw new GameError('Na vklad treba ' . chips($this->t['entry']) . ' žetónov, toľko na účte nemáte.');
        }
        $before = (bool)$this->seats[$no]['sit_out'];
        $this->setSitOut($no, $out);
        if ($before !== $out && $this->r && $this->r['stage'] === 'play' && $this->g['turn'] === $no) {
            // Pauza ťah hneď ukončí, inak by sa jej zapínaním dal čas na ťah naťahovať.
            $out ? $this->auto($no) : $this->giveTurn($no, $this->g['mode']);
        }
    }

    public function kick(array $user, int $no): void
    {
        $this->requireOwner($user);
        if (!isset($this->seats[$no]) || $this->seats[$no]['user_id'] === $user['id']) {
            throw new GameError('Na tomto mieste nie je koho odobrať.');
        }
        $playing = $this->playing($no);
        if ($this->seats[$no]['is_bot']) {
            if ($playing) {
                throw new GameError('Bot teraz hrá za svoju dvojicu. Odobrať ho môžete po skončení hry.');
            }
            $this->t['auto_bots'] = 0; // inak by namiesto odobratého bota hneď prišiel ďalší
        } elseif ($playing && $this->r['stake'] > 0) {
            // Koho odoberú, ten o vklad neprišiel vlastnou vinou.
            Wallet::add($this->seats[$no]['user_id'], (int)$this->r['stake'], 'sedma_back', $this->t['id']);
            Db::run('UPDATE poker_game_users SET sedma_net=sedma_net+? WHERE id=?', [$this->r['stake'], $this->seats[$no]['user_id']]);
        }
        $this->removeSeat($no);
    }

    /** Vklad aj cieľ platia od ďalšej hry, rozohraná sa nemení. */
    public function configure(array $user, array $in): void
    {
        $this->requireOwner($user);
        $this->reshape(Tables::settings($in, self::KIND), $in, [], false);
    }
}
