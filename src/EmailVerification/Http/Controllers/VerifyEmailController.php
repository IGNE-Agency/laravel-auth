<?php

declare(strict_types=1);

namespace Igne\Auth\EmailVerification\Http\Controllers;

use Igne\Auth\Authentication\AuthenticateCredentials;
use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\EmailTokens\Actions\ConsumeEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Actions\MarkEmailVerified;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\EmailVerification\Http\Requests\VerifyEmailRequest;
use Igne\Auth\Suspension\EnsureNotSuspended;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use LogicException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies an email address with the token from the verification mail, and
 * logs the user in through Fortify's login steps: a user with two-factor
 * authentication gets the challenge, the others the login response.
 */
final class VerifyEmailController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly ConsumeEmailToken $consumeEmailToken,
        private readonly MarkEmailVerified $markEmailVerified,
        private readonly Container $container,
        private readonly Repository $config,
        private readonly Timebox $timebox,
        private readonly EnsureNotSuspended $ensureNotSuspended,
    ) {}

    /**
     * @throws ValidationException when the link is used, expired or unknown
     */
    public function __invoke(VerifyEmailRequest $request): Response
    {
        $user = $this->timebox->call(function (Timebox $timebox) use ($request): ?VerifiesEmail {
            $user = $this->consume($request->token());

            if ($user !== null) {
                $timebox->returnEarly();
            }

            return $user;
        }, $this->config->integer('auth.timebox_duration', 200000));

        if ($user === null) {
            throw ValidationException::withMessages(['token' => __('authentication::messages.verification_link_invalid')]);
        }

        $this->markEmailVerified->execute($user);
        ($this->ensureNotSuspended)($user);

        // Fortify's steps ask the package's credential check for the user,
        // which answers with this one. The form request is a copy of the
        // current request, where the login listeners and the audit log read
        // the method, so that gets it too.
        $request->attributes->set(AuthenticateCredentials::USER_ATTRIBUTE, $user);
        $request->attributes->set(AuthenticateCredentials::METHODS_ATTRIBUTE, [AuthenticationMethod::VerificationLink]);
        $this->container->make(Request::class)->attributes->set(AuthenticateCredentials::METHODS_ATTRIBUTE, [AuthenticationMethod::VerificationLink]);

        $response = (new Pipeline($this->container))
            ->send($request)
            ->through([RedirectsIfTwoFactorAuthenticatable::class, AttemptToAuthenticate::class, PrepareAuthenticatedSession::class])
            ->then(fn (): mixed => $this->container->make(LoginResponse::class));

        return match (true) {
            $response instanceof Response => $response,
            $response instanceof Responsable => $response->toResponse($request),
            default => throw new LogicException('The login steps must answer with a response.'),
        };
    }

    /**
     * Use up the token, and get its user: one of the context's model that
     * verifies email addresses.
     */
    private function consume(#[SensitiveParameter] string $token): ?VerifiesEmail
    {
        $user = $this->consumeEmailToken->consumeTokenOf($this->users->resolve(), EmailTokenPurpose::EmailVerification, $token)?->user;

        return $user instanceof VerifiesEmail ? $user : null;
    }
}
