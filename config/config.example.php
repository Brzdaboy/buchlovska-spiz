<?php

declare(strict_types=1);

/*
 * Vzor konfigurace. Zkopírujte jako config/config.php (lokálně), nebo na WEDOS
 * jako ../buchlovska-config.php MIMO veřejnou složku www.
 * Skutečný config.php NIKDY nedávejte do gitu ani nikomu neposílejte.
 */
return [
    'app' => [
        'url' => 'http://localhost:8080',      // produkce: https://<finální doména>
        'env' => 'development',                // production | development | test
        'debug' => true,                       // v produkci se ignoruje
        'timezone' => 'Europe/Prague',
    ],
    // Veřejné kontakty provozovatele (stránka Kontakt). Prázdné = zobrazí se
    // poznámka „doplníme před spuštěním“. Vyplnit až po potvrzení klientem.
    'site' => [
        'name' => 'Pod Buchlovem to chutná',   // název v e-mailech s pozvánkou
        'operator_name' => '',
        'contact_email' => '',
        'contact_phone' => '',
        'contact_address' => '',
    ],
    'session' => [
        'idle_minutes' => 120,
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'buchlovska_spiz',
        'user' => 'buchlovska',
        'pass' => '',
    ],
    'logto' => [
        // Aplikace typu "Traditional web" v Logto Console
        'endpoint' => 'https://<tenant-id>.logto.app',
        'app_id' => '',
        'app_secret' => '',
        // Aplikace typu "Machine-to-machine" s přístupem k Management API
        'm2m_app_id' => '',
        'm2m_app_secret' => '',
        // Logto Cloud: https://<tenant-id>.logto.app/api (stejný tenant jako endpoint)
        'management_resource' => 'https://<tenant-id>.logto.app/api',
    ],
    // E-maily s pozvánkami (PHP mail(); na WEDOS přes jejich poštovní server).
    // Odesílatel musí být adresa na doméně webu. Prázdné = e-maily se neposílají,
    // správce po vytvoření pozvánky uvidí odkaz a pošle ho sám.
    'mail' => [
        'from_email' => '',                    // např. pozvanky@podbuchlovemtochutna.cz
        'from_name' => 'Pod Buchlovem to chutná',
    ],
    // Denní úklid (docs/UKLID.md). Klíč pro adresu /cron/denni?klic=… – aspoň 32 náhodných
    // znaků, např. výstup: php -r "echo bin2hex(random_bytes(24));"  Prázdný = adresa vypnutá.
    'cron' => [
        'key' => '',
    ],
    // Zálohy databáze (docs/ZALOHY.md): každou noc do var/backup (drží se keep_days dní),
    // jednou týdně e-mailem jako ZIP zašifrovaný heslem. Bez e-mailu a hesla (min. 12 znaků)
    // se e-mail neposílá, zálohy na serveru běží vždy.
    'backup' => [
        'keep_days' => 14,
        'email_to' => '',                      // kam posílat týdenní zálohu, např. váš e-mail
        'password' => '',                      // heslo k ZIPu, dlouhé a náhodné; uložte do správce hesel
    ],
    // Testovací verze (docs/TEST-VERZE.md). Vyplněné heslo zapne ochranu celého webu heslem,
    // pruh s nápisem nahoře, noindex a značku [TEST] v e-mailech. V produkci nechte prázdné.
    // Hlídání provozu: když neproběhne úklid nebo záloha, přijde e-mail technikovi (nejvýš
    // jednou denně). Prázdné = backup.email_to. Správce v administraci nic technického nevidí.
    'ops' => [
        'alert_email' => '',
    ],
    'stage' => [
        'password' => '',
        'label' => 'TESTOVACÍ VERZE',
        // Testovací verze posílá e-maily JEN na tyto adresy (ostatní se neodešlou, správce
        // uvidí odkaz ke zkopírování). Chrání skutečné členy v kopii ostrých dat.
        'mail_allow' => [],
    ],
    'maintenance' => [
        // Při smazání archivovaného účtu (3 roky po archivaci) smazat i účet v Logto.
        'delete_logto_accounts' => true,
    ],
];
