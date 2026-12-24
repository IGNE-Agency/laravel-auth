<?php

declare(strict_types=1);

namespace Igne\Auth\Nova;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a Nova request to another Nova page with a full page load, so Nova
 * renders its layout, menu and features again.
 */
final class NovaRedirect
{
    public static function to(Request $request, string $url): Response
    {
        if (self::isClientCall($request)) {
            return new JsonResponse(['redirect' => $url], Response::HTTP_UNAUTHORIZED);
        }

        return Inertia::location($url);
    }

    public static function isClientCall(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }
}
