<?php

declare(strict_types=1);

namespace App;

use App\Auth\CurrentUser;
use App\Auth\LoginService;
use App\Auth\LogtoManagement;
use App\Auth\OidcClient;
use App\Controller\AdminController;
use App\Controller\AdminListingController;
use App\Controller\AdminUserController;
use App\Controller\CronController;
use App\Controller\AuthController;
use App\Controller\DemandController;
use App\Controller\MarketController;
use App\Controller\OfferController;
use App\Controller\PortalController;
use App\Controller\ProfileController;
use App\Controller\PublicController;
use App\Repository\AuditLog;
use App\Repository\InvitationRepository;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use App\Service\InvitationService;
use App\Service\Backup;
use App\Service\Maintenance;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Security\Csrf;
use App\Security\SecurityHeaders;
use App\Security\StageGate;
use App\Security\Session;
use App\Support\Config;
use App\Support\CurlHttpClient;
use App\Support\HttpClient;
use App\Support\Database;
use App\Support\ErrorHandler;
use App\Support\Logger;
use App\Support\Mailer;
use App\Support\PhpMailer;
use App\Support\StageMailer;
use App\View\View;
use Closure;
use Throwable;

/**
 * Jádro aplikace: spustí session, ověří CSRF u každého POST,
 * předá požadavek routeru a ke každé odpovědi přidá bezpečnostní hlavičky.
 */
final class App
{
    public readonly Router $router;
    public readonly View $view;
    public readonly Database $db;
    public readonly HttpClient $http;
    private ?Session $session = null;
    private ?Csrf $csrf = null;
    private ?CurrentUser $currentUser = null;
    private ?OidcClient $oidc = null;

    /** @param Closure(): Session $sessionFactory */
    public function __construct(
        public readonly Config $config,
        public readonly Logger $logger,
        private Closure $sessionFactory,
        private string $projectRoot,
        ?HttpClient $http = null,
        private ?Mailer $mailer = null,
    ) {
        $this->http = $http ?? new CurlHttpClient();
        $this->router = new Router();
        $this->view = new View($projectRoot . '/templates', ['config' => $config]);
        $this->db = new Database($config);
        $this->registerRoutes();
    }

    /** Vstupní bod z public/index.php. */
    public static function boot(string $projectRoot): void
    {
        $logger = new Logger($projectRoot . '/var/log');
        try {
            $config = Config::fromFile(Config::locate($projectRoot));
        } catch (Throwable $e) {
            $logger->error('Konfiguraci nelze načíst', ['message' => $e->getMessage()]);
            (new Response(ErrorHandler::fallbackPage(503), 503, ['Content-Type' => 'text/html; charset=utf-8']))->send();
            return;
        }
        date_default_timezone_set((string) $config->get('app.timezone', 'Europe/Prague'));
        ErrorHandler::register($logger, $config->isDebug());

        $app = new self($config, $logger, static fn (): Session => Session::startNative($config), $projectRoot);
        $app->handle(Request::fromGlobals())->send();
    }

    public function handle(Request $request): Response
    {
        try {
            $this->session = ($this->sessionFactory)();
            $this->csrf = new Csrf($this->session);
            $this->currentUser = null;
            $this->view->share('csrf', $this->csrf);
            $this->view->share('session', $this->session);
            $this->view->share('currentPath', $request->path);
            $this->view->share('stageLabel', $this->stage()->enabled()
                ? (string) $this->config->get('stage.label', 'TESTOVACÍ VERZE') : null);

            if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
                throw HttpException::methodNotAllowed(['GET', 'HEAD', 'POST']);
            }
            if ($request->isPost()) {
                $submitted = $request->input(Csrf::FIELD) ?? $request->header('x-csrf-token');
                if (!$this->csrf->isValid($submitted)) {
                    throw HttpException::csrf();
                }
            }
            $response = $this->stageGate($request) ?? $this->router->dispatch($request);
        } catch (HttpException $e) {
            $response = $e->isRedirect()
                ? new Response('', $e->status)
                : $this->errorResponse($e->status, $e->getMessage());
            foreach ($e->headers as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
        } catch (Throwable $e) {
            $this->logger->error(get_class($e) . ': ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'path' => $request->path,
            ]);
            $detail = $this->config->isDebug() ? get_class($e) . ': ' . $e->getMessage() : null;
            $response = $this->errorResponse(500, 'Něco se pokazilo. Zkuste to prosím za chvíli znovu.', $detail);
        }

