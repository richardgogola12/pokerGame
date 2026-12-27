<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Vykladaný žolík: dva balíčky a štyri žolíky, 14 kariet do ruky, prvé vyloženie za 42 bodov s čistou postupkou.
 * Hráč si potiahne kartu, vykladá a prikladá, a odhodením ťah ukončí. Celý ťah sa dá pred odhodením vziať späť.
 * Jeden riadok v poker_game_rounds je celá hra na dohodnutý počet rozdaní, vyhráva najmenej trestných bodov.
 */
final class Zolik
{
    use RoomGame;

    private const KIND = 'zolik';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 4;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [1, 3, 5, 10];
    public const FORM = ['goal' => ['Hrá sa na', [1 => 'jedno rozdanie', 3 => '3 rozdania', 5 => '5 rozdaní', 10 => '10 rozdaní'], 3]];
    public const TIME = 90;
    public const TIMES = [45, 60, 90, 120];
    public const CARDS = 14;
    private const LOG = 60;
    private const MAX_MISSED = 2;
    private const SHOW = 12000;

    private const LINES = [
        'open' => ['Konečne sa to pohlo.', 'Štyridsaťdva a kúsok. 😎', '😎'],
        'win' => ['Dopočítajte si to, ja počkám.', 'Zatvorené!', '👏'],
        'joker' => ['Tohto žolíka si beriem.', 'Ďakujem za žolíka. 😂', '😂'],
    ];

    /**
     * Stav v $g: players, total (počet rozdaní), pts (trestné body), hands, melds [{id, by, t, …}], open (kto už vyložil), draft (kombinácie
     * pred dosiahnutím 42 bodov, vidí ich iba hráč), must (karty, ktoré treba v tomto ťahu použiť), snap (stav na začiatku ťahu), stock, pile,
     * first (kto rozdanie začínal), turn, seq, mid (číslo kombinácie), log, shown (výsledok rozdania), result, done.
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        if (!in_array($goal, self::GOALS, true)) {
            throw new GameError('Skontrolujte počet rozdaní.');
        }
        return ['goal' => $goal];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 40; $i++) {
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            if ($this->r && $this->r['stage'] !== 'done') {
                $this->r['stage'] === 'show' ? $this->nextRound() : $this->timeout();
                continue;
            }
            $this->between();
            $nos = $this->payers((int)$this->t['entry']);
            if (count($nos) < 2 || !$this->humans($nos)) {
                $this->dropRound();
                return;
            }
            $this->start($nos);
        }
    }

    private function start(array $nos): void
    {
        $stake = (int)$this->t['entry'];
        $this->openRound('play', $stake);
        foreach ($nos as $no) {
            $this->enter($no, $stake);
        }
        $this->r['pot'] = $stake * count($nos);
        $this->g += ['total' => (int)$this->t['goal'], 'pts' => array_fill_keys($nos, 0), 'first' => $nos[array_rand($nos)], 'done' => 0, 'mid' => 0];
        $this->deal();
    }

    private function nextRound(): void
    {
        $g = &$this->g;
        if ($g['done'] >= $g['total']) {
            $this->finish();
            return;
        }
        if (!$this->r['stake']) {
            // Pri hre bez žetónov sa dá pridať medzi rozdaniami, s bodmi toho posledného.
            $this->seatWaiting();
            foreach ($this->ready() as $no) {
                if (!$this->dealt($no)) {
                    $most = max($g['pts']);
                    $this->enter($no, 0);
                    $g['pts'][$no] = $most;
                }
            }
        }
        $g['round']++;
        $g['first'] = self::after($g['first'], array_keys($g['players']));
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $deck = ZolikRules::deck();
        $hands = $open = [];
        foreach (array_keys($g['players']) as $no) {
            $hands[$no] = array_splice($deck, 0, self::CARDS + ($no === $g['first'] ? 1 : 0));
            $open[$no] = false;
        }
        $g = ['hands' => $hands, 'open' => $open, 'melds' => [], 'draft' => [], 'must' => [], 'snap' => null, 'stock' => $deck, 'pile' => [], 'shown' => null, 'turn' => null] + $g;
        $this->prankDeal();
        $this->log($g['first'], 'deal', ['round' => $g['round']]);
        // Kto začína, má o kartu viac, preto neťahá a rovno odhadzuje.
        $this->go($g['first'], 'play', 2500);
        $this->remember();
    }

    // ------------------------------------------------------------------ priebeh ťahu

    private function go(int $no, string $stage, int $delay = 0): void
    {
        $g = &$this->g;
        $fresh = $g['turn'] !== $no;
        $g['turn'] = $no;
        $g['seq']++;
        $s = $this->seats[$no];
        $this->r['stage'] = $stage;
        if ($fresh || $s['is_bot'] || $s['sit_out']) {
            $this->r['act_at'] = $this->now + $delay + ($s['is_bot'] ? random_int(1000, 1900) : ($s['sit_out'] ? 800 : $this->t['turn_time'] * 1000));
        }
        $this->changed = true;
        if ($fresh && !$s['is_bot'] && !$s['sit_out']) {
            $this->notify($no, 'turn', 'Ste na ťahu v žolíkovi.');
        }
    }

    /** Odloží stav, ku ktorému sa dá v tomto ťahu vrátiť. */
    private function remember(): void
    {
        $g = &$this->g;
        $no = $g['turn'];
        $g['snap'] = ['stage' => $this->r['stage'], 'hand' => $g['hands'][$no], 'melds' => $g['melds'], 'pile' => $g['pile'], 'open' => $g['open'][$no]];
        $g['draft'] = $g['must'] = [];
    }

