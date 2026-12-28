<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Obesenec pre viacerých: všetci hádajú to isté slovo, ale každý má vlastnú šibenicu. Písmená sa hádajú po poradí.
 * Trafené písmeno dáva body a ďalší pokus, vedľa pridá časť vlastnej postavy. Kto odkryje dve a viac písmen naraz,
 * odreže si jednu časť alebo ju priviaže súperovi. Obesený príde o body z tohto slova. Jeden riadok v poker_game_rounds je celá hra.
 */
final class Obesenec
{
    use RoomGame;

    private const KIND = 'obesenec';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const GOALS = [3, 5, 7, 10];
    public const MODES = ['Slová vyberá hra', 'Slová si vymýšľajú hráči, postupne každý'];
    public const PARTS = 6;
    public const STREAK = 3;               // najviac toľko písmen po sebe
    public const SETTER = 3;               // body za obeseného pre toho, kto slovo vymyslel
    private const LOG = 60;
    public const MAX_MISSED = 2;
    public const SET_TIME = 60000;
    public const HINT = 60;                // najdlhšia nápoveda k vlastnému slovu
    private const CUT_TIME = 12000;

    private const LINES = [
        'hit' => ['Mám čuch na písmená.', 'To bolo cítiť. 😎', '😎'],
        'miss' => ['Prisahal by som, že tam je.', 'Už mi vidno nohy.', '😮', '😡'],
        'tie' => ['Nič osobné. 🪢', 'Drž si klobúk.', '😂'],
        'solve' => ['Vedel som to od začiatku.', 'A je to! 👏', '👏'],
    ];

    /**
     * Stav v $g: players, words (všetky slová hry), total (koľko slov sa hrá), pts a gain (body z predošlých slov a z tohto),
     * parts (časti postavy), dead (obesení v tomto slove), hung (koľkokrát bol kto obesený), setter, cat, word, used (písmeno => počet),
     * streak, first (kto začínal), turn, seq, log, shown (výsledok slova), result, done (koľko slov sa dohralo).
     */
    private static function extra(array $in): array
    {
        $goal = (int)($in['goal'] ?? 0);
        $mode = (int)($in['mode'] ?? 0);
        if (!in_array($goal, self::GOALS, true) || !isset(self::MODES[$mode])) {
            throw new GameError('Skontrolujte dĺžku hry.');
        }
        return ['goal' => $goal, 'mode' => $mode];
    }

    // ------------------------------------------------------------------ hodiny hry

