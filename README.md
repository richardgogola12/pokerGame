# Hry s kamarátmi

Poker, faraón, krížová sedma, blackjack, žolík, obesenec a kreslenie pre viacerých hráčov v prehliadači. PHP, MySQL a Bootstrap, bez frameworku, bez cronu a bez WebSocketov, takže beží na bežnom webhostingu.

## Čo hra vie

- výber hry po prihlásení, žetóny, priatelia a úroveň sú spoločné
- blackjack celého stola proti krupiérovi (`Blackjack.php`, `BlackjackRules.php`, `assets/js/blackjack.js`), novšie hry stoja na spoločnom základe `RoomGame.php` a ich zoznam je v `Tables::ROOMS`
- obesenec pre viacerých, každý má vlastnú šibenicu (`Obesenec.php`, `Words.php`, `assets/js/obesenec.js`)
- Človeče, nehnevaj sa (`Clovece.php`, `assets/js/clovece.js`, `assets/css/clovece.css`)
- Slovný futbal s bombou (`Futbal.php`, `Slova.php`, slovník v `assets/slova`, `assets/js/futbal.js`, `assets/css/futbal.css`)
- Kto je špión (`Spion.php`, miesta a roly v `Miesta.php`, `assets/js/spion.js`, `assets/css/spion.css`)
- Meno, mesto, zviera, vec (`Mesto.php`, `assets/js/mesto.js`, `assets/css/mesto.css`)
- Posledná karta, Prezident, Magnát, Kocky, Pexeso, Piškvorky, Lodičky, Písmenká, Kvíz, Zakázané slová, Kto som, Klamár, Dve pravdy a lož, Mafia, Doplň vetu a Postreh na spoločnom základe `PartyGame.php` a `assets/js/party.js`; každá hra má svoju triedu, skript a štýl, texty sú v `Texty.php` a `Otazky.php`
- vykladaný žolík (`Zolik.php`, `ZolikRules.php`, `assets/js/zolik.js`)
- kreslenie a hádanie, jeden kreslí prstom a ostatní píšu, čo to je (`Kreslenie.php`, `Sketch.php`, `assets/js/kreslenie.js`)
- krížová sedma pre štyroch vo dvojiciach s botmi a vlastným rebríčkom (`Sedma.php`, `SedmaRules.php`, `assets/js/sedma.js`), spoločný základ s faraónom je v `CardGame.php` a `assets/js/sevens.js`
- žarty pri stole: tresty pre porazených, fľaky po hádzaní, opitý stôl, krupiérove poznámky, sliepka a smútočný pochod (`Prank.php`, `Pranks.php`, `assets/js/fun.js`), dajú sa vypnúť
- faraón pre 2 až 5 hráčov so sedmovými kartami, botmi a vlastným rebríčkom (`Faraon.php`, `FaraonRules.php`, `assets/js/faraon.js`, obrázky kariet v `assets/img/karty`)
- stoly pre 2 až 9 hráčov, verejné alebo súkromné s odkazom a voliteľným heslom
- blindy, navyšovanie, all-in, hlavný a vedľajšie banky, delenie banku, časový limit na ťah
- žetóny s vkladom, dokúpením, denníkom pohybov a žetónmi zadarmo každé 4 hodiny
- turnaje pri jednom stole: rovnaký štart, rastúce blindy, výhry pre najlepších
- nastavenia stola, ktoré po založení mení iba jeho zakladateľ
- ťahy ostatných hráčov hneď: prehliadač sa opýta a server s odpoveďou počká, kým sa pri stole niečo stane (`Live.php`, `poll()` v `assets/js/table.js`), pri zaťaženom hostingu sa sám vráti k častým otázkam
- dealer z 3D modelu, ktorý hádže karty k hráčom, mieša a sleduje, kto je na ťahu (`assets/js/diler.js`, zdroj v `tools/diler`), a voliteľná farba stola, rub kariet a žetóny
- priatelia s online stavom, pozvánkami a vzájomným skóre
- upozornenia na telefón (Web Push), keď ste na ťahu alebo vás niekto pozve
- prehrávanie odohraných hier ťah po ťahu
- boti, ktorí sami doplnia stôl na 60 % miest a ľuďom miesto uvoľnia
- právne stránky a voľba cookies (`Legal.php`, `Consent.php`, `legal.php`), údaje prevádzkovateľa sa zadávajú v Správe a do repozitára nepatria
- zmazanie účtu hráčom v časti Môj účet
- chat, reakcie priamo pri stole, história hier, rebríček, pravidlá
- ovládanie prispôsobené telefónu, inštalácia na plochu (PWA)
- správa hráčov a stolov, aktualizácia z tohto repozitára jedným tlačidlom

