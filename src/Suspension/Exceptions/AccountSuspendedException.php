<?php

declare(strict_types=1);

namespace Igne\Auth\Suspension\Exceptions;

use Carbon\CarbonInterface;
use Igne\Auth\Authentication\LocalizedDate;
use Igne\Auth\Http\ErrorCode;
use Igne\Auth\Http\Exceptions\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * The credentials were right, but the account is suspended. The answer says
 * until when, never why: the reason is for admins only.
 */
final class AccountSuspendedException extends AuthenticationException
{
    public function __construct(public readonly ?CarbonInterface $endsAt)
    {
        parent::__construct($endsAt === null
            ? __('authentication::errors.account_suspended')
            : __('authentication::errors.account_suspended_until', ['date' => LocalizedDate::format($endsAt)]));
    }

    public function errorCode(): ErrorCode
    {
        return ErrorCode::AccountSuspended;
    }

    /**
     * A form login gets the message as an error on the username field.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->expectsJson()) {
            return $this->toJsonResponse();
        }

        return back()
            ->withErrors([Fortify::username() => $this->getMessage()])
            ->withInput($request->only(Fortify::username()));
    }

    public function toJsonResponse(): JsonResponse
    {
        $response = parent::toJsonResponse();
        $response->setData([...(array) $response->getData(true), 'ends_at' => $this->endsAt?->toIso8601String()]);

        return $response;
    }
}
