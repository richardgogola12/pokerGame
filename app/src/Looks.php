<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Vzhľad stola, ktorý si volí každý hráč sám. Farby sú v assets/css/app.css. */
final class Looks
{
    public const OPTIONS = [
        'felt' => ['petrol' => 'Petrolejové', 'zelene' => 'Zelené', 'modre' => 'Modré', 'vinove' => 'Vínové', 'grafit' => 'Grafitové'],
        'card_back' => ['pruhy' => 'Červené pruhy', 'modre' => 'Modré pruhy', 'kara' => 'Zlaté káro', 'bodky' => 'Bodky', 'noc' => 'Nočné'],
        'chip_set' => ['klasik' => 'Klasické', 'pastel' => 'Pastelové', 'kasino' => 'Kasínové'],
    ];
    private const TITLES = ['felt' => 'Plátno stola', 'card_back' => 'Rub kariet', 'chip_set' => 'Žetóny'];

    public static function classes(array $user): string
    {
        $out = [];
        foreach (self::OPTIONS as $key => $values) {
            $v = $user[$key] ?? '';
            $out[] = "$key-" . (isset($values[$v]) ? $v : array_key_first($values));
        }
        return implode(' ', $out);
    }

    public static function save(int $userId, array $in): void
    {
        $row = [];
        foreach (self::OPTIONS as $key => $values) {
            if (isset($in[$key]) && is_string($in[$key]) && isset($values[$in[$key]])) {
                $row[$key] = $in[$key];
            }
        }
        if ($row) {
            Db::update('users', $userId, $row);
        }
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
    <label><input type="radio" name="<?= $key ?>" value="<?= $v ?>"<?= $user[$key] === $v ? ' checked' : '' ?>><span class="swatch <?= "$key-$v" ?>"><i></i></span><?= $label ?></label>
    <?php endforeach ?></fieldset>
  <?php endforeach ?>
  <button class="btn btn-primary">Uložiť vzhľad</button>
</form>
        <?php
    }
}
