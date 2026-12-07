# Zálohy databáze

Zálohy běží **automaticky** se stejnou noční úlohou (cron) jako denní úklid
(`/cron/denni?klic=…`, viz `docs/UKLID.md`). Rozhodnutí: `docs/ROZHODNUTI.md` č. 14.

| Co | Kde | Jak dlouho |
|---|---|---|
| Noční záloha (SQL, gzip) | na serveru ve `var/backup/zaloha-RRRR-MM-DD.sql.gz` (z webu nedostupné) | `backup.keep_days` dní (výchozí 14), starší se mažou samy |
| Týdenní záloha | e-mailem na `backup.email_to` jako ZIP zašifrovaný heslem (AES-256) | dokud ji nesmažete (doporučeno: nechávat posledních ~8 týdnů) |

Záloha na serveru chrání před chybou nebo smazanými daty. E-mailová kopie chrání před
ztrátou celého hostingu. Obě obsahují **osobní údaje** členů.

## Nastavení (jednou)

V `config.php` na serveru doplňte:

```php
'backup' => [
    'keep_days' => 14,
    'email_to' => 'vas@email.cz',
    'password' => 'dlouhe-nahodne-heslo',
],
```

- Heslo vygenerujte např. `C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(16));"`
  a **uložte do správce hesel**. Bez něj zálohu z e-mailu neotevřete.
- Heslo musí mít aspoň 12 znaků. Bez hesla se e-mail neposílá nikdy (osobní údaje nikdy
  nešifrovaně), zálohy na serveru běží i tak.
- Musí být nastavené odesílání e-mailů (`mail.from_email`).
- První e-mail odejde hned při nejbližším běhu cronu, další vždy po 7 dnech.

Když záloha selže nebo neproběhla déle než 2 dny (týdenní e-mail déle než 8 dní), **hlídání provozu** pošle e-mail technikovi (`ops.alert_email`, jinak `backup.email_to`), nejvýš jednou denně. Správce v administraci nic technického nevidí. Podrobnosti jsou v `var/log/`.

## Obnova

> Obnova **přepíše celou databázi** stavem ze zálohy. Co se změnilo po vzniku zálohy, zmizí.
> Nejdřív si udělejte zálohu současného stavu (phpMyAdmin → Export), pro jistotu.

### Ze zálohy na serveru (chyba nebo smazaná data)

1. Přes FTP stáhněte `www/domains/podbuchlovemtochutna.cz/var/backup/zaloha-RRRR-MM-DD.sql.gz`
   ze dne, kdy byla data v pořádku.
2. WEDOS → Databáze → **phpMyAdmin**, přihlaste se uživatelem **admin** (`a…`).
3. Vyberte databázi → **Import** → zvolte stažený soubor `.sql.gz` (phpMyAdmin ho rozbalí sám)
   → **Import**.

### Z e-mailu (ztráta hostingu)

1. Přílohu `zaloha-RRRR-MM-DD.sql.zip` otevřete programem **7-Zip** (zdarma, 7-zip.org).
   Vestavěné rozbalování ve Windows šifrování AES-256 neumí. Zadejte heslo `backup.password`.
2. Na novém hostingu založte prázdnou databázi a v phpMyAdminu naimportujte rozbalený `.sql`.
3. Web nahrajte podle `docs/NASAZENI-WEDOS.md` (krok s `instalace.sql` přeskočte).

Záloha obsahuje i tabulku `schema_migrations`, takže pozdější aktualizace navážou.
