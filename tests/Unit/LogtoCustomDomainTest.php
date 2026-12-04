<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\HttpClient;
use PHPUnit\Framework\TestCase;
use Tests\AppFactory;

/** Přihlášení na vlastní doméně (prihlaseni.…), Management API dál na <id>.logto.app. */
final class LogtoCustomDomainTest extends TestCase
{
    public function testManagementApiUsesTenantDomainWhenSignInRunsOnCustomDomain(): void
    {
        $http = new class implements HttpClient {
            /** @var list<string> */
            public array $urls = [];
            public function get(string $url, array $headers = []): array { $this->urls[] = $url; return ['status' => 404, 'body' => '', 'headers' => []]; }
            public function postForm(string $url, array $form, array $headers = []): array
            {
                $this->urls[] = $url;
                return ['status' => 200, 'body' => '{"access_token":"t","expires_in":3600}', 'headers' => []];
            }
            public function sendJson(string $method, string $url, array $json, array $headers = []): array
            {
                $this->urls[] = $url;
                return ['status' => 204, 'body' => '', 'headers' => []];
            }
        };
        $app = AppFactory::create(['logto' => [
            'endpoint' => 'https://prihlaseni.example.cz',
            'app_id' => 'a', 'app_secret' => 'b',
            'm2m_app_id' => 'm', 'm2m_app_secret' => 'n',
            'management_resource' => 'https://abc123.logto.app/api',
        ]], $http);

        $app->logtoManagement()?->deleteUser('u1');

        self::assertNotEmpty($http->urls);
        foreach ($http->urls as $url) {
            self::assertStringStartsWith('https://abc123.logto.app/', $url);
        }
    }
}
