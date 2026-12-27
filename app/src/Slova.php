<?php
declare(strict_types=1);
defined('POKER') or exit;

/**
 * Slovník slovného futbalu. Slová bez dĺžňov a mäkčeňov sú v assets/slova podľa začiatočného písmena, každé na svojom riadku.
 * Základ je slovenský slovník sk-spell, pozri assets/slova/licencia.txt.
 */
final class Slova
{
    public const MIN = 3;
    /** Bežné podstatné mená, z ktorých vyberajú boti. */
    private const BOTS = 'abeceda adaptér adresa adresár advokátka aféra agenda agentka agentúra agresivita akosť aktivista aktivistka aktivita alchymista alfa aligátor amazonka amfiteáter analýza anamnéza angličtina '
        . 'anketa anténa apokalypsa apríl archa archeológ aréna armáda artikel artritída asistentka astma astra astronóm ateista ateliér atletika atmosféra aura autorita autorka axel baba babička bábika '
        . 'babka bača back bádateľ balada balenie banda banka baránok bariéra barónka basa báseň bašta baterka bavlna baza báza beseda beta bicykel bieda biomasa bitka blbosť blúzka bobor bocian bodka '
        . 'bolesť bomba brada brána bránka brat breza brezina brigáda britva brnenie bronz brožúra brzda bublina búda budova bulvár bunda bunka bunker burina búrka burza bylina bytie bytosť bývanie '
        . 'čajka čakanie časovač časť čata cela čeľaď čeľusť cena cenzúra čepeľ ceruzka červ červeň cesta čeština chalupa charita charta chata chirurg chladič chodba cholera choroba chotár chránič '
        . 'chrípka chudoba chvála chvenie chvíľka chyba čiapka čiara čiarka čiastka cicavec cieľ cievka činiteľ čipka cirkev čistič čítačka čítanie čitáreň čitateľ cítenie členka clona človek cnosť dáma '
        . 'daniel darca dávka dážď dcéra dcérka debata dedič dedička dedina dedinka dedko dedo deka delenie delta desiata dianie diár diecéza diera diéta dilema dióda displej divina dlaň dlažba dĺžka '
        . 'doba dobrota dobytie dodanie dodávka dogma dohoda dolár dolina doložka doména donáška doprava doska dozorca dráha dráma dreň drevina drina družba družina drvič držanie držiteľ drzosť dúha '
        . 'dula duma dutina dužina dvojka dýka efektivita ekonóm ekonomika elektráreň električka elektrika elektrina elektróda elita energetika entita epizóda esej estetika etapa etika etiketa exemplár '
        . 'extáza extraliga fabrika facka fajka fakulta fáma fanúšik fara farba farma farnosť fasáda fauna fáza február fetiš figúrka filter firma flauta flóra flotila fontána forma formula fotenie '
        . 'fotka fraška fráza fuška fyzika gama garáž garda gauč gazda genetika génius genocída geológ gitara gitarista glazúra glukóza golier gorila grafika gramatika gramotnosť grófka grúň guláš guľka '
        . 'guma guráž gymnastika gynekológ hádanka hádka hala hámor hana hanba hangár hasenie havran helma herečka hladina hlava hlaveň hĺbka hliadka hlina hlinka hliva hlúposť hmla hmota hnačka hneď '
        . 'hnoj hnutie hodina hodinka hodnota hojnosť hokej holenie honorár hora horáreň horenie hôrka horúčka hostina hovorca hráčka hračka hrana hranie hrdina hrdinka hrdosť hrebeň hriadeľ hrniec '
        . 'hrobka hromada hrôza hrozba hrsť hŕstka hrúbka hruď hruška huba hudba hustota huta hviezda hydina hydra hygiena hymna idea identita ihla ikona imanie imidž imunita inakosť iniciatíva '
        . 'inštruktáž integrita intenzita inventár iskra izba jabloň jačmeň jaguár jahoda jama január jaseň javorina jazda jazdenie jazva jedáleň jedenie jednanie jednota jednotka jemnosť jeseň ježko '
        . 'joga kábel kabelka kabína kačka káder kaliber kameň kamenec kamera kamoška kampaň kanál kapela kaplnka kapusta kára kariéra karta kašeľ kaštieľ katalóg katar katedra kauza káva kávovar '
        . 'kázanie kazateľ kázeň kazeta kefka klapka klasika klavír klenba kliatba kliešť klietka klíma klinec klinika klobása kľúč kľučka kmeň kmeť kniha knižka koberec kobra kobyla kocka kočka kocúrik '
        . 'kofola kohútik kola koláč koľaj koláž koleda kolega koliba kolíska kolóna kolotoč kóma kométa komnata komora konanie konár konateľ koniec kontra konvoj konzola kopa kopec kopov kôra korba '
        . 'korec koreň korenie korisť koruna korunka kosa kosť kostra kotlina kotol kotúč kotva koza krádež kraj krajan krajina krása kráska krava kravata krčma kŕdeľ kremeň kresba kritika krivka kríž '
        . 'kríza kŕmenie kroj kronika krtko krutosť krytie kubo kučera kufor kukla kultúra kuna kúpa kúpanie kúpeľ kupola kúrenie kužeľ kvalita kvapka kvetina kyslosť labuť ladenie ľadovec ľahkosť lakeť '
        . 'lama lámanie lampa lanovka larva láska latina látka láva lavína lávka lebka legenda lehota lekáreň lekárka lesa lesť letenka letka libra liečba lienka liga linka lipa lipka líška lístie '
        . 'listina liter litera logika lopatka lopta losos lúčka lúka luna lúpež luster ľútosť lyžička mačička mačka macko maco macocha majiteľ maľba malina malta mama mamička maminka mamka manéver '
        . 'manžel mapa marec marka markíza masa masáž maska masť mater matka matrac matrika mazanie medaila medúza medveď medzera mejkap mena menšina meranie mesiac mešita meter metla metóda mienka mier '
        . 'miera mierka migréna miláčik milenka milosť mína minúta misa miska míting mixér mládež mladosť mníška množina močiar móda modelka monológ montáž mora morálka moslim motorka motýľ mozaika '
        . 'mravec mrcha mriežka mrkva mrva mučenie mucha múčka múdrosť múka muška múza muzika mužnosť myseľ myška mzda náboj náčinie nadanie nádcha nádej nádhera nádoba nádrž nafta náhoda '
        . 'náhrada nákaza nálada nálepka nálož námaha napätie náplasť náplň nápoj náprava náradie narážka nárečie násilie nástroj náuka návnada nehoda nemčina nemoc nestor neter neúčasť nevera nevesta '
        . 'ničenie nika niva nížina noha nora norma nosenie nositeľ nosnosť nováčik novela novinka nuda nula nutnosť oáza obálka obava občan obdoba obdobie obec obeť obeta obezita obhajca obilie objatie '
        . 'objímka oblasť oblička obloha obľuba obluda obnova obočie obrana obranca obsluha obuv obydlie oceľ ochrana ocino očista očistec ocko odbočka odboj odmena odnož odozva odplata odporca odpoveď '
        . 'odroda odtieň odvaha odveta odysea oheň okolie okraj október olej oltár omáčka omega omietka opera opona opora oprava optika ortuť osada osla oslava osnova osoba ostrie ostrosť osveta otázka '
        . 'otčenáš otec otecko otočka otrava otvárač ovečka ovládač ovocie ovos ozdoba ozvena páka palác paľba palec pálenie paleta palma paluba panama panenka panička panika panna papa papagáj papier '
        . 'paprika para paráda pasáž páska päsť pasta päta pätina päťka patológ patróna pečať pečeň pečenie pechota pedagóg pekáreň pena pera perie perla pevnina pevnosť pieseň píla pilulka písanie '
        . 'pištoľ pitva pivovar plač plachta plameň planéta planina plášť platba plavba pláž plazma pleseň pleť plnenie plnosť plocha plošina pobočka počasie počatie počesť počítač pocta pôda podlaha '
        . 'podoba podpora pohár pohorie pohroma pointa poistka pokánie poker poklona pokoj pokora pokožka pokraj pokuta poľana poleva polka polnoc poloha položka pomoc pomôcka pomsta poňatie ponorka '
        . 'ponuka popol porada poradca poradie porážka porota porotca porta porucha posádka posol pošta postava posteľ postoj potlač potomok potopa potrava potreba povaha povesť pôvodca povodeň '
        . 'povodie póza pozadie požiar pôžička práčka prameň pranie pravosť prax predaj predok prehra premena prestíž prevaha prianie priateľ priazeň príchuť príčina priečka prietrž príhoda prilba '
        . 'príloha príma princ príroda prísada prísaha príšera prosba próza prsteň pružina púder puma pumpa punč púpava puška púšť pýcha rada radar radca radič radosť raketa rakva rámec rampa rana ranč '
        . 'rasa realita rebeka reforma reklama remeň remíza repa repka replika repríza reťaz reťazec rezanie rezeň rezerva riasa rieka riviéra robota rodič rodina rodinka roháč rola ropa ropucha rosa '
        . 'rota rotunda roveň rovina rovinka rovnosť rozkoš rozloha rozvoj rubrika ručička ruda ruka rukoväť rúra rúrka rušeň rušenie ruština rutina ruženec ružička ryba rybka šach šachta sada sadzba '
        . 'sága sakura sála salaš šálka samček samec samička samota samouk samuraj sanitka sára šašo šatka sauna scéna scenár schéma sedenie šéfka šejk sekera šelma seminár sendvič šerif sestra sezóna '
        . 'sféra siaha sieň sieť šifra sila silueta šimpanz singel šípka síra šírava siréna šírenie šírka sirota šiška šitie skala škála skalka skladba skládka škoda škola škôlka skratka skrinka skrutka '
        . 'skupina skúška skúter škvrna slabosť šľachta slama slanina slatina sláva slávik slečna slezina sliepka slimák slivka sloboda slučka sluha služba slúžka slza smena smola smotana šmrnc smrť '
        . 'snaha snímač snímka šnúra šnúrka sobáš sobota socha sóda softvér sólista somár sonda sopka soška šošovka sova spanie španiel sparta spása špička špina spínač špionáž špirála spleť spoj spojka '
        . 'spoveď sprava správa správca sprcha sprej spúšť spúšťač sranda srsť štafeta stálosť staroba starosť šťava stavba stávka stáž stena step štetec štipka stĺpec stodola stoj stonka stopa stopka '
        . 'stovka stožiar straka strana stránka strata strava stráž strážca strecha streda strela streľba stroj struna strýko stuha stupeň štvorec štvorka štvrť štvrtka súboj súčasť sudca súdruh suita '
        . 'suka suma šunka súprava sused suseda súsošie sústava súťaž šváb svadba švagor svätosť svedok sveter sviečka svokor svokra svorka synček synoda syntax syntéza tabuľka ťahač taktika tanec '
        . 'tanier taška tata tatko tato tatra ťava ťažba ťaženie tchor tehla téma temnota tender tenista teológ teplota tepna terasa terč teriér teta textúra téza tieň tiger tisíc tkanina tlač tlmič '
        . 'toaleta topánka torta továreň trasa trať trauma tráva trenie tretina trhlina tribúna trieda trnka trocha trofej trojka troška trvanie tuba tuhosť tuleň turbína turista turnaj tušenie túžba '
        . 'tvár tvorba tvorca tvrdosť tyčinka týranie týždeň ubytovanie účasť účastníčka učenie uchopenie účinnosť učiteľ učiteľka uctievanie údaj udalosť udelenie udeľovanie údolie udržanie údržba '
        . 'uhlie uhorka ukážka ukazovateľ ukladanie ukončenie uľahčenie úľava ulička úloha uloženie umenie umožnenie umývačka únava uniforma univerzita únosca upevnenie uplatnenie úplnosť upokojenie '
        . 'úprava upresnenie úprimnosť urážka určenie určovanie úroveň urýchlenie urýchľovač usadlosť úsilie usmernenie ústava ústie ústredie utajenie utrpenie uvádzanie úvaha uväznenie uvažovanie '
        . 'uvedomenie uvoľnenie uzamknutie uzávierka uzavretie uzdravenie územie užitočnosť užívanie užívateľ úzkosť uznanie uznesenie väčšina váha vajda vakcína vanilka vankúš vápenec varenie vášeň '
        . 'váza väzba väzenie vážka vážnosť včela vďaka vdova vecička večnosť veda vedenie vedomie velenie veliteľ veľkosť veľmoc veľryba veniec veriteľ vernosť verš vesta veta vetva videnie vidina '
        . 'viera vila víla vina vinič vinutie viola víťazka vizitka vláda vládca vladyka vlajka vlasť vlhkosť vlna vlnenie vložka vnučka vnuk voda vodca vodička vojna vojvoda voľba voľnosť vozeň vrabec '
        . 'vrana vražda vŕba vrstva vták výbava výboj výchova výdaj vydaj vydanie vydra výdrž výhra výmena výmera výnimka vypínač výplata výplň výpomoc výpoveď výprava vyrážka výroba výrobca výročie '
        . 'vysávač výška výslnie výsosť výstava výstroj výstuž výučba vývoj výzbroj výzdoba výživa výzva vzbura vzdanie vzorec vzorka yeti žaba zábava zabitie začatie zadanie záhada záhrada zajac žaloba '
        . 'žalobca záloha záľuba žaluď zámena žáner zápcha záplava záruka zásada zásluha zásoba zástava zásuvka záťaž zátišie zaťko zátoka žatva zatykač závažie závisť závoj zázemie zbierka zbraň zdanie '
        . 'zdravie zdroj zebra želanie zeleň zeman žena zhoda žiadosť žiar žiara žila zima žirafa žitie živnosť zľava žľaza zlosť zložka žltačka zmena zmes zmienka zmluva značka znalosť známka známosť '
        . 'znenie zóna zora zostava zrada zradca žralok zrážka zrelosť žula župa zúženie zver zvesť';

