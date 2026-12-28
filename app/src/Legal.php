<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Právne stránky. Údaje prevádzkovateľa sú v databáze, lebo repozitár je verejný. */
final class Legal
{
    public const UPDATED = '27. decembra 2026';
    public const PAGES = ['podmienky' => 'Podmienky používania', 'sukromie' => 'Ochrana osobných údajov', 'cookies' => 'Cookies', 'prevadzkovatel' => 'Prevádzkovateľ'];
    public const FIELDS = ['name' => 'Meno a priezvisko alebo názov firmy', 'address' => 'Adresa alebo sídlo', 'email' => 'Kontaktný e-mail',
        'phone' => 'Telefón (nepovinné)', 'ico' => 'IČO a zápis v registri (iba firma alebo živnostník)', 'hosting' => 'Poskytovateľ webhostingu (nepovinné)'];
    private const REQUIRED = ['name' => 'meno alebo názov', 'address' => 'adresa', 'email' => 'e-mail'];

    public static function operator(): array
    {
        $saved = json_decode(Settings::get('operator', '{}'), true);
        return array_map('strval', array_intersect_key(is_array($saved) ? $saved : [], self::FIELDS)) + array_fill_keys(array_keys(self::FIELDS), '');
    }

    public static function complete(): bool
    {
        return !array_filter(array_intersect_key(self::operator(), self::REQUIRED), static fn($v) => $v === '');
    }

