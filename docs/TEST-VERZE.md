# Testovací verze (test.podbuchlovemtochutna.cz)

Kopie webu na stejném hostingu, kde se nové změny vyzkouší dřív, než půjdou na ostrý web.
Má **vlastní databázi** (ostrá data se jí nedotknou), přihlašuje se přes **vývojový Logto
tenant** (`vnac13`) a je celá schovaná za **heslem**. Nahoře svítí žlutý pruh
„TESTOVACÍ VERZE“, vyhledávače ji neindexují a e-maily z ní mají v předmětu `[TEST]`.

Postup práce: **změna na počítači → GitHub → test → stejný ZIP na ostrý web**
(`docs/NASAZENI-WEDOS.md`, krok 9).

## 1. WEDOS

1. **Databáze:** webhosting → *Databáze* → založte druhou databázi MariaDB. Poznamenejte si
   název, uživatele **admin** (`a…`) a **web** (`w…`) a hesla. Server bývá stejný
   (`md424.wedos.net`).
2. **Složka:** přes FTP vytvořte `www/domains/test.podbuchlovemtochutna.cz/`.
   Subdoménu není potřeba nikde zakládat: DNS má záznam `*` a výchozí `www/.htaccess`
   od WEDOS směruje každou adresu do složky se stejným názvem.
3. **HTTPS:** webhosting → *HTTPS / SSL* → přidejte certifikát Let's Encrypt pro
   `test.podbuchlovemtochutna.cz`. Vydání může trvat i desítky minut.

## 2. Logto (vývojový tenant vnac13)

V Logto Console přepněte na tenant **vnac13** → *Applications* → vaše PHP aplikace
(ta, kterou používáte na počítači) a k existujícím adresám **přidejte** (localhost nechte):

- **Redirect URIs:** `https://test.podbuchlovemtochutna.cz/callback`
- **Post sign-out redirect URIs:** `https://test.podbuchlovemtochutna.cz/`

Uložte. App ID, secret a M2M údaje jsou stejné jako ve vašem lokálním `config\config.php`.

## 3. Na počítači

V **cmd** ve složce projektu:

```bat
cd C:\Users\brzdi\Desktop\buchlovska-spiz
```

### 3a. config pro test

Zkopírujte `config\config.example.php` jako **`config\test.local.php`** a vyplňte jako
pro ostrý web (`docs/NASAZENI-WEDOS.md`, krok 3a) s těmito rozdíly:

| Klíč | Hodnota pro test |
|---|---|
| `app.url` | `https://test.podbuchlovemtochutna.cz` |
| `app.env` / `app.debug` | `production` / `false` |
| `db.*` | **nová** testovací databáze, uživatel **web** (`w…`) |
| `logto.*` | údaje z tenantu **vnac13** (jako v lokálním `config\config.php`), `management_resource` = `https://vnac13.logto.app/api` |
| `mail.*` | stejné jako ostrý web |
| `cron.key` | **jiný** náhodný klíč než na ostrém webu |
| `backup.email_to` | nechte prázdné (test se e-mailem nezálohuje) |
| `stage.password` | heslo k testovací verzi, aspoň 12 znaků, uložte si ho do správce hesel |

Kontrola:

```bat
C:\xampp\php\php.exe bin\check-config.php config\test.local.php
```

Vypíše upozornění, že web poběží jako TESTOVACÍ VERZE, to je v pořádku.

### 3b. Instalace testovací databáze

```bat
C:\xampp\php\php.exe bin\build-install-sql.php vas@email.cz
```

Použijte e-mail, kterým se přihlašujete do tenantu **vnac13**. Soubor `build\instalace.sql`
se přepíše, ostrá databáze už ho nepotřebuje.

### 3c. Balíček

```bat
C:\xampp\php\php.exe bin\build-release.php
```

Rozbalte `build\buchlovska-spiz-wedos.zip` do prázdné složky.

## 4. Databáze a nahrání

1. phpMyAdmin → přihlášení uživatelem **admin** testovací databáze → vyberte **testovací**
   databázi (pozor, ať to není ostrá) → *Import* → `build\instalace.sql`.
2. FTP: obsah rozbaleného ZIPu nahrajte do `www/domains/test.podbuchlovemtochutna.cz/`
   (i skrytý `.htaccess`).
3. `config\test.local.php` nahrajte do `www/domains/test.podbuchlovemtochutna.cz/config/`
   a na serveru přejmenujte na **`config.php`**.

## 5. Kontrola

1. `https://test.podbuchlovemtochutna.cz` → formulář s heslem → po zadání žlutý pruh nahoře.
2. *Přihlásit se* → přihlašovací stránka tenantu **vnac13** (adresa začíná `vnac13.logto.app`)
   → po přihlášení jste v administraci testovací verze.
3. `https://test.podbuchlovemtochutna.cz/config/config.php` → musí vrátit chybu 403.

Heslo platí v prohlížeči 30 dní. Když heslo v `config.php` změníte, všichni ho musí zadat znovu.

**Pozor na e-maily:** pozvánky z testu odcházejí doopravdy. Zvěte jen sebe a lidi, kteří
o testu vědí (hodí se adresy typu `vas+producent@gmail.com`).

## 6. Úklid (nepovinné)

Pokud WEDOS dovolí další cron, přidejte volání
`https://test.podbuchlovemtochutna.cz/cron/denni?klic=<cron.key z test config.php>`
jednou denně. Adresa funguje i bez hesla testovací verze (chrání ji vlastní klíč).
Bez cronu test funguje, jen administrace upozorní, že úklid neběží.

## Aktualizace

Nová verze jde nejdřív sem (stejně jako `docs/NASAZENI-WEDOS.md`, krok 9, jen do složky
`test.podbuchlovemtochutna.cz`), a když je v pořádku, **stejný ZIP** na ostrý web.
Nová migrace se importuje nejdřív do testovací databáze.
