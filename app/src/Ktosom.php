<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Kto som: každý má na čele postavu, ktorú vidia všetci okrem neho, a otázkami na áno a nie zisťuje, kto je. */
final class Ktosom
{
    use PartyGame;

    private const KIND = 'ktosom';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 5;
    public const STAKES = [0, 10, 50, 100, 500, 1000];
    public const FORM = ['mode' => ['Otázky a odpovede', ['píšeme si v hre', 'rozprávame sa naživo'], 0], 'goal' => ['Počet kôl', [1 => '1', 2 => '2', 3 => '3'], 1]];
    public const TIMES = [45, 60, 90];
    public const TIME = 60;
    public const TIME_LABEL = 'Čas na otázku';
    public const BOTLESS = true;
    public const MAX_MISSED = 2;
    public const ANSWER = 25;
    public const LAPS = 20;                // koľkokrát sa hráči vystriedajú, kým sa kolo ukončí
    private const XP = 10;
    private const LOG = 60;
    private const LINES = [];

    /** Stav v $g: aloud, of, used, hero [miesto => meno], done [miesta v poradí uhádnutia], ask (otázka), says [miesto => y|n|x], notes [miesto => [[otázka, odpoveď]]], laps, tries (hádanie v tomto ťahu), shown. */
    private function begin(array $nos): void
    {
        $this->g += ['aloud' => (bool)$this->t['mode'], 'of' => (int)$this->t['goal'], 'used' => []];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $this->latecomers();
        $all = Texty::heroes();
        $hero = [];
        foreach ($this->nos() as $no) {
            do {
                $i = random_int(0, count($all) - 1);
            } while (in_array($i, $g['used'], true) && count($g['used']) < count($all));
            $g['used'][] = $i;
            $hero[$no] = $all[$i];
        }
        $g = ['hero' => $hero, 'done' => [], 'ask' => null, 'says' => [], 'notes' => array_fill_keys(array_keys($hero), []), 'laps' => 0, 'shown' => null] + $g;
        $g['round']++;
        $this->log(0, 'deal');
        $nos = $this->nos();
        $this->go($nos[array_rand($nos)], 3000);
    }

    /** @return int[] kto ešte nevie, kým je */
    private function lost(): array
    {
        return array_values(array_diff($this->nos(), $this->g['done']));
    }

    private function go(int $no, int $pause = 0): void
    {
        $this->g['ask'] = null;
        $this->g['says'] = [];
        $this->turn($no, null, $pause, 'ask', 'Ste na rade s otázkou, kto ste.');
    }

    private function onward(int $no): void
    {
        $g = &$this->g;
        $lost = $this->lost();
        // Posledný už súpera nemá, dvaja hrajú, kým neuhádne prvý.
        if (count($lost) < 2 || $g['laps'] > self::LAPS * count($g['players'])) {
            $this->reveal();
            return;
        }
        $g['laps']++;
        $this->go(self::after($no, $lost));
    }

    private function reveal(): void
    {
        $g = &$this->g;
        $n = count($g['players']);
        $gain = array_fill_keys($this->nos(), 0);
        foreach ($g['done'] as $i => $no) {
            if (isset($gain[$no])) {
                $gain[$no] = max(1, $n - $i);
                $g['pts'][$no] += $gain[$no];
            }
        }
        $g['shown'] = ['gain' => (object)$gain];
        $this->phase('show', 9000);
    }

    private function skip(int $no): void
    {
        $this->log($no, 'time');
        $this->onward($no);
    }

