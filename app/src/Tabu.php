<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Zakázané slová: jeden opisuje slovo a nesmie použiť päť zakázaných, ostatní hádajú. Od štyroch hráčov sa hrá na dve družstvá. */
final class Tabu
{
    use PartyGame;

    private const KIND = 'tabu';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 6;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Opisovanie a hádanie', ['píšeme si v hre', 'rozprávame sa naživo'], 0], 'goal' => ['Každý opisuje', [1 => 'raz', 2 => 'dvakrát', 3 => 'trikrát'], 2]];
    public const TIMES = [45, 60, 90, 120];
    public const TIME = 60;
    public const TIME_LABEL = 'Čas na opisovanie';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const SKIPS = 3;
    private const XP = 10;
    private const LOG = 40;
    private const LINES = [];

    /**
     * Stav v $g: aloud, of (koľkokrát opisuje každý), teams [miesto => 0|1] alebo null, turns [miesto => koľkokrát opisoval], who (opisuje), side (družstvo na rade),
     * word, bans, used (použité slová), skips, gain (body v tomto ťahu), done [[slovo, výsledok]], talk [[miesto, druh, text]], shown.
     */
    private function begin(array $nos): void
    {
        $g = &$this->g;
        $teams = null;
        if (count($nos) > 3) {
            foreach ($nos as $i => $no) {
                $teams[$no] = $i % 2;
            }
        }
        $g += ['aloud' => (bool)$this->t['mode'], 'of' => (int)$this->t['goal'], 'teams' => $teams, 'turns' => array_fill_keys($nos, 0), 'who' => null, 'side' => random_int(0, 1), 'used' => [], 'shown' => null];
        $g['round'] = 0;
        $this->next();
    }

    /** @return int[] hráči družstva */
    private function team(int $side): array
    {
        return array_keys($this->g['teams'] ?? [], $side, true);
    }

    private function next(): void
    {
        $g = &$this->g;
        foreach ($this->latecomers() as $no) {
            $g['turns'][$no] = max($g['turns']);
            if ($g['teams'] !== null) {
                $side = count($this->team(0)) <= count($this->team(1)) ? 0 : 1;
                $g['pts'][$no] = $g['pts'][$this->team($side)[0] ?? $no];
                $g['teams'][$no] = $side;
            }
        }
        if ($g['teams'] !== null) {
            if (!$this->team(0) || !$this->team(1)) {
                $this->over($this->best());
                return;
            }
            // Družstvá sa striedajú a majú rovnako veľa ťahov, v menšom sa niekto dostane na rad viackrát.
            $limit = 2 * $g['of'] * max(count($this->team(0)), count($this->team(1)));
            $g['side'] = 1 - $g['side'];
            $pool = $this->team($g['side']);
        } else {
            $limit = $g['of'] * count($g['players']);
            $pool = $this->nos();
        }
        if ($g['round'] >= $limit) {
            $this->finish();
            return;
        }
        $awake = array_values(array_intersect($pool, $this->awake()));
        $pool = $awake ?: $pool;
        usort($pool, fn($a, $b) => $g['turns'][$a] <=> $g['turns'][$b]);
        $g['round']++;
        $g = ['who' => $pool[0], 'word' => null, 'bans' => [], 'skips' => 0, 'gain' => 0, 'done' => [], 'talk' => [], 'shown' => null, 'limit' => $limit] + $g;
        $g['turns'][$pool[0]]++;
        $this->turn($pool[0], 20000, 0, 'ready', 'Opisujete zakázané slová.');
    }

    private function finish(): void
    {
        $this->over($this->best());
    }

    private function go(): void
    {
        $this->phase('play', $this->t['turn_time'] * 1000);
        $this->card();
    }

    private function card(): void
    {
        $g = &$this->g;
        $all = Texty::tabu();
        $left = array_values(array_diff(array_keys($all), $g['used']));
        if (!$left) {
            $g['used'] = [];
            $left = array_keys($all);
        }
        $g['word'] = $left[random_int(0, count($left) - 1)];
        $g['bans'] = $all[$g['word']];
        $g['used'][] = $g['word'];
        $g['talk'] = [];
        $g['seq']++;
        $this->changed = true;
    }

    /** Výsledok karty: 1 uhádnuté, 0 preskočené, -1 povedané zakázané slovo. */
    private function settleCard(int $how, ?int $by): void
    {
        $g = &$this->g;
        $g['done'][] = [$g['word'], $how, $by];
        $g['gain'] += $how;
        $win = $g['teams'] !== null ? $this->team($g['side']) : ($how > 0 ? [$g['who'], $by] : [$g['who']]);
        foreach ($win as $no) {
            $g['pts'][$no] = max(0, $g['pts'][$no] + $how);
        }
        $this->log($by ?? $g['who'], ['ban', 'skip', 'hit'][$how + 1], ['word' => $g['word']]);
        $this->card();
    }