        if ($request->method === 'HEAD') {
            $response->body = '';
        }
        if ($this->stage()->enabled()) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        if ((bool) $this->config->get('ops.watchdog', true)) {
            $this->watchdog()->tick(new \DateTimeImmutable());
        }
        return SecurityHeaders::apply(
            $response,
            $this->config->isHttps(),
            SecurityHeaders::originOf($this->config->get('logto.endpoint')),
        );
    }

    public function session(): Session
    {
        return $this->session ?? throw new \LogicException('Session ještě neběží.');
    }

    public function csrf(): Csrf
    {
        return $this->csrf ?? throw new \LogicException('Session ještě neběží.');
    }

    /** Přihlášený uživatel aktuálního požadavku (databáze se načte až při prvním použití). */
    public function auth(): CurrentUser
    {
        return $this->currentUser ??= new CurrentUser($this->session(), $this->users());
    }

    public function users(): UserRepository
    {
        return new UserRepository($this->db->pdo());
    }

    public function loginService(): LoginService
    {
        $pdo = $this->db->pdo();
        return new LoginService($pdo, new UserRepository($pdo), new InvitationRepository($pdo), new AuditLog($pdo));
    }

    /** OIDC klient, nebo null, pokud Logto ještě není v konfiguraci vyplněné. */
    public function oidc(): ?OidcClient
    {
        $endpoint = (string) $this->config->get('logto.endpoint', '');
        $appId = (string) $this->config->get('logto.app_id', '');
        $secret = (string) $this->config->get('logto.app_secret', '');
        if (!str_starts_with($endpoint, 'https://') || str_contains($endpoint, '<') || $appId === '' || $secret === '') {
            return null;
        }
        $cacheDir = rtrim((string) $this->config->get('app.var_dir', $this->projectRoot . '/var'), '/') . '/cache';
        return $this->oidc ??= new OidcClient($this->http, $endpoint, $appId, $secret, $cacheDir);
    }

    /** Soubor se stavem posledního denního úklidu (var/cache/maintenance.json). */
    public function maintenanceStateFile(): string
    {
        return rtrim((string) $this->config->get('app.var_dir', $this->projectRoot . '/var'), '/') . '/cache/maintenance.json';
    }

    /** Soubor se stavem poslední zálohy (var/cache/backup.json). */
    public function backupStateFile(): string
    {
        return $this->varDir() . '/cache/backup.json';
    }

    /** Noční záloha databáze do var/backup a týdenní šifrovaný e-mail (ROZHODNUTI č. 14). */
    public function backup(): Backup
    {
        return new Backup(
            $this->db->pdo(),
            $this->varDir() . '/backup',
            $this->backupStateFile(),
            $this->logger,
            $this->mailer(),
            trim((string) $this->config->get('backup.email_to', '')),
            (string) $this->config->get('backup.password', ''),
            max(1, (int) $this->config->get('backup.keep_days', 14)),
            $this->siteName(),
        );
    }

    /** Hlídání úklidu a záloh e-mailem technikovi (místo upozornění v administraci). */
    public function watchdog(): \App\Service\Watchdog
    {
        $backupTo = trim((string) $this->config->get('backup.email_to', ''));
        $mailer = $this->mailer();
        return new \App\Service\Watchdog(
            $this->varDir() . '/cache/watchdog.json',
            $this->maintenanceStateFile(),
            $this->backupStateFile(),
            $mailer !== null && $backupTo !== '' && strlen((string) $this->config->get('backup.password', '')) >= 12,
            $mailer,
            trim((string) $this->config->get('ops.alert_email', '')) ?: $backupTo,
            $this->siteName(),
            (string) $this->config->get('app.url', ''),
            $this->logger,
        );
    }

    private function varDir(): string
    {
        return rtrim((string) $this->config->get('app.var_dir', $this->projectRoot . '/var'), '/');
    }

    /** Denní úklid: expirace záznamů a mazání dat podle zásad ochrany osobních údajů. */
    public function maintenance(): Maintenance
    {
        return new Maintenance(
            $this->db->pdo(),
            $this->logger->directory(),
            $this->maintenanceStateFile(),
            $this->logger,
            $this->logtoManagement(),
            // Testovací verze může běžet s ostrým Logto tenantem: účty v Logto nikdy nemazat.
            (bool) $this->config->get('maintenance.delete_logto_accounts', true) && !$this->stage()->enabled(),
        );
    }

    /** Klient Logto Management API, nebo null, pokud M2M aplikace není nastavená. */
    public function logtoManagement(): ?LogtoManagement
    {
        $endpoint = (string) $this->config->get('logto.endpoint', '');
        $id = (string) $this->config->get('logto.m2m_app_id', '');
        $secret = (string) $this->config->get('logto.m2m_app_secret', '');
        $resource = (string) $this->config->get('logto.management_resource', '');
        if ($this->oidc() === null || $id === '' || $secret === '' || !str_starts_with($resource, 'https://') || str_contains($resource, '<')) {
            return null;
        }
        // Management API vždy přes výchozí adresu tenantu (https://<id>.logto.app, původ
        // management_resource); přihlašování může běžet na vlastní doméně (logto.endpoint).
        return new LogtoManagement($this->http, SecurityHeaders::originOf($resource) ?? $endpoint, $id, $secret, $resource);
    }

    /** Služba pozvánek, nebo null, pokud chybí nastavení Logto (M2M aplikace). */
    public function invitationService(): ?InvitationService
    {
        $management = $this->logtoManagement();
        if ($management === null) {
            return null;
        }
        $pdo = $this->db->pdo();
        return new InvitationService(
            $pdo,
            new UserRepository($pdo),
            new InvitationRepository($pdo),
            new AuditLog($pdo),
            $management,
            fn (int $id, string $token): string => $this->absoluteUrl('/pozvanka?' . http_build_query(['id' => $id, 'token' => $token])),
            $this->logger,
            $this->mailer(),
            $this->siteName(),
        );
    }

    /** Odesílání e-mailů, nebo null, pokud v config.php chybí mail.from_email. */
    public function mailer(): ?Mailer
    {
        if ($this->mailer === null) {
            $from = trim((string) $this->config->get('mail.from_email', ''));
            if ($from === '') {
                return null;
            }
            $this->mailer = new PhpMailer($from, (string) $this->config->get('mail.from_name', $this->siteName()));
        }
        if ($this->stage()->enabled()) {
            $allowed = $this->config->get('stage.mail_allow', []);
            return new StageMailer($this->mailer, is_array($allowed) ? $allowed : []);
        }
        return $this->mailer;
    }

    /** Název webu v e-mailech. */
    public function siteName(): string
    {
        $name = (string) $this->config->get('site.name', 'Pod Buchlovem to chutná');
        return $this->stage()->enabled() ? $name . ' [TEST]' : $name;
    }

    /** Úvodní stránka po přihlášení podle role (Můj portál se zrušil 7. 12. 2026). */
    public static function homeFor(string $role): string
    {
        return match ($role) {
            'admin' => '/admin',
            'producer' => '/moje-nabidky',
            'school' => '/moje-poptavky',
            default => '/',
        };
    }

    public function stage(): StageGate
    {
        return new StageGate((string) $this->config->get('stage.password', ''), $this->config->isHttps());
    }

    /**
     * Testovací verze: bez platné cookie vrátí formulář s heslem (401), po správném heslu
     * nastaví cookie a přesměruje zpět. Null = pokračovat běžným směrováním.
     */
    private function stageGate(Request $request): ?Response
    {
        $gate = $this->stage();
        if (!$gate->enabled() || $gate->isExempt($request->path)) {
            return null;
        }
        $allowed = $gate->isAllowed($request);
        if ($request->path === StageGate::LOGIN_PATH) {
            if ($request->isPost() && !$allowed) {
                if ($gate->checkPassword((string) $request->input('heslo', ''))) {
                    $this->logger->info('Testovací verze: přístup povolen.', ['ip' => $request->clientIp]);
                    return Response::redirect(StageGate::safeNext($request->input('next')))
                        ->withHeader('Set-Cookie', $gate->cookieHeader());
                }
                $this->logger->info('Testovací verze: špatné heslo.', ['ip' => $request->clientIp]);
                usleep((int) $this->config->get('stage.fail_delay_ms', 1000) * 1000);
                return $this->stageLoginPage($request->input('next'), true);
            }
            return $allowed ? Response::redirect(StageGate::safeNext($request->query('next'))) : $this->stageLoginPage($request->query('next'), false);
        }
        if ($allowed) {
            return null;
        }
        $next = $request->path;
        if ($request->method === 'GET' && $request->query !== []) {
            $next .= '?' . http_build_query($request->query);
        }
        return $this->stageLoginPage($request->method === 'GET' ? $next : '/', false);
    }

    private function stageLoginPage(?string $next, bool $failed): Response
    {
        return Response::html($this->view->render('stage/login', [
            'title' => 'Testovací verze',
            'next' => StageGate::safeNext($next),
            'failed' => $failed,
        ]), 401);
    }

    public function profiles(): ProfileRepository
    {
        return new ProfileRepository($this->db->pdo());
    }

    public function audit(): AuditLog
    {
        return new AuditLog($this->db->pdo());
    }

    public function invitations(): InvitationRepository
    {
        return new InvitationRepository($this->db->pdo());
    }

    /** Absolutní adresa v rámci webu (pro redirect_uri u Logto). */
    public function absoluteUrl(string $path): string
    {
        return rtrim((string) $this->config->get('app.url'), '/') . $path;
    }

    private function errorResponse(int $status, string $message, ?string $debugDetail = null): Response
    {
        try {
            return Response::html($this->view->render('errors/error', [
                'title' => $status === 404 ? 'Stránka nenalezena' : 'Chyba',
                'status' => $status,
                'message' => $message,
                'debugDetail' => $debugDetail,
            ]), $status);
        } catch (Throwable $e) {
            $this->logger->error('Chybovou stránku nelze vykreslit: ' . $e->getMessage());
            return new Response(ErrorHandler::fallbackPage($status), $status, ['Content-Type' => 'text/html; charset=utf-8']);
        }
    }

    private function registerRoutes(): void
    {
        (new PublicController($this))->register($this->router);
        (new AuthController($this))->register($this->router);
        (new PortalController($this))->register($this->router);
        (new ProfileController($this))->register($this->router);
        (new OfferController($this))->register($this->router);
        (new DemandController($this))->register($this->router);
        (new MarketController($this))->register($this->router);
        (new AdminController($this))->register($this->router);
        (new AdminListingController($this))->register($this->router);
        (new AdminUserController($this))->register($this->router);
        (new CronController($this))->register($this->router);
    }
}
