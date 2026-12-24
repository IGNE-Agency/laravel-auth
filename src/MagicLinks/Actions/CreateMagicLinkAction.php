<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\EmailTokens\Actions\IssueEmailToken;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\IssuedEmailToken;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\Generators\MagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\Generators\NumericMagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\MagicLinkDevice;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Fortify;
use LogicException;
use SensitiveParameter;

/**
 * Creates an emailed magic link or confirmation code for a user and sends it.
 * A magic link mail holds a code to type and a link with a token; a
 * confirmation mail holds a code only. Swap it in the context's
 * "magic_link.actions.create_magic_link" option.
 */
class CreateMagicLinkAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly Container $container,
        private readonly NotificationDispatcher $notifications,
        private readonly MailLinkUrl $urls,
        private readonly Contexts $contexts,
        private readonly IssueEmailToken $issueEmailToken,
    ) {}

    /**
     * Create a token for the purpose (EmailTokenPurpose::MagicLink or
     * EmailTokenPurpose::Confirmation) and send it to the user. When only one
     * active token per user is allowed, the user's unused tokens for the same
     * purpose stop working. A magic link is bound to the device of the
     * request, when the context binds them (see MagicLinkDevice).
     *
     * @throws LogicException for another purpose
     */
    public function execute(MagicLinkAuthenticatable $user, EmailTokenPurpose $purpose, ?Request $request = null): IssuedEmailToken
    {
        if ($purpose !== EmailTokenPurpose::MagicLink && $purpose !== EmailTokenPurpose::Confirmation) {
            throw new LogicException("A magic link can't be created for the [{$purpose->value}] purpose.");
        }

        $context = $this->contexts->current();
        $isMagicLink = $purpose === EmailTokenPurpose::MagicLink;
        $device = $this->container->make(MagicLinkDevice::class);
        $deviceSecret = $isMagicLink && $request !== null && $device->isEnabled() ? $device->secretFor($request) : null;

        $issued = $this->issueEmailToken->execute(
            $user,
            $purpose,
            Date::now()->addMinutes($this->config->integer('authentication.expiration.magic_link.minutes', 10)),
            $this->generator()->generate($context->integerOption(Feature::MagicLink, 'code.length', 6)),
            $isMagicLink,
            request: $request,
            replaceActive: $context->booleanOption(Feature::MagicLink, 'only_one_active_per_user', true),
            deviceSecret: $deviceSecret,
        );

        $url = $this->url($purpose, $issued, $user);

        $this->notifications->send($user, $this->notification((string) $issued->code, $issued->emailToken->expires_at, $url, $purpose, $deviceSecret !== null));

        return $issued;
    }

    /**
     * Get the link the mail offers for the purpose, from the mail link of its
     * feature, or null when the purpose's mail holds a code only.
     *
     * @throws LogicException for a purpose this action doesn't send
     */
    private function url(EmailTokenPurpose $purpose, IssuedEmailToken $issued, MagicLinkAuthenticatable $user): ?string
    {
        if ($issued->token === null) {
            return null;
        }

        $email = data_get($user, Fortify::username());

        return match ($purpose) {
            EmailTokenPurpose::MagicLink => $this->urls->for(Feature::MagicLink, [
                'token' => $issued->token,
                'email' => is_scalar($email) ? (string) $email : '',
            ]),
            EmailTokenPurpose::Confirmation => null,
            EmailTokenPurpose::EmailVerification,
            EmailTokenPurpose::EmailChange,
            EmailTokenPurpose::EmailChangeRevert => throw new LogicException("A magic link can't be created for the [{$purpose->value}] purpose."),
        };
    }

    private function generator(): MagicLinkCodeGenerator
    {
        $generatorClass = $this->contexts->current()->stringOption(Feature::MagicLink, 'code.generator', NumericMagicLinkCodeGenerator::class);
        $generator = $this->container->make($generatorClass);

        if (! $generator instanceof MagicLinkCodeGenerator) {
            throw new LogicException("The magic link generator [{$generatorClass}] must implement [".MagicLinkCodeGenerator::class.'].');
        }

        return $generator;
    }

    /**
     * Build the notification in the current context's "magic_link.notification" option.
     * It takes the same constructor arguments as the default MagicLinkNotification.
     *
     * @throws LogicException
     */
    private function notification(#[SensitiveParameter] string $code, CarbonInterface $expiresAt, ?string $url, EmailTokenPurpose $purpose, bool $boundToDevice): Notification
    {
        $class = $this->contexts->current()->stringOption(Feature::MagicLink, 'notification', MagicLinkNotification::class);
        $notification = class_exists($class) ? new $class($code, $expiresAt, $url, $purpose, $boundToDevice) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The magic link notification [{$class}] must be a notification.");
        }

        return $notification;
    }
}
