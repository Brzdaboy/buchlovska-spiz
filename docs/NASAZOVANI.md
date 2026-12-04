# Automatické nasazování (GitHub → WEDOS)

Nové verze nahrává na WEDOS GitHub sám, přes šifrované FTP (FTPS). Nahrává jen změněné
soubory. `config/config.php`, zálohy ani logy nikdy nepřepíše ani nesmaže.

- **Test:** každá změna na větvi `main` se po úspěšných testech (CI) nahraje sama na
  `test.podbuchlovemtochutna.cz`.
- **Ostrý web:** jen ručně. GitHub → **Actions** → **Nasadit na ostrý web** → **Run workflow**
  (větev `main`). Testy proběhnou znovu a pak se nahraje totéž, co už běží na testu.

## Jednorázové nastavení

### 1. WEDOS: dva FTP účty

Webhosting → detail → **FTP účty** → přidat účet. Každý účet smí jen do své složky, takže
ani únik hesla z GitHubu neohrozí zbytek hostingu.

| Účet | Složka |
|---|---|
| např. `deploytest` (celý login `w408937_deploytest`) | `/www/domains/test.podbuchlovemtochutna.cz` |
| např. `deployostry` | `/www/domains/podbuchlovemtochutna.cz` |

Login smí mít jen písmena a číslice. Heslo pošle WEDOS e-mailem. Účty nechte **odemčené** (zamčený účet GitHub nepustí).
Poznamenejte si adresu FTP serveru (tvar `123456.w12.wedos.net`) a celá uživatelská jména,
jak je WEDOS zobrazí.

### 2. GitHub: tajné údaje

Repozitář `Brzdaboy/buchlovska-spiz` → **Settings** → **Secrets and variables** → **Actions**
→ **New repository secret**. Založte pět tajemství:

| Název | Hodnota |
|---|---|
| `FTP_SERVER` | adresa FTP serveru z WEDOS |
| `FTP_TEST_USER` / `FTP_TEST_PASSWORD` | FTP účet pro test |
| `FTP_PROD_USER` / `FTP_PROD_PASSWORD` | FTP účet pro ostrý web |

Hesla zadáváte jen do GitHubu. GitHub je po uložení už nikomu neukáže, ani v logu.

### 3. První nasazení

1. GitHub → **Actions** → **Nasadit na test** → **Run workflow**. Za pár minut má být
   zelená fajfka; test web zkontrolujte.
2. GitHub → **Actions** → **Nasadit na ostrý web** → **Run workflow**.

Při prvním běhu se nahrají všechny soubory (přepíšou stejné, které tam už jsou). Na serveru
pak přibude soubor `.ftp-deploy-sync-state.json`: GitHub si v něm pamatuje, co nahrál.
Nemažte ho (z webu dostupný není).

## Když nová verze mění databázi

Nové migrace (`migrations/…sql`) GitHub nespouští. Taková změna přijde vždy s návodem:
migraci nejdřív naimportujete v phpMyAdminu do testovací databáze, pak spustíte nasazení
na test. Na ostrém webu stejně: migrace do ostré databáze a pak tlačítko.

## Když něco nejde

| Příznak | Co dělat |
|---|---|
| Nasazení skončí chybou přihlášení | Zkontrolujte tajemství na GitHubu a že FTP účet na WEDOS není zamčený. |
| Chyba certifikátu / TLS | Napište mi; dá se přepnout na `security: loose` (stále šifrované). |
| Web po nasazení hlásí chybu | Na GitHubu spusťte nasazení předchozí verze, případně nahrajte ZIP ručně (`docs/NASAZENI-WEDOS.md`, krok 9). |
