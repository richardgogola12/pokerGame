<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Žarty pri stole: trest pre porazeného, zafúľaný obrázok, opitosť a sliepka. Na karty ani na výsledok nemajú vplyv.
 * Zakladateľ ich môže vypnúť (stĺpec fun). Používa ich Seating, teda všetky hry.
 */
trait Pranks
{
    /** Zavolá sa pri každom novom rozdaní: fľaky uschnú a občas pribehne sliepka. */
    private function prankDeal(): void
    {
        $sec = intdiv($this->now, 1000);
        foreach ($this->seats as $no => $s) {
            // Vajce si človek zotrie sám, ostatné drží do ďalšieho rozdania, najmenej však 20 sekúnd.
            $keep = ($s['dirt'] ?? '') === '🥚' && !$s['is_bot'] ? 180 : 20;
            if (($s['dirt'] ?? '') !== '' && $s['dirt_at'] <= $sec - $keep) {
                $this->seats[$no]['dirt'] = '';
            }
        }
        if ($this->t['fun'] && $this->t['hen_at'] < $this->now - Prank::HEN_EVERY * 1000 && random_int(1, Prank::HEN_CHANCE) === 1) {
            $this->releaseHen(random_int(2500, 9000));
        }
    }

    private function releaseHen(int $delay): void
    {
        $this->t['hen_id'] = random_int(1, 2_000_000_000);
        $this->t['hen_at'] = $this->now + $delay;
        $this->t['hen_prize'] = 5 * random_int(4, 12);
        $this->t['hen_by'] = null;
        $this->changed = true;
    }

    /**
     * @param int[] $winners miesta, ktoré vyhrali
     * @param int[] $losers miesta, ktoré prehrali
     * @param array<int,int> $punish porazený => kto mu vyberá trest
     */
    private function prankResult(array $winners, array $losers, array $punish): void
    {
        foreach ($winners as $no) {
            $this->seats[$no]['wear'] = '';
            $this->seats[$no]['losses'] = $this->seats[$no]['pick_by'] = 0;
        }
        if (!$this->t['fun']) {
            return;
        }
        foreach ($losers as $no) {
            $n = ($this->seats[$no]['losses'] ?? 0) + 1;
            $this->seats[$no]['losses'] = $this->seats[$no]['is_bot'] && $n >= 2 * Prank::DRUNK ? 0 : min(100, $n);
        }
        foreach ($punish as $no => $by) {
            // Trest platí hneď, človek ho môže chvíľu zmeniť podľa seba.
            $this->seats[$no]['wear'] = array_rand(Prank::WEAR);
            $human = !$this->seats[$by]['is_bot'];
            $this->seats[$no]['pick_by'] = $human ? $this->seats[$by]['user_id'] : 0;
            $this->seats[$no]['pick_until'] = $human ? intdiv($this->now, 1000) + Prank::PICK : 0;
        }
        $this->changed = true;
    }

    private function soil(int $no, string $item): void
    {
        if ($this->t['fun'] && in_array($item, Prank::DIRT, true)) {
            $this->seats[$no]['dirt'] = $item;
            $this->seats[$no]['dirt_at'] = intdiv($this->now, 1000);
        }
    }

    /** Čo na hráčovi vidno. $viewer je ten, kto sa pozerá. */
    private function prankSeat(int $no, int $viewer): ?array
    {
        $s = $this->seats[$no] ?? null;
        if (!$s || !$this->t['fun']) {
            return null;
        }
        return array_filter([
            'wear' => $s['wear'] ?? '', 'dirt' => $s['dirt'] ?? '', 'dirtAt' => ($s['dirt'] ?? '') !== '' ? $s['dirt_at'] : 0,
            'drunk' => ($s['losses'] ?? 0) >= Prank::DRUNK, 'pick' => ($s['pick_by'] ?? 0) === $viewer && $s['pick_until'] > intdiv($this->now, 1000),
        ]) ?: null;
    }

    private function prankTable(): array
    {
        $t = $this->t;
        $hen = null;
        if ($t['fun'] && $t['hen_id'] && $t['hen_at'] > $this->now - Prank::HEN_RUN) {
            $hen = ['id' => $t['hen_id'], 'in' => $t['hen_at'] - $this->now, 'prize' => $t['hen_prize'],
                'by' => $t['hen_by'] ? (string)Db::value('SELECT username FROM poker_game_users WHERE id=?', [$t['hen_by']]) : null];
        }
        return ['fun' => (bool)$t['fun'], 'hen' => $hen];
    }

    public function punish(int $userId, int $no, string $wear): void
    {
        $this->mySeat($userId);
        $s = $this->seats[$no] ?? null;
        if (!isset(Prank::WEAR[$wear])) {
            throw new GameError('Taký trest nepoznáme.');
        }
        if (!$s || ($s['pick_by'] ?? 0) !== $userId || $s['wear'] === '' || $s['pick_until'] <= intdiv($this->now, 1000)) {
            throw new GameError('Trest sa už vybrať nedá.');
        }
        $this->seats[$no]['wear'] = $wear;
        $this->seats[$no]['pick_by'] = 0;
        $this->changed = true;
    }

    public function wipe(int $userId): void
    {
        $this->seats[$this->mySeat($userId)]['dirt'] = '';
        $this->changed = true;
    }

    public function water(int $userId): void
    {
        $this->seats[$this->mySeat($userId)]['losses'] = 0;
        $this->changed = true;
    }

    /** Sliepku má ten, čo ju ťukol prvý. Stôl je zamknutý, takže druhý už neuspeje. */
    public function hen(int $userId, int $id): void
    {
        $no = $this->mySeat($userId);
        $t = $this->t;
        if (!$t['fun'] || !$id || $t['hen_id'] !== $id || $t['hen_at'] > $this->now + 500 || $t['hen_at'] < $this->now - Prank::HEN_RUN) {
            throw new GameError('Sliepka už ušla.');
        }
        if ($t['hen_by']) {
            throw new GameError('Sliepku už niekto chytil.');
        }
        $this->t['hen_by'] = $userId;
        Wallet::add($userId, (int)$t['hen_prize'], 'hen', $t['id']);
        $this->post($no, 'hen', (string)$t['hen_prize']);
    }
}