    public static function saveOperator(array $in): void
    {
        $row = [];
        foreach (self::FIELDS as $key => $label) {
            $v = is_string($in["op_$key"] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', mb_scrub($in["op_$key"]))) : '';
            $row[$key] = mb_substr($v, 0, 200);
        }
        if ($row['email'] !== '' && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            throw new GameError('Kontaktný e-mail nemá správny tvar.');
        }
        Settings::set('operator', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Vyplnený údaj, alebo zreteľne označené prázdne miesto. */
    private static function field(string $key): string
    {
        $v = self::operator()[$key];
        if ($v === '') {
            return '<mark class="blank">[doplní prevádzkovateľ: ' . self::REQUIRED[$key] . ']</mark>';
        }
        return $key === 'email' ? '<a href="mailto:' . e($v) . '">' . e($v) . '</a>' : e($v);
    }

    public static function menu(string $current): void
    {
        echo '<nav class="game-switch" aria-label="Právne informácie">';
        foreach (self::PAGES as $id => $label) {
            echo '<a href="legal.php?p=' . $id . '"' . ($id === $current ? ' aria-current="page"' : '') . '>' . $label . '</a>';
        }
        echo '</nav>';
    }

    public static function show(string $page): void
    {
        self::$page();
    }

    private static function prevadzkovatel(): void
    {
        $o = self::operator();
        ?>
  <p>Tento web s hrami prevádzkuje:</p>
  <dl class="moves">
    <dt>Prevádzkovateľ</dt><dd><?= self::field('name') ?></dd>
    <dt>Adresa</dt><dd><?= self::field('address') ?></dd>
    <dt>E-mail</dt><dd><?= self::field('email') ?></dd>
    <?php if ($o['phone'] !== ''): ?><dt>Telefón</dt><dd><?= e($o['phone']) ?></dd><?php endif ?>
    <?php if ($o['ico'] !== ''): ?><dt>IČO a register</dt><dd><?= e($o['ico']) ?></dd><?php endif ?>
  </dl>
  <p>Na tento e-mail píšte aj vtedy, keď chcete nahlásiť nezákonný obsah alebo hráča, uplatniť práva k osobným údajom alebo sa sťažovať. Slúži ako kontaktné miesto pre používateľov aj úrady podľa nariadenia o digitálnych službách (EÚ) 2022/2065. Komunikujeme po slovensky.</p>
  <h2>Dozor nad ochranou údajov</h2>
        <?php
        self::office();
    }

    private static function office(): void
    {
        ?>
  <p>Úrad na ochranu osobných údajov Slovenskej republiky, Galvaniho 7/B, 821 04 Bratislava, <a href="mailto:statny.dozor@pdp.gov.sk">statny.dozor@pdp.gov.sk</a>, <a href="https://dataprotection.gov.sk/" rel="noreferrer noopener" target="_blank">dataprotection.gov.sk</a></p>
        <?php
    }

    private static function podmienky(): void
    {
        ?>
  <p>Platia medzi vami a prevádzkovateľom, ktorým je <?= self::field('name') ?>, <?= self::field('address') ?>. Vytvorením účtu s nimi súhlasíte.</p>
  <h2>O čo sa hrá</h2>
  <p>Hry sú zadarmo a slúžia iba na zábavu. Hrá sa o hracie žetóny, ktoré nemajú žiadnu peňažnú hodnotu. Nedajú sa kúpiť, predať ani vymeniť za peniaze, tovar či iné výhody. Neplatí sa nijaký vklad a nedá sa vyhrať nič skutočné, preto nejde o hazardnú hru podľa zákona č. 30/2019 Z. z. o hazardných hrách.</p>
  <p>Hrať o skutočné peniaze prostredníctvom tohto webu alebo obchodovať so žetónmi či účtami je zakázané.</p>
  <h2>Účet</h2>
  <ul>
    <li>Na hru potrebujete účet s menom a heslom. Meno uvidia ostatní, preto nemusí byť skutočné.</li>
    <li>Kto má menej ako 16 rokov, môže si účet vytvoriť iba so súhlasom rodiča alebo zákonného zástupcu.</li>
    <li>Heslo a záchranný kód si chráňte. E-mail od vás nepýtame, takže bez záchranného kódu vám prístup obnoví iba správca.</li>
    <li>Účet môžete kedykoľvek zmazať v časti <a href="profile.php#zmazat">Môj účet</a>.</li>
  </ul>
  <h2>Ako sa správať</h2>
  <p>V mene, názve stola, chate, odpovediach v hrách ani kresbách nesmie byť obsah, ktorý:</p>
  <ul>
    <li>je nezákonný, vyhráža sa, uráža alebo podnecuje k nenávisti,</li>
    <li>je sexuálny alebo inak nevhodný pre deti,</li>
    <li>zverejňuje osobné údaje iných ľudí,</li>
    <li>je reklama alebo podvod.</li>
  </ul>
  <p>Zakázané je aj podvádzať, dohovoriť sa proti ostatným hráčom, hrať automatom, zneužívať chyby a narúšať chod servera. Botov, ktorí sú súčasťou hry, sa to netýka.</p>
  <h2>Nahlásenie a zásahy</h2>
  <p>Nevhodný obsah alebo hráča nahláste na <?= self::field('email') ?>. Napíšte, o koho a o ktorý stôl ide a čo sa stalo. Obsah nekontroluje žiadny automat, hlásenia posudzuje správca.</p>
  <p>Pri porušení podmienok môže správca zatvoriť stôl, upraviť počet žetónov alebo zablokovať účet. Zásah má byť primeraný. Na požiadanie vám vysvetlíme dôvod a ak nesúhlasíte, napíšte nám a rozhodnutie posúdime znova. Možnosť obrátiť sa na súd vám ostáva.</p>
  <h2>Čo nezaručujeme</h2>
  <p>Hra je bezplatná a môže sa meniť, mať chyby alebo výpadok. Po poruche sa môže stať, že sa rozohraná hra nedokončí alebo sa stratia žetóny. Pravidlá hier aj počty žetónov môžeme upraviť. Prevádzku môžeme ukončiť, a ak to bude možné, oznámime to vopred. Zodpovednosť, ktorú zákon vylúčiť nedovoľuje, tým nie je dotknutá.</p>
  <h2>Zmeny a právo</h2>
  <p>Podmienky môžeme zmeniť, aktuálne znenie s dátumom je vždy tu. Ak so zmenou nesúhlasíte, môžete účet zmazať. Platí slovenské právo. Ak ste spotrebiteľ z iného štátu EÚ, ochrana podľa práva vášho štátu vám ostáva.</p>
        <?php
    }

    private static function sukromie(): void
    {
        $host = self::operator()['hosting'];
        ?>
  <p>Za vaše údaje zodpovedá <?= self::field('name') ?>, <?= self::field('address') ?>, <?= self::field('email') ?>. Riadime sa nariadením (EÚ) 2016/679 (GDPR) a slovenským zákonom o ochrane osobných údajov, ktorým je do 31. decembra 2026 zákon č. 18/2018 Z. z. a od 1. januára 2027 zákon č. 339/2026 Z. z.</p>
  <p>Nepýtame si skutočné meno, e-mail, telefón ani platobné údaje. Nemáme reklamu, analytiku a údaje nepredávame.</p>
  <h2>Čo ukladáme a prečo</h2>
  <div class="table-responsive"><table class="table legal-table"><thead><tr><th>Údaje</th><th>Načo</th><th>Právny základ</th><th>Ako dlho</th></tr></thead><tbody>
    <tr><td>Prihlasovacie meno, odtlačok hesla a záchranného kódu, postavička, vzhľad stola, čas vytvorenia a poslednej návštevy</td><td>Vedenie účtu a prihlásenie</td><td>Plnenie zmluvy, teda podmienok používania</td><td>Do zmazania účtu</td></tr>
    <tr><td>Odohrané hry a ťahy, žetóny a ich pohyby, štatistiky, úroveň, výsledky, stoly, ktoré ste založili alebo navštívili</td><td>Hra, história, prehrávanie, rebríček</td><td>Plnenie zmluvy</td><td>Do zmazania účtu. Odohrané hry potom ostanú bez vášho mena, aby ich nestratili ostatní.</td></tr>
    <tr><td>Správy, reakcie a tipy pri stole</td><td>Rozhovor hráčov</td><td>Plnenie zmluvy</td><td>30 dní, najdlhšie do zmazania účtu</td></tr>
    <tr><td>Čo v hrách napíšete alebo zvolíte: slová, otázky, odpovede, hlasy a tipy, napríklad v hrách Slovný futbal, Kto je špión, Meno, mesto, zviera, vec, Dve pravdy a lož, Klamár, Doplň vetu, Zakázané slová alebo Kto som</td><td>Priebeh a vyhodnotenie hry</td><td>Plnenie zmluvy</td><td>Zašifrované do začiatku ďalšej hry pri tom stole alebo do jeho zatvorenia. Krátky výsledok, napríklad najdlhšie slovo, do zmazania účtu.</td></tr>
    <tr><td>Kresby v hre Kreslenie</td><td>Priebeh kola</td><td>Plnenie zmluvy</td><td>Iba počas hry, zvyšky sa zmažú pri ďalšej hre</td></tr>
    <tr><td>Priatelia, žiadosti o priateľstvo a pozvánky k stolu</td><td>Hra s kamarátmi</td><td>Plnenie zmluvy</td><td>Do odstránenia alebo do zmazania účtu, pozvánky najviac 7 dní</td></tr>
    <tr><td>Prihlásené zariadenia: odtlačok prihlásenia, čas prihlásenia, poslednej návštevy a konca platnosti</td><td>Udržanie prihlásenia a jeho ochrana</td><td>Plnenie zmluvy a oprávnený záujem na bezpečnosti</td><td>Do odhlásenia, najviac 180 dní od poslednej návštevy</td></tr>
    <tr><td>Bezpečnostný denník: neúspešné prihlásenia do existujúcich účtov, zmeny hesla, zmazanie účtu, zásahy správcu</td><td>Ochrana účtov pred útokmi</td><td>Oprávnený záujem na bezpečnosti</td><td>180 dní, vaše meno sa z neho odstráni so zmazaním účtu</td></tr>
    <tr><td>Počítadlá pokusov s odtlačkom IP adresy alebo účtu</td><td>Obrana proti hádaniu hesla a preťaženiu</td><td>Oprávnený záujem na bezpečnosti</td><td>Približne 1 deň</td></tr>
    <tr><td>Adresa odberu upozornení a jej kľúče</td><td>Upozornenia na zariadení</td><td>Váš súhlas, ktorý dáte ich zapnutím</td><td>Do vypnutia upozornení alebo do zmazania účtu</td></tr>
    <tr><td>Záznam o voľbe cookies: náhodný identifikátor, voľba a čas</td><td>Preukázanie súhlasu</td><td>Zákonná povinnosť preukázať súhlas</td><td>12 mesiacov</td></tr>
  </tbody></table></div>
  <p>Heslo a IP adresu neukladáme v čitateľnej podobe. Odtlačok IP adresy je iba v počítadlách pokusov. Staré záznamy sa mažú priebežne pri ďalších prihláseniach a návštevách, takže výmaz sa môže o niečo oneskoriť. Bez mena a hesla účet vytvoriť nemožno, všetko ostatné vzniká až tým, že hráte. O vás nerozhoduje automat s právnymi následkami ani vás neprofilujeme.</p>
  <h2>Kto údaje uvidí</h2>
  <ul>
    <li><b>Ostatní hráči:</b> meno, postavičku, úroveň, výsledky v rebríčku, hru pri spoločnom stole vrátane toho, čo v nej napíšete alebo nakreslíte, a správy v chate. Priatelia vidia aj to, či ste práve online.</li>
    <li><b>Prevádzkovateľ a správca hry:</b> údaje potrebné na správu účtov, stolov a bezpečnosti.</li>
    <li><b>Poskytovateľ webhostingu<?= $host !== '' ? ' ' . e($host) : '' ?>:</b> hra a databáza bežia na jeho serveroch. Môže viesť vlastné záznamy o prístupoch vrátane IP adresy.</li>
    <li><b>Služba upozornení vášho prehliadača</b> (Google, Mozilla, Apple alebo Microsoft): iba ak si upozornenia zapnete. Text upozornenia je zašifrovaný a služba ho neprečíta, vidí však adresu odberu a čas.</li>
  </ul>
  <p>Službu upozornení môžu prevádzkovať firmy so sídlom v USA. Pri firmách zapojených do rámca EU-US Data Privacy Framework sa prenos opiera o rozhodnutie Európskej komisie (EÚ) 2023/1795 o primeranej ochrane. Ak prenos nechcete, upozornenia nezapínajte alebo ich vypnite v časti Môj účet.</p>
  <h2>Vaše práva</h2>
  <p>Môžete žiadať o prístup k svojim údajom a ich kópiu, opravu, vymazanie, obmedzenie spracúvania a prenos údajov. Proti spracúvaniu z oprávneného záujmu môžete namietať. Súhlas s upozorneniami alebo s ukladaním nastavení môžete kedykoľvek odvolať, na tom, čo sa stalo predtým, to nič nemení.</p>
  <p>Účet zmažete sami v časti <a href="profile.php#zmazat">Môj účet</a>. S ostatným napíšte na <?= self::field('email') ?>, odpovieme najneskôr do jedného mesiaca. Keďže nepoznáme váš e-mail, môžeme vás požiadať, aby ste preukázali, že účet je váš.</p>
  <p>Ak si myslíte, že vaše údaje spracúvame nesprávne, môžete podať sťažnosť:</p>
  <?php self::office() ?>
  <h2>Deti</h2>
  <p>Kto má menej ako 16 rokov, môže hrať a udeľovať súhlasy iba so súhlasom rodiča alebo zákonného zástupcu. Rodič nás môže požiadať o zmazanie účtu dieťaťa.</p>
        <?php
    }

    private static function cookies(): void
    {
        $allowed = Consent::allowed();
        ?>
  <p>Cookies a podobné úložiská sú malé údaje, ktoré si web uloží vo vašom prehliadači. Tento web nemá reklamné, analytické ani cudzie cookies.</p>
  <h2>Vaša voľba</h2>
  <p><?= $allowed === null ? 'Zatiaľ ste sa nerozhodli, preto sa nastavenia neukladajú.' : ($allowed ? 'Ukladanie nastavení je povolené.' : 'Ukladanie nastavení je odmietnuté.') ?> Zmeniť to môžete kedykoľvek, hrať sa dá aj bez neho.</p>
  <?php Consent::form() ?>
  <h2>Nevyhnutné, bez súhlasu</h2>
  <p>Bez nich by nefungovalo prihlásenie, ochrana formulárov alebo to, o čo ste sami požiadali. Zákon na ne súhlas nevyžaduje.</p>
  <div class="table-responsive"><table class="table legal-table"><thead><tr><th>Názov</th><th>Načo je</th><th>Ako dlho</th></tr></thead><tbody>
    <tr><td>pg_session</td><td>Drží vás prihlásených</td><td>180 dní od poslednej návštevy. Bez zapamätania do zatvorenia prehliadača, najviac 12 hodín.</td></tr>
    <tr><td>pg_anon</td><td>Chráni formuláre pred prihlásením</td><td>Do zatvorenia prehliadača</td></tr>
    <tr><td>pg_consent</td><td>Pamätá si vašu voľbu na tejto stránke</td><td>12 mesiacov</td></tr>
    <tr><td>poker-push, poker-push-sent</td><td>Vedia, že ste si na zariadení zapli upozornenia</td><td>Do ich vypnutia, druhý údaj do zatvorenia karty</td></tr>
    <tr><td>Pamäť aplikácie (poker-…)</td><td>Obrázky, písma a skripty hry, aby sa načítala rýchlo a dala sa pridať na plochu. Osobné údaje v nej nie sú.</td><td>Do ďalšej verzie hry</td></tr>
  </tbody></table></div>
  <h2>Nastavenia, iba so súhlasom</h2>
  <p>Ak ich odmietnete, tieto voľby platia len do obnovenia stránky a už uložené sa zmažú.</p>
  <div class="table-responsive"><table class="table legal-table"><thead><tr><th>Názov</th><th>Načo je</th><th>Ako dlho</th></tr></thead><tbody>
    <tr><td>poker-sound</td><td>Zapnutý alebo vypnutý zvuk</td><td>Do odvolania súhlasu alebo vymazania v prehliadači</td></tr>
    <tr><td>poker-four</td><td>Dvojfarebné alebo štvorfarebné karty</td><td>Rovnako</td></tr>
    <tr><td>zolik-sort</td><td>Zoradenie kariet v žolíku</td><td>Rovnako</td></tr>
  </tbody></table></div>
  <p>Cookies môžete zmazať aj v nastaveniach prehliadača, potom sa budete musieť znova prihlásiť. Pravidlá pre cookies určuje § 109 ods. 8 zákona č. 452/2021 Z. z. a od 1. januára 2027 § 15 zákona č. 339/2026 Z. z. Viac o údajoch je na stránke <a href="legal.php?p=sukromie">Ochrana osobných údajov</a>.</p>
        <?php
    }
}
