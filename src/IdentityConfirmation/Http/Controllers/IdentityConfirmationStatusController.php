<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation\Http\Controllers;

use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tells whether the user confirmed their identity recently in the current
 * context: within "seconds" when given, else "auth.password_timeout". It
 * answers as Fortify's confirmed-password-status route, from the key the
 * package's "authentication.confirmed" middleware reads.
 */
final readonly class IdentityConfirmationStatusController
{
    public function __construct(private IdentityConfirmation $identityConfirmation) {}

    public function __invoke(Request $request): JsonResponse
    {
        $seconds = $request->integer('seconds');

        return new JsonResponse([
            'confirmed' => $request->hasSession() && $this->identityConfirmation->isRecent($request->session(), $seconds > 0 ? $seconds : null),
        ]);
    }
}
