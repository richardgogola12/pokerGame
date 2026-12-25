<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
Security::start();
$user = Auth::requireUser();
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
  <h2>Turnaj</h2>
  <p>Všetci zaplatia rovnaký vstup a začínajú s <?= chips(Tables::TOUR_STACK) ?> turnajovými žetónmi. Blindy postupne rastú, dokúpiť sa nedá a kto príde o všetko, končí. Pri dvoch až troch hráčoch berie všetko víťaz, pri štyroch až šiestich sa bank delí 65 a 35 percent, pri siedmich a viac 50, 30 a 20 percent.</p>
  <h2>Kombinácie od najsilnejšej</h2>
  <ol class="ranks"><?php foreach ($ranks as [$n, $c, $d]): ?><li><div data-cards="<?= $c ?>"></div><div><b><?= $n ?></b><br><?= $d ?></div></li><?php endforeach ?></ol>
</main>
<?php Page::foot();
