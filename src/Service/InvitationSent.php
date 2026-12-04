<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Výsledek vytvoření pozvánky. Odkaz obsahuje jednorázový token, proto se nikam
 * neukládá: správce ho uvidí jen jednou, kdyby e-mail nedošel.
 */
final class InvitationSent
{
    public function __construct(
        public readonly int $invitationId,
        public readonly string $email,
        public readonly string $link,
        public readonly bool $emailed,
    ) {
    }
}
