<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Postreh: obrazovka zozelenie a kto ťukne prvý, berie najviac bodov. Čas meria prehliadač od chvíle, keď sa u neho farba zmenila,
 * aby nerozhodovala rýchlosť pripojenia. Preto sa nehrá o žetóny.
 */
final class Postreh
{
    use PartyGame;

    private const KIND = 'postreh';
    public const MIN_SEATS = 2;
    public const MAX_SEATS = 8;
    public const SEATS = 4;
    public const STAKES = [0];
    public const FORM = ['goal' => ['Počet kôl', [5 => '5', 10 => '10', 15 => '15'], 10], 'mode' => ['Falošné farby', ['áno, občas blikne žltá alebo modrá', 'nie, iba čakanie na zelenú'], 0]];
    public const TIMES = [2, 3];
    public const TIME = 2;
    public const TIME_LABEL = 'Čas na ťuknutie';
    public const MAX_MISSED = 4;
    private const XP = 6;
    private const LOG = 40;
    public const FASTEST = 90;             // rýchlejšie človek nezareaguje, bol to iba tip
    public const POINTS = [3, 2, 1];
    private const LINES = ['fast' => ['Ako blesk! ⚡', '😎'], 'slow' => ['Kýchol som.', 'To bola zelená?']];
    private const ABOUT = ['', 'Na zelenú sa najprv zamyslí.', 'Reaguje ako bežný človek.', 'Prsty má nabrúsené.'];

    /** Stav v $g: of, fakes [[ms, farba]], go (kedy sa rozsvieti zelená), times [miesto => ms, -1 = ukvapené], shown. */
    private function begin(array $nos): void
    {
        $this->g += ['of' => (int)$this->t['goal'], 'tricks' => !$this->t['mode']];
        $this->g['round'] = 0;
        $this->deal();
    }

    private function deal(): void
    {
        $g = &$this->g;
        $this->latecomers();
        $wait = random_int(2500, 6500);
        $fakes = [];
        if ($g['tricks'] && $wait > 3300 && random_int(0, 1)) {
            for ($at = random_int(1600, 2600); $at < $wait - 900 && count($fakes) < 2; $at += random_int(900, 1600)) {
                $fakes[] = [$at, ['y', 'b'][random_int(0, 1)]];
            }
        }
        $g = ['fakes' => $fakes, 'go' => $this->now + $wait, 'times' => [], 'shown' => null] + $g;
        $g['round']++;
        $this->phase('ready', $wait);
    }

    private function tock(): void
    {
        $g = &$this->g;
        if ($this->r['stage'] === 'ready') {
            $go = $g['go'];
            foreach ($this->nos() as $no) {
                if ($this->seats[$no]['is_bot']) {
                    $stars = Bot::style($this->seats[$no]['username'])['stars'];
                    $g['times'][$no] = random_int(1, 100) <= 4 ? -1 : random_int([0, 380, 300, 235][$stars], [0, 800, 560, 420][$stars]);
                }
            }
            $this->phase('go', max(300, $go + $this->t['turn_time'] * 1000 + 900 - $this->now));
            $this->count(false);
        } elseif ($this->r['stage'] === 'go') {
            $this->count(true);
        } elseif ($g['round'] >= $g['of']) {
            $this->over($this->best());
        } else {
            $this->deal();
        }
    }

    /** Keď ťukli všetci alebo vypršal čas, kolo sa vyhodnotí. */
    private function count(bool $late): void
    {
        $g = &$this->g;
        $wait = array_diff($this->awake(), array_keys($g['times']));
        if ($wait && !$late) {
            return;
        }
        foreach ($wait as $no) {
            $this->mark($no);
        }
        $good = array_filter($g['times'], fn($ms) => $ms > 0);
        asort($good);
        $gain = array_map(fn($ms) => $ms < 0 ? -1 : 0, $g['times']);
        $place = 0;
        $before = null;
        foreach ($good as $no => $ms) {
            $rank = $ms === $before ? $rank : $place;
            $gain[$no] = self::POINTS[$rank] ?? 0;
            $before = $ms;
            $place++;
        }
        foreach ($gain as $no => $p) {
            $g['pts'][$no] = max(0, $g['pts'][$no] + $p);
        }
        $first = array_key_first($good);
        if ($first !== null) {
            $this->log($first, 'fast', ['ms' => $good[$first]]);
            $this->say($first, 'fast', 25);
        }
        $g['shown'] = ['times' => (object)$g['times'], 'gain' => (object)$gain];
        $this->phase('show', 4000);
    }

    private function move(int $no, string $what, array $in): void
    {
        $g = &$this->g;
        if ($what !== 'tap' || isset($g['times'][$no]) || !in_array($this->r['stage'], ['ready', 'go'], true)) {
            throw new GameError('V tomto kole ste už ťukli.');
        }
        $ms = (int)($in['ms'] ?? 0);
        // Pred zelenou, na falošnú farbu alebo rýchlejšie, ako sa dá zareagovať.
        $early = $this->r['stage'] === 'ready' || $ms < self::FASTEST;
        $g['times'][$no] = $early ? -1 : min($ms, $this->t['turn_time'] * 1000);
        if ($early) {
            $this->log($no, 'early');
        }
        if ($this->r['stage'] === 'go') {
            $this->count(false);
        }
    }

    private function paused(int $no, bool $out): void
    {
        if ($this->r && $this->r['stage'] === 'go') {
            $this->count(false);
        }
    }

    private function swappable(int $no): bool
    {
        return true;
    }

    private function left(int $no, int $next): void
    {
        unset($this->g['times'][$no]);
        if ($this->r['stage'] === 'go') {
            $this->count(false);
        }
    }

    private function badge(int $no): array
    {
        return ['tapped' => isset($this->g['times'][$no])];
    }

    private function show(?int $me): array
    {
        $g = $this->g;
        return ['of' => $g['of'], 'fakes' => $this->r['stage'] === 'ready' ? $g['fakes'] : [], 'shown' => $g['shown'], 'my' => $me === null ? null : $g['times'][$me] ?? null];
    }

    private function legal(int $me): ?array
    {
        return in_array($this->r['stage'], ['ready', 'go'], true) && !isset($this->g['times'][$me]) ? ['do' => 'tap'] : null;
    }
}
