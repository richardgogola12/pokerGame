<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Voľba k nepovinnému ukladaniu nastavení v prehliadači. Nevyhnutné cookies súhlas nepotrebujú. */
final class Consent
{
    private const COOKIE = 'pg_consent';
    /** Po zmene účelov zvýšte, aby sa lišta spýtala znova. */
    private const TEXT = 1;
    public const DAYS = 365;

    /** @return array{0:string,1:?bool} identifikátor voľby a voľba, null ak ešte nepadla */
    private static function read(): array
    {
        $c = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($c) || !preg_match('/^(\d{1,3})\.([0-9a-f]{32})\.([01])$/D', $c, $m)) {
            return ['', null];
        }
        return [$m[2], (int)$m[1] === self::TEXT ? $m[3] === '1' : null];
    }

    public static function allowed(): ?bool
    {
        return self::read()[1];
    }

    public static function save(bool $allowed): void
    {
        Security::throttle('consent|' . Security::ip(), 60, 3600);
        $id = self::read()[0] ?: bin2hex(random_bytes(16));
        $now = time();
        // Záznam slúži na preukázanie súhlasu. Neobsahuje účet ani IP adresu a zmaže sa spolu s platnosťou voľby.
        Db::insert('consents', ['consent_id' => $id, 'text_version' => self::TEXT, 'allowed' => (int)$allowed, 'created_at' => $now]);
        Db::run('DELETE FROM poker_game_consents WHERE created_at<?', [$now - self::DAYS * 86400]);
        $value = self::TEXT . ".$id." . (int)$allowed;
        Security::cookie(self::COOKIE, $value, $now + self::DAYS * 86400);
        $_COOKIE[self::COOKIE] = $value;
    }

    /** Obe voľby vyzerajú rovnako, žiadna nesmie byť nápadnejšia. */
    public static function form(): void
    {
        ?>
<form method="post" action="legal.php?p=cookies" data-consent>
  <?= Security::csrfField() ?>
  <button class="btn btn-outline-light" name="allow" value="0">Odmietnuť</button>
  <button class="btn btn-outline-light" name="allow" value="1">Povoliť</button>
</form>
        <?php
    }

    public static function bar(): void
    {
        ?>
<section class="cookie-bar" id="cookie-bar" aria-label="Cookies">
  <div class="container">
    <p>Na prihlásenie a bezpečnosť používame nevyhnutné cookies. Ak povolíte aj nastavenia, prehliadač si zapamätá zvuk, farby a zoradenie kariet. Reklamu ani sledovanie tu nemáme. <a href="legal.php?p=cookies">Viac o cookies</a></p>
    <?php self::form() ?>
  </div>
</section>
        <?php
    }
}
