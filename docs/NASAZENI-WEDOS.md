# Nasazení na WEDOS (ostrý provoz)

Web: **https://podbuchlovemtochutna.cz** · hosting **WEDOS LowCost** · přihlášení **Logto Cloud (plán Free)**.
Rozhodnutí k tomu: `docs/ROZHODNUTI.md` č. 13.

Postup je pro hosting **bez příkazové řádky** (SSH): databáze se založí importem souboru
v phpMyAdminu a web se nahraje přes FTP. Nic z toho nevyžaduje Composer.

> **Tajné údaje** (hesla k databázi a FTP, Logto secret, klíč pro úklid) patří jen do
> `config.php` na serveru a do vašeho správce hesel. Nikam je neposílejte, ani do chatu.
> Popisky tlačítek ve WEDOS a Logto se časem mění; když něco nesedí, hledejte podobný název.

Co budete potřebovat: přístup do administrace WEDOS a do Logto Console, FTP klienta
(např. **FileZilla** nebo **WinSCP**) a XAMPP s PHP na svém počítači (máte ho z vývoje).

---

## 1. WEDOS: příprava webhostingu

1. **Doména:** v administraci WEDOS ověřte, že doména `podbuchlovemtochutna.cz` míří na váš
   webhosting (u domény registrované u WEDOS se to obvykle nastaví samo).
2. **PHP:** webhosting → *Konfigurace PHP* → verze **PHP 8.4** (web je otestovaný na 8.1–8.4;
   na novější verzi přejděte, až ji projdou testy).
3. **Databáze:** webhosting → *Databáze* → založte novou databázi **MariaDB**.
   WEDOS založí dva uživatele: **admin** (`a…`, plná práva) a **web** (`w…`, jen čtení a zápis dat).
   Admina použijete jen v phpMyAdminu (instalace, zálohy), do `config.php` patří **web**:
   kdyby někdo web napadl, nemůže měnit ani mazat tabulky.
   Poznamenejte si **server** (např. `md424.wedos.net`), **název databáze**, oba uživatele
   a hesla. Kódování nechte výchozí; tabulky si nastaví `utf8mb4` samy.
4. **HTTPS:** webhosting → *HTTPS / SSL* → zapněte certifikát **Let's Encrypt** pro
   `podbuchlovemtochutna.cz` i `www.podbuchlovemtochutna.cz`.
5. **E-mail odesílatele:** založte schránku nebo alias **`pozvanky@podbuchlovemtochutna.cz`**
   (pozvánky odcházejí z této adresy; lidé na ni mohou odpovědět).
6. **FTP:** v detailu webhostingu najdete adresu FTP serveru, uživatele a heslo.

## 2. Logto: produkční tenant

Vývojový tenant `vnac13` zůstane na zkoušení. Pro ostrý provoz:

1. V Logto Console vytvořte **nový tenant typu Production**, plán **Free**, region **EU**.
2. **Sign-in experience:**
   - přihlášení **e-mailem a heslem**,
   - **vypněte veřejnou registraci** (*Enable user registration* = vypnuto); noví lidé
     se dostanou dovnitř jen přes pozvánku,
   - nastavte vzhled (název „Pod Buchlovem to chutná“, logo, barvy) a češtinu.
3. **Connectors → Email:** nechte zapnutý e-mailový konektor (Logto e-mail service).
   Logto přes něj posílá kódy pro **obnovu hesla**. Pozvánky už neposílá (posílá je web).
4. **Applications → Create application → Traditional web → PHP** (bez štítku *Third-party*),
   název např. *Pod Buchlovem to chutná*:
   - **Redirect URI:** `https://podbuchlovemtochutna.cz/callback`
   - **Post sign-out redirect URI:** `https://podbuchlovemtochutna.cz/`
   - **App ID** a **App secret** → do `config.php` (`logto.app_id`, `logto.app_secret`).
5. **Applications → Create application → Machine-to-machine**, např. *Pod Buchlovem – správa*:
   při vytvoření jí přiřaďte roli s přístupem k **Logto Management API**
   (*Logto Management API access*). Free plán jednu takovou roli zahrnuje.
   **App ID** a **App secret** → `logto.m2m_app_id`, `logto.m2m_app_secret`.
6. **User management → Add user:** založte svůj účet správce se svým e-mailem a heslem.
   Stejný e-mail použijete v kroku 4 (instalace databáze).
7. MFA ani Organizations se nenastavují (nejsou ve Free plánu; rozhodnutí č. 13).

## 3. Na svém počítači: konfigurace a soubory k nahrání

Otevřete příkazový řádek (**cmd**, ne PowerShell) ve složce projektu:

```bat
cd C:\Users\brzdi\Desktop\buchlovska-spiz
```

### 3a. config.php

Zkopírujte `config\config.example.php` jako **`config\produkce.local.php`** (jen na vašem
počítači; soubory `*.local.php` git ignoruje a do balíčku se nedostanou) a vyplňte:

