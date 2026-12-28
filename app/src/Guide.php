<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Texty o hrách: výber hry, zakladanie stola a pravidlá novších hier. */
final class Guide
{
    /** Skupiny na výbere hry. Farba škatúľ skupiny je v assets/css/site.css. */
    public const GROUPS = ['karty' => 'Karty', 'stolove' => 'Stolové hry', 'slova' => 'Slová a vedomosti', 'blaf' => 'Blafovanie', 'party' => 'Párty'];

    /**
     * Škatule na výbere hry v poradí, v akom sa ukážu: skupina, veta pod názvom, najmenej a najviac hráčov, či chýbajúcich nahradia boti.
     * Obrázok je assets/img/hry/<hra>.png. Ukážu sa iba hry, ktoré sú v Tables::GAMES.
     */
    private const TILES = [
        'poker' => ['karty', 'Texas Hold\'em o žetóny alebo turnaj', 2, 9, true],
        'zolik' => ['karty', 'Vykladajte postupky a trojice, kým vám neostane žiadna karta', 2, 4, true],
        'uno' => ['karty', 'Priložte rovnakú farbu alebo číslo a zbavte sa kariet prví', 2, 8, true],
        'prezident' => ['karty', 'Prebíjajte vyššou kartou. Kto skončí posledný, slúži prezidentovi', 3, 7, true],
        'faraon' => ['karty', 'Sedmové karty. Kto prehrá kolo, má nabudúce o kartu menej', 2, 5, true],
        'sedma' => ['karty', 'Dvaja proti dvom, spoluhráč sedí oproti vám', 4, 4, true],
        'blackjack' => ['karty', 'Celý stôl spolu proti krupiérovi, cieľ je 21', 1, 6, true],
        'clovece' => ['stolove', 'Hádžte kockou, bežte do cieľa a vyhadzujte súperov', 2, 4, true],
        'monopoly' => ['stolove', 'Kupujte ulice, stavajte domy a vyberajte nájom', 2, 6, true],
        'kocky' => ['stolove', 'Päť kociek, tri hody a čo najlepšia kombinácia', 2, 6, true],
        'lodicky' => ['stolove', 'Schovajte svoje lode a potopte súperove', 2, 4, true],
        'piskvorky' => ['stolove', 'Päť v rade na veľkej ploche, aj viacerí naraz', 2, 4, true],
        'pexeso' => ['stolove', 'Otáčajte kartičky a hľadajte dvojice', 2, 6, true],
        'scrabble' => ['slova', 'Skladajte slovenské slová z písmen na spoločnej ploche', 2, 4, true],
        'obesenec' => ['slova', 'Hádajte slovo po písmenách, každý má svoju šibenicu', 2, 6, true],
        'futbal' => ['slova', 'Slovo na posledné písmeno, kým bomba nevybuchne', 2, 8, true],
        'mesto' => ['slova', 'Padne písmeno a všetci píšu naraz', 2, 8, false],
        'kviz' => ['slova', 'Otázky na čas, rýchla správna odpoveď má viac bodov', 2, 8, true],
        'spion' => ['blaf', 'Jeden z vás nevie, kde ste, a blafuje', 3, 8, false],
        'mafia' => ['blaf', 'V noci mafia vyradí obeť, cez deň ju hľadáte hlasovaním', 4, 9, false],
        'klamar' => ['blaf', 'Vymyslite k čudnému slovu falošný význam a nachytajte ostatných', 3, 8, false],
        'pravdy' => ['blaf', 'Povedzte o sebe tri veci, ostatní hádajú, čo je lož', 2, 8, false],
        'kreslenie' => ['party', 'Jeden kreslí prstom, ostatní píšu, čo to je', 2, 8, false],
        'tabu' => ['party', 'Opíšte slovo tak, aby vám neušlo žiadne zo zakázaných', 2, 8, false],
        'ktosom' => ['party', 'Na čele máte postavu, ktorú vidia všetci okrem vás', 2, 8, false],
        'vety' => ['party', 'Doplňte vetu a hlasujte, čia je najvtipnejšia', 3, 8, false],
        'postreh' => ['party', 'Kto prvý ťukne, keď sa obrazovka zmení na zelenú', 2, 8, true],
    ];

