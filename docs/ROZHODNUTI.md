# Rozhodnutí doplňující SPECIFIKACE.md

Při rozporu mají tato rozhodnutí přednost před `SPECIFIKACE.md`.

## 12. 10. 2026

### Produkt

1. **Žádné předběžné schvalování.** Nové i upravené nabídky a poptávky se zveřejní okamžitě. Ruší se stavy `pending_approval` a `rejected` i schvalovací fronta (mění §3, §8–10, §17, §20.9, §20.12, §20.16).
2. **Dodatečné stažení adminem.** Admin může zveřejněný záznam stáhnout s povinným důvodem. Autor důvod uvidí ve svém portálu a může záznam opravit. Znovu se zveřejní, až ho admin znovu zveřejní (dříve „uvolnění“, přejmenováno 7. 12. 2026). Obsah admin nikdy neupravuje.
3. **Přehled pro admina:** nové a upravené záznamy od jeho poslední návštěvy. Bez e-mailů.
4. ~~**Smazání autorem je měkké** (`deleted_at`).~~ Změněno rozhodnutím č. 12: smazání je okamžité a úplné, včetně historie změn.
5. **Reaktivace s prošlým datem** vyžaduje nové budoucí datum. Proběhne okamžitě, bez schválení.
6. ~~**Cenový filtr** jde použít jen spolu s vybranou cenovou jednotkou.~~ Zrušeno rozhodnutím č. 10.
7. **Jediný stav ručního ukončení:** „Ukončeno“. Žádné koncepty.
8. **Číselníky bez správy v administraci.** Kategorie a jednotky jsou pevný seznam z migrace (mění §2, §8 a §9: „spravovaný administrátorem“ neplatí). Změna seznamu = nová SQL migrace.
9. **Tržiště bez fotografií.** Nabídky ani poptávky nemají v seznamu ani v detailu žádný obrázek (mění §8 a §16 – „jednotná univerzální fotografie“). Seznam má dvě zobrazení: řádky (výchozí) a dlaždice; volbu si web pamatuje v session.
10. **Bez cenového filtru (13. 10. 2026).** Tržiště nefiltruje podle ceny; filtry jsou jen kategorie a období (mění §11 „filtrování … podle ceny nabídky“). Hledání v názvu ignoruje diakritiku a velikost písmen.
11. **Řazení nabídek (13. 10. 2026):** Nejnovější (výchozí) / Nejlevnější / Nejdražší podle částky bez ohledu na jednotku; volba se nepamatuje. Poptávky řazení nemají (jen od nejnovějších).
12. **Úklid dat (13. 10. 2026)**, podle Zásad ochrany osobních údajů §8:
    - smazaná nabídka/poptávka zmizí z databáze hned i s historií změn;
    - historie změn se drží stejně dlouho jako záznam (doplněno do zásad);
    - ukončené a vypršelé záznamy zůstávají, dokud je nesmaže autor;
    - denní úklid spouští jen plánovaná úloha na WEDOS (docs/UKLID.md): prošlé záznamy → „Vypršelo“, nevyužité pozvánky 30 dní po vypršení pryč, logy po 90 dnech, archivované účty 3 roky po archivaci smazat úplně včetně účtu v Logto;
    - ~~administrace upozorní, když úklid neproběhl déle než 2 dny~~ – změněno rozhodnutím č. 18.

13. **Ostrý provoz (4. 12. 2026):**
    - **Hosting:** WEDOS LowCost, doména `podbuchlovemtochutna.cz` (bez `www.`, `www.` se přesměrovává). Bez SSH: databáze se zakládá importem `instalace.sql` v phpMyAdminu (`bin/build-install-sql.php`), web se nahrává jako ZIP z `bin/build-release.php`. Postup: `docs/NASAZENI-WEDOS.md`.
    - **Logto: produkční tenant v bezplatném plánu (Free).** Free nezahrnuje Organizations ani MFA (placené doplňky Pro), proto:
      - **pozvánky bez Logto Organizations:** aplikace vytvoří jednorázový token v Logto a **e-mail s odkazem pošle sama** (PHP `mail()` přes WEDOS, odesílatel na doméně webu). Správce navíc jednou uvidí odkaz ke zkopírování, kdyby e-mail nedošel;
      - **MFA se nepoužívá, ani pro administrátory** (varianta C zadavatele). Odchylka od SPECIFIKACE §5 trvá; lze doplnit později (placený doplněk Logto nebo ověření kódem přímo v aplikaci).

