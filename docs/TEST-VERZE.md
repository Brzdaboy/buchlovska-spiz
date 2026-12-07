# Testovací verze (test.podbuchlovemtochutna.cz)

Kopie webu na stejném hostingu, kde se nové změny vyzkouší dřív, než půjdou na ostrý web.
Pracuje s **kopií ostrých dat**: členové, nabídky i poptávky jsou stejné jako na ostrém webu
ke dni kopie. Má ale **vlastní databázi**, takže nic, co v testu uděláte, se na ostrém webu
neprojeví. Kopii lze kdykoli obnovit z noční zálohy ostrého webu (krok 4).

Přihlašuje se přes **ostrý Logto tenant** (`wkof8i`), protože jen ten zná účty z ostré
databáze. Celý test je schovaný za **heslem**, které znáte jen vy. Nahoře svítí žlutý pruh
„TESTOVACÍ VERZE“, vyhledávače ho neindexují a e-maily z něj mají v předmětu `[TEST]`.

**Ochrana skutečných členů** (zapne se sama, když je vyplněné `stage.password`):

- e-maily odcházejí **jen na adresy v `stage.mail_allow`**; ostatní se neodešlou
  (správce uvidí odkaz ke zkopírování jako vždy, když e-mail nedojde);
- úklid **nikdy nemaže účty v Logto** (jen v testovací databázi);
- zablokování, archivace nebo smazání nabídky v testu se týká jen testovací databáze.

Postup práce: **změna na počítači → GitHub → test → stejný ZIP na ostrý web**
(`docs/NASAZENI-WEDOS.md`, krok 9).

## 1. WEDOS

1. **Databáze:** webhosting → *Databáze* → založte druhou databázi MariaDB. Poznamenejte si
   název, uživatele **admin** (`a…`) a **web** (`w…`) a hesla. Opište si i **server**
   z detailu databáze: nová databáze může být na **jiném** serveru než ostrá (`md…wedos.net`).
2. **Složka:** přes FTP vytvořte `www/domains/test.podbuchlovemtochutna.cz/`.
   Subdoménu není potřeba nikde zakládat: DNS má záznam `*` a výchozí `www/.htaccess`
   od WEDOS směruje každou adresu do složky se stejným názvem.
3. **HTTPS:** webhosting → *HTTPS / SSL* → přidejte certifikát Let's Encrypt pro
   `test.podbuchlovemtochutna.cz`. Vydání může trvat i desítky minut.

## 2. Logto (ostrý tenant wkof8i)

V Logto Console v tenantu **wkof8i** → *Applications* → **Pod Buchlovem to chutná**
k existujícím adresám **přidejte** (ostré adresy nechte):

- **Redirect URIs:** `https://test.podbuchlovemtochutna.cz/callback`
- **Post sign-out redirect URIs:** `https://test.podbuchlovemtochutna.cz/`

Uložte. Žádná nová aplikace ani klíče nejsou potřeba.

## 3. Na počítači: config pro test

Zkopírujte svůj **`config\produkce.local.php`** jako **`config\test.local.php`**
(soubory `*.local.php` git ignoruje) a v kopii změňte jen tohle:

| Klíč | Hodnota pro test |
|---|---|
| `app.url` | `https://test.podbuchlovemtochutna.cz` |
| `db.host` / `db.name` / `db.user` / `db.pass` | **nová** testovací databáze (server z jejího detailu!), uživatel **web** (`w…`) |
| `cron.key` | **jiný** náhodný klíč než na ostrém webu |
| `backup.email_to` | prázdné (test se e-mailem nezálohuje) |
| `stage.password` | heslo k testovací verzi, aspoň 12 znaků, uložte si ho do správce hesel |
| `stage.mail_allow` | adresy, kam smí test posílat e-maily, např. `['brzdicm@gmail.com']` |

Logto a `mail.*` zůstávají stejné jako na ostrém webu. Pokud v souboru sekce `stage`
chybí (soubor vznikl ze starší šablony), přidejte ji podle `config\config.example.php`.

Kontrola v **cmd** ve složce projektu:

```bat
cd C:\Users\brzdi\Desktop\buchlovska-spiz
C:\xampp\php\php.exe bin\check-config.php config\test.local.php
```

Vypíše upozornění, že web poběží jako TESTOVACÍ VERZE, to je v pořádku.

## 4. Kopie ostrých dat do testovací databáze

Stejně jako obnova ze zálohy (`docs/ZALOHY.md`), jen do **testovací** databáze:

1. Přes FTP stáhněte nejnovější
   `www/domains/podbuchlovemtochutna.cz/var/backup/zaloha-RRRR-MM-DD.sql.gz`.
2. phpMyAdmin → přihlaste se uživatelem **admin testovací databáze** → vlevo vyberte
   **testovací** databázi → *Import* → zvolte stažený `.sql.gz` → *Import*.

> **Pozor:** vlevo musí být vybraná testovací databáze. Import do ostré by ji přepsal
> stavem ze zálohy.

Když budete chtít v testu čerstvá data, zopakujte krok 4. Všechno, co jste v testu mezitím
změnili, se tím přepíše.

## 5. Nahrání webu

1. `C:\xampp\php\php.exe bin\build-release.php` a ZIP `build\buchlovska-spiz-wedos.zip`
   rozbalte do prázdné složky.
2. FTP: obsah rozbaleného ZIPu nahrajte do `www/domains/test.podbuchlovemtochutna.cz/`
   (i skrytý `.htaccess`).
3. `config\test.local.php` nahrajte do `www/domains/test.podbuchlovemtochutna.cz/config/`
   a na serveru přejmenujte na **`config.php`**.

## 6. Kontrola

1. `https://test.podbuchlovemtochutna.cz` → formulář s heslem → po zadání žlutý pruh nahoře.
2. *Přihlásit se* svým ostrým účtem → jste v administraci testu a vidíte stejné členy,
   nabídky a poptávky jako na ostrém webu.
3. `https://test.podbuchlovemtochutna.cz/config/config.php` → musí vrátit chybu 403.

Heslo platí v prohlížeči 30 dní. Když heslo v `config.php` změníte, všichni ho musí zadat znovu.

Když přihlášení skončí chybou 500 a v `var/log/app-….log` je `Access denied for user`,
nesedí `db.host` (databáze je na jiném serveru) nebo heslo uživatele `w…`.

## Úklid (nepovinné)

Pokud WEDOS dovolí další cron, přidejte jednou denně
`https://test.podbuchlovemtochutna.cz/cron/denni?klic=<cron.key z test config.php>`.
Adresa funguje i bez hesla testovací verze (chrání ji vlastní klíč). Bez cronu test funguje,
jen se prošlé záznamy nepřepínají (test nemá `backup.email_to`, takže hlídání provozu nic neposílá).

## Aktualizace

Nové verze se na test nahrávají samy z GitHubu (`docs/NASAZOVANI.md`). Ručně:

Nová verze jde nejdřív sem (stejně jako `docs/NASAZENI-WEDOS.md`, krok 9, jen do složky
`test.podbuchlovemtochutna.cz`), a když je v pořádku, **stejný ZIP** na ostrý web.
Nová migrace se nejdřív vyzkouší na čerstvé kopii ostrých dat v testu.

## Osobní údaje

Test obsahuje kopii osobních údajů členů na stejném hostingu jako ostrý web, chráněnou heslem.
Až budete doplňovat Zásady ochrany osobních údajů, je dobré zmínit i testovací kopii
(text je na vás / na právníkovi).
