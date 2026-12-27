<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Slová na kreslenie podľa náročnosti a kontrola tipov. */
final class Sketch
{
    public const LEVELS = ['ľahké', 'stredné', 'ťažké'];
    private const LIST = [
        'dom, strom, slnko, mesiac, hviezda, kvet, jablko, hruška, banán, jahoda, čerešne, mrkva, hríb, ryba, vták, mačka, pes, myš, zajac, had, slimák, motýľ, pavúk, včela, kačka, sliepka, prasa, krava, ovca, kôň, slon, žirafa, korytnačka, auto, autobus, vlak, loď, lietadlo, raketa, bicykel, balón, lopta, dáždnik, klobúk, okuliare, topánka, ponožka, nohavice, tričko, šaty, hodiny, kľúč, dvere, okno, stôl, stolička, posteľ, lampa, sviečka, hrniec, lyžica, vidlička, nôž, pohár, fľaša, zmrzlina, torta, koláč, pizza, syr, vajce, chlieb, srdce, oko, ucho, nos, ruka, noha, zuby, vlasy, snehuliak, sánky, dážď, blesk, dúha, oblak, more, hora, most, cesta, plot, rebrík, kladivo, píla, nožnice, ceruzka, kniha, zvonček, darček, vianočný stromček, kráľ, koruna, duch, robot, bábika, šarkan, udica, kaktus, palma, ostrov, metla, vedro, medveď, lev, opica, krokodíl, žaba, sova, chobotnica, hojdačka, šmykľavka',
        'hasič, kominár, policajt, kuchár, lekár, zubár, klaun, pirát, čarodejnica, anjel, čert, drak, vodník, princezná, rytier, hrad, veterný mlyn, maják, stan, táborák, ohňostroj, kolotoč, cirkus, kino, škola, nemocnica, kostol, tunel, fontána, vodopád, sopka, jaskyňa, púšť, kosačka, vysávač, práčka, chladnička, žehlička, budík, mikrofón, gitara, husle, bubon, klavír, trúbka, fotoaparát, ďalekohľad, mikroskop, magnet, kompas, kotva, ponorka, vrtuľník, električka, traktor, bager, žeriav, kolobežka, kočík, padák, lyžiar, korčule, hokejka, futbalová brána, boxer, šach, kocka, karty, puzzle, včelí úľ, pavučina, netopier, ježko, veverička, tučniak, klokan, ťava, nosorožec, plameniak, papagáj, žralok, medúza, krab, kostra, lebka, náplasť, zubná kefka, sprcha, vaňa, záchod, zrkadlo, náušnica, prsteň, kravata, motýlik, plavky, rukavice, šál, kožuch, halušky, hranolčeky, hamburger, špagety, popcorn, lízatko, melón, ananás, kukurica, cibuľa, cesnak, paprika, varecha, mlynček na mäso, vývrtka, akvárium, klietka, búdka pre psa, studňa, semafor, smetiak, poštová schránka, bankomat',
        'láska na prvý pohľad, zlá nálada, prekvapenie, strach, hlad, smäd, ticho, únava, zima, horúčava, dovolenka, svadba, narodeniny, stredovek, budúcnosť, víkend, polnoc, ranná rozcvička, sťahovanie, upratovanie, nakupovanie, meškanie na vlak, dopravná zápcha, výpadok prúdu, sen, nočná mora, chrápanie, kýchnutie, bolesť hlavy, tetovanie, opaľovanie, skákanie cez švihadlo, preťahovanie lanom, slepá baba, krížovka, fronta v obchode, výťah, pohyblivé schody, parkovanie, vodičský preukaz, pokuta, zlodej, súd, väzenie, útek z väzenia, poklad, mapa pokladu, čierna diera, mimozemšťan, zatmenie slnka, lavína, záplava, zemetrasenie, cunami, polárna žiara, kvapeľ, ozvena, kúzlo, neviditeľnosť, dvojčatá, prababka, sused, susedia sa hádajú, volebná urna, hlasovanie, podpis, heslo, internet, vírus, reklama, zlatá rybka, perinbaba, červená čiapočka, tri prasiatka, trójsky kôň, Jánošík, Kriváň, Bratislavský hrad, majster sveta, penalta, ofsajd, sedem trpaslíkov, robiť z komára somára, starý ako Metuzalem, hádzať hrach na stenu, vyletieť z kože, mačka vo vreci, vlk v ovčom rúchu, sedieť na dvoch stoličkách, mať obe ruky ľavé, spadnúť z jahody',
    ];

    /** @return array<int,string[]> */
    public static function all(): array
    {
        static $all;
        return $all ??= array_map(static fn($s) => array_values(array_unique(explode(', ', $s))), self::LIST);
    }

    /** Tri slová na výber, z každej náročnosti jedno. */
    public static function offer(array $used): array
    {
        return array_map(static function (array $list) use ($used): string {
            $list = array_values(array_diff($list, $used)) ?: $list;
            return $list[random_int(0, count($list) - 1)];
        }, self::all());
    }

    /** Chýba už iba kúsok: iné jedno písmeno alebo slovo navyše. */
    public static function near(string $a, string $b): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z]/', '', Words::plain($s));
        [$a, $b] = [$f($a), $f($b)];
        if (strlen($a) < 3 || strlen($a) > 60) {
            return false;
        }
        return levenshtein($a, $b) <= (strlen($b) > 7 ? 2 : 1) || (strlen($a) >= 4 && (str_contains($b, $a) || str_contains($a, $b)));
    }

    /** Je slovo schované v správe? */
    public static function leaks(string $message, string $word): bool
    {
        $f = static fn($s) => (string)preg_replace('/[^A-Z]/', '', Words::plain($s));
        return str_contains($f($message), $f($word));
    }

    /**
     * Kresba je zoznam príkazov oddelených bodkočiarkou: N farba,hrúbka:x,y,x,y… začne čiaru, C:x,y… v nej pokračuje,
     * U vráti poslednú čiaru a X zmaže všetko. Súradnice sú 0 až 999.
     */
    public static function valid(string $data): bool
    {
        return strlen($data) <= 6000 && preg_match('/^(?:(?:N1?\d,[0-3]|C):\d{1,3},\d{1,3}(?:,\d{1,3},\d{1,3})*+|U|X)(?:;(?:(?:N1?\d,[0-3]|C):\d{1,3},\d{1,3}(?:,\d{1,3},\d{1,3})*+|U|X))*+$/D', $data) === 1;
    }
}