    private function tock(): void
    {
        $g = $this->g;
        if ($this->r['stage'] === 'answer') {
            foreach ($this->jury() as $no) {
                $this->mark($no);
            }
            $this->count(true);
        } elseif ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->deal();
        }
    }

    /** Kto ešte neodpovedal na otázku. @return int[] */
    private function jury(): array
    {
        return array_values(array_diff($this->awake(), [$this->g['who'] ?? 0], array_keys($this->g['says'])));
    }

    private function count(bool $late = false): void
    {
        $g = &$this->g;
        if ($this->r['stage'] !== 'answer' || ($this->jury() && !$late)) {
            return;
        }
        $n = array_count_values($g['says']) + ['y' => 0, 'n' => 0];
        $how = $n['y'] > $n['n'] ? 'y' : ($n['n'] > $n['y'] ? 'n' : 'x');
        $who = $g['who'];
        $g['notes'][$who][] = [$g['ask'], $how];
        $g['notes'][$who] = array_slice($g['notes'][$who], -30);
        $this->log($who, 'told', ['ask' => $g['ask'], 'how' => $how]);
        // Po áno sa pýta ďalej ten istý hráč, po nejasnej odpovedi tiež.
        $how === 'n' ? $this->onward($who) : $this->go($who);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($what === 'answer' && $this->r['stage'] === 'answer' && $no !== $g['who']) {
            if (!in_array($in['say'] ?? '', ['y', 'n', 'x'], true)) {
                throw new GameError('Vyberte odpoveď.');
            }
            $g['says'][$no] = $in['say'];
            $this->count();
            return;
        }
        $this->mine($no);
        if ($what === 'ask' && !$g['aloud']) {
            $g['ask'] = self::text($in, 'text', 100);
            $g['who'] = $no;
            $g['says'] = [];
            $this->phase('answer', self::ANSWER * 1000);
            foreach ($this->jury() as $o) {
                $this->notify($o, 'turn', "{$this->seats[$no]['username']} sa pýta, kto je. Odpovedzte.");
            }
            if (!$this->jury()) {
                $this->count(true);
            }
        } elseif ($what === 'told' && $g['aloud']) {
            $yes = ($in['say'] ?? '') === 'y';
            $yes ? $this->go($no) : $this->onward($no);
        } elseif ($what === 'guess') {
            $text = self::text($in, 'text', 60);
            if (Texty::person($text, $g['hero'][$no])) {
                $g['done'][] = $no;
                $this->log($no, 'hit', ['hero' => $g['hero'][$no]]);
            } else {
                $g['notes'][$no][] = ["Som $text?", 'n'];
                $this->log($no, 'miss', ['text' => $text]);
            }
            $this->onward($no);
        } elseif ($what === 'pass') {
            $this->onward($no);
        } else {
            throw new GameError('Toto teraz spraviť nemôžete.');
        }
    }

    private function paused(int $no, bool $out): void
    {
        if ($out && $this->r && $this->r['stage'] === 'answer') {
            $this->count();
        } elseif ($out && $this->r && $this->g['turn'] === $no) {
            $this->r['act_at'] = min($this->r['act_at'], $this->now);
        }
    }

    private function left(int $no, int $next): void
    {
        $g = &$this->g;
        $asked = $this->r['stage'] === 'answer' && $g['who'] === $no;
        unset($g['hero'][$no], $g['notes'][$no], $g['says'][$no]);
        $g['done'] = array_values(array_diff($g['done'], [$no]));
        if ($this->r['stage'] === 'show') {
            return;
        }
        if (count($this->lost()) < 2) {
            $this->reveal();
        } elseif ($asked || $g['turn'] === $no) {
            $this->go(self::after($no, $this->lost()));
        } else {
            $this->count();
        }
    }

    private function badge(int $no): array
    {
        return ['found' => in_array($no, $this->g['done'], true), 'told' => isset($this->g['says'][$no])];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        $hero = array_map(fn($h) => explode('/', $h)[0], $g['hero']);
        foreach ($hero as $no => $h) {
            // Vlastnú postavu hráč nevidí, kým ju neuhádne. Divák nevidí žiadnu.
            if ($this->r['stage'] !== 'show' && $this->r['stage'] !== 'done' && !in_array($no, $g['done'], true) && ($me === null || $no === $me)) {
                $hero[$no] = null;
            }
        }
        return [
            'of' => $g['of'], 'aloud' => $g['aloud'], 'hero' => (object)$hero, 'ask' => $g['ask'], 'who' => $this->r['stage'] === 'answer' ? $g['who'] : null, 'say' => $me === null ? null : $g['says'][$me] ?? null,
            'notes' => $me === null ? [] : $g['notes'][$me], 'shown' => $g['shown'],
        ];
    }

    private function legal(int $me): ?array
    {
        return $this->r['stage'] === 'answer' ? ($me === $this->g['who'] ? null : ['do' => 'answer']) : ($this->g['turn'] === $me ? ['do' => 'ask'] : null);
    }
}
