<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Blackjack: celý stôl hrá spolu proti krupiérovi. Kolo má stávky (naraz), prípadné poistenie (naraz), ťahy hráčov po poradí
 * a dobratie krupiéra. Krupiér má tri srdcia trpezlivosti: keď je stôl spolu v pluse, o jedno príde, keď v mínuse, jedno sa mu vráti.
 * Bez sŕdc dostane každý hráč pri stole prémiu.
 */
final class Blackjack
{
    use RoomGame;

    private const KIND = 'blackjack';
    public const MIN_SEATS = 1;
    public const MAX_SEATS = 6;
    public const STAKES = [10, 25, 50, 100, 500, 1000];
    public const TIMES = [1, 2, 5, 10, 20];
    public const HEARTS = 3;
    public const BONUS = 5;                // prémia je toľkokrát najnižšia stávka
    private const LOG = 60;
    private const MAX_MISSED = 3;
    private const BET_TIME = 15000;
    private const SAFE_TIME = 9000;

    public ?array $rig = null;             // vopred daný balíček, iba pre testy

    private const LINES = [
        'bj' => ['Blackjack! Platíte tri k dvom, pán krupiér.', 'Dve karty a hotovo. 😎', '😎'],
        'bust' => ['Ešte jednu, povedal som si. Chyba.', 'O chlp!', '😡', '😮'],
        'win' => ['A máme ho!', 'Krupiér dnes platí. 👏', '👏', '😂'],
    ];

    /**
     * Stav v $g: players, skip (kto kolo vynechal), bets (miesto => stávka), hands (miesto => [{c karty, bet, st, dbl, res, pay}]),
     * at (hraná ruka), dealer (karty, druhá je do konca zakrytá), safe (poistenie: null nerozhodol, inak suma), hearts, deck, turn, seq, log, result.
     * st: '' hrá sa, stand, bust, bj.
     */
    private function render(array $user, int $chatSince): array
    {
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $seats = [];
        foreach ($this->seats as $no => $s) {
            $in = $this->dealt($no);
            $row = $this->seatRow($no, $people[$s['user_id']], $in, $user['id']);
            if ($r) {
                $row += ['skip' => in_array($no, $g['skip'], true)];
            }
            if ($in) {
                $row += [
                    'stakes' => $g['bets'][$no], 'safe' => $g['safe'][$no] ?? null, 'net' => $g['result']['net'][$no] ?? null,
                    'hands' => array_map(static fn($h) => $h + ['sum' => BlackjackRules::value($h['c'])], $g['hands'][$no] ?? []),
                ];
            }
            $seats[] = $row;
        }
        $hand = $legal = null;
        if ($r) {
            $done = $r['stage'] === 'done';
            $all = in_array($r['stage'], ['bet', 'safe'], true);
            $turn = $g['turn'];
            $dealer = $g['dealer'];
            if ($dealer && !$done) {
                $dealer = [$dealer[0], null];
            }
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $done ? 'done' : $r['stage'], 'dealer' => $dealer,
                'sum' => $dealer ? BlackjackRules::value(array_filter($dealer)) : null, 'hearts' => $g['hearts'], 'at' => $g['at'], 'turn' => $turn, 'seq' => $g['seq'],
                'left' => $all || ($turn !== null && !($this->seats[$turn]['is_bot'] ?? true)) ? max(0, $r['act_at'] - $this->now) : null,
                'span' => ['bet' => self::BET_TIME, 'safe' => self::SAFE_TIME][$r['stage']] ?? $this->t['turn_time'] * 1000,
                'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($me !== null && !$this->seats[$me]['sit_out']) {
                if ($r['stage'] === 'bet' && !isset($g['bets'][$me]) && !in_array($me, $g['skip'], true)) {
                    $legal = ['bets' => array_values(array_filter(array_map(fn($x) => $x * $this->t['entry'], self::TIMES), static fn($b) => $b <= $user['chips']))];
                } elseif ($r['stage'] === 'safe' && array_key_exists($me, $g['safe']) && $g['safe'][$me] === null) {
                    $legal = ['safe' => intdiv($g['bets'][$me], 2)];
                } elseif ($r['stage'] === 'play' && $turn === $me) {
                    $legal = $this->options($me, $user['chips']);
                }
            }
        }
        return [
            'table' => $this->tableRow($user), 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Ťahá podľa pocitu a občas si potiahne aj na osemnástke.', 'Vie, kedy má krupiér slabú kartu, no zdvojnásobiť si netrúfne.', 'Hrá presne podľa základnej stratégie.'][$stars];
    }

