<?php

declare(strict_types=1);

namespace Igne\Auth\IdentityConfirmation\Http\Responses;

use Igne\Auth\IdentityConfirmation\IdentityConfirmation;
use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records a confirmation on Fortify's confirm-password route in the current
 * context, before the response it decorates answers. Fortify itself only
 * writes the key that every context shares.
 */
final readonly class RecordIdentityConfirmation implements PasswordConfirmedResponse
{
    public function __construct(private Responsable $response) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->hasSession()) {
            Container::getInstance()->make(IdentityConfirmation::class)->record($request->session());
        }

        return $this->response->toResponse($request);
    }
}