| Klíč | Hodnota |
|---|---|
| `app.url` | `https://podbuchlovemtochutna.cz` (bez lomítka na konci) |
| `app.env` / `app.debug` | `production` / `false` |
| `site.*` | kontakty provozovatele, až je dodáte (prázdné = poznámka „doplníme“) |
| `db.host` / `db.name` / `db.user` / `db.pass` | údaje z kroku 1.3, uživatel **web** (`w…`); `port` 3306 |
| `logto.endpoint` | adresa produkčního tenantu, např. `https://abc123.logto.app` |
| `logto.app_id` / `logto.app_secret` | z kroku 2.4 |
| `logto.m2m_app_id` / `logto.m2m_app_secret` | z kroku 2.5 |
| `logto.management_resource` | `https://<id tenantu>.logto.app/api` |
| `mail.from_email` / `mail.from_name` | `pozvanky@podbuchlovemtochutna.cz` / `Pod Buchlovem to chutná` |
| `cron.key` | nový náhodný klíč, viz níže |
| `backup.email_to` / `backup.password` | kam posílat týdenní zálohu / heslo k ní (viz `docs/ZALOHY.md`) |
| `maintenance.delete_logto_accounts` | `true` |

Náhodný klíč pro úklid vygenerujete:

```bat
C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(24));"
```

### 3b. Instalace databáze

```bat
C:\xampp\php\php.exe bin\build-install-sql.php vas@email.cz
```

Vznikne `build\instalace.sql` (tabulky, číselníky a váš účet správce s e-mailem z kroku 2.6).

### 3c. Balíček webu

```bat
C:\xampp\php\php.exe bin\build-release.php
```

Vznikne `build\buchlovska-spiz-wedos.zip`. Rozbalte ho do nové prázdné složky. Obsahuje jen
to, co na server patří (`.htaccess`, `public`, `src`, `templates`, `var`, `config`), nikdy
`config.php`, testy ani dokumentaci.

## 4. Databáze na WEDOS

1. Webhosting → *Databáze* → **phpMyAdmin**, přihlaste se uživatelem **admin** (`a…`) z kroku 1.3.
2. Vlevo vyberte svou databázi → záložka **Import** → soubor `build\instalace.sql` → **Import**.
3. Kontrola: v databázi jsou tabulky (`users`, `offers`, `demands`, …) a v `users` jeden
   řádek s vaším e-mailem, rolí `admin` a stavem `invited`.

Import se dělá **jen jednou** do prázdné databáze.

## 5. Nahrání webu (FTP)

1. Připojte se FTP klientem. V kořeni uvidíte složky `www`, `tmp`, `session`.
2. Ve složce `www/domains/` vytvořte složku **`podbuchlovemtochutna.cz`** (pokud tam není).
   Výchozí soubor `www/.htaccess` od WEDOS **nemažte**: směruje doménu do této složky.
3. Do `www/domains/podbuchlovemtochutna.cz/` nahrajte **obsah** rozbaleného ZIPu
   (i skrytý soubor `.htaccess`; ve FileZille zapněte *Server → Zobrazovat skryté soubory*).
4. Svůj `config\produkce.local.php` nahrajte do `www/domains/podbuchlovemtochutna.cz/config/`
   a na serveru ho **přejmenujte na `config.php`**.

Výsledek na serveru:

```
www/
├── .htaccess                      (od WEDOS)
└── domains/
    └── podbuchlovemtochutna.cz/
        ├── .htaccess              (vše přesměruje do public/)
        ├── config/config.php      (vaše hesla, zvenku nedostupné)
        ├── public/  src/  templates/
        └── var/cache/  var/log/
```

## 6. Plánovaný úklid (cron)

Webhosting → *CRON / Plánované úlohy* → nová úloha typu **volání URL**, s nastavením **Spouštět 1x za: 12 hodin**, **Hodiny ve dne: od 0 do 23** (delší interval WEDOS nenabízí a úzké okno, např. 3–4, se s 12 hodinami nikdy nespustí – „není naplánováno“). Po uložení „Ověřit možné spuštění“ musí ukázat datum. Úklid je bezpečné pouštět vícekrát denně
(např. ve 3:15):

```
https://podbuchlovemtochutna.cz/cron/denni?klic=<cron.key z config.php>
```

Podrobnosti: `docs/UKLID.md`. Adresu s klíčem nikomu neposílejte.

## 7. Kontrola po spuštění

Projděte v prohlížeči (ideálně v anonymním okně):

- [ ] `https://podbuchlovemtochutna.cz` ukáže úvodní stránku, v adresním řádku je zámek.
- [ ] `http://podbuchlovemtochutna.cz` i `https://www.podbuchlovemtochutna.cz` přesměrují
      na `https://podbuchlovemtochutna.cz`.
- [ ] `https://podbuchlovemtochutna.cz/config/config.php` **nejde otevřít** (chyba 403 nebo 404).
- [ ] **Přihlásit se** → Logto → váš účet správce → skončíte v administraci.
- [ ] Jednou ručně otevřete adresu úklidu z kroku 6: vrátí `OK` a počty. V administraci
      (Přehled) pak zmizí upozornění „Denní úklid zatím nikdy neproběhl“.
