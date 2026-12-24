<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Http\Controllers;

use Igne\Auth\Authentication\AuthenticationMethod;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\Feature;
use Igne\Auth\IdentityConfirmation\ConfirmIdentity;
use Igne\Auth\MagicLinks\Actions\CreateMagicLinkAction;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\Events\MagicLinkRequested;
use Igne\Auth\MagicLinks\Exceptions\MagicLinkUnavailableException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Emails a confirmation code to the authenticated user, when an emailed code
 * is how they confirm their identity. They send it as the "password" to the
 * confirm-password route.
 */
final class ConfirmationCodeController
{
    public function __construct(
        private readonly ConfirmIdentity $confirmIdentity,
        private readonly Contexts $contexts,
        private readonly Container $container,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @throws MagicLinkUnavailableException
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof MagicLinkAuthenticatable || $this->confirmIdentity->methodFor($user) !== AuthenticationMethod::MagicLink) {
            throw new MagicLinkUnavailableException;
        }

        $actionClass = $this->contexts->current()->stringOption(Feature::MagicLink, 'actions.create_magic_link', CreateMagicLinkAction::class);
        $action = $this->container->make($actionClass);

        if (! $action instanceof CreateMagicLinkAction) {
            throw new LogicException("The create magic link action [{$actionClass}] must extend [".CreateMagicLinkAction::class.'].');
        }

        $action->execute($user, EmailTokenPurpose::Confirmation, $request);

        $this->events->dispatch(new MagicLinkRequested($user, EmailTokenPurpose::Confirmation));

        return new JsonResponse(
            ['message' => __('authentication::messages.confirmation_code_sent')],
            Response::HTTP_ACCEPTED,
        );
    }
}