## Vzhľad

Herné stoly majú štýly v `assets/css/app.css`, stránky okolo nich (prihlásenie, výber hry, ponuka, rebríček) navyše v `assets/css/site.css`. Vzor modrotlače, bordúru a zdroje ikon kreslí `tools/modrotlac.py`. Nová hra potrebuje riadok v `Guide::TILES` (skupina, veta, počet hráčov) a obrázok `assets/img/hry/<hra>.png`, ktorý sa renderuje v `tools/hry`.

## Inštalácia

Treba PHP 8.1+ s rozšíreniami pdo_mysql, openssl, mbstring, curl a zip, MySQL 5.7+ alebo MariaDB 10.3+ a https.

1. Nahrajte súbory na hosting. Priečinok `tests` nahrávať netreba.
2. Skopírujte `app/config.example.php` ako `app/config.php`, doplňte databázu, `app_key` a `setup_key`.
3. Otvorte `install.php`, zadajte `setup_key` a vytvorte účet správcu. Tabuľky `poker_game_*` vzniknú samy.
4. `install.php` potom môžete z hostingu zmazať.

`app/config.php` nikdy nedávajte do repozitára. `app_key` po spustení nemeňte, šifrujú sa ním karty.

## Aktualizácie

Správca vidí novú verziu v časti Správa a nainštaluje ju jedným tlačidlom, heslo už nezadáva. Pred prepísaním sa kontroluje syntax PHP a vytvorí sa záloha v `app/storage`. `app/config.php` ostáva nedotknutý.

Vydanie novej verzie: zvýšte číslo v `app/VERSION` (mení aj verziu cache v prehliadačoch), zmeny databázy pridajte ako ďalší súbor do `app/migrations` a zlúčte do `main`. Kto môže zapisovať do vetvy `main`, ten rozhoduje o kóde na hostingu, preto si účet na GitHube chráňte dvojfázovým overením.

## Bezpečnosť

- karty rozdáva server cez `random_int`, v databáze sú šifrované AES-256-GCM a prehliadač dostane iba vlastné a vyložené
- každý ťah beží v transakcii so zamknutým stolom a poradovým číslom, zopakovaný alebo súbežný ťah sa odmietne
- heslá cez `password_hash`, v databáze sú iba odtlačky relácií, CSRF token, obmedzenie počtu pokusov, prísna Content-Security-Policy
- ukladá sa iba to, čo hra potrebuje: žiadne IP adresy ani názvy prehliadačov, chat 30 dní, pozvánky 7 dní, denník bezpečnosti 180 dní
- zásahy správcu vyžadujú heslo a zapisujú sa do denníka

## Osobné údaje

Pri každej zmene, ktorá ukladá niečo nové o hráčovi alebo do prehliadača, upravte texty v `app/src/Legal.php` a `Auth::deleteAccount`. Nepovinné nastavenia v prehliadači ukladajte cez `UI.prefs`, ktoré rešpektuje odmietnutie. Nový účel znamená zvýšiť `Consent::TEXT`, aby sa lišta spýtala znova.

## Testy

`php tests/run.php --full` nad testovacou databázou s vytvorenými tabuľkami, nikdy nie nad ostrou.

Bootstrap (MIT) a písma Sofia Sans (OFL) sú priložené v `assets`.
