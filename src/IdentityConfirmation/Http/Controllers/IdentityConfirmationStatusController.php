<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation\Http\Controllers;

use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Answers like Fortify's confirmed-password-status route, but from the
 * per-context confirmation that the package's middleware reads.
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