    public function tick(): void
    {
        for ($i = 0; $i < 40; $i++) {
            if ($this->r && $this->r['act_at'] > $this->now) {
                return;
            }
            if ($this->r && $this->r['stage'] !== 'done') {
                match ($this->r['stage']) {
                    'set' => $this->setWord(null),
                    'cut' => $this->autoCut(),
                    'show' => $this->nextWord(),
                    default => $this->timeout(),
                };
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
        $n = count($nos);
        $zero = array_fill_keys($nos, 0);
        $this->r['pot'] = $stake * $n;
        $this->g += [
            'own' => (bool)$this->t['mode'], 'words' => [], 'total' => $this->t['mode'] ? (int)ceil($this->t['goal'] / $n) * $n : (int)$this->t['goal'], 'pts' => $zero, 'gain' => $zero, 'parts' => $zero, 'dead' => [], 'hung' => $zero,
            'setter' => null, 'cat' => '', 'word' => '', 'used' => [], 'streak' => 0, 'first' => $nos[array_rand($nos)], 'shown' => null, 'done' => 0,
        ];
        $this->openWord();
    }

    private function nextWord(): void
    {
        $g = &$this->g;
        if ($g['done'] >= $g['total']) {
            $this->finish();
            return;
        }
        if (!$this->r['stake']) {
            // Pri hre bez žetónov sa dá pridať medzi slovami, s bodmi toho posledného.
            $this->seatWaiting();
            foreach ($this->ready() as $no) {
                if (!$this->dealt($no)) {
                    $least = min($g['pts']);
                    $this->enter($no, 0);
                    $g['pts'][$no] = $least;
                    $g['hung'][$no] = 0;
                }
            }
        }
        $g['round']++;
        $g['first'] = self::after($g['first'], array_keys($g['players']));
        $this->openWord();
    }

    private function openWord(): void
    {
        $g = &$this->g;
        $zero = array_fill_keys(array_keys($g['players']), 0);
        $g = ['gain' => $zero, 'parts' => $zero, 'dead' => [], 'cat' => '', 'hint' => '', 'word' => '', 'used' => [], 'streak' => 0, 'shown' => null, 'turn' => null, 'setter' => null] + $g;
        $this->prankDeal();
        $this->changed = true;
        // Zmena nastavení platí až od ďalšej hry. Hry začaté pred verziou 2.8.0 kľúč own ešte nemajú.
        if ($g['own'] ?? $this->t['mode']) {
            $no = $g['setter'] = $g['turn'] = $g['first'];
            $s = $this->seats[$no];
            $this->r['stage'] = 'set';
            $g['seq']++;
            $this->r['act_at'] = $this->now + ($s['is_bot'] ? random_int(1500, 3500) : ($s['sit_out'] ? 800 : self::SET_TIME));
            if (!$s['is_bot'] && !$s['sit_out']) {
                $this->notify($no, 'turn', 'Vymyslite slovo, ktoré budú ostatní hádať.');
            }
            return;
        }
        $this->setWord(null);
    }

    /** @param string|null $word slovo od hráča, inak ho vyberie hra */
    private function setWord(?string $word, string $hint = ''): void
    {
        $g = &$this->g;
        $g['hint'] = $hint;
        [$g['cat'], $g['word']] = $word === null ? Words::pick($g['words']) : ['Slovo od hráča ' . $this->seats[$g['setter']]['username'], $word];
        if ($word === null && $g['setter'] !== null && !$this->seats[$g['setter']]['is_bot']) {
            $this->mark($g['setter']);
        }
        $g['words'][] = $g['word'];
        $this->log(0, 'word', ['cat' => $g['cat']] + ($hint === '' ? [] : ['hint' => $hint]));
        $this->r['stage'] = 'play';
        $g['turn'] = null;
        $this->pass($g['setter'] ?? $g['first'] - 1, 1200);
    }

    // ------------------------------------------------------------------ poradie a časti postavy

    /** @return int[] kto ešte háda */
    private function alive(): array
    {
        return array_values(array_filter(array_keys($this->g['players']), fn($no) => $no !== $this->g['setter'] && !in_array($no, $this->g['dead'], true)));
    }

    /** Na rade je ďalší po hráčovi $from. */
    private function pass(int $from, int $delay = 0): void
    {
        $alive = $this->alive();
        if (!$alive) {
            $this->closeWord(null);
            return;
        }
        $this->g['streak'] = 0;
        $this->go(self::after($from, $alive), $delay);
    }

    private function go(int $no, int $delay = 0): void
    {
        $g = &$this->g;
        $fresh = $g['turn'] !== $no;
        $g['turn'] = $no;
        $g['seq']++;
        $s = $this->seats[$no];
        $this->r['stage'] = 'play';
        $this->r['act_at'] = $this->now + $delay + ($s['is_bot'] ? random_int(1100, 2300) : ($s['sit_out'] ? 800 : $this->t['turn_time'] * 1000));
        $this->changed = true;
        if ($fresh && !$s['is_bot'] && !$s['sit_out']) {
            $this->notify($no, 'turn', 'Ste na ťahu, hádate písmeno v obesencovi.');
        }
    }

    private function hang(int $no, int $parts): void
    {
        $g = &$this->g;
        $g['parts'][$no] = min(self::PARTS, $g['parts'][$no] + $parts);
        if ($g['parts'][$no] >= self::PARTS) {
            $g['dead'][] = $no;
            $g['gain'][$no] = 0;
            $g['hung'][$no]++;
            if ($g['setter'] !== null) {
                $g['gain'][$g['setter']] += self::SETTER;
            }
            $this->log($no, 'hang');
        }
    }

    private function hidden(): int
    {
        $n = 0;
        foreach (str_split(Words::plain($this->g['word'])) as $c) {
            $n += $c !== ' ' && !isset($this->g['used'][$c]) ? 1 : 0;
        }
        return $n;
    }

    // ------------------------------------------------------------------ ťahy

    private function letter(int $no, string $c): void
    {
        $g = &$this->g;
        $n = substr_count(Words::plain($g['word']), $c);
        $g['used'][$c] = $n;
        if (!$n) {
            $this->log($no, 'miss', ['c' => $c]);
            $this->say($no, 'miss', 25);
            $this->hang($no, 1);
            $this->pass($no, 500);
            return;
        }
        $points = $n * (str_contains(Words::VOWELS, $c) ? 1 : 2);
        $g['gain'][$no] += $points;
        $g['streak']++;
        $this->log($no, 'hit', ['c' => $c, 'x' => $n, 'p' => $points]);
        if (!$this->hidden()) {
            $this->closeWord($no);
            return;
        }
        if ($n >= 2) {
            $this->say($no, 'hit', 25);
            if ($g['parts'][$no] || $this->rivals($no)) {
                $s = $this->seats[$no];
                $this->r['stage'] = 'cut';
                $this->r['act_at'] = $this->now + ($s['is_bot'] ? random_int(1300, 2200) : self::CUT_TIME);
                $g['seq']++;
                $this->changed = true;
                return;
            }
        }
        $this->again($no);
    }

    /** Po trafenom písmene ide ten istý hráč, najviac STREAK-krát po sebe. */
    private function again(int $no): void
    {
        if ($this->g['streak'] >= self::STREAK) {
            $this->pass($no, 300);
        } else {
            $this->go($no, 300);
        }
    }

    private function rivals(int $no): array
    {
        return array_values(array_diff($this->alive(), [$no]));
    }

    /** @param int $to súper, ktorému sa časť priviaže, 0 = odrezať si vlastnú */
    private function cut(int $no, int $to): void
    {
        $g = &$this->g;
        if ($to) {
            $this->log($no, 'tie', ['to' => $to]);
            $this->say($no, 'tie', 45);
            $this->hang($to, 1);
        } elseif ($g['parts'][$no]) {
            $g['parts'][$no]--;
            $this->log($no, 'cut');
        }
        $this->again($no);
    }

    private function solve(int $no, string $text): void
    {
        $g = &$this->g;
        if (!Words::same($text, $g['word'])) {
            $this->log($no, 'wrong', ['text' => mb_substr($text, 0, 45)]);
            $this->hang($no, 2);
            $this->pass($no, 800);
            return;
        }
        $points = 2 * $this->hidden();
        $g['gain'][$no] += $points;
        $this->log($no, 'solve', ['p' => $points]);
        $this->say($no, 'solve', 60);
        $this->closeWord($no);
    }

    // ------------------------------------------------------------------ vypršaný čas a boti

    private function timeout(): void
    {
        $no = $this->g['turn'];
        if ($this->seats[$no]['is_bot']) {
            $this->botMove($no);
            return;
        }
        $this->mark($no);
        $this->log($no, 'time');
        $this->hang($no, 1);
        $this->pass($no);
    }

    private function botMove(int $no): void
    {
        $g = $this->g;
        $stars = Bot::style($this->seats[$no]['username'])['stars'];
        $free = array_values(array_filter(str_split(Words::OFTEN), static fn($c) => !isset($g['used'][$c])));
        $open = strlen(str_replace(' ', '', Words::plain($g['word'])));
        $known = 1 - $this->hidden() / $open;
        $fits = $stars > 1 ? $this->fitting() : [];
        // Bot pozná iba to, čo vidí na stole. Celé slovo skúsi, keď je odkrytá väčšina a nič iné mu nesedí.
        if (count($fits) === 1 && $known >= ($stars === 3 ? .55 : .75) && random_int(1, 100) <= 60) {
            $this->solve($no, $fits[0]);
            return;
        }
        $pick = $free[min(count($free) - 1, random_int(0, [0, 7, 4, 2][$stars]))];
        if ($fits && count($fits) < 12 && random_int(1, 100) <= ($stars === 3 ? 75 : 40)) {
            $score = [];
            foreach ($free as $c) {
                $score[$c] = count(array_filter($fits, static fn($w) => str_contains(Words::plain($w), $c)));
            }
            $pick = (string)array_search(max($score), $score, true);
        }
        $this->letter($no, $pick);
    }

    /** Slová zo zoznamu, ktoré zodpovedajú kategórii, dĺžke a odkrytým písmenám. */
    private function fitting(): array
    {
        $g = $this->g;
        $used = implode('', array_keys($g['used']));
        $re = '/^' . implode('', array_map(static fn($c) => $c === ' ' ? ' ' : (isset($g['used'][$c]) ? $c : ($used === '' ? '[A-Z]' : "[^ $used]")), str_split(Words::plain($g['word'])))) . '$/';
        return array_values(array_filter(Words::all()[$g['cat']] ?? [], static fn($w) => preg_match($re, Words::plain($w)) === 1));
    }

    private function autoCut(): void
    {
        $no = $this->g['turn'];
        $rivals = $this->rivals($no);
        $own = $this->g['parts'][$no];
        if (!$this->seats[$no]['is_bot'] || !$rivals || $own >= 4 || ($own && random_int(0, 1))) {
            $this->cut($no, $own || !$this->seats[$no]['is_bot'] ? 0 : ($rivals[0] ?? 0));
            return;
        }
        // Bot priviaže časť tomu, kto má najviac bodov.
        usort($rivals, fn($a, $b) => $this->total($b) <=> $this->total($a));
        $this->cut($no, $rivals[0]);
    }

    private function total(int $no): int
    {
        return ($this->g['pts'][$no] ?? 0) + ($this->g['gain'][$no] ?? 0);
    }

    // ------------------------------------------------------------------ koniec slova a hry

    private function closeWord(?int $by): void
    {
        $g = &$this->g;
        $g['shown'] = ['word' => $g['word'], 'by' => $by, 'gain' => $g['gain'], 'dead' => $g['dead']];
        foreach ($g['gain'] as $no => $p) {
            $g['pts'][$no] += $p;
        }
        $g['gain'] = array_fill_keys(array_keys($g['gain']), 0);
        $g['done']++;
        $g['turn'] = null;
        $g['seq']++;
        $this->log(0, 'end', ['word' => $g['word']]);
        $this->r['stage'] = 'show';
        $this->r['act_at'] = $this->now + 6500;
        $this->changed = true;
    }

    private function finish(): void
    {
        $g = &$this->g;
        $top = max($g['pts']);
        $win = $top > 0 ? array_keys($g['pts'], $top, true) : array_keys($g['pts']);
        $pot = (int)$this->r['pot'];
        $share = intdiv($pot, count($win));
        $won = [];
        foreach ($g['players'] as $no => $uid) {
            $is = in_array($no, $win, true);
            $won[$no] = $is ? $share + ($no === $win[0] ? $pot - $share * count($win) : 0) : 0;
            $this->settle($no, (int)$this->r['stake'], $won[$no], $is && $top > 0, $g['pts'][$no] . ' b., ' . ($g['hung'][$no] ? "obesenie {$g['hung'][$no]}×" : 'ani raz na šibenici'), 4 * $g['done'] + ($is ? 10 : 0));
        }
        $this->r['winner_id'] = count($win) === 1 ? $g['players'][$win[0]] : null;
        $this->r['note'] = count($win) > 1 ? 'Remíza' : '';
        $rest = array_diff(array_keys($g['pts']), $win);
        $low = $rest ? min(array_intersect_key($g['pts'], array_flip($rest))) : 0;
        $last = $rest ? array_values(array_filter($rest, static fn($no) => $g['pts'][$no] === $low)) : [];
        $this->prankResult($win, $rest, count($last) === 1 ? [$last[0] => $win[0]] : []);
        $this->end(['win' => $win, 'won' => $won, 'pts' => $g['pts']], 9000);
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
        foreach (['players', 'pts', 'gain', 'parts', 'hung'] as $k) {
            unset($g[$k][$no]);
        }
        $g['dead'] = array_values(array_diff($g['dead'], [$no]));
        $this->log($no, 'leave', ['name' => $this->seats[$no]['username']]);
        $humans = array_filter($g['players'], fn($uid) => !$this->isBot($uid));
        if (!$humans || count($g['players']) < 2) {
            if ($humans) {
                $this->finish();
            } else {
                $this->cancel();
            }
            return;
        }
        if ($g['first'] === $no) {
            $g['first'] = self::after($no, array_keys($g['players']));
        }
        $stage = $this->r['stage'];
        if ($g['setter'] === $no) {
            $g['setter'] = null;
            if ($stage === 'set') {
                $this->setWord(null);
            }
        } elseif ($g['turn'] === $no) {
            $this->pass($no);
        } elseif ($stage !== 'show' && !$this->alive()) {
            $this->closeWord(null);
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
        $no = $this->mySeat($userId);
        $what = (string)($in['action'] ?? '');
        $text = is_string($in['text'] ?? null) ? $in['text'] : '';
        $stage = ['word' => 'set', 'cut' => 'cut', 'letter' => 'play', 'solve' => 'play'][$what] ?? '';
        $this->check((int)($in['hand'] ?? 0), $stage, (int)($in['seq'] ?? -1));
        if ($this->g['turn'] !== $no || !$this->dealt($no)) {
            throw new GameError('Teraz nie ste na rade.');
        }
        if ($what === 'word') {
            $word = Words::clean($text) ?? throw new GameError('Slovo môže mať 3 až 24 znakov, iba písmená a medzery.');
            if (in_array($word, $this->g['words'], true)) {
                throw new GameError('Toto slovo už v hre bolo.');
            }
            $hint = mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', is_string($in['hint'] ?? null) ? $in['hint'] : '')), 0, self::HINT);
            if (Words::reveals($hint, $word)) {
                throw new GameError('Nápoveda nesmie prezradiť samotné slovo.');
            }
            $this->setWord($word, $hint);
        } elseif ($what === 'letter') {
            if (!preg_match('/^[A-Z]$/', $text) || isset($this->g['used'][$text])) {
                throw new GameError('Toto písmeno už bolo.');
            }
            $this->letter($no, $text);
        } elseif ($what === 'solve') {
            if (Words::clean($text, 45) === null) {
                throw new GameError('Napíšte celé slovo.');
            }
            $this->solve($no, trim($text));
        } else {
            $to = (int)($in['to'] ?? 0);
            if ($to ? !in_array($to, $this->rivals($no), true) : !$this->g['parts'][$no]) {
                throw new GameError('Toto teraz spraviť nemôžete.');
            }
            $this->cut($no, $to);
        }
        $this->seats[$no]['missed'] = 0;
    }

    private function render(array $user, int $chatSince): array
    {
        $g = $this->g;
        $r = $this->r;
        $me = $this->seatOf($user['id']);
        $user = Db::one('SELECT chips, xp FROM poker_game_users WHERE id=?', [$user['id']]) + $user;
        $people = self::people(array_column($this->seats, 'user_id'));
        $seats = [];
        foreach (array_keys($this->seats) as $no) {
            $in = $this->dealt($no);
            $seats[] = $this->seatRow($no, $people[$this->seats[$no]['user_id']], $in, $user['id'])
                + ($in ? ['pts' => $this->total($no), 'parts' => $g['parts'][$no] ?? 0, 'dead' => in_array($no, $g['dead'], true), 'setter' => $g['setter'] === $no] : []);
        }
        $hand = $legal = null;
        if ($r) {
            $turn = $g['turn'];
            $open = $g['shown'] !== null || $r['stage'] === 'done';
            $mask = [];
            if ($g['word'] !== '') {
                $plain = Words::plain($g['word']);
                foreach (mb_str_split($g['word']) as $i => $c) {
                    $mask[] = $c === ' ' ? ' ' : ($open || isset($g['used'][$plain[$i]]) ? mb_strtoupper($c) : null);
                }
            }
            $hand = [
                'id' => $this->handId(), 'no' => $r['round_no'], 'stage' => $r['stage'], 'word' => $mask, 'cat' => $g['cat'], 'hint' => $g['hint'] ?? '', 'used' => (object)$g['used'], 'round' => $g['round'], 'of' => $g['total'],
                'turn' => $turn, 'seq' => $g['seq'], 'streak' => $g['streak'], 'pot' => $r['pot'], 'setter' => $g['setter'],
                'left' => $turn !== null && !($this->seats[$turn]['is_bot'] ?? true) ? max(0, $r['act_at'] - $this->now) : null,
                'span' => ['set' => self::SET_TIME, 'cut' => self::CUT_TIME][$r['stage']] ?? $this->t['turn_time'] * 1000,
                'secret' => $me !== null && $g['setter'] === $me && !$open ? $g['word'] : '', 'shown' => $g['shown'], 'result' => $g['result'], 'events' => $g['log'],
            ];
            if ($me !== null && $turn === $me && !$this->seats[$me]['sit_out']) {
                $legal = ['do' => $r['stage']] + ($r['stage'] === 'cut' ? ['own' => $g['parts'][$me] > 0, 'to' => $this->rivals($me)] : []);
            }
        }
        return [
            'table' => $this->tableRow($user) + ['goal' => $this->t['goal'], 'mode' => $this->t['mode']], 'me' => $this->myRow($me, $user), 'seats' => $seats, 'hand' => $hand, 'legal' => $legal,
        ] + $this->frame($user['id'], $chatSince);
    }

    public static function about(int $stars): string
    {
        return ['', 'Háda písmená, ktoré sa mu páčia.', 'Vie, ktoré písmená bývajú v slovách najčastejšie.', 'Má prečítaný celý slovník a rád priväzuje.'][$stars];
    }
}