    private function restore(): void
    {
        $g = &$this->g;
        $no = $g['turn'];
        ['stage' => $this->r['stage'], 'hand' => $g['hands'][$no], 'melds' => $g['melds'], 'pile' => $g['pile'], 'open' => $g['open'][$no]] = $g['snap'];
        $g['draft'] = $g['must'] = [];
        $g['seq']++;
        $this->changed = true;
    }

    /** Potiahne z balíčka. Keď sa minie, zamiešajú sa odhodené karty okrem vrchnej. */
    private function draw(int $no): void
    {
        $g = &$this->g;
        if (!$g['stock']) {
            $top = array_pop($g['pile']);
            $g['stock'] = $g['pile'];
            ZolikRules::shuffle($g['stock']);
            $g['pile'] = $top === null ? [] : [$top];
            $this->log(0, 'mix');
        }
        if (!$g['stock']) {
            $this->closeRound(null);
            return;
        }
        $g['hands'][$no][] = array_pop($g['stock']);
        $this->log($no, 'draw');
        $this->go($no, 'play');
        $this->remember();
    }

    private function take(int $no): void
    {
        $g = &$this->g;
        $this->remember();
        $card = array_pop($g['pile']);
        $g['hands'][$no][] = $card;
        $g['must'] = [$card];
        $this->log($no, 'take', ['card' => ZolikRules::code($card)]);
        $this->go($no, 'play');
    }

