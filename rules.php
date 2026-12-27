<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
$pranks = static function (string $lose, string $ruin): void { ?>
  <h2>Žarty pri stole</h2>
  <p>Na hru nemajú vplyv a zakladateľ stola ich vie v nastaveniach vypnúť.</p>
  <ul>
    <li><b>Trest:</b> <?= $lose ?> Víťaz mu do <?= Prank::PICK ?> sekúnd vyberie klaunský nos, somárske uši, korunu Kráľa smoly alebo cumlík. Nosí ho do ďalšej výhry.</li>
    <li><b>Fľaky:</b> Paradajka a torta ostanú na obrázku do ďalšieho rozdania. Vajce si zotriete prstom po svojom obrázku.</li>
    <li><b>Opitý stôl:</b> Po <?= Prank::DRUNK ?> prehrách za sebou sa vám začnú kývať karty. Pomôže výhra alebo voda od krčmára.</li>
    <li><b>Sliepka:</b> Občas prebehne cez stôl. Kto ju z hráčov pri stole prvý ťukne, dostane pár žetónov.</li>
    <li><b>Smútočný pochod:</b> <?= $ruin ?></li>
  </ul>
<?php };
if (Page::game($user) === 'sedma') {
    Page::head('Pravidlá krížovej sedmy', $user, 'rules');
    ?>
<main class="container rules">
  <h1>Ako sa hrá krížová sedma</h1>
  <?php Page::gameSwitch('rules.php', 'sedma') ?>
  <p>Hrajú vždy štyria a tí, čo sedia oproti sebe, sú dvojica. Spolu zbierajú štichy, v ktorých sú esá a desiatky. Hrá sa s 32 sedmovými kartami, každý má v ruke štyri a zvyšok je v balíčku.</p>
  <h2>Štich</h2>
  <ol>
    <li>Prvý hráč vynesie ktorúkoľvek kartu. Ostatní po poradí pridajú po jednej, tiež ktorúkoľvek, farbu ani hodnotu priznať netreba.</li>
    <li>Prebíja iba karta rovnakej hodnoty, akú má prvá karta štichu, alebo sedma. Kto prebil posledný, má štich.</li>
    <li>Keď pridali všetci, ten, kto vynášal, môže pokračovať ďalšou kartou tej istej hodnoty alebo sedmou. Ostatní potom znova pridajú po jednej. Takto sa dá pokračovať, kým má čím, alebo štich nechá tak.</li>
    <li>Všetci si doberú do štyroch kariet, prvý ten, kto štich vzal. On aj vynáša ďalší.</li>
  </ol>
  <p>Keď sa balíček minie, dohrajú sa karty z ruky. Ak sa štich začal sedmou, prebije ho iba ďalšia sedma.</p>
  <h2>Body v rozdaní</h2>
  <ul class="ranks"><?php foreach ([
      ['Ac Az', 'Eso', '10 bodov pre dvojicu, ktorá ho má v štichu.'],
      ['Tl Tg', 'Desiatka', '10 bodov, rovnako ako eso.'],
      ['7c 7z', 'Sedma', 'Bez bodov, ale prebije každú kartu.'],
  ] as [$c, $n, $d]): ?><li><div data-seven="<?= $c ?>"></div><div><b><?= $n ?></b><br><?= $d ?></div></li><?php endforeach ?></ul>
  <p>Ďalších 10 bodov je za posledný štich, spolu je ich 90. Rozdanie vyhráva dvojica, ktorá ich má viac, teda aspoň 50.</p>
  <h2>Body hry</h2>
  <dl class="moves">
    <dt>1 bod</dt><dd>Za vyhrané rozdanie.</dd>
    <dt>2 body</dt><dd>Keď súperi nezískali ani jeden bod z 90.</dd>
    <dt>3 body</dt><dd>Keď súperi nevzali ani jeden štich.</dd>
  </dl>
  <p>Hrá sa na viac rozdaní. Kto prvý dosiahne cieľ, ktorý určil zakladateľ stola, vyhráva hru a bank si dvojica rozdelí napoly.</p>
  <h2>Dobré vedieť</h2>
  <ul>
    <li>Karty spoluhráča nevidíte. Koľko bodov dvojice majú, vidno hore pri stole.</li>
    <li>Miesto si vyberáte sami. Ak chcete hrať s kamarátom, sadnite si oproti nemu, a ak proti nemu, sadnite si vedľa.</li>
    <li>Chýbajúcich hráčov nahradia boti. Človek môže bota vystriedať, kým v rozdaní nepadol prvý štich, inak po rozdaní. Zaplatí vklad a prevezme jeho karty. Do dvojice, ktorá vedie, sa prisadnúť nedá.</li>
    <li>Kto odíde uprostred hry, príde o vklad a jeho karty dohrá bot, aby spoluhráč neprišiel o hru.</li>
    <li>Kto nestihne ťah, za toho kartu položí počítač. Po dvoch zmeškaných ťahoch dostane pauzu, kým sa nevráti.</li>
    <li>Za dohrané rozdanie dostanete <?= Level::HAND ?> bodov do úrovne a za vyhrané ďalších <?= Level::WIN ?>. Úroveň aj žetóny sú spoločné so všetkými hrami.</li>
  </ul>
  <?php $pranks('Dostane ho dvojica, ktorá prehrá celú hru.', 'Zahrá dvojici, ktorá prehrá hru bez jediného bodu hry.') ?>
</main>
    <?php
    Page::foot();
    exit;
}
if (Page::game($user) === 'faraon') {
    Page::head('Pravidlá faraóna', $user, 'rules');
    ?>
<main class="container rules">
  <h1>Ako sa hrá faraón</h1>
  <?php Page::gameSwitch('rules.php', 'faraon') ?>
  <p>Hrá sa s 32 sedmovými kartami, v prvom kole dostane každý päť. Kto sa kariet zbaví prvý, vyhral kolo. Komu ostanú ako poslednému, ten kolo prehral a v ďalšom dostane o jednu kartu menej. Kto takto príde o všetky, vypadáva a celú hru vyhráva posledný, komu ešte nejaké karty patria. Každý vloží na začiatku hry do banku rovnaký vklad a víťaz berie všetko.</p>
  <h2>Ťah</h2>
  <p>Na kôpku položíte kartu rovnakej farby alebo rovnakej hodnoty, akú má vrchná karta. Kto nemá čo položiť alebo nechce, potiahne si jednu kartu a ide ďalší hráč.</p>
  <p>Kariet rovnakej hodnoty môžete vyložiť viac naraz, stačí, keď na kôpku sadne jedna z nich. Navrchu ostane tá, ktorú ťuknete poslednú.</p>
  <h2>Farby</h2>
  <ul class="suit-list"><?php foreach (FaraonRules::SUIT_NAMES as $s => $name): ?><li><?= Page::suit($s) ?> <?= $name ?></li><?php endforeach ?></ul>
  <h2>Karty so zvláštnym účinkom</h2>
  <ul class="ranks"><?php foreach ([
      ['7z 7l', 'Sedma', 'Ďalší hráč ťahá tri karty. Môže však odpovedať sedmou a potom ich ten po ňom ťahá šesť, prípadne deväť alebo dvanásť.'],
      ['Ac Al', 'Eso', 'Ďalší hráč stojí. Ak má eso, môže ním odpovedať a stojí až ten po ňom. Dve esá naraz zastavia dvoch hráčov.'],
      ['Hc Hg', 'Horník', 'Dá sa položiť na všetko okrem sedmy a esa, na ktoré treba odpovedať. Kto ho vyloží, určí farbu, ktorá platí ďalej.'],
      ['Dz', 'Zelený dolník, faraón', 'Dá sa položiť na čokoľvek okrem esa, na ktoré treba odpovedať. Zruší ťahanie za sedmy. Podľa nastavenia stola naň potom ide buď iba dolník alebo zelená karta, a vtedy ani horník inej farby, alebo čokoľvek.'],
      ['7c', 'Červená sedma', 'Vráti do hry toho, kto sa už zbavil kariet. Musí si potiahnuť tri a hrá sa ďalej.'],
      ['9c 9z 9l 9g', 'Spálená', 'Kto má štyri karty rovnakej hodnoty a vyloží ich naraz, ide ešte raz a môže položiť čokoľvek. Účinky týchto kariet vtedy neplatia.'],
  ] as [$c, $n, $d]): ?><li><div data-seven="<?= $c ?>"></div><div><b><?= $n ?></b><br><?= $d ?></div></li><?php endforeach ?></ul>
  <h2>Koniec kola</h2>
  <p>Kto vyloží poslednú kartu, ešte nemá kolo isté. Ostatní majú jeden ťah na to, aby ho vrátili červenou sedmou. Keď rad znova príde na neho, kolo dohral. Zakladateľ môže červenú sedmu v nastaveniach stola vypnúť a potom platí hneď.</p>
  <p>Ostatní hrajú ďalej, kým karty neostanú iba jednému. Ten kolo prehral a v ďalšom dostane o kartu menej.</p>
  <h2>Koniec hry</h2>
  <p>Malé kartičky pri mene ukazujú, koľko kariet hráč dostáva. Kto prehrá kolo s jedinou kartou, vypadáva. Posledný, kto ostane v hre, berie bank. Keď vypadnú všetci ľudia a ostanú iba boti, hra sa končí hneď.</p>
  <h2>Dobré vedieť</h2>
  <ul>
    <li>Kolo sa nikdy nezačína kartou so zvláštnym účinkom.</li>
    <li>Keď sa balíček minie, kôpka sa zamieša a ťahá sa z nej. Vrchná karta ostane ležať.</li>
    <li>Kto nestihne ťah, potiahne si kartu. Po dvoch zmeškaných ťahoch dostane pauzu a ťahá za neho počítač, kým sa nevráti.</li>
    <li>Kto odíde uprostred hry, príde o vklad.</li>
    <li>Pridať sa dá aj do rozohranej hry, kým nikto nevypadol a každý dostáva aspoň tri karty. Zaplatíte vklad a začnete s toľkými kartami, koľko ich dostáva najhorší.</li>
    <li>Za dohrané kolo dostanete <?= Level::HAND ?> bodov do úrovne a za vyhrané kolo ďalších <?= Level::WIN ?>. Úroveň aj žetóny sú spoločné s pokrom.</li>
    <li>Boti doplnia stôl aspoň na 60 % miest a človeku miesto uvoľnia.</li>
  </ul>
  <?php $pranks('Dostane ho ten, kto prehrá kolo.', 'Zahrá tomu, kto vypadne z hry.') ?>
</main>
    <?php
    Page::foot();
    exit;
}
$ranks = [
    ['Kráľovská postupka', 'As Ks Qs Js Ts', 'Desiatka až eso v jednej farbe.'],
    ['Čistá postupka', '9h 8h 7h 6h 5h', 'Päť po sebe idúcich kariet jednej farby.'],
    ['Poker', 'Qs Qh Qd Qc 4h', 'Štyri karty rovnakej hodnoty.'],
    ['Full house', 'Jd Js Jc 8h 8d', 'Trojica a pár.'],
    ['Farba', 'Ac Jc 8c 6c 2c', 'Päť kariet jednej farby, na poradí nezáleží.'],
    ['Postupka', 'Td 9s 8h 7c 6d', 'Päť po sebe idúcich kariet. Eso môže byť aj jednotka.'],
    ['Trojica', '7s 7h 7d Kc 2h', 'Tri karty rovnakej hodnoty.'],
    ['Dva páry', 'Ah Ad 5s 5c 9h', 'Pri zhode rozhodne vyšší pár, potom piata karta.'],
    ['Pár', 'Ts Th Kd 8c 3s', 'Dve karty rovnakej hodnoty.'],
    ['Vysoká karta', 'Kh Jd 8s 6c 2d', 'Keď nikto nemá nič, rozhodne najvyššia karta.'],
];
Page::head('Pravidlá', $user, 'rules');
?>
<main class="container rules">
  <h1>Ako sa hrá Texas Hold'em</h1>
  <?php Page::gameSwitch('rules.php', 'poker') ?>
  <p>Každý dostane dve karty, ktoré vidí iba on. Na stôl postupne príde päť spoločných kariet. Vyhráva najlepšia päťkartová kombinácia zo všetkých siedmich, alebo posledný hráč, ktorý karty nezložil.</p>
  <h2>Priebeh jednej hry</h2>
  <ol>
    <li>Dvaja hráči za dílerom vložia malý a veľký blind. Všetci dostanú dve karty a začína sa stávkovať.</li>
    <li>Flop: na stôl prídu tri karty a nasleduje ďalšie kolo stávok.</li>
    <li>Turn: štvrtá karta a stávky.</li>
    <li>River: piata karta a posledné stávky. Kto ostal v hre, vyloží karty.</li>
  </ol>
  <h2>Čo môžete na ťahu</h2>
  <dl class="moves">
    <dt>Čakať</dt><dd>Nič nevsadíte. Dá sa, iba ak pred vami nikto nevsadil.</dd>
    <dt>Dorovnať</dt><dd>Vložíte toľko, koľko ostatní.</dd>
    <dt>Navýšiť</dt><dd>Zvýšite stávku aspoň o veľkosť posledného navýšenia. Ostatní musia dorovnať alebo zložiť.</dd>
    <dt>Zložiť</dt><dd>Zahodíte karty a v tejto hre končíte.</dd>
    <dt>All-in</dt><dd>Vložíte všetko. Môžete vyhrať iba toľko od každého, koľko ste sami vložili, zvyšok ide do vedľajšieho banku.</dd>
  </dl>
  <h2>Boti</h2>
  <p>Pri hre o žetóny boti doplnia stôl tak, aby bolo obsadených aspoň 60 % miest. Keď si prisadne človek, bot mu po skončení hry uvoľní miesto. Zakladateľ to môže vypnúť v nastaveniach stola.</p>
  <p>Každý bot má vlastnú povahu a obtiažnosť. Počas hry ich spoznáte ťuknutím na hráča.</p>
  <dl class="moves"><?php foreach (Db::all('SELECT username FROM poker_game_users WHERE is_bot=1 ORDER BY username') as $b): $s = Bot::style($b['username']); ?>
    <dt><?= e($b['username']) ?>, <?= mb_strtolower($s['title']) ?> <span class="muted">(<?= ['', 'ľahký súper', 'stredný súper', 'ťažký súper'][$s['stars']] ?>)</span></dt><dd><?= e($s['about']) ?></dd><?php endforeach ?></dl>
  <h2>Hádzanie po hráčoch</h2>
  <p>Kto sedí pri stole, môže ťuknúť na súpera a hodiť po ňom paradajku, vajce, pivo alebo ružu. Vyššie úrovne pridajú ďalšie veci. Na hru to nemá vplyv a nič to nestojí, no boti vedia hodiť naspäť.</p>
  <h2>Úrovne a kasína</h2>
  <p>Za každú dohranú hru dostanete <?= Level::HAND ?> bodov a za vyhraný bank ďalších <?= Level::WIN ?>. Navyše je <?= Level::BOMB ?> bodov za výhru v bomb pote, <?= Level::SEVEN ?> za výhru so 7-2, <?= Level::JACKPOT ?> za jackpot a v turnaji <?= Level::TOUR ?> za každého súpera, ktorého prekonáte. Za novú úroveň dostanete aj žetóny a niektoré úrovne odomknú kasíno alebo vec na hádzanie:</p>
  <dl class="moves"><?php foreach (Level::unlocks() as $n => $what): ?><dt>Úroveň <?= $n ?></dt><dd><?= e($what) ?></dd><?php endforeach ?></dl>
  <h2 id="jackpot">Jackpot</h2>
  <p>Z každého banku, v ktorom prišiel flop, ide 1 percento do jackpotu spoločného pre všetky stoly o žetóny. Podiel z neho dostane každý, kto pri vyložení ukáže výnimočnú kombináciu, aj keď samotný bank nevyhrá. Výhra príde rovno na účet.</p>
  <dl class="moves">
    <dt>Poker</dt><dd><?= Jackpot::SHARE['poker'] ?> percent jackpotu</dd>
    <dt>Čistá postupka</dt><dd><?= Jackpot::SHARE['straight'] ?> percent jackpotu</dd>
    <dt>Kráľovská postupka</dt><dd>celý jackpot</dd>
  </dl>
  <p>Kombinácia musí obsahovať aspoň jednu vašu kartu. Boti do jackpotu prispievajú, ale vyhrať ho nemôžu. Pod <?= chips(Jackpot::START) ?> žetónov nikdy neklesne.</p>
  <h2>Špeciálne pravidlá stola</h2>
  <p>Platia pri hre o žetóny a zakladateľ ich môže v nastaveniach stola zmeniť alebo vypnúť.</p>
  <dl class="moves">
    <dt>Odmena za 7-2</dt><dd>Sedmička s dvojkou sú najhoršie karty v pokri. Kto s nimi vyhrá celý bank, dostane od každého, kto mal v hre karty, ešte jeden veľký blind. Oplatí sa teda blafovať, karty sa potom ukážu všetkým.</dd>
    <dt>Bomb pot</dt><dd>Každú desiatu hru vložia všetci dva veľké blindy, prvé kolo stávok sa vynechá a ide sa rovno na flop.</dd>
    <dt>Dvakrát dohraný bank</dt><dd>Keď sú všetci all-in a v banku je aspoň 20 veľkých blindov, zvyšné spoločné karty sa rozdajú dvakrát. Každé dohranie rozhodne o polovici banku.</dd>
  </dl>
  <?php $pranks('Dostane ho ten, kto v jednej hre prehrá najviac, aspoň 15 veľkých blindov.', 'Zahrá tomu, kto príde o všetky žetóny.') ?>
  <h2>Turnaj</h2>
  <p>Všetci zaplatia rovnaký vstup a začínajú s <?= chips(Tables::TOUR_STACK) ?> turnajovými žetónmi. Blindy postupne rastú, dokúpiť sa nedá a kto príde o všetko, končí. Pri dvoch až troch hráčoch berie všetko víťaz, pri štyroch až šiestich sa bank delí 65 a 35 percent, pri siedmich a viac 50, 30 a 20 percent.</p>
  <h2>Kombinácie od najsilnejšej</h2>
  <ol class="ranks"><?php foreach ($ranks as [$n, $c, $d]): ?><li><div data-cards="<?= $c ?>"></div><div><b><?= $n ?></b><br><?= $d ?></div></li><?php endforeach ?></ol>
</main>
<?php Page::foot();