    private function skip(int $no): void
    {
        // Kto mal začať opisovať a nezačal, o ťah príde.
        $this->log($no, 'time');
        $this->next();
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'play') {
            $g['shown'] = ['word' => $g['word'], 'done' => $g['done'], 'gain' => $g['gain'], 'who' => $g['who']];
            $this->phase('show', 7000);
        } else {
            $this->next();
        }
    }

    /** Kto smie hádať. */
    private function guesses(int $no): bool
    {
        $g = $this->g;
        return $no !== $g['who'] && ($g['teams'] === null || $g['teams'][$no] === $g['side']);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'ready') {
            $this->mine($no);
            $this->go();
            return;
        }
        if ($this->r['stage'] !== 'play') {
            throw new GameError('Teraz sa neháda, čaká sa na ďalší ťah.');
        }
        if (isset($in['card']) && (int)$in['card'] !== count($g['done'])) {
            throw new GameError('Toto slovo sa už skončilo.');
        }
        $describes = $no === $g['who'];
        if ($what === 'skip' && $describes) {
            if ($g['skips'] >= self::SKIPS) {
                throw new GameError('Viac slov v tomto ťahu preskočiť nemôžete.');
            }
            $g['skips']++;
            $this->settleCard(0, null);
        } elseif ($what === 'hit' && $describes && $g['aloud']) {
            $by = (int)($in['by'] ?? 0);
            if ($g['teams'] === null && !(isset($g['players'][$by]) && $by !== $no)) {
                throw new GameError('Vyberte, kto slovo uhádol.');
            }
            $this->settleCard(1, $g['teams'] === null ? $by : null);
        } elseif ($what === 'ban' && $g['aloud'] && ($describes || ($g['teams'] !== null && !$this->guesses($no)))) {
            $this->settleCard(-1, $describes ? null : $no);
        } elseif ($what === 'clue' && $describes && !$g['aloud']) {
            $text = self::text($in, 'text', 100);
            $bad = Texty::caught($text, [$g['word'], ...$g['bans']]);
            if ($bad !== null) {
                throw new GameError("Slovo „{$bad}“ použiť nesmiete, ani v inom tvare.");
            }
            $this->talk($no, 'clue', $text);
        } elseif ($what === 'guess' && $this->guesses($no) && !$g['aloud']) {
            $text = self::text($in, 'text', 40);
            if (Texty::hit($text, $g['word'])) {
                $this->settleCard(1, $no);
            } else {
                $this->talk($no, 'guess', $text);
            }
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function talk(int $no, string $kind, string $text): void
    {
        $this->g['talk'][] = [$no, $kind, $text];
        $this->g['talk'] = array_slice($this->g['talk'], -12);
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        unset($g['turns'][$no], $g['teams'][$no]);
        if ($g['teams'] !== null && (!$this->team(0) || !$this->team(1))) {
            $this->finish();
        } elseif ($g['who'] === $no) {
            $this->next();
        }
    }

    private function badge(int $no): array
    {
        return ['team' => $this->g['teams'][$no] ?? null, 'who' => $this->g['who'] === $no];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        // Kartu vidí ten, kto opisuje, a súperi, ktorí strážia zakázané slová.
        $sees = $this->r['stage'] === 'play' && $me !== null && ($me === $g['who'] || ($g['teams'] !== null && !$this->guesses($me)));
        return [
            'who' => $g['who'], 'aloud' => $g['aloud'], 'side' => $g['teams'] === null ? null : $g['side'], 'of' => $g['limit'], 'word' => $sees ? $g['word'] : null, 'bans' => $sees ? $g['bans'] : null,
            'card' => count($g['done']), 'gain' => $g['gain'], 'talk' => $g['talk'], 'skips' => self::SKIPS - $g['skips'], 'shown' => $g['shown'],
        ];
    }

    private function legal(int $me): ?array
    {
        $g = $this->g;
        if ($this->r['stage'] === 'ready') {
            return $g['who'] === $me ? ['do' => 'start'] : null;
        }
        if ($this->r['stage'] !== 'play') {
            return null;
        }
        return $g['who'] === $me ? ['do' => 'describe'] : ($this->guesses($me) ? ($g['aloud'] ? null : ['do' => 'guess']) : ($g['aloud'] ? ['do' => 'watch'] : null));
    }
}