    private function lay(int $no, array $m): void
    {
        $g = &$this->g;
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], $m['c']));
        $m += ['id' => ++$g['mid'], 'by' => $no];
        if ($g['open'][$no]) {
            $g['melds'][] = $m;
            $this->log($no, 'lay', ['p' => ZolikRules::points($m)]);
        } else {
            $g['draft'][] = $m;
            if (ZolikRules::opens($g['draft'])) {
                $this->log($no, 'open', ['p' => array_sum(array_map(ZolikRules::points(...), $g['draft']))]);
                $this->say($no, 'open', 40);
                $g['melds'] = [...$g['melds'], ...$g['draft']];
                $g['draft'] = [];
                $g['open'][$no] = true;
            }
        }
        $this->go($no, 'play');
    }

    private function put(int $no, int $at, array $m, array $cards, ?int $joker = null): void
    {
        $g = &$this->g;
        $g['melds'][$at] = $m;
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], $cards));
        if ($joker !== null) {
            $g['hands'][$no][] = $joker;
            $g['must'][] = $joker;
            $this->say($no, 'joker', 60);
        }
        $this->log($no, $joker === null ? 'add' : 'swap', ['x' => count($cards), 'id' => $m['id']]);
        $this->go($no, 'play');
    }

    /** Prečo sa ťah ešte nedá ukončiť. */
    private function unfinished(int $no): ?string
    {
        $g = $this->g;
        if ($g['draft']) {
            return 'Na prvé vyloženie treba ' . ZolikRules::OPEN . ' bodov a čistú postupku. Pridajte kombináciu alebo vezmite karty späť.';
        }
        if ($stuck = array_intersect($g['must'], $g['hands'][$no])) {
            return ZolikRules::joker(reset($stuck)) && count($g['snap']['pile']) === count($g['pile']) ? 'Žolíka zo stola musíte v tomto ťahu použiť, alebo vezmite ťah späť.' : 'Kartu z kôpky musíte v tomto ťahu vyložiť, alebo vezmite ťah späť.';
        }
        return null;
    }

    private function discard(int $no, int $card): void
    {
        $g = &$this->g;
        $g['hands'][$no] = array_values(array_diff($g['hands'][$no], [$card]));
        $g['pile'][] = $card;
        $this->log($no, 'throw', ['card' => ZolikRules::code($card)]);
        if (!$g['hands'][$no]) {
            $this->closeRound($no);
            return;
        }
        $g['draft'] = $g['must'] = [];
        $this->go(self::after($no, array_keys($g['players'])), 'draw', 300);
        $g['snap'] = null;
    }

    // ------------------------------------------------------------------ vypršaný čas a boti

    private function timeout(): void
    {
        $g = &$this->g;
        $no = $g['turn'];
        if ($this->seats[$no]['is_bot']) {
            $this->botMove($no);
            return;
        }
        $this->mark($no);
        if ($this->r['stage'] === 'play' && $this->unfinished($no)) {
            $this->restore();
        }
        if ($this->r['stage'] === 'draw') {
            $this->draw($no);
            if ($this->r['stage'] !== 'play') {
                return;
            }
        }
        $this->log($no, 'time');
        $this->discard($no, ZolikRules::worst($g['hands'][$no], $g['melds'], 3));
    }

    private function botMove(int $no): void
    {
        $g = &$this->g;
        $stars = Bot::style($this->seats[$no]['username'])['stars'];
        if ($this->r['stage'] === 'draw') {
            $top = $g['pile'] ? end($g['pile']) : null;
            if ($top !== null && $this->wants($no, $top, $stars)) {
                $this->take($no);
            } else {
                $this->draw($no);
            }
            return;
        }
        $hand = $g['hands'][$no];
        $with = array_values(array_intersect($g['must'], $hand))[0] ?? null;
        // Kartu z kôpky môže bot aj iba priložiť, vtedy ju netreba dostať do novej kombinácie.
        $melds = ZolikRules::best($hand, !$g['open'][$no], $with) ?: ($with !== null && $g['open'][$no] ? ZolikRules::best($hand, false) : []);
        if ($melds) {
            foreach ($melds as $m) {
                $this->lay($no, $m);
            }
            return;
        }
        if ($g['open'][$no] && $this->botAdd($no)) {
            return;
        }
        if ($this->unfinished($no)) {
            $this->restore();
            $this->r['stage'] === 'draw' ? $this->draw($no) : $this->go($no, 'play');
            return;
        }
        $this->discard($no, ZolikRules::worst($g['hands'][$no], $g['melds'], $stars));
    }

    /** Oplatí sa botovi vrchná odhodená karta? */
    private function wants(int $no, int $top, int $stars): bool
    {
        $g = $this->g;
        if ($g['open'][$no] && array_filter($g['melds'], static fn($m) => ZolikRules::add($m, [$top]) !== null)) {
            return $stars > 1 || random_int(0, 1) === 1;
        }
        return (bool)ZolikRules::best([...$g['hands'][$no], $top], !$g['open'][$no], $top);
    }

    /** Bot priloží jednu kartu na stôl alebo vymení žolíka, ktorého vie hneď použiť. */
    private function botAdd(int $no): bool
    {
        $g = $this->g;
        $hand = $g['hands'][$no];
        if (count($hand) < 2) {
            return false;
        }
        usort($hand, static fn($a, $b) => (int)in_array($b, $g['must'], true) <=> (int)in_array($a, $g['must'], true));
        foreach ($hand as $c) {
            // Žolíka si bot šetrí, kým nemá v ruke málo kariet alebo ho nemusí použiť.
            if (ZolikRules::joker($c) && !in_array($c, $g['must'], true) && count($hand) > 3) {
                continue;
            }
            foreach ($g['melds'] as $at => $m) {
                if ($new = ZolikRules::add($m, [$c])) {
                    $this->put($no, $at, $new, [$c]);
                    return true;
                }
                if (!$g['must'] && ($swap = ZolikRules::swap($m, $c)) && array_filter($g['melds'], static fn($o) => $o['t'] === 'run' && count($o['c']) < 12 && $o['id'] !== $m['id'])) {
                    $this->put($no, $at, $swap[0], [$c], $swap[1]);
                    return true;
                }
            }
        }
        return false;
    }

    // ------------------------------------------------------------------ koniec rozdania a hry

    /** @param int|null $by kto zatvoril, null = došli karty */
    private function closeRound(?int $by): void
    {
        $g = &$this->g;
        $double = $by !== null && !($g['snap']['open'] ?? true);
        $cost = [];
        foreach ($g['hands'] as $no => $hand) {
            $cost[$no] = ZolikRules::cost($hand) * ($double ? 2 : 1);
            $g['pts'][$no] += $cost[$no];
        }
        $g['shown'] = ['by' => $by, 'double' => $double, 'cost' => $cost];
        $g['done']++;
        $g['turn'] = null;
        $g['draft'] = $g['must'] = $g['stock'] = [];
        $g['snap'] = null;
        $g['seq']++;
        $this->log((int)$by, 'end', ['double' => $double]);
        if ($by !== null) {
            $this->say($by, 'win', 60);
        }
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now + self::SHOW;
        $this->changed = true;
    }

    private function finish(): void
    {
        $g = &$this->g;
        $low = min($g['pts']);
        $win = array_keys($g['pts'], $low, true);
        $pot = (int)$this->r['pot'];
        $share = intdiv($pot, count($win));
        $won = [];
        foreach ($g['players'] as $no => $uid) {
            $is = in_array($no, $win, true);
            $won[$no] = $is ? $share + ($no === $win[0] ? $pot - $share * count($win) : 0) : 0;
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is, "{$g['pts'][$no]} trestných bodov", 8 * $g['done'] + ($is ? 12 : 0));
        }
        $this->r['winner_id'] = count($win) === 1 ? $g['players'][$win[0]] : null;
        $this->r['note'] = count($win) > 1 ? 'Remíza' : '';
        $rest = array_values(array_diff(array_keys($g['pts']), $win));
        $last = $rest ? array_keys($g['pts'], max($g['pts']), true) : [];
        $this->prankResult($win, $rest, count($last) === 1 ? [$last[0] => $win[0]] : []);
        $this->end(['win' => $win, 'won' => $won, 'pts' => $g['pts']], 9000);
        $g['hands'] = array_map(static fn() => [], $g['hands']);
        $g['melds'] = $g['draft'] = $g['pile'] = $g['stock'] = [];
    }

    private function swappable(int $no): bool
    {
        return !$this->r['stake'] && $this->g['turn'] !== $no;
    }

    private function gone(int $no): void
    {
        $g = &$this->g;
        if ($this->kicked) {
            $this->giveBack($no, (int)$this->r['stake']);
            $this->r['pot'] -= $this->r['stake'];
        } else {
            $this->settle($no, (int)$this->r['stake'], 0, false, 'Odchod počas hry', 0);
        }
        $turn = $g['turn'] === $no;
        if ($turn && $g['snap']) {
            $this->restore();
        }
        // Karty odchádzajúceho sa zamiešajú späť do balíčka.
        if ($this->r['stage'] !== 'show') {
            $g['stock'] = [...$g['stock'], ...$g['hands'][$no]];
            ZolikRules::shuffle($g['stock']);
        }
        foreach (['players', 'pts', 'hands', 'open'] as $k) {
            unset($g[$k][$no]);
        }
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        $humans = array_filter($g['players'], fn($uid) => !$this->isBot($uid));
        if (!$humans || count($g['players']) < 2) {
            $humans ? $this->finish() : $this->cancel();
            return;
        }
        $next = self::after($no, array_keys($g['players']));
        if ($g['first'] === $no) {
            $g['first'] = $next;
        }
        if ($turn) {
            $this->go($next, 'draw', 300);
            $g['snap'] = null;
        }
    }

    private function cancel(): void
    {
        foreach (array_keys($this->g['players']) as $no) {
            $this->giveBack($no, (int)$this->r['stake']);
        }
        $this->r['note'] = 'Hra sa zrušila';
        $this->end(['cancelled' => true], 1500);
    }

    // ------------------------------------------------------------------ príkazy a pohľad

    public function act(int $userId, array $in): void
    {
        $g = &$this->g;
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $stage = ['draw' => 'draw', 'take' => 'draw', 'lay' => 'play', 'add' => 'play', 'undo' => 'play', 'throw' => 'play'][$what] ?? '';
        $this->check((int)($in['hand'] ?? 0), $stage, (int)($in['seq'] ?? -1));
        if ($g['turn'] !== $no || !$this->dealt($no)) {
            throw new GameError('Teraz nie ste na rade.');
        }
        $text = (string)($in['cards'] ?? '');
        if (!preg_match('/^(\d{1,3}(,\d{1,3}){0,14})?$/D', $text)) {
            throw new GameError('Tieto karty nemáte v ruke.');
        }
        $cards = $text === '' ? [] : array_map(intval(...), explode(',', $text));
        if (count(array_unique($cards)) !== count($cards) || array_diff($cards, $g['hands'][$no])) {
            throw new GameError('Tieto karty nemáte v ruke.');
        }
        switch ($what) {
            case 'draw':
                $this->draw($no);
                break;
            case 'take':
                if (!$g['pile']) {
                    throw new GameError('Na kôpke ešte nič nie je.');
                }
                $this->take($no);
                break;
            case 'undo':
                if (!$this->touched()) {
                    throw new GameError('Nie je čo vziať späť.');
                }
                $this->restore();
                $this->log($no, 'undo');
                break;
            case 'lay':
                $m = ZolikRules::build($cards) ?? throw new GameError('Z týchto kariet sa kombinácia zložiť nedá. Treba postupku v jednej farbe alebo rovnaké karty rôznych farieb.');
                $this->keepOne($no, $cards);
                $this->lay($no, $m);
                break;
            case 'add':
                $this->actAdd($no, $cards, $in);
                break;
            default:
                if (count($cards) !== 1) {
                    throw new GameError('Vyberte jednu kartu, ktorú odhodíte.');
                }
                if ($why = $this->unfinished($no)) {
                    throw new GameError($why);
                }
                $this->discard($no, $cards[0]);
        }
        $this->seats[$no]['missed'] = 0;
    }

    private function actAdd(int $no, array $cards, array $in): void
    {
        $g = $this->g;
        if (!$g['open'][$no]) {
            throw new GameError('Prikladať môžete až po svojom prvom vyložení.');
        }
        $at = array_search((int)($in['meld'] ?? 0), array_column($g['melds'], 'id'), true);
        if ($at === false || !$cards) {
            throw new GameError('Vyberte karty a kombináciu na stole.');
        }
        $m = $g['melds'][$at];
        $swap = count($cards) === 1 ? ZolikRules::swap($m, $cards[0]) : null;
        $new = ZolikRules::add($m, $cards);
        if ($swap && (!$new || !empty($in['joker']))) {
            $this->put($no, $at, $swap[0], $cards, $swap[1]);
        } elseif ($new) {
            $this->keepOne($no, $cards);
            $this->put($no, $at, $new, $cards);
        } else {
            throw new GameError('Táto karta sem nepasuje.');
        }
    }

    private function keepOne(int $no, array $cards): void
    {
        if (count($cards) >= count($this->g['hands'][$no])) {
            throw new GameError('Poslednú kartu si nechajte, ťah sa končí odhodením.');
        }
    }

    /** Spravil hráč v tomto ťahu niečo, čo sa dá vziať späť? */
    private function touched(): bool
    {
        $g = $this->g;
        return $g['snap'] && ($g['snap']['stage'] === 'draw' || $g['snap']['hand'] !== $g['hands'][$g['turn']]);
    }

    /** Karty pre prehliadač: [číslo, znak, čo žolík nahrádza]. */
    private static function show(array $cards): array
    {
        return array_map(static fn($c) => [$c, ZolikRules::code($c)], $cards);
    }

    private static function meld(array $m): array
    {
        $out = [];
        foreach ($m['c'] as $i => $c) {
            $as = '';
            if (ZolikRules::joker($c) && $m['t'] === 'run') {
                $r = $m['from'] + $i;
                $as = Cards::RANKS[$r === 1 ? 12 : $r - 2] . Cards::SUITS[$m['s']];
            } elseif (ZolikRules::joker($c)) {
                $as = Cards::RANKS[$m['r'] - 2];
            }
            $out[] = $as === '' ? [$c, ZolikRules::code($c)] : [$c, 'X', $as];
        }
        return ['id' => $m['id'], 'by' => $m['by'], 't' => $m['t'], 'from' => $m['from'] ?? 0, 'c' => $out];
    }

    private function render(array $user, int $chatSince): array
    {
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $seats = [];
        $show = $r && $r['stage'] === 'show';
        foreach (array_keys($this->seats) as $no) {
            $in = $this->dealt($no);
            // Vyložené, ale ešte neuznané karty ostatní nevidia, počítajú sa stále do ruky.
            $draft = $in && $g['turn'] === $no ? array_sum(array_map(static fn($m) => count($m['c']), $g['draft'])) : 0;
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id'])
                + ($in ? ['n' => count($g['hands'][$no]) + $draft, 'open' => $g['open'][$no], 'pts' => $g['pts'][$no], 'rest' => $show ? array_map(ZolikRules::code(...), $g['hands'][$no]) : null] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $turn = $g['turn'];
            $mine = $me !== null && $this->dealt($me);
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'round' => $g['round'], 'of' => $g['total'], 'turn' => $turn, 'seq' => $g['seq'], 'pot' => $r['pot'],
                'left' => $turn !== null && !($this->seats[$turn]['is_bot'] ?? true) ? max(0, $r['act_at'] - $this->now) : null, 'span' => $this->t['turn_time'] * 1000,
                'cards' => $mine ? self::show($g['hands'][$me]) : [], 'melds' => array_map(self::meld(...), $g['melds']), 'draft' => $mine && $turn === $me ? array_map(self::meld(...), $g['draft']) : [],
                'stock' => count($g['stock']), 'pile' => count($g['pile']), 'top' => self::show(array_slice($g['pile'], -2)),
                'shown' => $g['shown'], 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($me !== null && $turn === $me && !$this->seats[$me]['sit_out']) {
                $legal = ['do' => $r['stage']] + ($r['stage'] === 'play' ? [
                    'undo' => $this->touched(), 'must' => array_values(array_intersect($g['must'], $g['hands'][$me])), 'open' => $g['open'][$me],
                    'sum' => array_sum(array_map(ZolikRules::points(...), $g['draft'])), 'pure' => (bool)array_filter($g['draft'], ZolikRules::pure(...)),
                ] : ['take' => (bool)$g['pile']]);
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Odhadzuje, čo mu príde pod ruku.', 'Vykladá hneď, ako môže.', 'Stráži si, čo vám odhodí, a žolíka zo stola nenechá ležať.'][$stars];
    }
}
