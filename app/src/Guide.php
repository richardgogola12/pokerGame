<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Texty o hrách: výber hry, zakladanie stola a pravidlá novších hier. */
final class Guide
{
    /** Dlaždice na výbere hry: trieda a obsah obrázka, veta pod názvom. */
    private const TILES = [
        'poker' => ['data-cards="Ks Qh As"', 'Texas Hold\'em o žetóny alebo turnaj, 2 až 9 hráčov'],
        'faraon' => ['data-seven="7c Hg Dz"', 'Sedmové karty, kto prehrá kolo, má o kartu menej, 2 až 5 hráčov'],
        'sedma' => ['data-seven="Ac 7z Tg"', 'Štyria hráči v dvojiciach, spoluhráč sedí oproti'],
        'blackjack' => ['data-cards="As Jh"', 'Celý stôl spolu proti krupiérovi, 1 až 6 hráčov'],
    ];

    public static function tiles(array $busy): void
    {
        foreach (self::TILES as $id => [$art, $text]) {
            $b = $busy[$id];
            $now = $b['tables'] ? 'Otvorené stoly: ' . $b['tables'] . ($b['people'] ? ', hráči: ' . $b['people'] : '') : 'Zatiaľ bez verejného stola';
            echo '<a class="game ' . $id . '" href="lobby.php?hra=' . $id . '"><span class="game-cards" ' . $art . ' aria-hidden="true"></span>'
                . '<span class="game-text"><b>' . Tables::GAMES[$id] . '</b><span>' . $text . "</span><small>$now</small></span></a>";
        }
    }

    /** Veta v okne na založenie stola. */
    public static function intro(string $game): string
    {
        return [
            'faraon' => 'Každý vloží do banku rovnako a berie ho celkový víťaz hry. Kto prehrá kolo, dostane nabudúce o kartu menej, a kto nemá dostať žiadnu, vypadáva.',
            'sedma' => 'Hrajú štyria, dvaja proti dvom. Každý vloží rovnako a bank si rozdelí dvojica, ktorá prvá nazbiera dohodnutý počet bodov hry.',
            'blackjack' => 'Hráte proti krupiérovi, nie proti sebe. Pred každým kolom si vyberiete stávku a vyhráva ten, kto je bližšie k číslu 21.',
        ][$game] ?? '';
    }

    public static function rules(string $game): void
    {
        self::{$game}();
    }

    private static function blackjack(): void
    {
        $h = Blackjack::HEARTS;
        ?>
  <h1>Ako sa hrá blackjack</h1>
  <?php Page::gameSwitch('rules.php', 'blackjack') ?>
  <p>Všetci pri stole hrajú proti krupiérovi. Cieľom je mať súčet kariet čo najbližšie k 21, ale nie viac. Karty 2 až 10 majú svoju hodnotu, J, Q a K sa rátajú za 10 a eso za 1 alebo 11, podľa toho, čo je výhodnejšie.</p>
  <h2>Priebeh kola</h2>
  <ol>
    <li>Každý si vyberie stávku. Ak nestihnete staviť, kolo vynecháte.</li>
    <li>Každý dostane dve karty. Krupiér má jednu kartu odkrytú a jednu zakrytú.</li>
    <li>Hráči idú po poradí. Potiahnete si ďalšiu kartu alebo zostanete stáť. Kto má viac ako 21, prehráva hneď.</li>
    <li>Krupiér odkryje druhú kartu a ťahá, kým nemá aspoň 17.</li>
    <li>Kto je bližšie k 21 ako krupiér, dostane stávku späť a k nej rovnako veľa žetónov. Pri rovnosti sa stávka vracia.</li>
  </ol>
  <h2>Čo ešte môžete</h2>
  <dl>
    <dt>Blackjack</dt><dd>Eso s desiatkou, J, Q alebo K hneď z prvých dvoch kariet. Platí tri ku dvom a krupiér ho vie iba vyrovnať.</dd>
    <dt>Dvojnásobok</dt><dd>S prvými dvoma kartami zdvojnásobíte stávku, dostanete práve jednu kartu a stojíte.</dd>
    <dt>Rozdelenie</dt><dd>Dve karty rovnakej hodnoty môžete rozdeliť na dve ruky, druhá stojí ďalšiu stávku. Po rozdelení es dostane každá ruka iba jednu kartu.</dd>
    <dt>Poistenie</dt><dd>Keď má krupiér odkryté eso, môžete sa za polovicu stávky poistiť. Ak má blackjack, poistka kryje celú stávku, inak prepadne.</dd>
  </dl>
  <h2>Trpezlivosť krupiéra</h2>
  <p>Krupiér má <?= $h ?> srdcia. Keď stôl v kole skončí spolu v pluse, o jedno príde. Keď skončí v mínuse, jedno sa mu vráti. Bez sŕdc to vzdá a každý hráč, ktorý v tom kole hral, dostane prémiu vo výške päťnásobku najnižšej stávky.</p>
  <?php
        self::pranks('Dostane ho ten, kto v kole príde aspoň o päť najnižších stávok, ak niekto iný vyhral.', '');
    }

    public static function pranks(string $lose, string $ruin): void
    {
        ?>
  <h2>Žarty pri stole</h2>
  <p>Na hru nemajú vplyv a zakladateľ stola ich vie v nastaveniach vypnúť.</p>
  <ul>
    <li><b>Trest:</b> <?= $lose ?> Víťaz mu do <?= Prank::PICK ?> sekúnd vyberie klaunský nos, somárske uši, korunu Kráľa smoly alebo cumlík. Nosí ho do ďalšej výhry.</li>
    <li><b>Fľaky:</b> Paradajka a torta ostanú na obrázku do ďalšieho rozdania. Vajce si zotriete prstom po svojom obrázku.</li>
    <li><b>Opitý stôl:</b> Po <?= Prank::DRUNK ?> prehrách za sebou sa vám začnú kývať karty. Pomôže výhra alebo voda od krčmára.</li>
    <li><b>Sliepka:</b> Občas prebehne cez stôl. Kto ju z hráčov pri stole prvý ťukne, dostane pár žetónov.</li>
    <?php if ($ruin !== ''): ?><li><b>Smútočný pochod:</b> <?= $ruin ?></li><?php endif ?>
  </ul>
<?php
    }
}
