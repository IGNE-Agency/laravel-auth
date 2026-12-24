<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Http\Controllers;

use Igne\Auth\Authentication\UserProviderResolver;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\Events\MagicLinkRequested;
use Igne\Auth\MagicLinks\Http\Requests\RequestMagicLinkRequest;
use Igne\Auth\MagicLinks\Http\Responses\MagicLinkRequestedResponse;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Timebox;
use LogicException;

/**
 * Emails a magic link to a user that can log in with one. The answer is the
 * same for every valid request, and the work takes a fixed minimum time, so
 * neither reveals whether the account exists.
 */
final class MagicLinkController
{
    public function __construct(
        private readonly UserProviderResolver $users,
        private readonly Repository $config,
        private readonly Contexts $contexts,
        private readonly Container $container,
        private readonly Dispatcher $events,
        private readonly Timebox $timebox,
    ) {}

    public function store(RequestMagicLinkRequest $request): JsonResponse
    {
        $this->timebox->call(function () use ($request): void {
            $user = $this->users->findByUsername($request->username());

            if (! $user instanceof MagicLinkAuthenticatable || ! $user->canAuthenticateWithMagicLink()) {
                return;
            }

            $actionClass = $this->contexts->current()->stringOption(Feature::MagicLink, 'actions.create_magic_link', CreateMagicLinkAction::class);
            $action = $this->container->make($actionClass);

            if (! $action instanceof CreateMagicLinkAction) {
                throw new LogicException("The create magic link action [{$actionClass}] must extend [".CreateMagicLinkAction::class.'].');
            }

            $action->execute($user, EmailTokenPurpose::MagicLink, $request);

            $this->events->dispatch(new MagicLinkRequested($user, EmailTokenPurpose::MagicLink));
        }, $this->config->integer('auth.timebox_duration', 200000));

        return (new MagicLinkRequestedResponse)->toResponse($request);
    }
}