14. **Automatické zálohy (4. 12. 2026):** noční cron po úklidu uloží zálohu databáze do `var/backup` (drží se 14 dní) a jednou týdně ji pošle e-mailem správci jako ZIP zašifrovaný AES-256 (heslo jen v `config.php` a ve správci hesel). Bez hesla se e-mail neposílá. Postup a obnova: `docs/ZALOHY.md`. Do Zásad ochrany osobních údajů doplnit uchovávání záloh (text dodá zadavatel).
15. **Testovací verze (4. 12. 2026):** `test.podbuchlovemtochutna.cz` na stejném hostingu s **vlastní databází naplněnou kopií ostrých dat** (import noční zálohy, lze kdykoli obnovit). Přihlášení přes **ostrý tenant Logto** (jen ten zná účty z kopie); přístup jen pro zadavatele. Celý web je za heslem (`stage.password` v `config.php`, formulář + cookie na 30 dní; cron je výjimka), žlutý pruh „TESTOVACÍ VERZE“, noindex, `[TEST]` v předmětu e-mailů. Ochrana členů: e-maily jen na adresy v `stage.mail_allow`, úklid v testu nemaže účty v Logto. Postup: počítač → GitHub → test → stejný ZIP na ostrý web. Návod: `docs/TEST-VERZE.md`.
16. **Automatické nasazování (4. 12. 2026):** GitHub Actions nahrávají web na WEDOS přes FTPS (jen změněné soubory, `config.php` a `var/` nikdy). Test: automaticky po úspěšném CI na `main`. Ostrý web: jen ručně tlačítkem „Nasadit na ostrý web“ (po zopakování testů). Dva FTP účty omezené na složku testu a ostrého webu, hesla jen v GitHub Secrets. Migrace databáze dál ručně v phpMyAdminu. Návod: `docs/NASAZOVANI.md`.
17. **Vlastní adresa přihlášení (4. 12. 2026):** přihlašovací stránka Logto poběží na `prihlaseni.podbuchlovemtochutna.cz` (vlastní doména Logto, v plánu Free 1 zdarma). Adresa `podbuchlovemtochutna.cz/prihlaseni` nejde: Logto potřebuje vlastní (sub)doménu a WEDOS neumí přesměrování přes proxy; vlastní formulář na webu zamítnut, aby hesla nešla přes náš server. Management API dál přes `wkof8i.logto.app`. Postup: `docs/NASAZENI-WEDOS.md`, krok 10.
18. **Přehled administrace bez technických upozornění (7. 12. 2026):** buňky mají nadpisy (Ke kontrole, Ke zveřejnění, Zemědělci, Školy, Pozvánky); „uvolnit“ se všude jmenuje „znovu zveřejnit“. Stav úklidu a záloh správce nevidí – mohl by ho mást. Místo toho **hlídání provozu**: při běžném provozu webu (nejvýš jednou za hodinu) se kontroluje úklid a záloha a při problému přijde e-mail technikovi (`ops.alert_email`, jinak `backup.email_to`), nejvýš jednou denně. Na cronu nezávisí.

### Stavy nabídky i poptávky

| Stav | Význam | Vidí ostatní? |
|---|---|---|
| `active` | zveřejněno | ano (pokud nevypršelo datum) |
| `ended` | ručně ukončeno autorem | ne |
| `expired` | automaticky po datu konce | ne |
| `withdrawn` | staženo adminem s důvodem | ne |
| `resubmitted` | opraveno po stažení, čeká, až ho admin znovu zveřejní | ne |

Měkké smazání je samostatný příznak `deleted_at`, ne stav.

### Technika a postup

- Kód v GitHub repozitáři `Brzdaboy/buchlovska-spiz`.
- Logto: vývojový tenant zakládá zadavatel; tajné klíče se neposílají do chatu.
- WEDOS: tarif LowCost (rozhodnutí č. 13); cílíme na PHP 8.1–8.4 a MariaDB 10.6+ / MySQL 8.
- Práce po krocích; po každém kroku kontrola zadavatelem.

### Logto (dev tenant `https://vnac13.logto.app`)

- Veřejná registrace vypnutá, přihlášení e-mailem a heslem, ověřený stav k 12. 10. 2026.
- **Dvoufázové ověření (MFA) je vypnuté** na přání zadavatele, i pro administrátory.
  Odchyluje se to od SPECIFIKACE §5 a README („Administrátor používá vícefaktorové ověření“).
  Aplikace zatím MFA u adminů nevyžaduje; kontrola se dá později zapnout konfigurací.
  Posouzeno 4. 12. 2026: MFA zůstává vypnuté i v produkci (rozhodnutí č. 13).

### Ke schválení klientem

Body 1–2 mění schválenou specifikaci; nechat potvrdit klientem.
