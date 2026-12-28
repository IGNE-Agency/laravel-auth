<?php

declare(strict_types=1);

namespace Igne\Auth\Passwords\Http\Middleware;

use Closure;
use Igne\Auth\Passwords\Contracts\PasswordAuthenticatable;
use Igne\Auth\Passwords\Http\Requests\SendPasswordResetLinkRequest;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every valid forgot-password request Fortify's success response, so the
 * response never reveals whether an account exists. Only users that can log in
 * with a password get a reset link, so a reset can't turn a passwordless user
 * into a password user. The work takes a fixed minimum time, so the response
 * time doesn't reveal it either.
 */
final class ConcealPasswordResetOutcome
{
    public function __construct(
        private readonly PasswordBrokerFactory $brokers,
        private readonly Timebox $timebox,
        private readonly Repository $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $this->email($request);

        if ($email === null) {
            return $next($request);
        }

        // Twice, because the password broker already takes the duration once
        // for an account that gets a link.
        return $this->timebox->call(
            fn (): Response => $this->sendResetLink($request, $next, $email),
            2 * $this->config->integer('auth.timebox_duration', 200000),
        );
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    private function sendResetLink(Request $request, Closure $next, string $email): Response
    {
        if (! $this->canResetPassword($email)) {
            return $this->concealedResponse($request);
        }

        $response = $next($request);

        // With valid input, Fortify only fails for an unknown or throttled user.
        return $response->getStatusCode() === Response::HTTP_UNPROCESSABLE_ENTITY
            ? $this->concealedResponse($request)
            : $response;
    }

    /**
     * Null when Fortify should report the validation error, by the rules of
     * SendPasswordResetLinkRequest.
     */
    private function email(Request $request): ?string
    {
        $email = $request->input(Fortify::email());

        if (! \is_string($email) || Validator::make($request->only(Fortify::email()), (new SendPasswordResetLinkRequest)->rules())->fails()) {
            return null;
        }

        return (bool) $this->config->get('fortify.lowercase_usernames') ? Str::lower($email) : $email;
    }

    private function canResetPassword(string $email): bool
    {
        $brokerName = $this->config->get('fortify.passwords');
        $broker = $this->brokers->broker(\is_string($brokerName) ? $brokerName : null);

        if (! $broker instanceof PasswordBroker) {
            return true;
        }

        $user = $broker->getUser([Fortify::email() => $email]);

        return $user instanceof PasswordAuthenticatable && $user->canAuthenticateWithPassword();
    }

    private function concealedResponse(Request $request): Response
    {
        /** @var SuccessfulPasswordResetLinkRequestResponse $response */
        $response = app(SuccessfulPasswordResetLinkRequestResponse::class, ['status' => Password::RESET_LINK_SENT]);

        return $response->toResponse($request);
    }
}
