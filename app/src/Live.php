<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Okamžité správy o zmene pri stole. Bežný webhosting nemá WebSockety, preto prehliadač položí otázku
 * a server s odpoveďou počká, kým sa pri stole niečo stane. O zmene sa dozvie z malého súboru,
 * takže čakanie nezaťažuje databázu a nedrží v nej pripojenie.
 */
final class Live
{
    /** Najdlhšie čakanie. Musí byť kratšie než limit požiadavky v ui.js. */
    private const HOLD = 8.0;
    private const STEP = 40_000;
    /** Koľko požiadaviek smie čakať naraz. Každá zaberá jeden proces PHP a na ťahy musia ostať voľné. */
    private const SLOTS = 8;

    private static function dir(): string
    {
        return APP . '/storage/live';
    }

    private static function file(int $tableId): string
    {
        return self::dir() . "/t$tableId";
    }

    /** Volá sa až po uložení zmeny, aby zobudený prehliadač čítal už nový stav. */
    public static function changed(int $tableId): string
    {
        $mark = bin2hex(random_bytes(6));
        if (is_dir(self::dir()) || @mkdir(self::dir(), 0755)) {
            @file_put_contents(self::file($tableId), $mark);
        }
        return self::mark($tableId) === '' ? '' : $mark;
    }

    /** Značka poslednej zmeny. Treba si ju zapamätať skôr, než sa číta databáza. */
    public static function mark(int $tableId): string
    {
        return is_file(self::file($tableId)) ? (string)@file_get_contents(self::file($tableId)) : '';
    }

    /**
     * Počká na zmenu alebo na čas, keď má pri stole niečo nastať (v milisekundách, 0 = nič).
     * Vráti false, ak sa čakať nedá a prehliadač sa má pýtať sám.
     */
    public static function wait(int $tableId, string $mark, int $dueAt): bool
    {
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0755)) {
            return false;
        }
        $slot = null;
        for ($i = 0; $i < self::SLOTS && !$slot; $i++) {
            $f = @fopen(self::dir() . "/cakaren$i", 'c');
            if ($f && flock($f, LOCK_EX | LOCK_NB)) {
                $slot = $f;
            }
        }
        if (!$slot) {
            return false;
        }
        Db::close();
        $end = microtime(true) + self::HOLD;
        if ($dueAt > 0) {
            // Čakajúci sa nemajú zobudiť v tej istej chvíli, prvý posunie hru a ostatných zobudí značka.
            $end = min($end, $dueAt / 1000 + random_int(0, 60) / 1000);
        }
        while (microtime(true) < $end && self::mark($tableId) === $mark) {
            usleep(self::STEP);
        }
        fclose($slot);
        return true;
    }

    /** Značky dávno opustených stolov. */
    public static function clean(): void
    {
        foreach (glob(self::dir() . '/t*') ?: [] as $f) {
            if ((int)@filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
