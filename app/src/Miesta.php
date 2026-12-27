<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Tajné miesta hry Kto je špión a roly, ktoré na nich hráči majú. */
final class Miesta
{
    private const LIST = [
        '🦁 zoo' => 'ošetrovateľ slonov, predavač zmrzliny, školák na výlete, veterinár, fotograf, stratený turista, strážnik pri levoch',
        '🏖️ pláž' => 'plavčík, predavač kukurice, spálený dovolenkár, staviteľ hradov z piesku, surfista, masér, dieťa s kolesom',
        '🏥 nemocnica' => 'chirurg, sestrička, pacient so sadrou, sanitár, návšteva s kompótom, upratovač, lekárnik',
        '🏫 škola' => 'riaditeľ, učiteľ matematiky, žiak bez úlohy, kuchárka, školník, prvák, rodič na rodičovskom združení',
        '✈️ lietadlo' => 'pilot, letuška, cestujúci s mačkou, človek, ktorý sa bojí lietať, dieťa pri okienku, technik, chrápajúci pasažier',
        '🚂 vlak' => 'rušňovodič, sprievodca, čierny pasažier, študent s batohom, babka s taškami, čašník z jedálneho vozňa, vojak na dovolenke',
        '🏰 hrad' => 'kastelán, duch, sprievodca, rytier, svadobčan, archeológ, unudený turista',
        '🏔️ Tatry' => 'horský nosič, medveď, turista v sandáloch, horský záchranár, meteorológ, chatár, fotograf svišťov',
        '🐑 salaš' => 'bača, ovca, honelník, turista na bryndzových haluškách, pastiersky pes, kontrolór hygieny, predavač korbáčikov',
        '💒 svadba' => 'ženích, nevesta, starejší, kapelník, bývalá láska, opitý strýko, kuchár',
        '🎪 cirkus' => 'klaun, krotiteľ, akrobat, kúzelník, predavač pukancov, principál, dieťa v prvom rade',
        '🎬 kino' => 'premietač, pokladník, chrumkajúci divák, dvojica v poslednom rade, uvádzač, filmový kritik, človek, ktorý prezradí koniec',
        '🎭 divadlo' => 'herec, šepkár, režisér, divák, čo zaspal, garderobiér, osvetľovač, baletka',
        '🏊 aquapark' => 'plavčík, dieťa na tobogane, dôchodca vo vírivke, inštruktor plávania, predavač langošov, hosť bez uteráka, údržbár',
        '🧖 sauna' => 'saunový majster, otužilec, ostýchavý nováčik, manažér po práci, fínsky turista, masér, klebetník',
        '🏋️ posilňovňa' => 'tréner, kulturista, nováčik s predsavzatím, influencer, recepčný, človek, čo si len fotí svaly, cvičenkyňa jogy',
        '🍕 pizzeria' => 'pizzár, kuriér, hladný študent, čašník, taliansky majiteľ, rodina s deťmi, zákazník, čo chce ananás',
        '🍺 krčma' => 'krčmár, štamgast, hráč šípok, karaoke spevák, abstinent, výčapník, futbalový fanúšik',
        '☕ kaviareň' => 'barista, spisovateľ, dvojica na prvom rande, človek s notebookom, cukrár, čašník, klebetné kamarátky',
        '🛒 supermarket' => 'pokladník, skladník, dôchodca so zľavovým letákom, ochrankár, dieťa pri sladkostiach, ochutnávková hosteska, zákazník bez vozíka',
        '🏦 banka' => 'riaditeľ, pokladník, lupič, žiadateľ o hypotéku, ochranka, investor, dôchodca s vkladnou knižkou',
        '🚓 policajná stanica' => 'inšpektor, zlodej bicyklov, advokát, svedok, policajný pes, stážista, vodič bez vodičáku',
        '🚒 hasičská stanica' => 'veliteľ, nováčik, vodič cisterny, mačka zo stromu, dispečer, kuchár, dieťa na exkurzii',
        '⛪ kostol' => 'farár, organista, miništrant, ospalý veriaci, kostolník, birmovanec, turista',
        '🏛️ múzeum' => 'kurátor, strážnik, múmia, školák, reštaurátor, zlodej obrazov, sprievodca',
        '📚 knižnica' => 'knihovník, študent pred skúškou, čitateľ detektívok, človek s vrátenou knihou po rokoch, deti na čítaní, spisovateľ, chrápajúci čitateľ',
        '⚽ futbalový štadión' => 'brankár, rozhodca, tréner, fanúšik s bubnom, komentátor, maskot, predavač párkov',
        '🏒 zimný štadión' => 'hokejista, brankár, rolbár, krasokorčuliar, rozhodca, zmrznutý rodič, tréner',
        '🎿 lyžiarske stredisko' => 'inštruktor, vlekár, nováčik na zadku, snoubordista, záchranár, predavač vareného vína, dieťa na sánkach',
        '⛺ kemp' => 'správca, skaut, gitarista pri ohni, turista s deravým stanom, komár, rodina s karavanom, rybár',
        '🎡 kolotoče' => 'kolotočiar, dieťa s cukrovou vatou, strelec na ruže, človek, ktorému je zle, predavač perníkov, strašidlo z domu hrôzy, zamilovaná dvojica',
        '🎤 koncert' => 'spevák, bubeník, zvukár, fanúšik v prvom rade, ochrankár, predavač tričiek, rodič, čo odváža deti domov',
        '🚢 výletná loď' => 'kapitán, kuchár, bohatá vdova, animátor, človek s morskou chorobou, strojník, čierny pasažier',
        '🤿 ponorka' => 'kapitán, kuchár, sonarista, strojník, námorník s klaustrofóbiou, radista, vedec',
        '🚀 vesmírna stanica' => 'kozmonaut, vesmírny turista, vedec, mimozemšťan, mechanik, lekár, veliteľ',
        '🏴‍☠️ pirátska loď' => 'kapitán, papagáj, plavčík, kuchár s hákom, zajatec, delostrelec, kormidelník',
        '🦇 upírsky zámok' => 'upír, komorník, netopier, lovec upírov, stratený turista, kuchár s alergiou na cesnak, hrobár',
        '🎅 dielňa Ježiška' => 'Ježiško, škriatok, sob, balič darčekov, triedič listov, stolár, neposlušné dieťa',
        '🏗️ stavba' => 'murár, stavbyvedúci, žeriavnik, architekt, človek opretý o lopatu, elektrikár, majiteľ domu',
        '🚜 farma' => 'farmár, traktorista, veterinár, krava, dojič, dovolenkár, zlodej jabĺk',
        '💇 kaderníctvo' => 'kaderník, zákazník na poslednú chvíľu, klebetná pani, učnica, holič, nevesta pred svadbou, plešatý pán',
        '🦷 zubár' => 'zubár, sestrička, vystrašený pacient, dieťa s kazom, technik, človek v čakárni, predavač zubných kefiek',
        '🔧 autoservis' => 'mechanik, majiteľ starej škodovky, poisťovací agent, lakovník, učeň, zákazník s účtom, predavač pneumatík',
        '📺 televízne štúdio' => 'moderátor, kameraman, rosnička, maskérka, hosť v živom vysielaní, režisér, súťažiaci',
        '🎰 kasíno' => 'krupiér, hráč pokru, ochranka, barman, falošný hráč, milionár, človek, ktorý prehral topánky',
        '🏜️ púšť' => 'ťava, beduín, archeológ, smädný turista, pretekár Dakaru, predavač kobercov, fatamorgána',
        '🧊 polárna stanica' => 'polárnik, tučniak, vedec, kuchár, radista, psovod, meteorológ',
        '🏠 babkina kuchyňa' => 'babka, vnúča, dedko pri rádiu, hladný sused, mačka pod stolom, zať, teta s receptom',
    ];

    /** @return string[] */
    public static function names(): array
    {
        return array_keys(self::LIST);
    }

    /** @return string[] */
    public static function roles(string $place): array
    {
        // Rola s vysvetlením za čiarkou je jedna rola, preto sa delí iba tam, kde nepokračuje veta.
        return preg_split('/, (?!ktorý|ktorému|čo )/u', self::LIST[$place]);
    }
}
