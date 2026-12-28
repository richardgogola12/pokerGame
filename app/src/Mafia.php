<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Mafia: v noci mafia vyberie obeť, cez deň sa mesto radí a hlasovaním posiela niekoho preč. */
final class Mafia
{
    use PartyGame;

    private const KIND = 'mafia';
    public const MIN_SEATS = 4;
    public const MAX_SEATS = 9;
    public const SEATS = 7;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Kto vypadne', ['ukáže svoju rolu', 'svoju rolu neprezradí'], 0]];
    public const TIMES = [60, 120, 180, 300];
    public const TIME = 120;
    public const TIME_LABEL = 'Čas na debatu';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const NIGHT = 40;
    public const VOTE = 35;
    public const ROLES = ['mafia' => 'Mafia', 'doktor' => 'Doktor', 'detektiv' => 'Detektív', 'obcan' => 'Občan'];
    private const XP = 14;
    private const LOG = 50;
    private const LINES = [];

    /**
     * Stav v $g: hide (rola vyradeného sa neukazuje), roles [miesto => rola], dead [miesto => kto alebo čo ho vyradilo], picks [miesto => vybraté miesto, 0 = nikto], saved (koho chránil doktor naposledy),
     * known [miesto => je mafia] (čo zistil detektív), news (čo sa stalo), shown.
     */
    private function begin(array $nos): void
    {
        $n = count($nos);
        $roles = ['mafia', 'detektiv'];
        if ($n > 4) {
            $roles[] = 'doktor';
        }
        if ($n > 6) {
            $roles[] = 'mafia';
        }
        $roles = array_pad($roles, $n, 'obcan');
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$roles[$i], $roles[$j]] = [$roles[$j], $roles[$i]];
        }
        $this->g += ['hide' => (bool)$this->t['mode'], 'roles' => array_combine($nos, $roles), 'dead' => [], 'picks' => [], 'saved' => 0, 'known' => [], 'news' => null];
        $this->g['round'] = 0;
        $this->phase('roles', 9000, 'Mafia začína, pozrite si svoju rolu.');
    }

    /** @return int[] */
    private function alive(): array
    {
        return array_values(array_diff($this->nos(), array_keys($this->g['dead'])));
    }

    /** @return int[] živí hráči, na ktorých sa čaká */
    private function busy(): array
    {
        return array_values(array_intersect($this->awake(), $this->alive()));
    }

    private function night(): void
    {
        $this->g['round']++;
        $this->g['picks'] = [];
        $this->phase('night', self::NIGHT * 1000, 'Mesto zaspáva. Vyberte si.');
        $this->log(0, 'night', ['round' => $this->g['round']]);
        $this->flow();
    }

    private function flow(): void
    {
        $s = $this->r['stage'];
        if (in_array($s, ['night', 'day', 'vote'], true) && !array_diff($this->busy(), array_keys($this->g['picks']))) {
            $this->tock();
        }
    }

    private function late(): void
    {
        foreach (array_diff($this->busy(), array_keys($this->g['picks'])) as $no) {
            $this->mark($no);
        }
    }

    private function tock(): void
    {
        $g = &$this->g;
        switch ($this->r['stage']) {
            case 'roles':
                $this->night();
                break;
            case 'night':
                $this->late();
                $this->dawn();
                break;
            case 'dawn':
                $g['picks'] = [];
                $this->phase('day', $this->t['turn_time'] * 1000);
                $this->flow();
                break;
            case 'day':
                $g['picks'] = [];
                $this->phase('vote', self::VOTE * 1000, 'Hlasujte, kto z mesta odíde.');
                $this->flow();
                break;
            case 'vote':
                $this->late();
                $this->verdict();
                break;
            default:
                $this->night();
        }
    }

    /** Najčastejšia voľba, pri rovnosti null. */
    private static function most(array $picks): ?int
    {
        $n = array_count_values(array_filter($picks));
        if (!$n) {
            return null;
        }
        $top = array_keys($n, max($n), true);
        return count($top) === 1 ? $top[0] : null;
    }

    private function dawn(): void
    {
        $g = &$this->g;
        $by = [];
        foreach ($g['picks'] as $no => $who) {
            $by[$g['roles'][$no]][] = $who;
        }
        $kills = array_values(array_filter($by['mafia'] ?? []));
        // Keď sa dvaja z mafie nezhodnú, rozhodne náhoda.
        $victim = $kills ? $kills[random_int(0, count($kills) - 1)] : null;
        $saved = $by['doktor'][0] ?? 0;
        $g['saved'] = $saved;
        if ($who = $by['detektiv'][0] ?? 0) {
            $g['known'][$who] = $g['roles'][$who] === 'mafia';
        }
        if ($victim !== null && $victim !== $saved) {
            $this->out($victim, 'mafia');
            $g['news'] = ['kind' => 'killed', 'who' => $victim, 'role' => $g['hide'] ? null : $g['roles'][$victim]];
        } else {
            $g['news'] = ['kind' => $victim === null ? 'quiet' : 'saved'];
            $this->log(0, $victim === null ? 'quiet' : 'saved');
        }
        if (!$this->settled()) {
            $this->phase('dawn', 7000, 'Mesto sa zobudilo.');
        }
    }

    private function out(int $no, string $how): void
    {
        $this->g['dead'][$no] = $how;
        $this->log($no, $how === 'mafia' ? 'killed' : 'hanged', ['role' => $this->g['hide'] ? null : $this->g['roles'][$no]]);
    }

    private function verdict(): void
    {
        $g = &$this->g;
        $who = self::most($g['picks']);
        // Kto má viac hlasov ako všetci ostatní aj ako „nikto“, odchádza.
        $none = count(array_filter($g['picks'], fn($p) => $p === 0));
        if ($who !== null && count(array_keys($g['picks'], $who, true)) > $none) {
            $this->out($who, 'mesto');
            $g['news'] = ['kind' => 'hanged', 'who' => $who, 'role' => $g['hide'] ? null : $g['roles'][$who], 'votes' => (object)$g['picks']];
        } else {
            $g['news'] = ['kind' => 'nobody', 'votes' => (object)$g['picks']];
            $this->log(0, 'nobody');
        }
        if (!$this->settled()) {
            $this->phase('verdict', 8000);
        }
    }

    /** Skončila sa hra? */
    private function settled(): bool
    {
        $g = &$this->g;
        $alive = $this->alive();
        $bad = array_filter($alive, fn($no) => $g['roles'][$no] === 'mafia');
        if ($bad && 2 * count($bad) < count($alive)) {
            return false;
        }
        $side = (bool)$bad;
        $win = array_values(array_filter($this->nos(), fn($no) => ($g['roles'][$no] === 'mafia') === $side));
        foreach ($win as $no) {
            $g['pts'][$no] = 1;
        }
        $g['side'] = $side ? 'mafia' : 'mesto';
        $this->log(0, 'side', ['side' => $g['side']]);
        $this->over($win, array_map(fn($r) => self::ROLES[$r], $g['roles']), 14000);
        return true;
    }

    /** Koho môže hráč práve vybrať. @return int[] */
    private function targets(int $me): array
    {
        $g = $this->g;
        $alive = $this->alive();
        if ($this->r['stage'] === 'vote') {
            return array_values(array_diff($alive, [$me]));
        }
        return match ($g['roles'][$me]) {
            'mafia' => array_values(array_filter($alive, fn($no) => $g['roles'][$no] !== 'mafia')),
            'doktor' => array_values(array_diff($alive, [$g['saved']])),
            'detektiv' => array_values(array_diff($alive, [$me, ...array_keys($g['known'])])),
            default => array_values(array_diff($alive, [$me])),
        };
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if (isset($g['dead'][$no])) {
            throw new GameError('Už ste mimo hry, môžete sa iba pozerať.');
        }
        $s = $this->r['stage'];
        if ($what === 'ready' && $s === 'day') {
            $g['picks'][$no] = 1;
        } elseif ($what === 'pick' && ($s === 'night' || $s === 'vote')) {
            $to = (int)($in['to'] ?? 0);
            if (!in_array($to, $this->targets($no), true) && !($to === 0 && $s === 'vote')) {
                throw new GameError('Tohto hráča vybrať nemôžete.');
            }
            if ($s === 'night' && $g['roles'][$no] === 'detektiv' && isset($g['picks'][$no])) {
                throw new GameError('Túto noc ste už niekoho preverili.');
            }
            $g['picks'][$no] = $to;
        } else {
            throw new GameError('Na toto je už neskoro.');
        }
        $this->flow();
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r) {
            $this->flow();
        }
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        unset($g['roles'][$no], $g['dead'][$no], $g['picks'][$no], $g['known'][$no]);
        $g['picks'] = array_filter($g['picks'], fn($p) => $p !== $no);
        if ($this->r['stage'] === 'done' || $this->settled()) {
            return;
        }
        $this->flow();
    }

    /** Vyradení mlčia a v noci mlčia všetci, inak by sa hra prezradila v správach. */
    public static function hush(int $tableId, int $userId): void
    {
        $e = new self($tableId, false);
        if (!$e->r || $e->r['stage'] === 'done') {
            return;
        }
        $no = $e->seatOf($userId);
        if ($no === null || !$e->dealt($no) || isset($e->g['dead'][$no])) {
            throw new GameError('Do debaty sa môžu zapojiť iba hráči, ktorí sú ešte v hre.');
        }
        if ($e->r['stage'] === 'night') {
            throw new GameError('V noci mesto spí, písať sa dá až ráno.');
        }
    }

    private function badge(int $no): array
    {
        return ['dead' => isset($this->g['dead'][$no]), 'ready' => isset($this->g['picks'][$no]) && in_array($this->r['stage'], ['night', 'day', 'vote'], true)];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $over = $this->r['stage'] === 'done';
        $mine = $me === null ? null : $g['roles'][$me];
        $gone = $me !== null && isset($g['dead'][$me]);
        $roles = [];
        foreach ($g['roles'] as $no => $role) {
            // Vlastnú rolu vidí každý, mafia sa pozná navzájom, vyradený už vidí všetko.
            if ($over || $gone || $no === $me || ($mine === 'mafia' && $role === 'mafia') || (isset($g['dead'][$no]) && !$g['hide'])) {
                $roles[$no] = $role;
            }
        }
        $pals = [];
        if ($mine === 'mafia' && $this->r['stage'] === 'night') {
            $pals = array_filter($g['picks'], fn($no) => $g['roles'][$no] === 'mafia', ARRAY_FILTER_USE_KEY);
        }
        return [
            'role' => $mine, 'roles' => (object)$roles, 'pals' => (object)$pals, 'known' => (object)($mine === 'detektiv' ? $g['known'] : []), 'pick' => $me === null ? null : $g['picks'][$me] ?? null,
            'news' => $g['news'], 'gone' => $gone, 'side' => $g['side'] ?? null, 'count' => array_count_values($g['roles'])['mafia'] ?? 0,
        ];
    }

    private function legal(int $me): ?array
    {
        $s = $this->r['stage'];
        if (isset($this->g['dead'][$me]) || !in_array($s, ['night', 'day', 'vote'], true)) {
            return null;
        }
        return $s === 'day' ? ['do' => 'day'] : ['do' => $s, 'to' => $this->targets($me)];
    }
}
