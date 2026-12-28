<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Obsah spoločenských hier: zakázané slová, čudné slová, vety na doplnenie a postavy. */
final class Texty
{
    /** Hľadané slovo: päť zakázaných. */
    private const TABU = <<<'T'
    dovolenka:more,leto,oddych,práca,cestovať
    snehuliak:sneh,zima,mrkva,hrniec,guľa
    zubár:zub,vŕtať,bolesť,lekár,ústa
    pizza:Taliansko,syr,cesto,okrúhla,donáška
    futbal:lopta,gól,ihrisko,brána,hráč
    babička:mama,stará,dedko,vnuk,rodina
    policajt:zákon,uniforma,pokuta,zlodej,auto
    Vianoce:stromček,darček,december,Ježiško,kapor
    kávovar:káva,piť,ráno,stroj,espresso
    budík:ráno,vstávať,zvoniť,spať,hodiny
    lietadlo:letieť,pilot,letisko,krídla,obloha
    knižnica:kniha,čítať,požičať,ticho,polica
    zmrzlina:studená,leto,kornútok,sladká,lízať
    dáždnik:dážď,mokrý,počasie,držať,otvoriť
    nemocnica:lekár,chorý,sestrička,posteľ,operácia
    korčule:ľad,zima,hokej,nohy,kĺzať
    včela:med,žihadlo,úľ,hmyz,kvet
    krokodíl:zuby,voda,zelený,Afrika,plaz
    halušky:bryndza,zemiaky,slanina,jedlo,slovenské
    svadba:nevesta,ženích,prsteň,kostol,láska
    výťah:poschodie,schody,budova,hore,tlačidlo
    semafor:červená,zelená,križovatka,auto,svetlo
    kaderník:vlasy,nožnice,strihať,účes,hlava
    kino:film,plátno,pukance,lístok,herec
    hrad:kráľ,stredovek,zrúcanina,veža,kopec
    učiteľ:škola,žiak,trieda,známka,tabuľa
    pirát:loď,more,poklad,páska,noha
    kúzelník:klobúk,zajac,trik,palička,cirkus
    chladnička:jedlo,studené,kuchyňa,mraznička,dvere
    vysávač:prach,koberec,upratovať,hluk,podlaha
    sopka:láva,výbuch,hora,oheň,popol
    dúha:farby,dážď,slnko,obloha,oblúk
    opica:banán,strom,zoo,zviera,človek
    astronaut:vesmír,raketa,mesiac,hviezdy,skafander
    guláš:mäso,kotlík,paprika,polievka,variť
    tetovanie:ihla,koža,obrázok,farba,telo
    kompas:sever,smer,ihla,mapa,turista
    zrkadlo:odraz,sklo,tvár,pozerať,kúpeľňa
    teplomer:teplota,stupeň,horúčka,počasie,merať
    sauna:horúco,pot,para,drevo,nahý
    gitara:struna,hrať,hudba,nástroj,rock
    bocian:dieťa,komín,vták,hniezdo,žaba
    hasič:oheň,voda,auto,hadica,požiar
    diaľnica:auto,rýchlosť,známka,cesta,pruh
    kuchár:variť,jedlo,reštaurácia,čapica,hrniec
    cirkus:klaun,šapitó,zvieratá,akrobat,predstavenie
    hodinky:čas,ruka,ručička,náramok,merať
    lyžovanie:sneh,svah,hory,vlek,palice
    mačka:pes,mňau,zviera,myš,fúzy
    horoskop:hviezdy,znamenie,budúcnosť,lev,noviny
    internet:sieť,počítač,stránka,wifi,web
    most:rieka,prejsť,cesta,stavba,Bratislava
    parfum:vôňa,flakón,žena,voňať,striekať
    drak:oheň,rozprávka,princezná,rytier,hlava
    kaktus:pichliač,púšť,rastlina,voda,kvetináč
    robot:stroj,človek,kov,počítač,automat
    piknik:deka,tráva,jedlo,kôš,príroda
    maratón:beh,kilometer,Košice,bežec,dlhý
    selfie:fotka,mobil,tvár,seba,tyč
    detektív:zločin,lupa,Sherlock,stopa,vrah
    knedľa:cesto,omáčka,kapusta,česká,varená
    ponorka:voda,more,loď,hlboko,periskop
    veterán:auto,staré,vojak,vojna,zberateľ
    ohňostroj:Silvester,obloha,výbuch,farby,polnoc
    klaun:nos,smiech,cirkus,červený,vtip
    dirigent:orchester,palička,hudba,koncert,ruky
    motýľ:krídla,húsenica,hmyz,kvet,lietať
    múmia:Egypt,pyramída,obväz,faraón,mŕtvy
    karaoke:spievať,mikrofón,pieseň,text,bar
    chalupa:dedina,víkend,dom,drevo,príroda
    žuvačka:žuť,bublina,ústa,mäta,nalepiť
    upír:krv,zuby,noc,cesnak,Drakula
    kohút:sliepka,kikiríkí,ráno,dvor,hrebeň
    bicykel:koleso,pedál,jazdiť,prilba,reťaz
    čokoláda:sladká,kakao,mliečna,tabuľka,hnedá
    vankúš:spať,posteľ,hlava,perie,perina
    plavky:voda,kúpalisko,more,leto,obliecť
    ježko:pichliač,jeseň,lístie,zviera,klbko
    krtko:zem,hromada,tunel,záhrada,slepý
    svokra:manžel,mama,žena,rodina,vtip
    psychológ:hlava,problém,gauč,rozprávať,duša
    šach:kráľ,figúrka,mat,hra,kôň
    kosačka:tráva,záhrada,hluk,strihať,benzín
    voľby:hlas,politik,strana,urna,prezident
    dôchodok:práca,starý,peniaze,vek,štát
    zlodej:kradnúť,polícia,peniaze,väzenie,lupič
    pokladnica:peniaze,obchod,platiť,blok,predavačka
    Tatry:hory,Kriváň,sneh,turista,vysoké
    Dunaj:rieka,Bratislava,voda,loď,most
    jazva:rana,koža,operácia,stopa,krv
    pavúk:sieť,nohy,mucha,osem,strach
    anjel:krídla,nebo,biely,Boh,strážny
    popcorn:kukurica,kino,film,soľ,praskať
    prezident:štát,voľby,palác,politik,krajina
    kremeň:kameň,tvrdý,oheň,iskra,minerál
    maliar:štetec,farba,obraz,stena,plátno
    lekvár:slivka,sladký,ovocie,pohár,chlieb
    fúzy:brada,holiť,nos,muž,chlpy
    vodič:auto,volant,preukaz,šofér,jazdiť
    špagety:cestoviny,Taliansko,omáčka,dlhé,paradajka
    blesk:búrka,hrom,obloha,elektrina,svetlo
    labyrint:cesta,stratiť,bludisko,východ,chodba
    pančucha:noha,žena,silonky,nylon,obliecť
    vrtuľník:lietať,vrtuľa,pilot,záchranár,hora
    kominár:komín,šťastie,čierny,sadze,gombík
    záhradník:kvety,záhrada,rýľ,sadiť,rastlina
    truhla:mŕtvy,pohreb,hrob,cintorín,drevo
    jazyk:ústa,hovoriť,chuť,slovenský,lízať
    zápalky:oheň,krabička,drevo,škrtnúť,zapáliť
    basketbal:kôš,lopta,vysoký,driblovať,hráč
    ovca:vlna,salaš,bača,mlieko,biela
    peňaženka:peniaze,karta,vrecko,mince,kabelka
    výplata:peniaze,práca,mesiac,účet,šéf
    novinár:noviny,článok,písať,správy,rozhovor
    paradajka:červená,zelenina,kečup,šalát,polievka
    lavína:sneh,hory,zasypať,lyžiar,nebezpečenstvo
    kravata:oblek,krk,košeľa,uzol,muž
    slimák:ulita,pomalý,sliz,dom,dážď
    tieň:slnko,tma,svetlo,strom,čierny
    trezor:peniaze,banka,kód,zlodej,zamknúť
    ozvena:hory,kričať,hlas,opakovať,zvuk
    T;

