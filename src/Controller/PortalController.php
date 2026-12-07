<?php

declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Domain\ListingState;
use App\Http\Response;
use App\Http\Router;
use App\Repository\DemandRepository;
use App\Repository\OfferRepository;

/**
 * Moje nabídky / Moje poptávky: vlastní záznamy s jejich stavem (úvodní stránka člena).
 * Cizí nabídky a poptávky jsou na stránkách Nabídky a Poptávky.
 */
final class PortalController
{
    public function __construct(private App $app)
    {
    }

    public function register(Router $router): void
    {
        // Stará adresa z doby „Můj portálu“: přesměruje na úvodní stránku role.
        $router->get('/portal', fn (): Response => Response::redirect(App::homeFor((string) $this->app->auth()->requireActive()['role'])));
        $router->get('/moje-nabidky', fn (): Response => $this->own('producer'));
        $router->get('/moje-poptavky', fn (): Response => $this->own('school'));
    }

    /** Moje nabídky / Moje poptávky: úvodní stránka zemědělce a školy po přihlášení. */
    public function own(string $forRole): Response
    {
        $user = $this->app->auth()->requireActive();
        $role = (string) $user['role'];
        if ($role !== $forRole) {
            return Response::redirect(App::homeFor($role));
        }
        $pdo = $this->app->db->pdo();
        $today = today();
        $profile = in_array($role, ['producer', 'school'], true)
            ? $this->app->profiles()->find((int) $user['id'], $role)
            : null;

        $own = match ($role) {
            'producer' => (new OfferRepository($pdo))->listOwned((int) $user['id']),
            'school' => (new DemandRepository($pdo))->listOwned((int) $user['id']),
            default => [],
        };
        $summary = ['active' => 0, 'inactive' => 0, 'attention' => 0];
        foreach ($own as $i => $row) {
            $state = ListingState::effective((string) $row['status'], $row[$role === 'producer' ? 'available_until' : 'needed_until'], $today);
            $own[$i]['state'] = $state;
            $summary[match ($state) {
                ListingState::ACTIVE => 'active',
                ListingState::WITHDRAWN, ListingState::RESUBMITTED => 'attention',
                default => 'inactive',
            }]++;
        }

        return Response::html($this->app->view->render('portal/dashboard', [
            'title' => $role === 'producer' ? 'Moje nabídky' : 'Moje poptávky',
            'user' => $user,
            'profile' => $profile,
            'summary' => $summary,
            'own' => $own,
        ]));
    }
}
