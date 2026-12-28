<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Slovenské slová pre obesenca a práca s nimi. Písmená sa hádajú bez dĺžňov a mäkčeňov. */
final class Words
{
    private const LIST = [
        'Zviera' => 'korytnačka, dážďovka, veverička, netopier, ďateľ, slimák, jazvec, vlaštovka, krokodíl, žirafa, hroch, tučniak, medveď hnedý, kamzík, svišť, mravec, chrobák roháč, papagáj, chameleón, chobotnica, medúza, žralok, kapor, pstruh, sova snežná, bocian, straka, morča, škrečok, ovčiak, jazvečík, kohút, sliepka, morka, somár, poník, klokan, leňochod, surikata, vydra, bobor, líška, vlk dravý, rys ostrovid, jeleň, daniel, diviak, ježko, krtko, lasica, užovka, vretenica, žaba, salamandra, motýľ, čmeliak, komár, osa, svrček, lienka',
        'Jedlo a pitie' => 'bryndzové halušky, kapustnica, sviečková, vyprážaný syr, lokše, parené buchty, šišky s lekvárom, makovník, orechovník, medovník, trdelník, segedínsky guláš, zemiakový šalát, rezeň, fazuľová polievka, paradajková polievka, palacinky, šúľance s makom, žinčica, kofola, malinovka, bylinkový čaj, horúca čokoláda, oštiepok, parenica, korbáčik, treska v majonéze, klobása, jaternica, slanina, tlačenka, praženica, volské oko, ovsená kaša, čučoriedkový koláč, tvarohový koláč, bublanina, zmrzlina, jablkový závin, krupicová kaša, granadírsky pochod, cesnaková polievka, topinky, kyslá uhorka, čalamáda',
        'Povolanie' => 'hasič, kominár, záchranár, učiteľka, zubárka, murár, inštalatér, elektrikár, kuchár, cukrárka, pekár, mäsiar, záhradník, včelár, horár, baník, rušňovodič, sprievodkyňa, kapitán lode, pilot, kozmonaut, programátor, novinárka, fotograf, maliar, sochár, herečka, režisér, klaviristka, dirigent, sudkyňa, právnik, detektív, policajt, vojak, lekárnik, veterinár, kaderníčka, krajčírka, hodinár, kováč, tesár, stolár, poštárka, čašník, knihovníčka, archeológ, meteorológ, tlmočníčka, rozhodca',
        'Šport a hry' => 'ľadový hokej, futbal, volejbal, hádzaná, stolný tenis, bedminton, krasokorčuľovanie, zjazdové lyžovanie, biatlon, snoubord, sánkovanie, vodný slalom, plávanie, skok do diaľky, skok o žrdi, maratón, orientačný beh, cyklistika, lukostreľba, šerm, vzpieranie, zápasenie, šach, dáma, pexeso, človeče nehnevaj sa, slepá baba, schovávačka, preťahovanie lanom, skákanie cez švihadlo, kolky, petang, golf, horolezectvo, turistika, tombola, krížovka, domino, kocky, šípky',
        'Doma' => 'vysávač, práčka, umývačka riadu, mikrovlnná rúra, chladnička, hriankovač, rýchlovarná kanvica, varecha, panvica, pokrievka, valček na cesto, strúhadlo, otvárač na konzervy, vývrtka, lyžica, vidlička, tanier, hrnček, obrus, záclona, záves, koberec, pohovka, kreslo, knižnica, nočný stolík, lampa, budík, zrkadlo, uterák, zubná kefka, mydlo, šampón, sušič vlasov, žehlička, vešiak, zvonček, kľúč, schránka, rebrík, metla, lopatka, vedro, kvetináč, svietnik, vankúš, perina, posteľ, skriňa, zásuvka',
        'Príroda' => 'vodopád, jaskyňa, kvapeľ, pleso, roklina, lúka, prales, ihličnatý les, borovica, smrekovec, dub, javor, breza, vŕba, orech, lipa, púpava, sedmokráska, snežienka, prvosienka, konvalinka, slnečnica, vlčí mak, papraď, muchotrávka, dubák, kuriatko, šípka, čučoriedka, malina, černica, žihľava, dúha, búrka, hromobitie, krupobitie, srieň, inovať, cencúľ, závej, polárna žiara, zatmenie slnka, hviezda, súhvezdie, západ slnka, prameň, potok, sopka, zemetrasenie',
        'Miesto na Slovensku' => 'Bratislava, Košice, Žilina, Banská Bystrica, Banská Štiavnica, Trenčín, Trnava, Nitra, Prešov, Poprad, Martin, Piešťany, Bardejov, Levoča, Kežmarok, Bojnice, Čičmany, Vlkolínec, Štrbské Pleso, Gerlachovský štít, Kriváň, Lomnický štít, Vysoké Tatry, Nízke Tatry, Malá Fatra, Slovenský raj, Spišský hrad, Oravský hrad, Devín, Strečno, Zemplínska šírava, Oravská priehrada, Demänovská jaskyňa, Domica, Dunaj, Váh, Hron, Poloniny, Pieniny, Donovaly, Jasná, Myjava, Skalica, Komárno, Liptovský Mikuláš',
        'Krajina alebo mesto' => 'Česko, Maďarsko, Poľsko, Rakúsko, Chorvátsko, Taliansko, Francúzsko, Španielsko, Portugalsko, Grécko, Turecko, Nórsko, Švédsko, Fínsko, Island, Írsko, Holandsko, Švajčiarsko, Bulharsko, Rumunsko, Egypt, Keňa, Austrália, Nový Zéland, Japonsko, Čína, India, Vietnam, Brazília, Argentína, Mexiko, Kanada, Praha, Viedeň, Budapešť, Varšava, Berlín, Paríž, Londýn, Rím, Benátky, Barcelona, Madrid, Lisabon, Atény, Istanbul, Kodaň, Štokholm, Dublin, Tokio',
        'Rozprávky a povesti' => 'Popoluška, Červená čiapočka, Snehulienka, sedem trpaslíkov, Šípková Ruženka, Jánošík, Perinbaba, zlatá rybka, drak, čarodejnica, ježibaba, víla, škriatok, vodník, obor, trpaslík, princezná, kráľovná, zakliaty zámok, čarovný prútik, lietajúci koberec, čižmy sedemmíľové, soľ nad zlato, kocúr v čižmách, perníková chalúpka, vlk a sedem kozliatok, Lomidrevo, dvanásť mesiačikov, Maruška, zlatovláska, stolček prestri sa, tri prasiatka',
        'Doprava' => 'električka, trolejbus, autobus, rušeň, rýchlik, lanovka, vrtuľník, lietadlo, teplovzdušný balón, padák, vzducholoď, ponorka, plachetnica, parník, kajak, čln, bicykel, kolobežka, motorka, skúter, traktor, kombajn, bager, žeriav, sanitka, hasičské auto, karavan, nákladné auto, kočiar, sane, diaľnica, semafor, kruhový objazd, priechod pre chodcov, železničná stanica, letisko, prístav, tunel, most, čerpacia stanica',
        'Na sebe' => 'klobúk, čiapka, šál, rukavice, ponožky, topánky, gumáky, papuče, sandále, svadobné šaty, kabát, bunda, vetrovka, sveter, košeľa, tričko, tielko, nohavice, tepláky, kraťasy, sukňa, zástera, pyžamo, župan, plavky, opasok, traky, kravata, motýlik, okuliare, náušnice, náramok, prsteň, hodinky, dáždnik, kabelka, batoh, kroj, valaška, snehule',
        'Hudba' => 'husle, klavír, gitara, akordeón, fujara, gajdy, píšťala, bubon, trúbka, saxofón, flauta, harfa, kontrabas, cimbal, ústna harmonika, triangel, dirigentská palička, noty, husľový kľúč, spevokol, ľudová pesnička, uspávanka, koleda, symfónia, muzikál',
        'Príslovie alebo rčenie' => 'bez práce nie sú koláče, aká matka taká Katka, ráno je múdrejšie večera, trafená hus zagága, kde sa dvaja bijú tretí víťazí, hlad je najlepší kuchár, dvakrát meraj a raz strihaj, tichá voda brehy myje, mať obe ruky ľavé, robiť z komára somára, hádzať hrach na stenu, vyletieť z kože, mať maslo na hlave, liezť na nervy, spadnúť z jahody, kúpiť mačku vo vreci',
    ];