    /** Čudné slovo: pravý význam. */
    private const KLAMAR = <<<'T'
    ambit:krytá chodba okolo dvora v kláštore
    akrostich:báseň, v ktorej prvé písmená veršov tvoria slovo
    bula:pápežská listina s pečaťou
    dormitórium:spoločná spálňa mníchov
    eskamotér:kúzelník, ktorý nechá zmiznúť predmety
    fábor:ozdobná stuha
    halapartňa:sekera s bodcom na dlhej žrdi
    homília:kázeň, ktorá vysvetľuje text z Biblie
    inkunábula:kniha vytlačená pred rokom 1501
    kalafuna:živica, ktorou huslisti natierajú sláčik
    kandeláber:stĺp pouličného osvetlenia
    kartuša:ozdobný rám okolo nápisu alebo erbu
    kastelán:správca hradu
    krinolína:široká sukňa vystužená obručami
    lapidárium:zbierka kamenných pamiatok
    mandragora:rastlina, ktorej koreň pripomína postavu človeka
    menhir:vysoký kameň vztýčený v praveku
    metronóm:prístroj, ktorý udáva tempo skladby
    monokel:okuliare iba na jedno oko
    neseser:puzdro na toaletné potreby
    obelisk:štíhly kamenný stĺp zakončený ihlanom
    palimpsest:pergamen, z ktorého zoškrabali text a popísali ho znova
    parazól:slnečník
    rekviem:omša za zosnulých
    skriptórium:miestnosť, v ktorej mnísi prepisovali knihy
    sextant:prístroj, ktorým námorníci merali výšku slnka a hviezd
    solitér:strom, ktorý rastie osamote
    stalagmit:kvapeľ, ktorý rastie zo dna jaskyne
    šafár:správca majera
    škapuliar:pruh látky, ktorý mnísi nosia cez ramená
    tabernákulum:skrinka v kostole, v ktorej sú uložené hostie
    terakota:pálená hlina bez glazúry
    tonzúra:vyholené miesto na hlave mnícha
    torzo:socha bez hlavy a končatín
    triptych:oltárny obraz z troch častí
    vitráž:okno z farebných sklíčok spojených olovom
    filigrán:šperk z jemných drôtikov
    debnár:remeselník, ktorý vyrába sudy
    garbiar:remeselník, ktorý spracúva kože
    mincier:váha s ramenom a posuvným závažím
    mažiar:nádoba, v ktorej sa tĺčikom drví korenie
    črpák:vyrezávaná drevená nádobka na žinčicu
    geleta:drevená nádoba, do ktorej sa na salaši dojí
    strunga:úzky priechod v košiari, pri ktorom sa doja ovce
    trlica:nástroj na lámanie ľanu
    motovidlo:pomôcka na navíjanie priadze
    permoník:škriatok, ktorý žije v bani
    kahanec:malá olejová lampa baníkov
    pavéza:veľký štít, ktorý chránil strelcov
    barbakan:opevnenie predsunuté pred hradnú bránu
    rondel:okrúhla bašta
    donjon:obytná veža hradu
    ataman:veliteľ kozákov
    boľševník:vysoká rastlina, ktorej šťava páli pokožku
    rosička:rastlina, ktorá chytá hmyz na lepkavé kvapky
    axolotl:mexický mlok, ktorý celý život vyzerá ako larva
    okapi:príbuzná žirafy s pásikavými nohami
    vombat:austrálsky vačkovec, ktorého trus má tvar kociek
    narval:morský cicavec s dlhým točeným klom
    samum:horúci piesočný vietor na púšti
    atol:koralový ostrov v tvare prstenca
    kaldera:obrovská priehlbina, ktorá ostane po zrútení sopky
    triskaidekafóbia:strach z čísla trinásť
    somnambul:námesačný človek
    sfragistika:náuka o pečatiach
    onomastika:náuka o vlastných menách
    speleológ:človek, ktorý skúma jaskyne
    kampanológia:náuka o zvonoch
    vexilológia:náuka o vlajkách
    pomológia:náuka o ovocí
    balneológia:náuka o liečení v kúpeľoch
    lipogram:text, v ktorom autor zámerne nepoužil niektoré písmeno
    haruspex:rímsky veštec, ktorý veštil z vnútorností zvierat
    augur:rímsky kňaz, ktorý veštil z letu vtákov
    triéra:grécka loď s tromi radmi vesiel
    numizmatik:zberateľ mincí
    kolofón:záverečná poznámka v starej knihe o tom, kto a kde ju vyrobil
    T;