    /** Slovo malými písmenami bez dĺžňov a mäkčeňov, null keď to nie je jedno slovo. */
    public static function plain(string $word): ?string
    {
        $w = strtolower(Words::plain($word));
        return preg_match('/^[a-z]{' . self::MIN . ',20}$/D', $w) ? $w : null;
    }

    public static function known(string $plain): bool
    {
        $list = @file_get_contents(ROOT . "/assets/slova/{$plain[0]}.txt");
        return $list !== false && str_contains($list, "\n$plain\n");
    }

    /** Čím sa má začínať ďalšie slovo. Y sa ráta ako I, po CH sa dá pokračovať aj na H. @return string[] */
    public static function next(string $plain): array
    {
        return str_ends_with($plain, 'ch') ? ['ch', 'h'] : (in_array($plain[-1], ['i', 'y'], true) ? ['i', 'y'] : [$plain[-1]]);
    }

    public static function follows(string $plain, array $next): bool
    {
        return (bool)array_filter($next, static fn($n) => str_starts_with($plain, $n));
    }

    /** @return array<string,string> slová botov, kľúč je slovo bez dĺžňov a mäkčeňov */
    public static function bots(): array
    {
        static $all;
        if ($all === null) {
            foreach (explode(' ', self::BOTS) as $w) {
                $all[self::plain($w)] = $w;
            }
        }
        return $all;
    }
}
