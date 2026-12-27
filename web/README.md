# investicniminikurz.cz

Statický web (+ jeden PHP endpoint) pro pětidenní e-mailový minikurz o
investování do nemovitostí. Hostováno na Wedosu, nahráváno přes FTP.

## Struktura

- `index.html` — vlastní landing page
- `subscribe.php` — zpracuje formulář, přihlásí kontakt do Ecomailu (spustí
  minikurz) a zapíše lead do pracovní tabulky `sls_minikurz_leady_pracovni`
  (`MINIKURZ_SHEET_WEBHOOK`, skript v `../apps-script/minikurz-leady.gs`)
- `dekujeme.html` + `doplnit.php` — děkovací stránka se dvěma otázkami.
  Každá odpověď se hned doplní ke kontaktu v Ecomailu a do řádku v tabulce,
  minikurz se znovu nespouští. Doplnit může jen ten, kdo se právě přihlásil
  (podpis ze `subscribe.php`).
- `assets/minikurz/` — styly a obrázky hlavní a děkovací stránky
- `ecomail-config.example.php` — vzor konfigurace; zkopírovat na serveru
  do `ecomail-config.php` a doplnit reálný API klíč
- `assets/`, `fonts/`, `infografiky/` — statická media
- `nemovitosti_10_2026/` — stránka akce „Od nájmu k výnosu" (13. 10. 2026).
  Akce proběhla, takže `index.html` je teď stránka „proběhlo“ (sítě + CTA na
  minikurz). Plná registrace (dotazník, `dekujeme.html`, `registrace.php`)
  je uložená jako šablona v `../templates/akce/`, včetně návodu na další akci.
- `eventy/` — rozcestník akcí: pozvánky na nadcházející a fotogalerie
  z proběhlých (viz `eventy/README.md`).
- `renta_11_2026/` — registrace na akci „Švýcarská renta a daňové úlevy při
  investování“ (26. 11. 2026), na pozvání jako minule. Partneři EnCor Asset
  Management a BNP Paribas Asset Management.

## Registrační stránky na akce

Každá akce má vlastní složku (`/<tema>_<mesic>_<rok>/`). Pro další akci
zkopírujte složku, přejmenujte ji a upravte texty, `EVENT_ID` v `index.html`
a `dekujeme.html`.

`registrace.php` čte `../ecomail-config.php` a přihlašuje kontakty do
stávajícího seznamu `ECOMAIL_LIST_ID` (případně do `ECOMAIL_EVENT_LIST_ID`,
pokud je vyplněný). Minikurzové automatizace se nespouští. Kontakty se odliší
štítky: akce (`nemovitosti-10-2026`), zdroj a kampaň
z UTM (`zdroj-…`, `kampan-…`) a odpovědi z dotazníku (`vztah-…`, `zajem-…`).

Měření (GTM `GTM-MW3Z5PJH`) — události jsou obecné, liší se parametrem
`event_id`, takže v GTM stačí jeden trigger pro všechny budoucí akce:
- `event_registrace` — úspěšné odeslání formuláře
- `event_registrace_dekujeme` — načtení děkovací stránky

## Nasazení

Obsah téhle složky (`web/`) se 1:1 nahrává do webrootu na Wedosu.
`ecomail-config.php` se do gitu nikdy nedává (viz `.gitignore`) —
na serveru musí zůstat s reálným klíčem, lokálně/v repu je jen vzorový
soubor.

Registrace z akcí jdou primárně do pracovní Google tabulky (Apps Script webová
aplikace, `EVENT_SHEET_WEBHOOK` + `EVENT_SHEET_TOKEN` v `ecomail-config.php`),
která pošle i e-mailovou notifikaci. Do Ecomailu se lead zapíše jen jako
záloha, když zápis do tabulky selže nebo není nastavený.