    /** Vety s vynechaným miestom. */
    private const VETY = <<<'T'
    Najhorší darček na Vianoce je ___.
    Keď sa nikto nepozerá, moja mačka ___.
    Do vesmíru by som si zobral iba ___.
    Moja babka má pod posteľou ___.
    Prezident dnes prekvapil celý národ, keď ___.
    Nová príchuť zmrzliny sa volá ___.
    Dôvod, prečo som prišiel neskoro do práce: ___.
    Tajná prísada v haluškách je ___.
    Na prvom rande nikdy nehovorte: ___.
    V lese som stretol medveďa a on ___.
    Moja superschopnosť je ___.
    Keby zvieratá vedeli hovoriť, prvé by povedali: ___.
    Na mojom náhrobku bude napísané: ___.
    Sused o tretej ráno zvyčajne ___.
    Nová olympijská disciplína je ___.
    Šéf ma vyhodil, pretože ___.
    Najlepšie heslo do počítača je ___.
    Na Slovensku chýba už iba ___.
    Učiteľka zavolala rodičom, lebo ich syn ___.
    Keby som bol neviditeľný, hneď by som ___.
    V chladničke mám vždy ___.
    Najdivnejšia vec, ktorú som našiel vo vrecku, je ___.
    Mimozemšťania prileteli na Zem, aby ___.
    Svadba sa skončila, keď ujo ___.
    Reklama, ktorú by nikto neodvysielal: ___.
    Lekár sa na mňa pozrel a povedal: ___.
    Môj životopis obsahuje jednu lož: ___.
    Namiesto oviec pred spaním počítam ___.
    Najhoršie meno pre psa je ___.
    Film o mojom živote sa bude volať ___.
    Kúzelník vytiahol z klobúka ___.
    V obecnom rozhlase dnes hlásili, že ___.
    Do časovej schránky by som vložil ___.
    Čert prišiel do pekla a zistil, že ___.
    Najkratší vtip na svete: ___.
    Turisti v Tatrách najčastejšie zabudnú ___.
    Moja diéta spočíva v tom, že ___.
    Vedci konečne zistili, prečo ___.
    Keď vyhrám milión, kúpim si ___.
    Piráti nehľadali poklad, ale ___.
    Posledné slová dinosaurov boli: ___.
    Najhoršia výhovorka pri kontrole lístkov je ___.
    Princezná odmietla princa, lebo ___.
    Ježiško mi už tretí rok nenosí ___.
    Na dne jazera leží ___.
    V novej reštaurácii podávajú len ___.
    Svokra mi na narodeniny venovala ___.
    Najčudnejší zákon na svete zakazuje ___.
    Vo výťahu nikdy nerobte toto: ___.
    Kominár prezradil, že v komíne našiel ___.
    Robot sa vzbúril a začal ___.
    Moja prvá veta v novej práci bola: ___.
    Horoskop na dnes: ___.
    Takto spoznáte pravého Slováka: ___.
    V kúpeľoch liečia už aj ___.
    Nová aplikácia do mobilu vám pomôže ___.
    Dedko vždy hovorí: ___.
    Upír nechodí k zubárovi, lebo ___.
    Najhoršia téma pri štedrovečernom stole je ___.
    Starosta sľúbil, že do roka postaví ___.
    Na pustom ostrove by mi najviac chýbalo ___.
    Psychológ mi odporučil, aby som prestal ___.
    Titulok zajtrajších novín: ___.
    Vždy, keď počujem túto pieseň, musím ___.
    Policajt ma zastavil a chcel vidieť ___.
    Skutočný dôvod, prečo vyhynuli mamuty: ___.
    V múzeu mojich úspechov by stálo ___.
    Najmenej užitočný vynález je ___.
    Za desať eur by som bez váhania ___.
    Pri karaoke som omylom ___.
    Kozmonaut otvoril dvere a zakričal: ___.
    Najnudnejšia kniha má názov ___.
    Na dovolenke pri mori sa mi podarilo ___.
    Trpaslík číslo osem sa volal ___.
    Dážď padá preto, lebo ___.
    Keď mám zlú náladu, stačí mi ___.
    Najlepší liek na opicu je ___.
    V deň, keď vypadol internet, ľudia začali ___.
    Môj anjel strážny práve ___.
    Tento stôl by bol dokonalý, keby ___.
    T;

