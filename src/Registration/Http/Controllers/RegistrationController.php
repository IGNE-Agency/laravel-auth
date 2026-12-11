<?php

declare(strict_types=1);

namespace Igne\Auth\Registration\Http\Controllers;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailVerification\Contracts\VerifiesEmail;
use Igne\Auth\Feature;
use Igne\Auth\Registration\Http\Requests\RegisterRequest;
use Igne\Auth\Registration\Http\Responses\RegistrationRequestedResponse;
use Igne\Auth\Registration\Notifications\AccountExistsNotification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use LogicException;

/**
 * Signs a user up with the app's CreatesNewUsers action. The answer is the
 * same 202 for every valid request, and the work takes a fixed minimum time,
 * so neither reveals whether the address already has an account.
 *
 * An address that has an account never reaches CreatesNewUsers; it gets a
 * mail that says so. A sign-up that loses a race on the unique email column
 * answers the same. A new user gets no session: they get a verification
 * link, which logs them in.
 */
final class RegistrationController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly CreatesNewUsers $createsNewUsers,
        private readonly Contexts $contexts,
        private readonly Dispatcher $events,
        private readonly Repository $config,
        private readonly Timebox $timebox,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $this->timebox->call(function () use ($request): void {
            $existingUser = $this->users->findByUsername($request->username());

            if ($existingUser !== null) {
                $this->sendAccountExistsNotification($existingUser);

                return;
            }

            try {
                $user = $this->createsNewUsers->create($request->all());
            } catch (UniqueConstraintViolationException) {
                return;
            }

            $this->events->dispatch(new Registered($user));
            $this->sendEmailVerificationUnlessSent($user);
        }, $this->config->integer('auth.timebox_duration', 200000));

        return (new RegistrationRequestedResponse)->toResponse($request);
    }

    /**
     * Laravel's own Registered listener sends the verification link in most
     * apps. Send it here when no listener did, so a new user never waits for
     * a link that doesn't come, and never gets two.
     */
    private function sendEmailVerificationUnlessSent(Authenticatable $user): void
    {
        if (! $this->contexts->current()->hasFeature(Feature::EmailVerification) || ! $user instanceof VerifiesEmail || $user->hasVerifiedEmail()) {
            return;
        }

        $linkSent = $user->emailTokens()
            ->where('purpose', EmailTokenPurpose::EmailVerification)
            ->whereNull('consumed_at')
            ->exists();

        if (! $linkSent) {
            $user->sendEmailVerificationNotification();
        }
    }

    /**
     * Send the notification in the current context's
     * "registration.account_exists_notification" option (null sends none).
     *
     * @throws LogicException
     */
    private function sendAccountExistsNotification(Authenticatable $user): void
    {
        $class = $this->contexts->current()->option(Feature::Registration, 'account_exists_notification', AccountExistsNotification::class);

        if ($class === null || ! method_exists($user, 'notify')) {
            return;
        }

        $notification = is_string($class) && class_exists($class) ? new $class : null;

        if (! $notification instanceof Notification) {
            throw new LogicException('The account exists notification ['.(is_string($class) ? $class : get_debug_type($class)).'] must be a notification.');
        }

        $user->notify($notification);
    }
}