    /** Hry po skupinách, iba tie, ktoré sa už dajú hrať. @return array<string,list<string>> */
    public static function groups(): array
    {
        $out = array_fill_keys(array_keys(self::GROUPS), []);
        foreach (self::TILES as $id => $tile) {
            if (isset(Tables::GAMES[$id])) {
                $out[$tile[0]][] = $id;
            }
        }
        return array_filter($out);
    }

    public static function group(string $game): string
    {
        return self::TILES[$game][0];
    }

    public static function art(string $game, bool $lazy = false): string
    {
        return '<img class="game-art" src="' . Page::asset("img/hry/$game.png") . '" width="480" height="360" alt=""' . ($lazy ? ' loading="lazy" decoding="async"' : '') . '>';
    }

    public static function tiles(array $busy): void
    {
        $groups = self::groups();
        echo '<nav class="shelf-nav" aria-label="Druhy hier">';
        foreach ($groups as $group => $games) {
            echo '<a class="' . $group . '" href="#' . $group . '">' . self::GROUPS[$group] . '</a>';
        }
        echo '</nav>';
        $n = 0;
        foreach ($groups as $group => $games) {
            echo '<section class="shelf" id="' . $group . '" aria-labelledby="h-' . $group . '"><h2 id="h-' . $group . '">' . self::GROUPS[$group] . '</h2><div class="games">';
            foreach ($games as $id) {
                [, $about, $min, $max, $bots] = self::TILES[$id];
                $b = $busy[$id];
                echo '<a class="game ' . $group . '" href="lobby.php?hra=' . $id . '" data-min="' . ($bots ? 1 : $min) . '" data-max="' . $max . '">' . self::art($id, ++$n > 4)
                    . '<span class="game-text"><b>' . Tables::GAMES[$id] . '</b><span>' . $about . '</span><small>' . ($min === $max ? $min : "$min až $max") . ($max > 4 ? ' hráčov' : ' hráči') . ($bots ? ', <span>aj s&nbsp;botmi</span>' : '') . '</small></span>'
                    . ($b['people'] ? '<span class="game-open">Hrá sa: ' . $b['people'] . '</span>' : '') . '</a>';
            }
            echo '</div></section>';
        }
    }