    /** Písmená podľa toho, ako často sú v slovenských slovách. */
    public const OFTEN = 'AOEINRSKTVLCDUPMZHJBYGFXWQ';
    public const VOWELS = 'AEIOUY';

    /** @return array<string,string[]> */
    public static function all(): array
    {
        static $all;
        return $all ??= array_map(static fn($s) => explode(', ', $s), self::LIST);
    }

    /** @return array{0:string,1:string} kategória a slovo, ktoré v $used ešte nebolo */
    public static function pick(array $used = []): array
    {
        $cats = array_keys(self::all());
        for ($i = 0; ; $i++) {
            $cat = $cats[random_int(0, count($cats) - 1)];
            $word = self::all()[$cat][random_int(0, count(self::all()[$cat]) - 1)];
            if ($i > 50 || !in_array($word, $used, true)) {
                return [$cat, $word];
            }
        }
    }

    /** Veľké písmená bez diakritiky, znak po znaku: „Šípka“ → SIPKA. */
    public static function plain(string $word): string
    {
        return strtr(mb_strtoupper($word), [
            'Á' => 'A', 'Ä' => 'A', 'Č' => 'C', 'Ď' => 'D', 'É' => 'E', 'Ě' => 'E', 'Í' => 'I', 'Ĺ' => 'L', 'Ľ' => 'L', 'Ň' => 'N', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Ő' => 'O',
            'Ŕ' => 'R', 'Ř' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ů' => 'U', 'Ü' => 'U', 'Ű' => 'U', 'Ý' => 'Y', 'Ž' => 'Z',
        ]);
    }

    /** Upraví slovo od hráča, null znamená, že sa použiť nedá. */
    public static function clean(string $word, int $max = 24): ?string
    {
        $word = trim((string)preg_replace('/\s+/u', ' ', $word));
        $letters = strlen(str_replace(' ', '', self::plain($word)));
        return mb_strlen($word) <= $max && mb_strlen(self::plain($word)) === mb_strlen($word) && $letters >= 3 && preg_match('/^[A-Z ]+$/', self::plain($word)) ? $word : null;
    }

    /** Či je v nápovede priamo hádané slovo alebo niektoré z jeho slov. */
    public static function reveals(string $hint, string $word): bool
    {
        $parts = static fn($s) => array_filter(preg_split('/[^A-Z]+/', self::plain($s)), static fn($w) => strlen($w) > 2);
        $whole = str_replace(' ', '', self::plain($word));
        return array_intersect($parts($hint), $parts($word)) || (strlen($whole) > 4 && str_contains((string)preg_replace('/[^A-Z]/', '', self::plain($hint)), $whole));
    }

    /** Rovnaké slovo bez ohľadu na diakritiku, veľkosť písmen a medzery. */
    public static function same(string $a, string $b): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z]/', '', self::plain($s));
        return $f($a) !== '' && $f($a) === $f($b);
    }
}