    /** Postavy a známi ľudia, každý v tvare meno, prípadne iné meno za lomkou. */
    private const POSTAVY = 'Jánošík, Milan Rastislav Štefánik, Ľudovít Štúr, Mária Terézia, Napoleon Bonaparte, Kleopatra, Albert Einstein, Leonardo da Vinci, William Shakespeare, Mozart, Beethoven, '
        . 'Krištof Kolumbus, Isaac Newton, Marie Curie, Charles Darwin, Mahátma Gándhí, Nelson Mandela, Winston Churchill, Abraham Lincoln, Alexander Dubček, Václav Havel, Andy Warhol, Vincent van Gogh, Pablo Picasso, '
        . 'Neil Armstrong, Jurij Gagarin, Július Caesar, Johanka z Arku, Alžbeta Bátoriová/Alžbeta Báthoryová, Peter Sagan, Zdeno Chára, Marek Hamšík, Anastasia Kuzminová, Petra Vlhová, Dominika Cibulková, Peter Bondra, '
        . 'Lionel Messi, Cristiano Ronaldo, Michael Jordan, Usain Bolt, Roger Federer, Muhammad Ali, Elvis Presley, Michael Jackson, Freddie Mercury, John Lennon, Madonna, Karel Gott, Marika Gombitová, Meky Žbirka/Miro Žbirka, '
        . 'Jožo Ráž, Marilyn Monroe, Charlie Chaplin, Arnold Schwarzenegger, Bruce Lee, Pavol Országh Hviezdoslav, Pavol Dobšinský, Walt Disney, Steve Jobs, Bill Gates, Harry Potter, Hermiona Grangerová, Lord Voldemort, '
        . 'Gandalf, Frodo Pytliak/Frodo Bublík, Darth Vader, Yoda, Batman, Superman, Spider-Man, Hulk, Wonder Woman, James Bond, Indiana Jones, Sherlock Holmes, Rambo, Terminátor, Zorro, Robin Hood, Tarzan, King Kong, '
        . 'Drakula, Frankenstein, Popoluška, Snehulienka, Červená čiapočka, Šípková Ruženka, Kocúr v čižmách, Peter Pan, Pinocchio, Alica v krajine zázrakov, Malý princ, Pipi Dlhá Pančucha, Macko Pu, Maťko a Kubko, '
        . 'Krtko, Pat a Mat, Rumcajs, Včielka Maja, Šmolko, Shrek, Simpson/Homer Simpson, SpongeBob, Garfield, Mickey Mouse, Káčer Donald, Scooby-Doo, Tom a Jerry, Asterix, Obelix, Pikachu, Super Mario, Lara Croft, '
        . 'Elsa z Ľadového kráľovstva, Santa Claus, Mikuláš, Čert, Zubná víla, Sandokan, Winnetou, Don Quijote, Romeo, Júlia, Hamlet, Odyseus, Herkules, Zeus, Medúza, Cisár Nero';