- [ ] **Administrace → Pozvánky:** pozvěte svůj druhý e-mail (např. `vas+test@gmail.com`)
      jako zemědělce. E-mail má dorazit (zkontrolujte i spam). Odkaz otevřete v anonymním
      okně, nastavte heslo a dokončete profil. Testovací účet pak v administraci archivujte.
- [ ] Pokud e-mail nedorazí, pozvánka přesto platí: odkaz se správci zobrazí hned po
      vytvoření. Příčinu najdete v `var/log/app-<datum>.log` (stáhněte přes FTP).

## 8. Zálohy

Zálohy běží automaticky s noční úlohou z kroku 6: každou noc na server (14 dní) a jednou
týdně e-mailem jako šifrovaný ZIP. Stačí v `config.php` vyplnit `backup.email_to`
a `backup.password`. Podrobnosti a obnova: **`docs/ZALOHY.md`**.

`config.php` mějte uložený ve správci hesel; soubory webu umíte kdykoli znovu sestavit.

## 9. Aktualizace webu

Běžně se nasazuje automaticky z GitHubu: `docs/NASAZOVANI.md`. Ruční postup (záloha):

1. Na počítači: `C:\xampp\php\php.exe bin\build-release.php` a rozbalit.
2. Nahrajte přes FTP složky `public`, `src`, `templates` a soubor `.htaccess` (přepsat).
   `config/config.php` a `var/` **nepřepisujte** (ZIP `config.php` neobsahuje).
3. Když aktualizace přináší novou migraci (`migrations/003_…sql`), naimportujte v phpMyAdminu
   **jen tento soubor** a pak spusťte v záložce SQL:
   `INSERT INTO schema_migrations (version, checksum) VALUES ('003_…', '<kontrolní součet>');`
   Kontrolní součet a přesný postup připravíme spolu s takovou změnou.

## 10. Vlastní adresa přihlášení (prihlaseni.podbuchlovemtochutna.cz)

Místo `wkof8i.logto.app` vidí lidé při přihlášení adresu na vaší doméně (Logto Free: 1 vlastní doména).

1. Logto Console (tenant wkof8i) → **Custom domain** (Tenant settings → Domains) → zadejte
   `prihlaseni.podbuchlovemtochutna.cz`. Logto ukáže záznam **CNAME** (a případně TXT).
2. WEDOS → Domény → `podbuchlovemtochutna.cz` → **DNS záznamy** → přidejte přesně ty záznamy,
   které Logto ukázalo (název `prihlaseni`, typ CNAME, hodnota od Logto).
3. Počkejte, až Logto ukáže stav **Active** (ověření + certifikát, obvykle do hodiny).
4. V `config.php` ostrého webu (a testu) změňte jen
   `logto.endpoint` na `https://prihlaseni.podbuchlovemtochutna.cz`.
   `logto.management_resource` **zůstává** `https://wkof8i.logto.app/api` (Management API
   se vždy volá přes výchozí adresu tenantu). Redirect URI v Logto se nemění.
5. Kontrola: `bin\check-config.php`, nahrát `config.php`, odhlásit se a přihlásit:
   adresa přihlašovací stránky začíná `prihlaseni.podbuchlovemtochutna.cz`.

Účty a hesla se nemění; lidé se jen jednou znovu přihlásí.

### Vzhled přihlašovací stránky

Logto Console → **Sign-in experience** → **Branding**:

- **Brand color** `#1e5a36`, pro tmavý režim `#a7c65b` (nebo tmavý režim vypnout);
- **App logo** `docs/logto/logo-prihlaseni-light.png`, **logo pro tmavý režim** `docs/logto/logo-prihlaseni-dark.png`;
- **Favicon** `public/assets/favicon.svg` (pokud Logto SVG nepřijme, stačí vynechat).

**Content → Languages:** výchozí jazyk **Čeština (cs)**. Web navíc posílá `ui_locales=cs`,
takže stránka je česky i v prohlížeči nastaveném na jiný jazyk.

## Když něco nejde

| Příznak | Kde hledat |
|---|---|
| „Služba je dočasně nedostupná“ | Chybí nebo je špatně `config/config.php` (název, umístění, čárky v PHP). |
| Chyba 500 hned na úvodní stránce | Verze PHP pod 8.1, nebo chybné údaje k databázi. Log: `var/log/`. |
| „Přihlášení se nepodařilo ověřit“ | `logto.endpoint` / `app_id` / `app_secret`; Redirect URI v Logto musí být přesně `https://podbuchlovemtochutna.cz/callback`. |
| Logto hlásí *redirect_uri did not match* | Viz řádek výš; žádné `www.` ani lomítko navíc. |
| „Tento účet nemá přístup“ | E-mail správce v Logto se liší od e-mailu v `instalace.sql`. |
| „Pozvánku se nepodařilo vytvořit“ | M2M aplikace nemá roli *Logto Management API access*, nebo špatné `management_resource`. |
| Pozvánka vytvořena, ale e-mail nedorazil | Spam; `mail.from_email` musí být adresa na doméně `podbuchlovemtochutna.cz`. Odkaz pošlete ručně. |
| Administrace hlásí, že úklid neproběhl | Cron na WEDOS (krok 6): adresa a klíč musí přesně odpovídat `cron.key`. |
