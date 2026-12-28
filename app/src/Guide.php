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
            'uno' => 'Prikladá sa karta rovnakej farby alebo rovnakého znaku. Kto sa zbaví všetkých kariet prvý, vyhráva kolo. Chýbajúcich hráčov nahradia boti.',
            'prezident' => 'Prebíjajte vyššími kartami a zbavte sa ich čo najskôr. Kto skončí prvý, je v ďalšom kole prezident, posledný je otrok a odovzdá mu svoje najlepšie karty.',
            'kocky' => 'Päť kociek, na každý ťah tri hody. Výsledok si zapíšete do jedného políčka hárku a vyhráva najvyšší súčet.',
            'pexeso' => 'Otočte dve kartičky. Ak sú rovnaké, necháte si ich a idete znova. Vyhráva ten, kto nájde najviac dvojíc.',
            'piskvorky' => 'Kto prvý spojí päť svojich znakov v rade, vyhráva. Na veľkej ploche môžu hrať naraz až štyria.',
            'lodicky' => 'Rozmiestnite si lode a strieľajte na políčka súperov. Vyhráva ten, komu ako poslednému ostane aspoň jedna loď.',
            'postreh' => 'Keď sa obrazovka zmení na zelenú, ťuknite čo najrýchlejšie. Hrá sa na body a bez žetónov, lebo rýchlosť závisí aj od telefónu.',
            'monopoly' => 'Kupujte slovenské mestá, stavajte domy a vyberajte nájom. Vyhráva ten, kto má na konci najväčší majetok alebo ako jediný neskrachuje.',
            'scrabble' => 'Skladajte slová z písmen na spoločnej ploche. Každé slovo skontroluje slovník a dĺžne a mäkčene sa neriešia.',
            'kviz' => 'Všetci odpovedajú na tú istú otázku naraz. Za správnu odpoveď sú body a za rýchlosť ďalšie.',
            'tabu' => 'Opíšte slovo tak, aby ho ostatní uhádli a vy ste pritom nepoužili žiadne zo zakázaných. Od štyroch hráčov sa hrá na dve družstvá. Boti hrať nevedia.',
            'ktosom' => 'Všetci vidia, kto ste, iba vy nie. Pýtajte sa otázky, na ktoré sa odpovedá áno alebo nie, a uhádnite to. Treba aspoň dvoch ľudí.',
            'klamar' => 'K čudnému slovu každý vymyslí falošný význam a potom sa háda, ktorý je pravý. Treba aspoň troch ľudí, boti klamať nevedia.',
            'pravdy' => 'Každý o sebe napíše dve pravdy a jednu lož. Ostatní hádajú, čo je lož. Treba aspoň dvoch ľudí.',
            'mafia' => 'V noci mafia vyradí obeť, cez deň sa mesto radí a hlasuje, kto odíde. Treba aspoň štyroch ľudí.',
            'vety' => 'Všetci dopĺňajú tú istú vetu a potom hlasujú za najvtipnejšiu. Kto ju napísal, sa ukáže až na konci. Treba aspoň troch ľudí.',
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

    private static function uno(): void
    {
        ?>
  <h1>Ako sa hrá Posledná karta</h1>
  <?php Page::gameSwitch('rules.php', 'uno') ?>
  <p>Hrá <?= Uno::MIN_SEATS ?> až <?= Uno::MAX_SEATS ?> hráčov so 108 kartami štyroch farieb. Každý dostane sedem kariet a kto sa zbaví všetkých prvý, vyhráva kolo.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Na kôpku priložte kartu rovnakej farby alebo rovnakého čísla či znaku, aký má vrchná karta. Divokú kartu môžete dať na všetko.</li>
    <li>Kto nemá čo priložiť alebo nechce, potiahne si jednu kartu. Ak sa hodí, môže ju hneď priložiť, inak ide ďalší hráč.</li>
  </ol>
  <h2>Karty so zvláštnym účinkom</h2>
  <dl class="moves">
    <dt>Stojí</dt><dd>Ďalší hráč príde o ťah.</dd>
    <dt>Zmena smeru</dt><dd>Hrá sa opačným smerom. Pri dvoch hráčoch súper stojí a idete znova.</dd>
    <dt>+2</dt><dd>Ďalší hráč berie dve karty a príde o ťah.</dd>
    <dt>Divoká</dt><dd>Vyberiete farbu, ktorá platí ďalej.</dd>
    <dt>Divoká +4</dt><dd>Vyberiete farbu a ďalší hráč berie štyri karty a príde o ťah. Priložiť ju môžete, iba keď nemáte žiadnu kartu platnej farby.</dd>
  </dl>
  <p>Podľa nastavenia stola sa karty +2 a +4 môžu sčítavať. Kto má brať, môže priložiť ďalšiu +2 na +2 alebo +4 na ktorúkoľvek z nich a všetky karty potom berie až ten, kto už nemá čím odpovedať.</p>
  <h2>Posledná karta!</h2>
  <p>Skôr než priložíte predposlednú kartu, ťuknite na Ohlásiť poslednú. Ak na to zabudnete, môžete to ešte ohlásiť dodatočne, no kým to nespravíte, môže vás ktokoľvek nachytať a beriete dve karty. Čas na to je do ďalšej priloženej karty.</p>
  <h2>Koniec hry</h2>
  <p>Víťaz kola dostane body za karty, ktoré ostali ostatným: číslo má svoju hodnotu, karty so znakom 20 a divoké 50. Hrá sa na jedno kolo, do 200 alebo do 500 bodov, podľa nastavenia stola. Celkový víťaz berie bank.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, potiahne si kartu. <?= self::pause(Uno::MAX_MISSED) ?> Kto odíde, príde o vklad. Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function prezident(): void
    {
        ?>
  <h1>Ako sa hrá Prezident</h1>
  <?php Page::gameSwitch('rules.php', 'prezident') ?>
  <p>Hrajú <?= Prezident::MIN_SEATS ?> až <?= Prezident::MAX_SEATS ?> hráči s 52 kartami, ktoré sa rozdajú všetky. Cieľom je zbaviť sa kariet čo najskôr. Najnižšia je trojka, nad esom je už iba dvojka.</p>
  <h2>Štich</h2>
  <ol>
    <li>Prvý hráč vynesie jednu kartu alebo dve, tri či štyri rovnakej hodnoty. V prvom kole začína ten, kto má krížovú trojku, vyniesť však môže čokoľvek.</li>
    <li>Ostatní po poradí prebíjajú rovnakým počtom kariet vyššej hodnoty alebo pasujú. Kto pasoval, čaká do konca štichu.</li>
    <li>Keď už nikto neprebije, ten, kto dal posledné karty, vynáša znova.</li>
    <li>Dvojka štich hneď ukončí, prebiť sa nedá.</li>
  </ol>
  <h2>Prezident a otrok</h2>
  <p>Kto sa zbaví kariet prvý, je v ďalšom kole prezident. Posledný je otrok a hneď po rozdaní mu odovzdá svoje dve najlepšie karty. Prezident mu vráti dve, ktoré si sám vyberie. Od štyroch hráčov si predposledný s druhým takto vymenia jednu kartu. Kolo potom začína prezident.</p>
  <h2>Body</h2>
  <p>Posledný v kole nedostane nič, predposledný bod, ten pred ním dva a tak ďalej. Hrá sa na toľko kôl, koľko určil zakladateľ stola, a kto má na konci najviac bodov, berie bank. Pri zhode sa bank delí.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, pasuje, a keď vynáša, zahrá najnižšiu kartu. <?= self::pause(Prezident::MAX_MISSED) ?> Kto odíde, príde o vklad. Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function kocky(): void
    {
        ?>
  <h1>Ako sa hrá Kocky</h1>
  <?php Page::gameSwitch('rules.php', 'kocky') ?>
  <p>Hrajú <?= Kocky::MIN_SEATS ?> až <?= Kocky::MAX_SEATS ?> hráči s piatimi kockami. Každý má svoj hárok a do každého políčka zapíše raz. Vyhráva najvyšší súčet.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Hoďte všetkými piatimi kockami.</li>
    <li>Ťuknite na kocky, ktoré si chcete nechať, a hoďte ostatnými. Spolu máte tri hody, skončiť môžete aj skôr.</li>
    <li>Výsledok zapíšte do jedného voľného políčka. Ak sa nikam nehodí, niektoré musíte obetovať za nula bodov.</li>
  </ol>
  <h2>Políčka</h2>
  <dl class="moves">
    <dt>Jednotky až šestky</dt><dd>Súčet kociek s daným číslom. Kto ich v tejto časti nazbiera aspoň 63, dostane 35 bodov navyše.</dd>
    <dt>3 rovnaké</dt><dd>Aspoň tri rovnaké, ráta sa súčet všetkých kociek.</dd>
    <dt>4 rovnaké</dt><dd>Aspoň štyri rovnaké, ráta sa súčet všetkých kociek.</dd>
    <dt>Full house</dt><dd>Tri rovnaké a dve rovnaké, 25 bodov.</dd>
    <dt>Malá postupka</dt><dd>Štyri čísla po sebe, 30 bodov.</dd>
    <dt>Veľká postupka</dt><dd>Päť čísel po sebe, 40 bodov.</dd>
    <dt>5 rovnakých</dt><dd>50 bodov.</dd>
    <dt>Šanca</dt><dd>Súčet všetkých kociek, čokoľvek padne.</dd>
  </dl>
  <h2>Ďalších päť rovnakých</h2>
  <p>Ak už máte za päť rovnakých zapísaných 50 bodov a padnú vám znova, dostanete 100 bodov navyše. Zapísať ich musíte k ich číslu. Keď je už toto políčko plné, platia vám ako full house alebo ktorákoľvek postupka.</p>
  <p>V krátkej hre sa hrá iba na sedem náhodne vybraných políčok, pre všetkých rovnakých.</p>
  <h2>Čas a odchod</h2>
  <p>Keď nestihnete ťah, hra ho dohrá za vás. <?= self::pause(Kocky::MAX_MISSED) ?> Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function pexeso(): void
    {
        ?>
  <h1>Ako sa hrá pexeso</h1>
  <?php Page::gameSwitch('rules.php', 'pexeso') ?>
  <p>Hrá <?= Pexeso::MIN_SEATS ?> až <?= Pexeso::MAX_SEATS ?> hráčov. Na stole leží 24, 36, 48 alebo 64 kartičiek obrázkom dole a každý obrázok je tam dvakrát.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Otočte dve kartičky. Vidia ich všetci pri stole.</li>
    <li>Ak je na nich rovnaký obrázok, dvojica je vaša a idete znova.</li>
    <li>Ak nie, kartičky sa otočia späť a ide ďalší hráč. Zapamätajte si, kde boli.</li>
  </ol>
  <h2>Koniec hry</h2>
  <p>Hrá sa, kým nie sú nájdené všetky dvojice alebo kým už vedúceho nikto nemôže dobehnúť. Kto má dvojíc najviac, berie bank, pri zhode sa delí.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, ide ďalší. <?= self::pause(Pexeso::MAX_MISSED) ?> Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej dvojíc. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function piskvorky(): void
    {
        ?>
  <h1>Ako sa hrá piškvorky</h1>
  <?php Page::gameSwitch('rules.php', 'piskvorky') ?>
  <p>Hrajú <?= Piskvorky::MIN_SEATS ?> až <?= Piskvorky::MAX_SEATS ?> hráči na ploche 15 krát 15 políčok, každý má svoj znak a farbu.</p>
  <h2>Ťah</h2>
  <p>Ťuknite na voľné políčko a ťah potvrďte. Pri dotyku tak znak nepoložíte omylom vedľa. Kto prvý spojí päť svojich znakov vodorovne, zvislo alebo šikmo, vyhráva kolo. Viac ako päť v rade platí tiež.</p>
  <p>V nastavení stola sa dajú zvoliť aj štyri v rade. Hra je potom rýchlejšia a hodí sa najmä pre troch a štyroch.</p>
  <h2>Koniec hry</h2>
  <p>Hrá sa na jednu, dve alebo tri vyhrané kolá. Začína vždy niekto iný. Keď sa zaplní celá plocha, kolo je nerozhodné a hrá sa odznova. Ak sa to stane druhýkrát, vyhráva ten, kto má viac vyhraných kôl, a pri zhode sa bank delí.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, príde oň. <?= self::pause(Piskvorky::MAX_MISSED) ?> Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej výhier. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function lodicky(): void
    {
        ?>
  <h1>Ako sa hrá lodičky</h1>
  <?php Page::gameSwitch('rules.php', 'lodicky') ?>
  <p>Hrajú <?= Lodicky::MIN_SEATS ?> až <?= Lodicky::MAX_SEATS ?> hráči, každý má vlastné more 10 krát 10 políčok a desať lodí. Súperi ich nevidia.</p>
  <h2>Rozmiestnenie</h2>
  <p>Máte jednu loď na štyri políčka, dve na tri, tri na dve a štyri na jedno. Lode sa nesmú dotýkať, ani rohom. Hra vám ich rozloží sama. Ak chcete loď presunúť, ťuknite na ňu a potom na nové miesto, tlačidlom ju otočíte. Rozloženie si môžete dať aj zamiešať. Na to je 75 sekúnd.</p>
  <h2>Streľba</h2>
  <ol>
    <li>Pri viacerých súperoch si najprv vyberte, na koho strieľate.</li>
    <li>Ťuknite na políčko a vystreľte.</li>
    <li>Po zásahu strieľate znova, po vode ide ďalší hráč. V nastavení stola sa dá zvoliť, že sa hráči striedajú po každom výstrele.</li>
    <li>Keď zasiahnete všetky políčka lode, je potopená a voda okolo nej sa vyznačí.</li>
  </ol>
  <h2>Koniec hry</h2>
  <p>Kto príde o všetky lode, vypadáva. Posledný, komu nejaká ostala, berie bank.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne vystreliť, ide ďalší. <?= self::pause(Lodicky::MAX_MISSED) ?> Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto mal v hre najmenej zásahov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function postreh(): void
    {
        ?>
  <h1>Ako sa hrá Postreh</h1>
  <?php Page::gameSwitch('rules.php', 'postreh') ?>
  <p>Hrá <?= Postreh::MIN_SEATS ?> až <?= Postreh::MAX_SEATS ?> hráčov naraz. Čakáte na zelenú a kto ťukne prvý, má najviac bodov.</p>
  <h2>Kolo</h2>
  <ol>
    <li>Obrazovka je červená. Čakajte, čas do zelenej je zakaždým iný.</li>
    <li>Keď sa zmení na zelenú, ťuknite kamkoľvek na ňu.</li>
    <li>Najrýchlejší dostane 3 body, druhý 2 a tretí 1.</li>
    <li>Kto ťukne pred zelenou, príde o bod. Pod nulu sa klesnúť nedá.</li>
  </ol>
  <p>Podľa nastavenia stola môže najprv blysnúť žltá alebo modrá. Na tie neťukajte.</p>
  <h2>Koniec hry</h2>
  <p>Hrá sa 5, 10 alebo 15 kôl a vyhráva najviac bodov. Čas sa meria priamo vo vašom telefóne alebo počítači, takže pomalý internet neškodí. Hrá sa vždy bez žetónov.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto neťukne v <?= Postreh::MAX_MISSED ?> kolách za sebou, dostane pauzu, kým sa nevráti.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function monopoly(): void
    {
        ?>
  <h1>Ako sa hrá Magnát</h1>
  <?php Page::gameSwitch('rules.php', 'monopoly') ?>
  <p>Hrá <?= Monopoly::MIN_SEATS ?> až <?= Monopoly::MAX_SEATS ?> hráčov. Každý začína na Štarte s <?= chips(Monopoly::CASH) ?> peniazmi, ktoré platia iba v tejto hre. So žetónmi na účte nemajú nič spoločné.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Hoďte dvoma kockami a figúrka sa posunie. Za prechod cez Štart dostanete <?= Monopoly::PASS ?>.</li>
    <li>Na voľnom meste alebo vlaku si ho môžete kúpiť. Ak nechcete, nič sa nedeje a ostane voľné.</li>
    <li>Na cudzom meste alebo vlaku zaplatíte jeho majiteľovi nájom.</li>
    <li>Keď padnú dve rovnaké čísla, idete znova. Po tretej dvojici za sebou však idete do väzenia.</li>
  </ol>
  <h2>Nájom a domy</h2>
  <p>Základný nájom je desatina ceny mesta. Kto má všetky mestá jednej farby, berie dvojnásobok a môže na nich stavať. Dom stojí polovicu ceny mesta a stavia sa rovnomerne, teda druhý dom až vtedy, keď prvý stojí vo všetkých mestách farby. Stavať môžete pred hodom.</p>
  <dl class="moves">
    <dt>1 dom</dt><dd>4-násobok základného nájmu</dd>
    <dt>2 domy</dt><dd>9-násobok</dd>
    <dt>3 domy</dt><dd>16-násobok</dd>
    <dt>Hotel</dt><dd>24-násobok. Je to štvrtý a posledný stupeň.</dd>
    <dt>Vlak</dt><dd>Nájom 35, a kto má oba vlaky, berie 80.</dd>
  </dl>
  <p>Cenu, nájom a majiteľa uvidíte, keď ťuknete na políčko.</p>
  <h2>Ponuky</h2>
  <p>Pred hodom môžete inému hráčovi ponúknuť peniaze za jeho mesto alebo vlak. Buď súhlasí, alebo odmietne. V jednom ťahu sa dá dať jedna ponuka a mestá, na ktorých farbe už stoja domy, sa odkúpiť nedajú.</p>
  <h2>Ostatné políčka</h2>
  <dl class="moves">
    <dt>Šanca</dt><dd>Potiahne sa karta. Môže priniesť peniaze, výdavok alebo cestu inam.</dd>
    <dt>Daň</dt><dd>Zaplatíte 100.</dd>
    <dt>Do väzenia</dt><dd>Presuniete sa do väzenia. Von idete, keď hodíte dve rovnaké čísla alebo pred hodom zaplatíte <?= Monopoly::BAIL ?>. Po treťom neúspešnom hode zaplatíte a idete von tak či tak.</dd>
    <dt>Väzenie a Parkovisko</dt><dd>Keď na ne iba prídete, nič sa nedeje.</dd>
  </dl>
  <h2>Keď dôjdu peniaze</h2>
  <p>Banka vám sama odkúpi domy a potom mestá za polovicu ceny, začne tými najlacnejšími. Ak to nestačí, ste na mizine a pre vás sa hra končí.</p>
  <h2>Koniec hry</h2>
  <p>Hrá sa 10, 15 alebo 25 kôl, alebo kým neostane posledný, podľa nastavenia stola. Na konci sa zrátajú peniaze a cena miest, vlakov a domov. Najväčší majetok vyhráva a berie bank.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, za toho hodí hra a nič nekúpi. <?= self::pause(Monopoly::MAX_MISSED) ?> Kto odíde, príde o vklad a jeho mestá sú znova voľné. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenší majetok. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function scrabble(): void
    {
        ?>
  <h1>Ako sa hrá Písmenká</h1>
  <?php Page::gameSwitch('rules.php', 'scrabble') ?>
  <p>Hrajú <?= Scrabble::MIN_SEATS ?> až <?= Scrabble::MAX_SEATS ?> hráči na ploche 15 krát 15 políčok. Každý má v zásobníku sedem písmen, ktoré vidí iba on.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Ťuknite na políčko, kde sa má slovo začať. Ďalším ťuknutím naň zmeníte smer, slovo ide doprava alebo dole.</li>
    <li>Ťukajte na písmená. Položené písmeno vrátite, keď naň ťuknete.</li>
    <li>Potvrďte tlačidlom Zahrať a písmená sa vám doplnia z vrecúška.</li>
  </ol>
  <p>Prvé slovo ide cez hviezdičku v strede. Každé ďalšie sa musí dotýkať písmen, ktoré už na ploche ležia, a platné musia byť všetky slová, ktoré tým vzniknú.</p>
  <h2>Slová</h2>
  <p>Píše sa bez dĺžňov a mäkčeňov, takže Č je C a Á je A. Slovo musí byť v slovníku, inak ho hra nezoberie a môžete skúsiť iné. Prázdny kameň je žolík, zastúpi ktorékoľvek písmeno, ale body zaň nie sú.</p>
  <h2>Body</h2>
  <ul>
    <li>Rátajú sa hodnoty písmen vo všetkých nových slovách.</li>
    <li>Políčka 2× P a 3× P násobia písmeno, 2× S a 3× S celé slovo. Platia iba v ťahu, v ktorom ste ich zakryli.</li>
    <li>Kto položí všetkých sedem písmen naraz, dostane <?= Scrabble::ALL ?> bodov navyše.</li>
  </ul>
  <h2>Výmena</h2>
  <p>Namiesto slova môžete vymeniť ľubovoľný počet písmen, kým je ich vo vrecúšku aspoň sedem. Prídete tým o ťah.</p>
  <h2>Koniec hry</h2>
  <p>Hra sa končí, keď je vrecúško prázdne a niekto minie všetky písmená, alebo keď sa dlho nikomu nepodarí nič položiť. Za písmená, ktoré vám ostali, sa body odrátajú a kto minul všetky, dostane ich k svojim. Celá hra má 100 písmen, krátka 60. Najviac bodov berie bank.</p>
  <h2>Čas a odchod</h2>
  <p>Kto nestihne ťah, vynechá ho. <?= self::pause(Scrabble::MAX_MISSED) ?> Kto odíde, príde o vklad. Pri hre bez žetónov môžete miesto bota prevziať aj počas hry.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function kviz(): void
    {
        ?>
  <h1>Ako sa hrá Kvíz</h1>
  <?php Page::gameSwitch('rules.php', 'kviz') ?>
  <p>Hrá <?= Kviz::MIN_SEATS ?> až <?= Kviz::MAX_SEATS ?> hráčov. Všetci dostanú naraz tú istú otázku a štyri odpovede, z ktorých je jedna správna.</p>
  <h2>Otázka</h2>
  <ol>
    <li>Ťuknite na odpoveď, kým beží čas. Zmeniť sa už nedá.</li>
    <li>Keď odpovedia všetci alebo sa čas skončí, ukáže sa správna odpoveď aj to, kto čo vybral.</li>
  </ol>
  <h2>Body</h2>
  <p>Správna odpoveď má <?= Kviz::RIGHT ?> bodov a k tomu až <?= Kviz::FAST ?> ďalších za rýchlosť. Za nesprávnu sa nič neodráta, tipovať sa teda oplatí.</p>
  <h2>Koniec hry</h2>
  <p>Hrá sa 5, 10, 15 alebo 20 otázok, podľa nastavenia stola. Najviac bodov berie bank, pri zhode sa delí.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto neodpovie na <?= Kviz::MAX_MISSED ?> otázky za sebou, dostane pauzu, kým sa nevráti. Kto odíde, príde o vklad.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function tabu(): void
    {
        ?>
  <h1>Ako sa hrá Zakázané slová</h1>
  <?php Page::gameSwitch('rules.php', 'tabu') ?>
  <p>Hrajú <?= Tabu::MIN_SEATS ?> až <?= Tabu::MAX_SEATS ?> ľudia. Jeden opisuje slovo, ostatní ho hádajú. Pri opise nesmie zaznieť samotné slovo ani päť zakázaných, ktoré má na kartičke.</p>
  <h2>Družstvá</h2>
  <p>Od štyroch hráčov sa hrá na dve družstvá, ktoré sa v opisovaní striedajú. Háda iba družstvo toho, kto opisuje, a súperi vidia kartičku a dávajú pozor. Dvaja alebo traja hrajú každý sám za seba, bod potom dostane ten, kto opisoval, aj ten, kto uhádol.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Ťuknite na Začať opisovať. Uvidíte slovo a pod ním zakázané slová.</li>
    <li>Opisujte, kým beží čas. Po uhádnutí príde hneď ďalšie slovo.</li>
    <li>Ťažké slovo môžete preskočiť, v jednom ťahu najviac <?= Tabu::SKIPS ?>-krát.</li>
  </ol>
  <h2>Písanie alebo naživo</h2>
  <p>Podľa nastavenia stola si buď píšete, alebo sa rozprávate. Pri písaní hra zakázané slovo ani jeho iný tvar neodošle a uhádnuté slovo spozná sama. Naživo ťuká výsledok ten, kto opisuje. Keď mu zakázané slovo ujde, ťukne na Zaznelo zakázané a o bod sa príde.</p>
  <h2>Koniec hry</h2>
  <p>Každý opisuje raz, dva alebo tri razy, podľa nastavenia stola. Najviac bodov berie bank, družstvo si ho rozdelí. Menšie družstvo má rovnako veľa ťahov ako väčšie, niekto z neho teda opisuje viackrát.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto odíde, príde o vklad. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function ktosom(): void
    {
        ?>
  <h1>Ako sa hrá Kto som</h1>
  <?php Page::gameSwitch('rules.php', 'ktosom') ?>
  <p>Hrajú <?= Ktosom::MIN_SEATS ?> až <?= Ktosom::MAX_SEATS ?> ľudia. Každý dostane známu osobnosť alebo postavu. Vidia ju všetci okrem neho a on má otázkami zistiť, kto je.</p>
  <h2>Ťah</h2>
  <ol>
    <li>Kto je na rade, položí otázku, na ktorú sa dá odpovedať áno alebo nie. Napríklad: Som žena?</li>
    <li>Ostatní odpovedia Áno, Nie alebo Neviem. Platí to, čo povedala väčšina.</li>
    <li>Keď vyhrá áno alebo sa odpovedať nedá, pýtate sa znova. Po odpovedi nie ide ďalší hráč.</li>
    <li>Keď si myslíte, že to viete, ťuknite na Viem, kto som! a napíšte meno. Preklep ani chýbajúci dĺžeň neprekážajú, nesprávny tip však stojí ťah.</li>
  </ol>
  <p>Podľa nastavenia stola si otázky píšete alebo sa pýtate nahlas. Tipuje sa vždy písaním.</p>
  <h2>Body</h2>
  <p>Kolo sa končí, keď neuhádol už iba jeden. Prvý, kto uhádne, má toľko bodov, koľko je hráčov, druhý o bod menej a tak ďalej. Posledný nedostane nič. Hrá sa jedno, dve alebo tri kolá a najviac bodov berie bank.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. <?= self::pause(Ktosom::MAX_MISSED) ?> Kto odíde, príde o vklad. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function klamar(): void
    {
        ?>
  <h1>Ako sa hrá Klamár</h1>
  <?php Page::gameSwitch('rules.php', 'klamar') ?>
  <p>Hrajú <?= Klamar::MIN_SEATS ?> až <?= Klamar::MAX_SEATS ?> ľudia. Hra ukáže čudné, ale skutočné slovo a vy k nemu vymyslíte falošný význam, ktorému ostatní uveria.</p>
  <h2>Kolo</h2>
  <ol>
    <li>Každý napíše svoj falošný význam. Keby ste náhodou trafili pravdu, hra vás požiada o iný.</li>
    <li>Všetky významy sa premiešajú a pridá sa k nim ten pravý.</li>
    <li>Ťuknite na význam, ktorému veríte. Vlastný vybrať nemôžete a máte na to <?= Klamar::PICK ?> sekúnd.</li>
    <li>Ukáže sa pravda aj to, kto koho nachytal.</li>
  </ol>
  <h2>Body</h2>
  <p>Za uhádnutú pravdu sú <?= Klamar::TRUTH ?> body a za každého, kto uveril vášmu významu, jeden. Hrajú sa 3, 5 alebo 8 slov a najviac bodov berie bank.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto dva razy za sebou nič nenapíše, dostane pauzu, kým sa nevráti. Kto odíde, príde o vklad. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function pravdy(): void
    {
        ?>
  <h1>Ako sa hrá Dve pravdy a lož</h1>
  <?php Page::gameSwitch('rules.php', 'pravdy') ?>
  <p>Hrajú <?= Pravdy::MIN_SEATS ?> až <?= Pravdy::MAX_SEATS ?> ľudia. Najlepšia je s kamarátmi, o ktorých si myslíte, že ich poznáte.</p>
  <h2>Kolo</h2>
  <ol>
    <li>Každý napíše o sebe tri vety, dve pravdivé a jednu vymyslenú. Tlačidlom Lož označí tú vymyslenú.</li>
    <li>Potom prídu všetci po jednom na rad. Ostatní majú <?= Pravdy::PICK ?> sekúnd na to, aby ťukli na vetu, ktorú považujú za lož.</li>
    <li>Hra ukáže, čo bola lož a kto na ktorú vetu ťukol.</li>
  </ol>
  <h2>Body</h2>
  <p>Kto lož odhalí, má bod. Za každého, kto sa nechal nachytať, dostane bod autor viet. Hrá sa jedno, dve alebo tri kolá a najviac bodov berie bank.</p>
  <h2>Dobré vedieť</h2>
  <p>Vety vidia všetci pri stole. Nepíšte teda nič, čo by sa ostatní nemali dozvedieť.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto vety nenapíše, v tom kole iba háda. Kto odíde, príde o vklad. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
    }

    private static function mafia(): void
    {
        ?>
  <h1>Ako sa hrá Mafia</h1>
  <?php Page::gameSwitch('rules.php', 'mafia') ?>
  <p>Hrá <?= Mafia::MIN_SEATS ?> až <?= Mafia::MAX_SEATS ?> ľudí. Na začiatku každý tajne dostane rolu. Mafia sa skrýva medzi obyvateľmi mesta a tí ju majú nájsť skôr, než ovládne mesto.</p>
  <h2>Roly</h2>
  <dl class="moves">
    <dt>Mafia</dt><dd>Každú noc vyberie, kto z hry odíde. Do šiestich hráčov je v hre jeden mafián, od siedmich dvaja a tí o sebe vedia.</dd>
    <dt>Detektív</dt><dd>Každú noc preverí jedného hráča a dozvie sa, či patrí k mafii.</dd>
    <dt>Doktor</dt><dd>Každú noc ochráni jedného hráča, aj seba. V hre je od piatich hráčov.</dd>
    <dt>Občan</dt><dd>V noci nič zvláštne nerobí, iba ťukne na toho, koho podozrieva. Vďaka tomu nikto nespozná, kto má akú rolu.</dd>
  </dl>
  <h2>Noc a deň</h2>
  <ol>
    <li>V noci si každý vyberie na svojom mobile, má na to <?= Mafia::NIGHT ?> sekúnd. Keď sa dvaja mafiáni nezhodnú, rozhodne náhoda.</li>
    <li>Ráno sa všetci dozvedia, či niekto odišiel.</li>
    <li>Cez deň sa radíte, nahlas alebo v chate. Keď všetci ťuknú, že môžu hlasovať, čaká sa menej.</li>
    <li>V hlasovaní vyberiete, kto odíde, alebo zvolíte Nikoho. Odíde ten, kto má najviac hlasov. Pri rovnosti neodíde nikto.</li>
  </ol>
  <p>Kto z hry odišiel, môže sa už iba pozerať a do chatu nepíše. V noci do chatu nepíše nikto. Či sa rola toho, kto odišiel, ukáže, určuje nastavenie stola.</p>
  <h2>Koniec hry</h2>
  <p>Mesto vyhráva, keď v hre neostane nikto z mafie. Mafia vyhráva, keď je jej aspoň toľko ako ostatných. Bank si rozdelí celá víťazná strana, aj tí, čo už z hry odišli.</p>
  <h2>Čas a odchod</h2>
  <p>Kto si v noci nevyberie, tomu noc prepadne. Kto sa od stola postaví, príde o vklad a z hry vypadáva. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto ako jediný prehral.', '');
    }

    private static function vety(): void
    {
        ?>
  <h1>Ako sa hrá Doplň vetu</h1>
  <?php Page::gameSwitch('rules.php', 'vety') ?>
  <p>Hrajú <?= Vety::MIN_SEATS ?> až <?= Vety::MAX_SEATS ?> ľudia. Všetci dostanú tú istú nedokončenú vetu a snažia sa ju doplniť čo najvtipnejšie.</p>
  <h2>Kolo</h2>
  <ol>
    <li>Napíšte, čo do vety patrí. Fantázii sa medze nekladú.</li>
    <li>Doplnené vety sa ukážu premiešané a bez mien. Máte <?= Vety::PICK ?> sekúnd na to, aby ste hlasovali za najlepšiu. Za vlastnú hlasovať nemôžete.</li>
    <li>Ukáže sa, kto čo napísal a koľko hlasov dostal.</li>
  </ol>
  <h2>Body</h2>
  <p>Každý hlas je bod a kto má v kole hlasov najviac, dostane jeden navyše. Ak je takých viac, bod navyše nedostane nikto. Hrajú sa 3, 5, 8 alebo 12 viet a najviac bodov berie bank.</p>
  <h2>Prisadnutie a odchod</h2>
  <p>Do hry bez žetónov sa dá pridať aj neskôr, začnete od ďalšieho kola. Kto dva razy za sebou nič nenapíše, dostane pauzu, kým sa nevráti. Kto odíde, príde o vklad. Boti túto hru hrať nevedia.</p>
  <?php
        self::pranks('Dostane ho ten, kto má na konci najmenej bodov. Ak sú takí viacerí, nedostane ho nikto.', '');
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
