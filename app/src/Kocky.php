<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Kocky: päť kociek, tri hody na ťah a trinásť políčok, každé sa dá vyplniť iba raz. */
final class Kocky
{
    use PartyGame;

    private const KIND = 'kocky';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 6;
    public const SEATS = 4;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Hrá sa', ['celý hárok, 13 políčok', 'krátka hra, 7 náhodných políčok'], 0]];
    public const TIMES = [20, 30, 45, 60];
    public const TIME = 45;
    public const MAX_MISSED = 2;
    private const XP = 14;
    private const LOG = 40;
    public const CATS = ['Jednotky', 'Dvojky', 'Trojky', 'Štvorky', 'Päťky', 'Šestky', 'Tri rovnaké', 'Štyri rovnaké', 'Full house', 'Malá postupka', 'Veľká postupka', 'Päť rovnakých', 'Šanca'];
    public const BONUS_FROM = 63;
    public const BONUS = 35;
    private const LINES = ['wow' => ['Päť rovnakých! 😎', 'Kocky ma poslúchajú.'], 'zero' => ['Nula. Aj to sa stáva.', '😡']];
    private const ABOUT = ['', 'Drží si kocky podľa nálady.', 'Vie, čo sa oplatí hodiť znova.', 'Počíta pravdepodobnosti rýchlejšie, než kocky dopadnú.'];

    /** Stav v $g: cats (hrané políčka), sheet [miesto => [políčko => body]], dice, keep (čo sa držalo), rolls (hody v ťahu), extra [miesto => bonus za ďalšie päťky], last. */
    private function begin(array $nos): void
    {
        $cats = range(0, 12);
        if ($this->t['mode']) {
            shuffle($cats);
            $cats = array_slice($cats, 0, 7);
            sort($cats);
        }
        $this->g += ['cats' => $cats, 'sheet' => array_fill_keys($nos, []), 'extra' => array_fill_keys($nos, 0), 'dice' => [], 'keep' => [], 'rolls' => 0, 'last' => null];
        $this->turn($nos[array_rand($nos)], null, 800);
    }

    /** Body za políčko. Päť rovnakých v plnom políčku platí aj ako full house a postupky. */
    public static function score(int $cat, array $dice, bool $joker = false): int
    {
        $n = array_count_values($dice);
        $sum = array_sum($dice);
        rsort($n);
        $set = array_flip($dice);
        $run = static function (int $len) use ($set): bool {
            for ($i = 1; $i + $len <= 7; $i++) {
                if (count(array_intersect_key($set, array_flip(range($i, $i + $len - 1)))) === $len) {
                    return true;
                }
            }
            return false;
        };
        return match (true) {
            $cat < 6 => ($cat + 1) * count(array_keys($dice, $cat + 1, true)),
            $cat === 6 => $n[0] >= 3 ? $sum : 0,
            $cat === 7 => $n[0] >= 4 ? $sum : 0,
            $cat === 8 => $joker || $n === [3, 2] ? 25 : 0,
            $cat === 9 => $joker || $run(4) ? 30 : 0,
            $cat === 10 => $joker || $run(5) ? 40 : 0,
            $cat === 11 => $n[0] === 5 ? 50 : 0,
            default => $sum,
        };
    }

    /** Päť rovnakých, keď políčko Päť rovnakých už má 50 bodov. */
    private function joker(int $no): bool
    {
        return $this->g['dice'] && count(array_unique($this->g['dice'])) === 1 && ($this->g['sheet'][$no][11] ?? 0) === 50;
    }

    /** @return array<int,int> voľné políčka hráča a body, ktoré by za kocky dostal */
    private function options(int $no): array
    {
        $g = $this->g;
        $free = array_values(array_diff($g['cats'], array_keys($g['sheet'][$no])));
        $joker = $this->joker($no);
        $own = $joker ? $g['dice'][0] - 1 : null;
        if ($joker && in_array($own, $free, true)) {
            $free = [$own]; // ako pri klasických pravidlách má prednosť vlastné číslo
        }
        $out = [];
        foreach ($free as $cat) {
            $out[$cat] = self::score($cat, $g['dice'], $joker);
        }
        return $out;
    }

    private function roll(int $no, array $keep): void
    {
        $g = &$this->g;
        for ($i = 0; $i < 5; $i++) {
            if (!$g['rolls'] || !in_array($i, $keep, true)) {
                $g['dice'][$i] = random_int(1, 6);
            }
        }
        ksort($g['dice']);
        $g['keep'] = $g['rolls'] ? $keep : [];
        $g['rolls']++;
        $this->log($no, 'roll', ['dice' => $g['dice'], 'x' => $g['rolls']]);
        if (count(array_unique($g['dice'])) === 1) {
            $this->say($no, 'wow', 80);
        }
        $this->turn($no);
    }

    private function fill(int $no, int $cat): void
    {
        $g = &$this->g;
        $p = $this->options($no)[$cat];
        $more = $this->joker($no) ? 100 : 0;
        $g['sheet'][$no][$cat] = $p;
        $g['extra'][$no] += $more;
        $g['last'] = ['no' => $no, 'cat' => $cat];
        $g['pts'][$no] = $this->total($no);
        $this->log($no, 'fill', ['cat' => $cat, 'p' => $p, 'more' => $more]);
        if (!$p) {
            $this->say($no, 'zero', 30);
        }
        $this->pass($no);
    }

