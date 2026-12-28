<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Otázky do kvízu. Riadok: otázka | správna odpoveď | tri nesprávne. */
final class Otazky
{
    private const ALL = <<<'T'
    Ktorý vrch je najvyšší na Slovensku?|Gerlachovský štít|Kriváň|Rysy|Lomnický štít
    Ktorá rieka preteká cez Bratislavu?|Dunaj|Váh|Hron|Nitra
    Ktorá rieka je najdlhšia na území Slovenska?|Váh|Hron|Dunaj|Orava
    V ktorom roku vznikla samostatná Slovenská republika?|1993|1989|1990|1998
    Koľko krajov má Slovensko?|8|6|7|12
    V ktorom meste je Dóm svätej Alžbety?|Košice|Bratislava|Trnava|Levoča
    Kto uzákonil spisovnú slovenčinu v roku 1843?|Ľudovít Štúr|Anton Bernolák|Ján Kollár|Pavol Dobšinský
    V ktorom meste je drevený oltár Majstra Pavla?|Levoča|Bardejov|Kežmarok|Banská Štiavnica
    Čo vynašiel Jozef Murgaš?|bezdrôtovú telegrafiu|padák|parný stroj|žiarovku
    Čo si dal v roku 1914 patentovať Štefan Banič?|padák|vrtuľník|ponorku|fotoaparát
    Ktoré mesto sa preslávilo ťažbou striebra?|Banská Štiavnica|Senica|Komárno|Michalovce
    Na ktorej rieke leží vodná nádrž Liptovská Mara?|Váh|Orava|Poprad|Hornád
    Ktorý hrad patrí k najväčším hradným zrúcaninám v strednej Európe?|Spišský hrad|Oravský hrad|Bojnický zámok|Strečno
    Aké je hlavné mesto Austrálie?|Canberra|Sydney|Melbourne|Perth
    Aké je hlavné mesto Kanady?|Ottawa|Toronto|Montreal|Vancouver
    Aké je hlavné mesto Turecka?|Ankara|Istanbul|Izmir|Antalya
    Aké je hlavné mesto Portugalska?|Lisabon|Porto|Madrid|Faro
    Aké je hlavné mesto Švajčiarska?|Bern|Zürich|Ženeva|Bazilej
    Aké je hlavné mesto Nórska?|Oslo|Štokholm|Helsinki|Bergen
    Ktorý oceán je najväčší?|Tichý|Atlantický|Indický|Severný ľadový
    Ktorá krajina má najväčšiu rozlohu?|Rusko|Kanada|Čína|USA
    Ktorý štát je najmenší na svete?|Vatikán|Monako|San Maríno|Malta
    Na ktorom svetadiele leží Egypt?|Afrika|Ázia|Európa|Južná Amerika
    Ktorá púšť je najväčšia horúca púšť na svete?|Sahara|Gobi|Kalahari|Atacama
    Ktorý vrch je najvyšší na svete?|Mount Everest|K2|Kilimandžáro|Mont Blanc
    V ktorej krajine stojí Machu Picchu?|Peru|Mexiko|Chile|Brazília
    V ktorom meste je Koloseum?|Rím|Atény|Miláno|Neapol
    Ktoré more oddeľuje Európu od Afriky?|Stredozemné|Čierne|Baltské|Červené
    Akú farbu má stredný pruh talianskej vlajky?|bielu|zelenú|červenú|žltú
    Koľko hviezd je na vlajke Európskej únie?|12|15|27|10
    Ktorá krajina má na vlajke javorový list?|Kanada|Írsko|Libanon|Nový Zéland
    Ktorou menou sa platí v Japonsku?|jen|jüan|won|rupia
    Koľko planét má slnečná sústava?|8|7|9|10
    Ktorá planéta je najväčšia?|Jupiter|Saturn|Neptún|Zem
    Ktorá planéta je najbližšie k Slnku?|Merkúr|Venuša|Mars|Zem
    Ktorej planéte sa hovorí červená?|Mars|Venuša|Jupiter|Saturn
    Kto ako prvý vkročil na Mesiac?|Neil Armstrong|Jurij Gagarin|Buzz Aldrin|John Glenn
    V ktorom roku pristáli ľudia prvý raz na Mesiaci?|1969|1961|1972|1957
    Ako sa volal prvý človek vo vesmíre?|Jurij Gagarin|Neil Armstrong|German Titov|Alan Shepard
    Aká je chemická značka zlata?|Au|Ag|Zl|Go
    Aká je chemická značka železa?|Fe|Ze|Ir|F
    Ktorý plyn tvorí väčšinu vzduchu?|dusík|kyslík|oxid uhličitý|vodík
    Pri akej teplote na úrovni mora vrie voda?|100 °C|90 °C|110 °C|80 °C
    Čo meria barometer?|tlak vzduchu|vlhkosť|rýchlosť vetra|teplotu
    Čo meria seizmograf?|zemetrasenia|hĺbku mora|hluk|žiarenie
    Koľko kostí má dospelý človek?|206|180|250|312
    Ktorý orgán prečerpáva krv?|srdce|pečeň|pľúca|obličky
    Koľko zubov má dospelý človek aj so zubami múdrosti?|32|28|30|36
    Ktorý vitamín sa tvorí v koži na slnku?|D|C|A|B12
    Ktorý orgán ľudského tela je najväčší?|koža|pečeň|mozog|pľúca
    Kto sformuloval teóriu relativity?|Albert Einstein|Isaac Newton|Galileo Galilei|Nikola Tesla
    Ktorý kov je pri izbovej teplote kvapalný?|ortuť|olovo|cín|zinok
    Koľko minút má jeden deň?|1440|1240|1600|3600
    Koľko je 7 krát 8?|56|54|48|64
    Koľko stupňov má súčet uhlov v trojuholníku?|180|90|270|360
    Ktoré číslo je prvočíslo?|17|15|21|27
    Koľko strán má šesťuholník?|6|5|7|8
    Akú rímsku číslicu má číslo 50?|L|C|D|X
    Ktoré zviera je najrýchlejšie na súši?|gepard|lev|antilopa|kôň
    Ktoré zviera je najväčšie na svete?|vráskavec obrovský|slon africký|žralok veľrybí|žirafa
    Ktorý vták nevie lietať?|pštros|orol|bocian|sova
    Koľko nôh má pavúk?|8|6|10|12
    Koľko sŕdc má chobotnica?|3|1|2|8
    Čím sa živí koala?|listami eukalyptu|bambusom|hmyzom|ovocím
    Čím sa živí najmä panda veľká?|bambusom|rybami|orechmi|trávou
    Ako sa volá mláďa koňa?|žriebä|teľa|jahňa|kozľa
    Ktorý cicavec vie naozaj lietať?|netopier|veverica|lenochod|ježko
    Kde žijú tučniaky vo voľnej prírode?|na južnej pologuli|na severnom póle|v Grónsku|na Sibíri
    Čo vyrábajú včely?|med|hodváb|mlieko|živicu
    Z čoho sa vyrába hodváb?|z vlákna húsenice priadky|z bavlny|z ovčej vlny|z ľanu
    Ktorý strom má žalude?|dub|buk|breza|lipa
    Ktorý strom na zimu zhadzuje ihličie?|smrekovec|smrek|borovica|jedľa
    Z čoho sa vyrába tofu?|zo sóje|z ryže|z mlieka|z kukurice
    Z čoho sa robí bryndza?|z ovčieho syra|z kozieho mäsa|zo zemiakov|z múky
    Ktorá krajina je domovom pizze?|Taliansko|Grécko|Španielsko|Francúzsko
    Z ktorej krajiny pochádza suši?|Japonsko|Čína|Thajsko|Vietnam
    Z čoho sa vyrába čokoláda?|z kakaových bôbov|z kávových zŕn|z orechov|z vanilky
    Z čoho sa vyrába víno?|z hrozna|z jabĺk|z jačmeňa|z ryže
    Z čoho sa robí guacamole?|z avokáda|z uhorky|z brokolice|z hrášku
    Ktoré korenie je najdrahšie na svete?|šafran|vanilka|škorica|kardamóm
    Kto namaľoval Monu Lisu?|Leonardo da Vinci|Michelangelo|Raffael|Rembrandt
    Kto namaľoval Hviezdnu noc?|Vincent van Gogh|Claude Monet|Pablo Picasso|Salvador Dalí
    Kto zložil Osudovú symfóniu?|Ludwig van Beethoven|Mozart|Bach|Vivaldi
    Kto napísal hru Rómeo a Júlia?|William Shakespeare|Molière|Goethe|Čechov
    Kto napísal knihu Malý princ?|Antoine de Saint-Exupéry|Jules Verne|Victor Hugo|Alexandre Dumas
    Kto napísal knihy o Harrym Potterovi?|J. K. Rowlingová|J. R. R. Tolkien|Agatha Christie|Astrid Lindgrenová
    Kto napísal Pána prsteňov?|J. R. R. Tolkien|C. S. Lewis|George Orwell|Terry Pratchett
    Kto zbieral slovenské ľudové rozprávky?|Pavol Dobšinský|Ján Hollý|Andrej Sládkovič|Janko Kráľ
    Kto napísal báseň Marína?|Andrej Sládkovič|Ján Botto|Pavol Országh Hviezdoslav|Samo Chalupka
    Kto napísal Hájnikovu ženu?|Pavol Országh Hviezdoslav|Martin Kukučín|Ján Botto|Milan Rúfus
    Koľko strún má klasická gitara?|6|4|5|7
    Koľko kláves má bežný klavír?|88|76|92|64
    Ktorý nástroj má slovenský pôvod a zapísali ho do zoznamu UNESCO?|fujara|husle|klavír|harfa
    Ktorá skupina naspievala Bohemian Rhapsody?|Queen|The Beatles|ABBA|U2
    Z ktorej krajiny pochádza skupina ABBA?|Švédsko|Nórsko|Dánsko|Anglicko
    Z ktorého mesta pochádzala skupina The Beatles?|Liverpool|Londýn|Manchester|Glasgow
    Ako sa volá hlavný hrdina filmov Hviezdne vojny, syn Dartha Vadera?|Luke Skywalker|Han Solo|Obi-Wan Kenobi|Yoda
    Kto režíroval film Titanic?|James Cameron|Steven Spielberg|George Lucas|Ridley Scott
    Ktorá farba vznikne zmiešaním modrej a žltej?|zelená|fialová|oranžová|hnedá
    Koľko hráčov jedného tímu je vo futbale na ihrisku?|11|10|9|12
    Koľko hráčov jedného tímu je v hokeji na ľade vrátane brankára?|6|5|7|8
    V ktorom roku získalo Slovensko titul majstra sveta v hokeji?|2002|2000|2004|2012
    Za ktorý cyklistický titul je známy Peter Sagan?|trojnásobný majster sveta|víťaz Tour de France|víťaz Gira|olympijský víťaz
    V ktorom športe vyhrala Petra Vlhová olympijské zlato?|zjazdové lyžovanie|biatlon|krasokorčuľovanie|beh na lyžiach
    V ktorom športe získala Anastasia Kuzminová olympijské medaily?|biatlon|tenis|plávanie|lyžovanie
    Ako často sa konajú letné olympijské hry?|každé 4 roky|každé 2 roky|každých 5 rokov|každý rok
    Koľko kruhov je v olympijskom znaku?|5|4|6|7
    V ktorej krajine sa konali prvé novoveké olympijské hry?|Grécko|Francúzsko|Taliansko|Anglicko
    Aká dlhá je maratónska trať, zaokrúhlene?|42 km|40 km|45 km|50 km
    Ktorá figúrka sa v šachu pohybuje do tvaru L?|jazdec|strelec|veža|kráľ
    Koľko políčok má šachovnica?|64|81|100|49
    Koľko bodov má v snookeri čierna guľa?|7|5|6|8
    Koľko kariet je v bežnom balíčku bez žolíkov?|52|48|54|32
    V ktorom roku sa začala prvá svetová vojna?|1914|1918|1912|1939
    V ktorom roku sa skončila druhá svetová vojna?|1945|1944|1946|1939
    V ktorom roku padol Berlínsky múr?|1989|1991|1985|1993
    Kedy prebehla Nežná revolúcia?|november 1989|august 1968|január 1993|máj 1945
    Kedy bolo Slovenské národné povstanie?|1944|1939|1948|1918
    Kto bol prvým prezidentom samostatnej Slovenskej republiky?|Michal Kováč|Rudolf Schuster|Vladimír Mečiar|Ivan Gašparovič
    Kto bol prvým prezidentom Československa?|T. G. Masaryk|Edvard Beneš|Václav Havel|Ludvík Svoboda
    V ktorom roku prijalo Slovensko euro?|2009|2004|2007|2011
    V ktorom roku vstúpilo Slovensko do Európskej únie?|2004|1999|2007|2009
    Kto objavil Ameriku v roku 1492?|Krištof Kolumbus|Vasco da Gama|Fernão de Magalhães|James Cook
    Ktorá panovníčka zaviedla povinnú školskú dochádzku?|Mária Terézia|Alžbeta I.|Katarína Veľká|Sissi
    Ktorí misionári prišli na Veľkú Moravu v roku 863?|Konštantín a Metod|Peter a Pavol|Svorad a Benedikt|Vojtech a Radim
    Ako sa volal posledný ruský cár?|Mikuláš II.|Peter Veľký|Ivan Hrozný|Alexander II.
    Ktorá loď sa potopila v apríli 1912?|Titanic|Lusitania|Bismarck|Mayflower
    Ktorému bohu zodpovedá grécky Zeus v rímskej mytológii?|Jupiter|Mars|Neptún|Merkúr
    Kto podľa mýtu letel príliš blízko slnka?|Ikaros|Odyseus|Achilles|Herkules
    Čo znamená skratka WWW?|World Wide Web|World Web Work|Wide World Window|Web World Wire
    Ktorá firma vyrába telefóny iPhone?|Apple|Samsung|Google|Nokia
    Koľko bitov má jeden bajt?|8|4|16|10
    Ako sa volá spoluzakladateľ Microsoftu?|Bill Gates|Steve Jobs|Mark Zuckerberg|Elon Musk
    Koľko dní má február v priestupnom roku?|29|28|30|31
    Kedy sa na Slovensku oslavuje Mikuláš?|6. decembra|24. decembra|1. januára|13. decembra
    Čo sa na Slovensku pripomína 29. augusta?|výročie SNP|Deň Ústavy|Deň víťazstva|Sviatok práce
    Kedy má meniny Štefan?|26. decembra|1. januára|19. marca|6. januára
    Ktoré ročné obdobie sa začína v marci?|jar|leto|jeseň|zima
    Aké je telefónne číslo tiesňového volania v celej Európskej únii?|112|911|155|150
    Akú farbu dostaneme, keď zmiešame červenú a bielu?|ružovú|oranžovú|fialovú|béžovú
    Ktorý drahokam má červenú farbu?|rubín|smaragd|zafír|topás
    Ktorý materiál je najtvrdší v prírode?|diamant|oceľ|žula|kremeň
    T;

    /** @return list<array{0:string,1:string[]}> otázka a odpovede, prvá je správna */
    public static function all(): array
    {
        return array_map(static function (string $line): array {
            $p = explode('|', trim($line));
            return [$p[0], array_slice($p, 1)];
        }, explode("\n", self::ALL));
    }
}