    private static function extra(array $in): array
    {
        return [];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 60; $i++) {
            if ($this->r && $this->r['stage'] !== 'done') {
                if ($this->r['stage'] === 'bet' && $this->allBet()) {
                    $this->r['act_at'] = min($this->r['act_at'], $this->now);
                }
                if ($this->r['act_at'] > $this->now) {
                    return;
                }
                match ($this->r['stage']) {
                    'bet' => $this->closeBets(),
                    'safe' => $this->peek(),
                    default => $this->timeout(),
                };
                continue;
            }
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            $this->between();
            if (!$this->bettors()) {
                $this->dropRound();
                return;
            }
            $hearts = $this->g['hearts'] ?? self::HEARTS;
            $this->openRound('bet', (int)$this->t['entry']);
            $this->g += ['skip' => [], 'bets' => [], 'hands' => [], 'at' => 0, 'dealer' => [], 'safe' => [], 'hearts' => $hearts];
            $this->r['act_at'] = $this->now + self::BET_TIME;
            foreach ($this->seats as $no => $s) {
                if ($s['is_bot']) {
                    $this->bet($no, self::TIMES[random_int(0, 3)] * $this->t['entry']);
                }
            }
        }
    }

    /** @return int[] ľudia, na ktorých stávku sa čaká */
    private function bettors(): array
    {
        return array_values(array_filter($this->payers((int)$this->t['entry']), fn($no) => !$this->seats[$no]['is_bot']));
    }

    private function allBet(): bool
    {
        foreach ($this->seats as $no => $s) {
            if (!$s['is_bot'] && !$s['sit_out'] && !$this->away($s) && !isset($this->g['bets'][$no]) && !in_array($no, $this->g['skip'], true)) {
                return false;
            }
        }
        return true;
    }

    private function closeBets(): void
    {
        $g = &$this->g;
        $humans = array_filter(array_keys($g['bets']), fn($no) => !$this->seats[$no]['is_bot']);
        foreach ($this->bettors() as $no) {
            if (!isset($g['bets'][$no]) && !in_array($no, $g['skip'], true)) {
                $this->mark($no);
            }
        }
        if ($humans) {
            $this->deal();
            return;
        }
        // Nikto z ľudí nestavil, čaká sa ďalej, kým je na koho.
        $g['skip'] = [];
        $this->r['act_at'] = $this->now + self::BET_TIME;
        $this->changed = true;
        if (!$this->bettors()) {
            foreach (array_keys($g['bets']) as $no) {
                $this->giveBack($no, 0);
            }
            $g['players'] = [];
            $this->end([], 0);
        }
    }

    // ------------------------------------------------------------------ priebeh kola

    private function bet(int $no, int $amount): void
    {
        $this->enter($no, $amount);
        $this->g['bets'][$no] = $amount;
        $this->log($no, 'bet', ['amount' => $amount]);
    }

    private function deal(): void
    {
        $g = &$this->g;
        $g['deck'] = $this->rig ?? BlackjackRules::deck();
        $nos = array_keys($g['players']);
        foreach ($nos as $no) {
            $g['hands'][$no] = [['c' => [], 'bet' => $g['bets'][$no], 'st' => '', 'dbl' => false]];
        }
        foreach ([0, 1] as $_) {
            foreach ($nos as $no) {
                $g['hands'][$no][0]['c'][] = array_pop($g['deck']);
            }
            $g['dealer'][] = array_pop($g['deck']);
        }
        $this->prankDeal();
        $this->begin();
    }

    private function begin(): void
    {
        $g = &$this->g;
        $g['seq']++;
        $this->changed = true;
        $wait = 700 + 230 * (count($g['players']) * 2 + 2);
        foreach ($g['hands'] as $no => $h) {
            if (BlackjackRules::natural($h[0]['c'])) {
                $g['hands'][$no][0]['st'] = 'bj';
                $this->log($no, 'bj');
                $this->say($no, 'bj', 60);
            }
        }
        if ($g['dealer'][0][0] === 'A') {
            foreach ($g['players'] as $no => $_) {
                $g['safe'][$no] = $this->seats[$no]['is_bot'] || $this->seats[$no]['sit_out'] || $this->chipsOf($no) < intdiv($g['bets'][$no], 2) ? 0 : null;
            }
            if (in_array(null, $g['safe'], true)) {
                $this->r['stage'] = 'safe';
                $this->r['act_at'] = $this->now + $wait + self::SAFE_TIME;
                return;
            }
        }
        $this->peek($wait);
    }

    /** S esom alebo desiatkou sa krupiér pozrie, či nemá blackjack. Ak áno, kolo sa hneď končí. */
    private function peek(int $wait = 0): void
    {
        if (BlackjackRules::natural($this->g['dealer'])) {
            $this->finish($wait);
            return;
        }
        $this->r['stage'] = 'play';
        $this->next($wait);
    }

    /** Nájde ďalšiu nedohranú ruku, inak je na rade krupiér. */
    private function next(int $delay = 0): void
    {
        $g = &$this->g;
        $g['seq']++;
        $this->changed = true;
        foreach ($g['hands'] as $no => $hands) {
            foreach ($hands as $i => $h) {
                if ($h['st'] === '') {
                    $fresh = $g['turn'] !== $no;
                    $g['turn'] = $no;
                    $g['at'] = $i;
                    $s = $this->seats[$no];
                    $this->r['act_at'] = $this->now + $delay + ($s['is_bot'] ? random_int(800, 1500) : ($s['sit_out'] ? 800 : $this->t['turn_time'] * 1000));
                    if ($fresh && !$s['is_bot'] && !$s['sit_out']) {
                        $this->notify($no, 'turn', 'Ste na ťahu, hrá sa blackjack.');
                    }
                    return;
                }
            }
        }
        $this->finish($delay);
    }

    private function options(int $no, int $chips): array
    {
        $hands = $this->g['hands'][$no];
        $h = $hands[$this->g['at']];
        $two = count($h['c']) === 2;
        $rich = $chips >= $h['bet'];
        return [
            'bet' => $h['bet'], 'double' => $two && $rich, 'split' => $two && $rich && count($hands) === 1 && BlackjackRules::points($h['c'][0]) === BlackjackRules::points($h['c'][1]),
        ];
    }

    private function timeout(): void
    {
        $no = $this->g['turn'];
        $s = $this->seats[$no];
        if (!$s['is_bot']) {
            $this->mark($no);
            $this->move($no, 'stand');
            return;
        }
        $stars = Bot::style($s['username'])['stars'];
        $h = $this->g['hands'][$no][$this->g['at']];
        $o = $this->options($no, PHP_INT_MAX);
        $what = BlackjackRules::advice($h['c'], $this->g['dealer'][0], $stars === 3 && $o['double'], $stars > 1 && $o['split']);
        if ($stars === 1 && random_int(1, 100) <= 35) {
            $sum = BlackjackRules::value($h['c'])[0];
            $what = $sum < random_int(14, 19) ? 'hit' : 'stand';
        }
        $this->move($no, $what);
    }

    private function draw(int $no, int $i): string
    {
        $g = &$this->g;
        $c = $g['hands'][$no][$i]['c'][] = array_pop($g['deck']);
        $sum = BlackjackRules::value($g['hands'][$no][$i]['c'])[0];
        if ($sum > 21) {
            $g['hands'][$no][$i]['st'] = 'bust';
        } elseif ($sum === 21) {
            $g['hands'][$no][$i]['st'] = 'stand';
        }
        return $c;
    }

    private function move(int $no, string $what): void
    {
        $g = &$this->g;
        $i = $g['at'];
        $h = &$g['hands'][$no][$i];
        if ($what === 'stand') {
            $h['st'] = 'stand';
            $this->log($no, 'stand', ['sum' => BlackjackRules::value($h['c'])[0]]);
        } elseif ($what === 'hit') {
            $c = $this->draw($no, $i);
            $this->log($no, 'hit', ['card' => $c, 'sum' => BlackjackRules::value($h['c'])[0]]);
        } elseif ($what === 'double') {
            $this->pay($no, $h['bet']);
            $h['bet'] *= 2;
            $h['dbl'] = true;
            $c = $this->draw($no, $i);
            $h['st'] = $h['st'] ?: 'stand';
            $this->log($no, 'double', ['card' => $c, 'sum' => BlackjackRules::value($h['c'])[0]]);
        } else {
            $this->pay($no, $h['bet']);
            $aces = $h['c'][0][0] === 'A';
            $g['hands'][$no] = array_map(static fn($c) => ['c' => [$c], 'bet' => $h['bet'], 'st' => '', 'dbl' => false], $h['c']);
            unset($h);
            foreach ([0, 1] as $k) {
                $this->draw($no, $k);
                if ($aces) {
                    $g['hands'][$no][$k]['st'] = 'stand';
                }
            }
            $this->log($no, 'split');
        }
        if (($g['hands'][$no][$i]['st'] ?? '') === 'bust') {
            $this->say($no, 'bust', 45);
        }
        $this->next($what === 'stand' ? 0 : 450);
    }

    private function pay(int $no, int $amount): void
    {
        if (!$this->seats[$no]['is_bot']) {
            Wallet::take($this->seats[$no]['user_id'], $amount, self::KIND, $this->t['id']);
        }
    }

    // ------------------------------------------------------------------ koniec kola

    private function finish(int $wait): void
    {
        $g = &$this->g;
        $natural = BlackjackRules::natural($g['dealer']);
        $alive = array_filter(array_merge(...array_values($g['hands'])), static fn($h) => $h['st'] === 'stand' || $h['st'] === '');
        $from = count($g['dealer']);
        while (!$natural && $alive && BlackjackRules::value($g['dealer'])[0] < 17) {
            $g['dealer'][] = array_pop($g['deck']);
        }
        $sum = BlackjackRules::value($g['dealer'])[0];
        $g['turn'] = null;
        $net = [];
        foreach ($g['hands'] as $no => $hands) {
            $paid = $back = 0;
            foreach ($hands as $i => $h) {
                $mine = BlackjackRules::value($h['c'])[0];
                [$res, $pay] = match (true) {
                    $h['st'] === 'bust' => ['lose', 0],
                    $h['st'] === 'bj' => $natural ? ['push', $h['bet']] : ['bj', $h['bet'] * 2 + intdiv($h['bet'], 2)],
                    $natural => ['lose', 0],
                    $sum > 21 || $mine > $sum => ['win', $h['bet'] * 2],
                    $mine === $sum => ['push', $h['bet']],
                    default => ['lose', 0],
                };
                $g['hands'][$no][$i]['res'] = $res;
                $paid += $h['bet'];
                $back += $pay;
            }
            $safe = $g['safe'][$no] ?? 0;
            $paid += $safe;
            $back += $natural ? $safe * 3 : 0;
            $net[$no] = $back - $paid;
            $sums = implode(' a ', array_map(static fn($h) => $h['st'] === 'bj' ? 'blackjack' : (string)BlackjackRules::value($h['c'])[0], $hands));
            $this->settle($no, $paid, $back, $net[$no] > 0, "$sums proti " . ($natural ? 'blackjacku' : (string)$sum), 5 + ($net[$no] > 0 ? 5 : 0));
        }
        $table = array_sum($net);
        $was = $g['hearts'];
        $g['hearts'] = max(0, min(self::HEARTS, $was - ($table <=> 0)));
        $bonus = 0;
        if ($g['hearts'] === 0) {
            $bonus = self::BONUS * $this->t['entry'];
            foreach ($g['players'] as $uid) {
                if (!$this->isBot($uid)) {
                    Wallet::add($uid, $bonus, 'blackjack_bonus', $this->t['id']);
                }
            }
        }
        $this->log(0, 'dealer', ['sum' => $sum, 'bj' => $natural]);
        $this->r['note'] = $natural ? 'Krupiér má blackjack' : ($sum > 21 ? "Krupiér má $sum a prehráva" : "Krupiér má $sum");
        $best = array_search(max($net), $net, true);
        $worst = array_search(min($net), $net, true);
        $win = array_keys(array_filter($net, static fn($n) => $n > 0));
        $bust = array_keys(array_filter($net, static fn($n, $no) => $n < 0 && in_array('bust', array_column($g['hands'][$no], 'st'), true), ARRAY_FILTER_USE_BOTH));
        // Trest dostane ten, kto prišiel aspoň o päť najnižších stávok, vyberá mu ho ten, komu sa darilo najviac.
        $this->prankResult($win, $bust, $win && $net[$worst] <= -5 * $this->t['entry'] ? [$worst => $best] : []);
        if ($win && $table > 0) {
            $this->say($best, 'win', 35);
        }
        $extra = count($g['dealer']) - $from;
        $this->end(['net' => $net, 'table' => $table, 'sum' => $sum, 'bj' => $natural, 'from' => $from, 'was' => $was, 'bonus' => $bonus, 'delay' => $wait], $wait + 5200 + 800 * $extra + ($bonus ? 3500 : 0));
        if ($bonus) {
            $g['hearts'] = self::HEARTS;
        }
    }

    /** Hráč odišiel. Pred rozdaním sa stávka vráti, potom prepadá, iba odobratému sa vráti vždy. */
    private function gone(int $no): void
    {
        $g = &$this->g;
        $paid = array_sum(array_column($g['hands'][$no] ?? [], 'bet')) ?: $g['bets'][$no];
        $paid += $g['safe'][$no] ?? 0;
        if ($this->r['stage'] === 'bet' || $this->kicked) {
            $this->giveBack($no, $paid);
        } else {
            $this->settle($no, $paid, 0, false, 'Odchod počas hry', 0);
        }
        unset($g['players'][$no], $g['hands'][$no], $g['bets'][$no], $g['safe'][$no]);
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        if ($this->r['stage'] === 'bet') {
            return;
        }
        if (!$g['players']) {
            $this->end(['cancelled' => true, 'net' => []], 500);
        } elseif ($g['turn'] === $no) {
            $this->next();
        }
    }

    private function cancel(): void
    {
        $g = $this->g;
        foreach (array_keys($g['players']) as $no) {
            $this->giveBack($no, (array_sum(array_column($g['hands'][$no] ?? [], 'bet')) ?: $g['bets'][$no]) + ($g['safe'][$no] ?? 0));
        }
        $this->end(['cancelled' => true, 'net' => []], 500);
    }

    // ------------------------------------------------------------------ príkazy hráčov

    public function act(int $userId, array $in): void
    {
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $hand = (int)($in['hand'] ?? 0);
        if ($what === 'bet' || $what === 'skip') {
            $this->check($hand, 'bet');
            if (isset($this->g['bets'][$no]) || in_array($no, $this->g['skip'], true)) {
                throw new GameError('V tomto kole ste sa už rozhodli.');
            }
            $amount = (int)($in['amount'] ?? 0);
            if ($what === 'bet' && !in_array($amount, array_map(fn($x) => $x * $this->t['entry'], self::TIMES), true)) {
                throw new GameError('Takú stávku pri tomto stole nemožno dať.');
            }
            if ($what === 'bet') {
                $this->bet($no, $amount);
            } else {
                $this->g['skip'][] = $no;
            }
            if ($this->seats[$no]['sit_out']) {
                $this->setSitOut($no, false);
            }
            $this->changed = true;
        } elseif ($what === 'safe') {
            $this->check($hand, 'safe');
            if (!array_key_exists($no, $this->g['safe']) || $this->g['safe'][$no] !== null) {
                throw new GameError('O poistení ste už rozhodli.');
            }
            $amount = empty($in['amount']) ? 0 : intdiv($this->g['bets'][$no], 2);
            if ($amount) {
                $this->pay($no, $amount);
                $this->log($no, 'safe', ['amount' => $amount]);
            }
            $this->g['safe'][$no] = $amount;
            $this->changed = true;
            if (!in_array(null, $this->g['safe'], true)) {
                $this->peek();
            }
        } else {
            $this->check($hand, 'play', (int)($in['seq'] ?? 0));
            if ($this->g['turn'] !== $no || !in_array($what, ['hit', 'stand', 'double', 'split'], true)) {
                throw new GameError('Tento ťah už neplatí, hra medzitým pokročila.');
            }
            if (in_array($what, ['double', 'split'], true) && !$this->options($no, $this->chipsOf($no))[$what]) {
                throw new GameError('Toto teraz spraviť nemôžete.');
            }
            $this->move($no, $what);
        }
        $this->seats[$no]['missed'] = 0;
    }
}