    private function pass(int $no): void
    {
        $g = &$this->g;
        $wait = array_values(array_filter($this->nos(), fn($x) => count($g['sheet'][$x]) < count($g['cats'])));
        if (!$wait) {
            $this->over($this->best());
            return;
        }
        // Všetci majú rovnako veľa ťahov, ide sa stále dokola.
        $least = min(array_map(fn($x) => count($g['sheet'][$x]), $wait));
        $g['rolls'] = 0;
        $g['keep'] = [];
        $this->turn(self::after($no, array_values(array_filter($wait, fn($x) => count($g['sheet'][$x]) === $least))), null, 1300);
    }

    private function top(int $no): int
    {
        return array_sum(array_intersect_key($this->g['sheet'][$no], array_flip(range(0, 5))));
    }

    private function total(int $no): int
    {
        return array_sum($this->g['sheet'][$no]) + $this->g['extra'][$no] + ($this->top($no) >= self::BONUS_FROM ? self::BONUS : 0);
    }

    private function skip(int $no): void
    {
        if (!$this->g['rolls']) {
            $this->roll($no, []);
            if (!$this->seats[$no]['sit_out']) {
                return;
            }
        }
        $this->fill($no, $this->choice($no, $this->g['dice'])[0]);
    }

    /** Najlepšie voľné políčko pre kocky. @return array{0:int,1:float} políčko a jeho cena */
    private function choice(int $no, array $dice): array
    {
        $best = [0, -INF];
        $old = $this->g['dice'];
        $this->g['dice'] = $dice;
        // Koľko sa za políčko priemerne získa: menej ako priemer znamená, že ho je škoda minúť.
        foreach ($this->options($no) as $cat => $p) {
            $v = $p - [2, 5, 8, 11, 14, 17, 21, 13, 21, 18, 20, 12, 22][$cat] + ($cat < 6 && $p >= 3 * ($cat + 1) ? 6 : 0);
            if ($v > $best[1]) {
                $best = [$cat, (float)$v];
            }
        }
        $this->g['dice'] = $old;
        return $best;
    }

    private function bot(int $no, int $stars): void
    {
        $g = $this->g;
        if (!$g['rolls']) {
            $this->roll($no, []);
            return;
        }
        [$cat, $now] = $this->choice($no, $g['dice']);
        if ($g['rolls'] < 3) {
            $tries = [0, 4, 14, 36][$stars];
            $top = [$now + 1, null];
            $seen = [];
            for ($mask = 0; $mask < 31; $mask++) {
                $keep = array_values(array_filter(range(0, 4), fn($i) => $mask >> $i & 1));
                $held = array_map(fn($i) => $g['dice'][$i], $keep);
                sort($held);
                if (isset($seen[$key = implode($held)])) {
                    continue;
                }
                $seen[$key] = 1;
                for ($k = 0, $sum = 0; $k < $tries; $k++) {
                    $dice = $held;
                    while (count($dice) < 5) {
                        $dice[] = mt_rand(1, 6);
                    }
                    $sum += $this->choice($no, $dice)[1];
                }
                if ($sum / $tries > $top[0]) {
                    $top = [$sum / $tries, $keep];
                }
            }
            if ($top[1] !== null) {
                $this->roll($no, $top[1]);
                return;
            }
        }
        $this->fill($no, $cat);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = $this->g;
        $this->mine($no);
        if ($what === 'roll') {
            if ($g['rolls'] >= 3) {
                throw new GameError('Tretí hod už bol, vyberte políčko.');
            }
            $keep = array_values(array_filter(range(0, 4), fn($i) => str_contains(is_string($in['keep'] ?? null) ? $in['keep'] : '', (string)$i)));
            if (count($keep) === 5 && $g['rolls']) {
                throw new GameError('Držíte všetky kocky, vyberte políčko.');
            }
            $this->roll($no, $keep);
        } elseif ($what === 'fill') {
            $cat = (int)($in['cat'] ?? -1);
            if (!$g['rolls'] || !isset($this->options($no)[$cat])) {
                throw new GameError($g['rolls'] ? 'Toto políčko teraz vyplniť nemôžete.' : 'Najprv hoďte kockami.');
            }
            $this->fill($no, $cat);
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function left(int $no, int $next): void
    {
        unset($this->g['sheet'][$no], $this->g['extra'][$no]);
        if ($this->g['turn'] === $no) {
            $this->pass($no);
        }
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['cats' => $g['cats'], 'sheet' => array_map(fn($s) => (object)$s, $g['sheet']), 'top' => array_map($this->top(...), array_combine($this->nos(), $this->nos())), 'extra' => $g['extra'], 'dice' => $g['dice'], 'keep' => $g['keep'], 'rolls' => $g['rolls'], 'last' => $g['last']];
    }

    private function legal(int $me): ?array
    {
        return $this->g['turn'] === $me ? ['roll' => $this->g['rolls'] < 3, 'fill' => (object)($this->g['rolls'] ? $this->options($me) : [])] : null;
    }
}