    /** @return string[] riadky bez odsadenia */
    private static function lines(string $text): array
    {
        return array_map('trim', explode("\n", trim($text)));
    }

    /** @return array<string,string[]> slovo a jeho zakázané slová */
    public static function tabu(): array
    {
        $out = [];
        foreach (self::lines(self::TABU) as $line) {
            [$word, $bans] = explode(':', $line);
            $out[$word] = explode(',', $bans);
        }
        return $out;
    }

    /** @return array<string,string> čudné slovo a jeho význam */
    public static function words(): array
    {
        $out = [];
        foreach (self::lines(self::KLAMAR) as $line) {
            [$word, $what] = explode(':', $line, 2);
            $out[$word] = $what;
        }
        return $out;
    }

    /** @return string[] */
    public static function sentences(): array
    {
        return self::lines(self::VETY);
    }

    /** @return string[] */
    public static function heroes(): array
    {
        return array_map('trim', explode(', ', self::POSTAVY));
    }

    /** Kľúč slova na porovnanie: bez diakritiky a bez koncovky. */
    public static function stem(string $word): string
    {
        $w = (string)preg_replace('/[^A-Z]/', '', Words::plain($word));
        $n = strlen($w);
        return $n < 5 ? $w : substr($w, 0, max(4, $n - 2));
    }

    /** Ktoré zo zakázaných slov sa v texte objaví, aj v inom tvare. */
    public static function caught(string $text, array $bans): ?string
    {
        $words = preg_split('/[^A-Z]+/', Words::plain($text), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($bans as $ban) {
            $s = self::stem($ban);
            foreach ($words as $w) {
                if (strlen($s) < 4 ? str_starts_with($w, $s) && strlen($w) <= strlen($s) + 2 : (str_starts_with($w, $s) && (strlen($s) > 4 || strlen($w) < 9)) || (strlen($s) > 4 && str_contains($w, $s))) {
                    return $ban;
                }
            }
        }
        return null;
    }

    /** Je typ správny? Preklep v dlhšom slove nevadí. */
    public static function hit(string $guess, string $word): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z]/', '', Words::plain($s));
        $b = $f($word);
        foreach ([$guess, ...explode(' ', $guess)] as $part) {
            $a = $f($part);
            if ($a !== '' && ($a === $b || (strlen($b) > 5 && levenshtein($a, $b) < 2))) {
                return true;
            }
        }
        return false;
    }

    /** Uhádnuté meno postavy: celé, alebo priezvisko či výrazné slovo z mena. */
    public static function person(string $guess, string $hero): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z]/', '', Words::plain($s));
        $a = $f($guess);
        foreach (explode('/', $hero) as $name) {
            $words = explode(' ', $name);
            foreach ([$name, end($words)] as $one) {
                $b = $f($one);
                if ($a !== '' && ($a === $b || (strlen($b) > 5 && levenshtein($a, $b) < 2 + (int)(strlen($b) > 11)))) {
                    return true;
                }
            }
        }
        return false;
    }
}
