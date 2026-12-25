<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Vzhľad stola, ktorý si volí každý hráč sám. Farby sú v assets/css/app.css. */
final class Looks
{
    public const OPTIONS = [
        'casino' => ['klub' => 'Klub', 'pivnica' => 'Vínna pivnica', 'lod' => 'Výletná loď', 'tatry' => 'Tatry', 'vegas' => 'Las Vegas', 'monako' => 'Monako', 'vesmir' => 'Vesmír'],
        'felt' => ['petrol' => 'Petrolejové', 'zelene' => 'Zelené', 'modre' => 'Modré', 'vinove' => 'Vínové', 'grafit' => 'Grafitové'],
        'card_back' => ['pruhy' => 'Červené pruhy', 'modre' => 'Modré pruhy', 'kara' => 'Zlaté káro', 'bodky' => 'Bodky', 'noc' => 'Nočné'],
        'chip_set' => ['klasik' => 'Klasické', 'pastel' => 'Pastelové', 'kasino' => 'Kasínové'],
    ];
    /** Od ktorej úrovne sa dá kasíno zapnúť. */
    public const CASINO_LEVEL = ['klub' => 1, 'pivnica' => 2, 'lod' => 4, 'tatry' => 7, 'vegas' => 10, 'monako' => 14, 'vesmir' => 20];
    private const TITLES = ['casino' => 'Kasíno', 'felt' => 'Plátno stola', 'card_back' => 'Rub kariet', 'chip_set' => 'Žetóny'];

    public static function classes(array $user): string
    {
        $out = [];
        foreach (self::OPTIONS as $key => $values) {
            $v = $user[$key] ?? '';
            $out[] = "$key-" . (isset($values[$v]) ? $v : array_key_first($values));
        }
        return implode(' ', $out);
    }

    public static function open(string $casino, int $xp): bool
    {
        return Level::of($xp) >= (self::CASINO_LEVEL[$casino] ?? PHP_INT_MAX);
    }

    public static function save(array $user, array $in): void
    {
        $row = [];
        foreach (self::OPTIONS as $key => $values) {
            if (isset($in[$key]) && is_string($in[$key]) && isset($values[$in[$key]])) {
                $row[$key] = $in[$key];
            }
        }
        if (isset($row['casino']) && !self::open($row['casino'], $user['xp'])) {
            throw new GameError('Toto kasíno ešte nemáte odomknuté.');
        }
        if ($row) {
            Db::update('users', $user['id'], $row);
        }
    }

    /** Výber kasína priamo pri stole. */
    public static function casinos(array $user): void
    {
        echo '<div class="casinos">';
        foreach (self::OPTIONS['casino'] as $v => $label) {
            $open = self::open($v, $user['xp']);
            echo '<button type="button" class="casino-card casino-' . $v . '" data-casino="' . $v . '" data-level="' . self::CASINO_LEVEL[$v] . '" aria-pressed="' . ($user['casino'] === $v ? 'true' : 'false') . '"' . ($open ? '' : ' disabled') . '>'
                . '<i></i><b>' . e($label) . '</b><small' . ($open ? ' hidden' : '') . '>od úrovne ' . self::CASINO_LEVEL[$v] . '</small></button>';
        }
        echo '</div>';
    }

    public static function form(array $user): void
    {
        ?>
<form method="post" id="looks-form"><?= Security::csrfField() ?><input type="hidden" name="do" value="looks">
  <div class="looks-preview" id="looks-preview" aria-hidden="true"><div class="felt-sample">
    <span data-cards="As Kh"></span><span class="cards" id="back-sample"></span><span data-chips="6630"></span></div></div>
  <?php foreach (self::OPTIONS as $key => $values): ?>
  <fieldset class="looks-row"><legend><?= self::TITLES[$key] ?></legend>
    <?php foreach ($values as $v => $label): ?>
    <label><input type="radio" name="<?= $key ?>" value="<?= $v ?>"<?= $user[$key] === $v ? ' checked' : '' ?><?php $locked = $key === 'casino' && !self::open($v, $user['xp']); echo $locked ? ' disabled' : '' ?>><span class="swatch <?= "$key-$v" ?>"><i></i></span><?= $label ?><?= $locked ? '<small>od úrovne ' . self::CASINO_LEVEL[$v] . '</small>' : '' ?></label>
    <?php endforeach ?></fieldset>
  <?php endforeach ?>
  <button class="btn btn-primary">Uložiť vzhľad</button>
</form>
        <?php
    }
}