    /** Veta v okne na založenie stola. */
    public static function intro(string $game): string
    {
        return [
            'faraon' => 'Každý vloží do banku rovnako a berie ho celkový víťaz hry. Kto prehrá kolo, dostane nabudúce o kartu menej, a kto nemá dostať žiadnu, vypadáva.',
            'sedma' => 'Hrajú štyria, dvaja proti dvom. Každý vloží rovnako a bank si rozdelí dvojica, ktorá prvá nazbiera dohodnutý počet bodov hry.',
            'blackjack' => 'Hráte proti krupiérovi, nie proti sebe. Pred každým kolom si vyberiete stávku a vyhráva ten, kto je bližšie k číslu 21.',
            'obesenec' => 'Všetci hádajú to isté slovo po písmenách, ale každý visí na vlastnej šibenici. Vyhráva ten, kto má po poslednom slove najviac bodov.',
            'kreslenie' => 'Hráči sa pri kreslení striedajú a ostatní píšu, čo na papieri vidia. Treba aspoň dvoch ľudí, boti kresliť nevedia.',
            'zolik' => 'Vykladajte postupky a skupiny, kým sa nezbavíte všetkých kariet. Za tie, čo ostanú v ruke, sú trestné body a vyhráva ten, kto ich má najmenej.',
            'clovece' => 'Hádže sa kockou po poradí a vyhráva ten, kto má prvý všetky figúrky v cieli. Chýbajúcich hráčov nahradia boti.',
            'futbal' => 'Kto má bombu, píše slovo na posledné písmeno predošlého a bomba letí ďalej. Komu vybuchne v ruke, príde o život. Posledný živý berie bank.',
            'spion' => 'Všetci poznajú tajné miesto, iba špión nie. Otázkami ho odhaľte skôr, než miesto uhádne. Treba aspoň troch ľudí, boti blafovať nevedia.',
            'mesto' => 'Padne písmeno a všetci naraz vypĺňajú okienka. Kto je hotový prvý, ostatných popoháňa. O sporných odpovediach sa hlasuje. Treba aspoň dvoch ľudí.',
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
    <li>Každý si vyberie stávku: najnižšiu, alebo jej dva-, päť-, desať- či dvadsaťnásobok. Máte na to <?= intdiv(Blackjack::BET_TIME, 1000) ?> sekúnd, kto nestihne staviť, kolo vynechá.</li>
    <li>Každý dostane dve karty. Krupiér má jednu kartu odkrytú a jednu zakrytú.</li>
    <li>Hráči idú po poradí. Potiahnete si ďalšiu kartu alebo zostanete stáť. Kto má viac ako 21, prehráva hneď. Kto má presne 21, stojí.</li>
    <li>Krupiér odkryje druhú kartu a ťahá, kým nemá aspoň 17.</li>
    <li>Kto je bližšie k 21 ako krupiér, dostane stávku späť a k nej rovnako veľa žetónov. Pri rovnosti sa stávka vracia.</li>
  </ol>
  <h2>Čo ešte môžete</h2>
  <dl>
    <dt>Blackjack</dt><dd>Eso s desiatkou, J, Q alebo K hneď z prvých dvoch kariet. Platí tri ku dvom a krupiér ho vie iba vyrovnať. Keď ho má krupiér, kolo sa hneď končí.</dd>
    <dt>Dvojnásobok</dt><dd>S prvými dvoma kartami zdvojnásobíte stávku, dostanete práve jednu kartu a stojíte.</dd>
    <dt>Rozdelenie</dt><dd>Dve karty rovnakej hodnoty môžete rozdeliť na dve ruky, druhá stojí ďalšiu stávku. Po rozdelení es dostane každá ruka iba jednu kartu. Rozdeliť sa dá raz za kolo a 21 na rozdelenej ruke nie je blackjack.</dd>
    <dt>Poistenie</dt><dd>Keď má krupiér odkryté eso, môžete sa za polovicu stávky poistiť. Ak má blackjack, poistka kryje celú stávku, inak prepadne.</dd>
  </dl>
  <h2>Trpezlivosť krupiéra</h2>
  <p>Krupiér má <?= $h ?> srdcia. Keď stôl v kole skončí spolu v pluse, o jedno príde. Keď skončí v mínuse, jedno sa mu vráti. Bez sŕdc to vzdá a každý hráč, ktorý v tom kole hral, dostane prémiu vo výške päťnásobku najnižšej stávky. Potom má krupiér zasa všetky srdcia.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, stojí. <?= self::pause(Blackjack::MAX_MISSED) ?> Kto odíde pred rozdaním, dostane stávku späť, po rozdaní prepadne.</p>
  <?php
        self::pranks('Dostane ho ten, kto v kole príde aspoň o päť najnižších stávok, ak niekto iný vyhral.', '');
    }

    private static function obesenec(): void
    {
        ?>
  <h1>Ako sa hrá obesenec</h1>
  <?php Page::gameSwitch('rules.php', 'obesenec') ?>
  <p>Všetci pri stole hádajú to isté slovo, ale každý má vlastnú šibenicu. Hrá sa na dohodnutý počet slov a vyhráva ten, kto má na konci najviac bodov. Ak sa hrá o žetóny, berie bank, pri rovnosti sa bank delí.</p>
  <h2>Keď ste na ťahu</h2>
  <ol>
    <li>Vyberte písmeno. Na dĺžňoch a mäkčeňoch nezáleží, A odkryje aj Á a Ä.</li>
    <li>Za každú odkrytú spoluhlásku sú dva body, za samohlásku jeden. Kto trafí, háda ďalej, najviac <?= Obesenec::STREAK ?> písmená po sebe.</li>
    <li>Kto netrafí alebo nestihne čas, pribudne mu časť na šibenici a ide ďalší.</li>
    <li>Namiesto písmena môžete napísať celé slovo. Za každé ešte skryté písmeno sú dva body, omyl však stojí dve časti.</li>
  </ol>
  <h2>Nožnice a povraz</h2>
  <p>Keď odkryjete dve alebo viac písmen naraz, vyberiete si: odstrihnete jednu časť zo svojej šibenice, alebo ju priviažete súperovi.</p>
  <h2>Kto visí</h2>
  <p>Po <?= Obesenec::PARTS ?> častiach hráč visí, príde o body z tohto slova a počká na ďalšie. Keď visia všetci, slovo sa ukáže a body zaň nemá nikto, kto hádal.</p>
  <h2>Vlastné slová</h2>
  <p>Pri zakladaní stola sa dá zvoliť, že slová vymýšľajú hráči. K slovu môžete pripísať nápovedu do <?= Obesenec::HINT ?> znakov, uvidia ju všetci a samotné slovo v nej byť nesmie. Každý vymyslí rovnako veľa slov, preto môže byť slov o niečo viac, ako ste nastavili. Na vymyslenie je <?= intdiv(Obesenec::SET_TIME, 1000) ?> sekúnd, potom slovo vyberie hra. Kto slovo vymyslel, neháda ho a za každého obeseného má <?= Obesenec::SETTER ?> body.</p>
  <h2>Pridanie a odchod</h2>
  <p><?= self::pause(Obesenec::MAX_MISSED) ?> K hre bez žetónov sa dá pridať medzi slovami, začnete s bodmi posledného hráča. Pri hre o žetóny počkáte na ďalšiu hru. Kto odíde skôr, príde o vklad.</p>
  <?php
        self::pranks('Dostane ho ten, kto skončí v hre posledný. Keď sú takí viacerí, netrestá sa nikto.', 'Zahrá tomu, kto skončí celú hru bez jediného bodu.');
    }

    private static function kreslenie(): void
    {
        $p = Kreslenie::POINTS;
        ?>
  <h1>Ako sa kreslí a háda</h1>
  <?php Page::gameSwitch('rules.php', 'kreslenie') ?>
  <p>Hráči sa striedajú v kreslení. Kto je na rade, kreslí prstom alebo myšou a ostatní píšu, čo to je. Hrajú 2 až 8 ľudia, boti kresliť nevedia. Každý kreslí raz, dvakrát alebo trikrát, podľa nastavenia stola.</p>
  <h2>Priebeh</h2>
  <ol>
    <li>Kto kreslí, vyberie si jedno z troch slov: ľahké, stredné alebo ťažké. Keď to nestihne, dostane ľahké.</li>
    <li>Ostatní vidia iba počet písmen a píšu tipy. Dĺžne, mäkčene ani veľké písmená nerozhodujú. Keď chýba kúsok, hra vám to povie.</li>
    <li>V druhej polovici času sa postupne odkryje niekoľko písmen.</li>
    <li>Keď niekto uhádne, ostatným sa zvyšný čas skráti na polovicu, najmenej však ostane 20 sekúnd.</li>
    <li>Kresba sa končí, keď uhádnu všetci, keď sa minie čas alebo keď ju ukončí ten, kto kreslí.</li>
  </ol>
  <h2>Body</h2>
  <dl>
    <dt>Kto háda</dt><dd>Prvý dostane <?= $p[0] ?> bodov, druhý <?= $p[1] ?>, tretí <?= $p[2] ?> a ďalší postupne menej. Za stredné slovo sú k tomu <?= Kreslenie::HARD[1] ?> body navyše, za ťažké <?= Kreslenie::HARD[2] ?>.</dd>
    <dt>Kto kreslí</dt><dd>Keď uhádnu všetci, dostane toľko čo prvý hádajúci. Keď uhádne iba časť, dostane rovnakú časť bodov.</dd>
  </dl>
  <p>Vyhráva ten, kto má na konci najviac bodov. Ak sa hrá o žetóny, berie bank, pri rovnosti sa bank delí.</p>
  <h2>Čo sa nerobí</h2>
  <p>Nepíšte na papier písmená ani číslice. Hádané slovo sa do chatu poslať nedá.</p>
  <h2>Pridanie a odchod</h2>
  <p>K hre bez žetónov sa dá pridať pri ďalšej kresbe, začnete s bodmi posledného hráča. Pri hre o žetóny počkáte na ďalšiu hru. <?= self::pause(Kreslenie::MAX_MISSED) ?> Koho rad príde počas pauzy, ten o kresbu príde. Kto odíde skôr, príde o vklad. Ak ostane jediný hráč, vyhráva.</p>
  <?php
        self::pranks('Dostane ho ten, kto skončí v hre posledný. Keď sú takí viacerí, netrestá sa nikto.', '');
    }

    private static function zolik(): void
    {
        ?>
  <h1>Ako sa hrá žolík</h1>
  <?php Page::gameSwitch('rules.php', 'zolik') ?>
  <p>Hrajú 2 až 4 hráči s dvoma balíčkami po 52 kariet a so štyrmi žolíkmi. Každý dostane <?= Zolik::CARDS ?> kariet, kto začína, má o jednu viac a hneď odhadzuje. Cieľom je zbaviť sa všetkých kariet.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Potiahnite si kartu z balíčka, alebo vezmite vrchnú odhodenú. Odhodenú kartu musíte v tom istom ťahu vyložiť alebo priložiť.</li>
    <li>Ťuknutím vyberte karty a vyložte ich. Keď už máte vyložené, môžete prikladať aj k cudzím kombináciám na stole.</li>
    <li>Ťah ukončíte odhodením jednej karty. Dovtedy sa dá všetko vyložené vziať späť.</li>
  </ol>
  <h2>Čo sa vykladá</h2>
  <dl>
    <dt>Postupka</dt><dd>Tri a viac kariet jednej farby za sebou. Eso môže byť pred dvojkou alebo za kráľom, nie uprostred.</dd>
    <dt>Skupina</dt><dd>Tri alebo štyri rovnaké karty, každá inej farby.</dd>
    <dt>Čistá postupka</dt><dd>Postupka bez žolíka.</dd>
  </dl>
  <h2>Prvé vyloženie</h2>
  <p>Prvýkrát musíte v jednom ťahu vyložiť aspoň <?= ZolikRules::OPEN ?> bodov a medzi kombináciami musí byť čistá postupka. Karty od dvojky po desiatku majú svoju hodnotu, J, Q a K majú 10, eso 11, v postupke pred dvojkou 1. Žolík má hodnotu karty, ktorú nahrádza.</p>
  <h2>Žolík</h2>
  <p>Nahradí ktorúkoľvek kartu, v kombinácii však musia byť aspoň dve skutočné. Kto už má vyložené a drží kartu, ktorú žolík na stole nahrádza, môže ich vymeniť. Žolíka potom musí v tom istom ťahu použiť.</p>
  <h2>Koniec rozdania</h2>
  <p>Rozdanie zatvorí ten, kto odhodí poslednú kartu. Ostatní dostanú trestné body za karty v ruke: majú rovnakú hodnotu ako pri vyložení, eso 11 a žolík <?= ZolikRules::JOKER ?>. Kto predtým nič nevyložil a všetko vyloží naraz, zatvára z ruky a ostatným sa body zdvojnásobia.</p>
  <p>Keď sa balíček minie, zamiešajú sa odhodené karty. Po poslednom rozdaní vyhráva hráč s najmenším počtom bodov a berie bank, pri rovnosti sa bank delí.</p>
  <h2>Čas, pridanie a odchod</h2>
  <p>Keď nestihnete ťah, hra za vás potiahne a odhodí. <?= self::pause(Zolik::MAX_MISSED) ?> K hre bez žetónov sa dá pridať medzi rozdaniami, začnete s bodmi posledného hráča. Kto odíde počas hry o žetóny, príde o vklad. Ak ostane jediný hráč, vyhráva.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci hry najviac trestných bodov. Keď sú takí viacerí, netrestá sa nikto.', '');
    }

    private static function futbal(): void
    {
        ?>
  <h1>Ako sa hrá slovný futbal s bombou</h1>
  <?php Page::gameSwitch('rules.php', 'futbal') ?>
  <p>Hrajú 2 až 8 hráčov, chýbajúcich nahradia boti. Bomba koluje pri stole a zbaviť sa jej viete iba slovom. Kto príde o všetky životy, vypadáva. Posledný živý vyhráva a berie bank.</p>
  <h2>Kto má bombu</h2>
  <ol>
    <li>Napíšte slovo, ktoré sa začína posledným písmenom predošlého slova. Bomba hneď letí k ďalšiemu hráčovi.</li>
    <li>Slovo má aspoň <?= Slova::MIN ?> písmená, je v slovníku a v tejto hre ešte nepadlo. Píšte základný tvar, teda „hrad“, nie „hradom“. Mená osôb a miest neplatia.</li>
    <li>Dĺžne a mäkčene písať netreba a nerozlišujú sa ani pri nadväzovaní: po slove „kôš“ môže nasledovať „sova“ aj „šiška“.</li>
    <li>Y sa ráta ako I. Po slove na CH sa pokračuje na CH alebo na H.</li>
  </ol>
  <h2>Bomba</h2>
  <p>Na stole všetci vidia, koľko sekúnd ešte bude tikať. Každá bomba má iný čas: nastavenie stola určuje najdlhší, náhoda vyberie najmenej tretinu z neho. Kto bombu práve chytil, má vždy aspoň <?= intdiv(Futbal::GRACE, 1000) ?> sekundy, čas sa mu podľa toho predĺži. Telefón s bombou v ruke vibruje pri prihrávke, v posledných sekundách a pri výbuchu. Na iPhone Safari vibrovanie nedovolí, preto sa tam trasie spodok obrazovky a hra zabručí. Komu vybuchne v ruke, príde o život, zapáli sa nová a začína od nového slova.</p>
  <h2>Životy</h2>
  <p>Podľa nastavenia stola má každý 1, 2, 3 alebo 5 životov. Slovo, ktoré má <?= Futbal::LONG ?> a viac písmen, vráti jeden stratený život.</p>
  <h2>Pauza a odchod</h2>
  <p>Komu bomba vybuchne <?= Futbal::MAX_MISSED ?>-krát po sebe bez jediného slova, dostane pauzu, kým sa nevráti. Kto má pauzu, tomu bomba vybuchne hneď. Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto živého bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto vypadol prvý.', '');
    }

    private static function spion(): void
    {
        ?>
  <h1>Ako sa hrá Kto je špión</h1>
  <?php Page::gameSwitch('rules.php', 'spion') ?>
  <p>Hrá 3 až 8 ľudí. V každom kole ste všetci na jednom tajnom mieste, napríklad v zoo alebo v ponorke, a každý tam má svoju rolu. Iba špión nevie, kde je. Ostatní ho majú odhaliť, on má zistiť miesto a neprezradiť sa.</p>
  <h2>Kolo</h2>
  <ol>
    <li>Kto je na rade, vyberie si hráča a položí mu otázku, napríklad „Čo máte dnes na sebe?“. Na otázku aj na odpoveď je <?= Spion::ASK ?> sekúnd.</li>
    <li>Kto odpovedal, pýta sa ďalej. Keď hrajú viac ako traja, nesmie sa vrátiť k tomu, kto sa práve pýtal jeho.</li>
    <li>Pýtajte sa tak, aby ste ukázali, že miesto poznáte, a špiónovi pritom nič neprezradili.</li>
  </ol>
  <p>Zoznam <?= Spion::PLACES ?> možných miest vidia všetci. Ak sedíte spolu v jednej izbe, zakladateľ môže v nastaveniach stola vybrať hru naživo: rozprávate sa sami a stôl stráži čas a hlasovania.</p>
  <h2>Obvinenie</h2>
  <p>Každý môže raz za kolo niekoho obviniť. Čas kola sa zastaví a hlasujú všetci okrem obvineného. Keď súhlasia všetci, kolo sa končí a obvinený ukáže, kto je. Stačí jeden nesúhlas a hrá sa ďalej. Na hlas je <?= Spion::VOTE ?> sekúnd, kto ich premešká, nesúhlasí.</p>
  <h2>Hádanie miesta</h2>
  <p>Špión môže kedykoľvek počas otázok uhádnuť miesto, má jediný pokus. Počas hlasovania hádať nemôže.</p>
  <h2>Koniec času</h2>
  <p>Keď sa čas kola minie, všetci naraz ukážu na podozrivého. Odsúdený je ten, na koho ukáže viac ako polovica hráčov.</p>
  <h2>Body</h2>
  <ul>
    <li>Špión je odhalený alebo zle uhádne miesto: každý ostatný má 1 bod. Bod navyše má ten, kto ho úspešne obvinil, a pri hlasovaní na konci času každý, kto naňho ukázal.</li>
    <li>Špión uhádne miesto alebo je odsúdený niekto nevinný: špión má 4 body.</li>
    <li>Nikto nie je odsúdený: špión má 2 body.</li>
  </ul>
  <p>Hrá sa 3, 5 alebo 8 kôl, špión sa v každom losuje znova. Kto má najviac bodov, berie bank, pri rovnosti sa bank delí.</p>
  <h2>Pauza a odchod</h2>
  <p><?= self::pause(Spion::MAX_MISSED) ?> Kto odíde počas hry, príde o vklad. Keď odíde špión, kolo sa končí a ostatní majú po bode. Ak ostanú menej ako traja, hra sa vyhodnotí. Pri hre bez žetónov sa nový hráč pridá v ďalšom kole.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci hry najmenej bodov. Keď sú takí viacerí, netrestá sa nikto.', '');
    }

    private static function mesto(): void
    {
        ?>
  <h1>Ako sa hrá Meno, mesto, zviera, vec</h1>
  <?php Page::gameSwitch('rules.php', 'mesto') ?>
  <p>Hrá 2 až 8 ľudí. Padne písmeno a všetci naraz píšu meno, mesto, zviera a vec, ktoré sa ním začínajú. Hrá sa na 3, 5 alebo 8 písmen a žiadne sa neopakuje. Písmená Q, W, X a Y nepadnú.</p>
  <h2>Písanie</h2>
  <ol>
    <li>Na písmeno máte 60, 90 alebo 120 sekúnd, podľa nastavenia stola. Čo píšete, sa ukladá priebežne.</li>
    <li>Kto má vyplnené všetko, ťukne na Hotovo. Od prvého hotového majú ostatní už najviac <?= Mesto::LAST ?> sekúnd.</li>
    <li>Na dĺžňoch, mäkčeňoch a veľkých písmenách nezáleží. Slová na CH sa rátajú k písmenu C.</li>
  </ol>
  <h2>Kontrola</h2>
  <p>Potom všetci vidia všetky odpovede. Prázdne okienko a zlé začiatočné písmeno neplatia nikdy. Proti inej odpovedi môžete namietnuť ťuknutím na ňu. Odpoveď neplatí, keď namieta viac ako polovica ostatných hráčov. Vo dvojici teda stačí námietka súpera, tak hrajte férovo. Na kontrolu je <?= Mesto::CHECK ?> sekúnd, skončí sa skôr, keď všetci ťuknú na Súhlasím.</p>
  <h2>Body</h2>
  <ul>
    <li>Odpoveď, ktorú nemá nikto iný: <?= Mesto::POINTS[1] ?> bodov.</li>
    <li>Rovnaká odpoveď ako niekto iný: <?= Mesto::POINTS[0] ?> bodov.</li>
    <li>Jediná platná odpoveď v okienku: <?= Mesto::POINTS[2] ?> bodov.</li>
  </ul>
  <p>Kto má na konci najviac bodov, berie bank, pri rovnosti sa bank delí.</p>
  <h2>Pauza a odchod</h2>
  <p>Kto <?= Mesto::MAX_MISSED ?>-krát po sebe nič nenapíše, dostane pauzu, kým sa nevráti. Kto odíde počas hry, príde o vklad. Ak ostane jediný hráč, vyhráva. Pri hre bez žetónov sa nový hráč pridá pri ďalšom písmene.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci hry najmenej bodov. Keď sú takí viacerí, netrestá sa nikto.', '');
    }

    private static function clovece(): void
    {
        ?>
  <h1>Ako sa hrá Človeče, nehnevaj sa</h1>
  <?php Page::gameSwitch('rules.php', 'clovece') ?>
  <p>Hrajú 2 až 4 hráči, každý má 2, 3 alebo 4 figúrky svojej farby, podľa nastavenia stola. Figúrky obídu celú dráhu a vojdú do cieľa. Vyhráva ten, kto ich tam má prvý všetky, a berie bank.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Hoďte kockou a posuňte jednu figúrku o toľko políčok, koľko ste hodili. Keď je na výber viac figúrok, ťuknite na jednu z označených. Jedinú možnosť zahrá hra sama.</li>
    <li>Figúrku z domu nasadíte na štart iba šestkou.</li>
    <li>Po šestke hádžete znova.</li>
    <li>Keď sa bez šestky nemáte čím pohnúť, máte až <?= Clovece::TRIES ?> pokusy, kým šestka nepadne.</li>
  </ol>
  <h2>Vyhadzovanie</h2>
  <p>Keď figúrka zastane na políčku súpera, jeho figúrka sa vracia domov a letí po ňom paradajka. Vyhadzovať netreba, môžete ísť inou figúrkou. Na políčko s vlastnou figúrkou sa vstúpiť nedá, preskočiť ju môžete.</p>
  <h2>Cieľ</h2>
  <p>Do cieľa treba hodiť presne, ďalej ako na jeho posledné políčko sa zájsť nedá. V cieli už figúrku nikto nevyhodí a môžete ju tam ešte posúvať.</p>
  <h2>Čas a odchod</h2>
  <p>Keď nestihnete ťah, hra hodí alebo potiahne za vás. <?= self::pause(Clovece::MAX_MISSED) ?> Kto odíde, tomu figúrky zmiznú z dráhy a príde o vklad. Ak ostane pri stole jediný hráč, vyhráva. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci figúrky najďalej od cieľa.', '');
    }

    private static function pause(int $n): string
    {
        return "Po $n zmeškaných ťahoch za sebou dostanete pauzu, kým sa nevrátite.";
    }

    public static function pranks(string $lose, string $ruin): void
    {
        ?>
  <h2>Žarty pri stole</h2>
  <p>Na hru nemajú vplyv a zakladateľ stola ich vie v nastaveniach vypnúť.</p>
  <ul>
    <li><b>Trest:</b> <?= $lose ?> Víťaz mu do <?= Prank::PICK ?> sekúnd vyberie klaunský nos, somárske uši, korunu Kráľa smoly alebo cumlík. Nosí ho do ďalšej výhry.</li>
    <li><b>Fľaky:</b> Paradajka a koláč ostanú na obrázku do ďalšieho rozdania. Vajce si zotriete prstom po svojom obrázku.</li>
    <li><b>Opitý stôl:</b> Po <?= Prank::DRUNK ?> prehrách za sebou sa vám začnú kývať karty. Pomôže výhra alebo voda od krčmára.</li>
    <li><b>Sliepka:</b> Občas prebehne cez stôl. Kto ju z hráčov pri stole prvý ťukne, dostane pár žetónov.</li>
    <?php if ($ruin !== ''): ?><li><b>Smútočný pochod:</b> <?= $ruin ?></li><?php endif ?>
  </ul>
<?php
    }
}
