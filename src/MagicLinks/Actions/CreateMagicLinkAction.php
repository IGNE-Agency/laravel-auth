<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\Generators\MagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\Generators\NumericMagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Igne\Auth\MagicLinks\Notifications\MagicLinkNotification;
use Igne\Auth\MailLinks\MailLinkUrl;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use LogicException;
use SensitiveParameter;

/**
 * Creates an emailed code for a user and sends it. Only an HMAC of the code is
 * stored. Swap it in the context's "magic_link.actions.create_magic_link" option.
 */
class CreateMagicLinkAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly Container $container,
        private readonly NotificationDispatcher $notifications,
        private readonly MailLinkUrl $urls,
        private readonly Contexts $contexts,
    ) {}

    /**
     * Create a code for the purpose and send it to the user. When only one
     * active code per user is allowed, the user's unused codes for the same
     * purpose stop working.
     */
    public function execute(MagicLinkAuthenticatable $user, MagicLinkPurpose $purpose, ?Request $request = null): MagicLink
    {
        $code = $this->generator()->generate($this->contexts->current()->integerOption(Feature::MagicLink, 'code.length', 6));
        $expiresAt = Date::now()->addMinutes($this->config->integer('authentication.expiration.magic_link.minutes', 10));

        if ($this->contexts->current()->booleanOption(Feature::MagicLink, 'only_one_active_per_user', true)) {
            $user->magicLinks()->where('purpose', $purpose)->whereNull('consumed_at')->delete();
        }

        $relation = $user->magicLinks();

        $magicLink = $relation->create([
            'purpose' => $purpose,
            'code_hash' => $relation->getRelated()::hashFor($code),
            'expires_at' => $expiresAt,
            'ip_address' => $request?->ip(),
            'user_agent' => $this->userAgent($request),
        ]);

        $email = data_get($user, Fortify::username());
        $url = $purpose === MagicLinkPurpose::Login
            ? $this->urls->for(Feature::MagicLink, ['email' => is_scalar($email) ? (string) $email : '', 'code' => $code])
            : null;

        $this->notifications->send($user, $this->notification($code, $expiresAt, $url, $purpose));

        return $magicLink;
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
    private function notification(#[SensitiveParameter] string $code, CarbonInterface $expiresAt, ?string $url, MagicLinkPurpose $purpose): Notification
    {
        $class = $this->contexts->current()->stringOption(Feature::MagicLink, 'notification', MagicLinkNotification::class);
        $notification = class_exists($class) ? new $class($code, $expiresAt, $url, $purpose) : null;

        if (! $notification instanceof Notification) {
            throw new LogicException("The magic link notification [{$class}] must be a notification.");
        }

        return $notification;
    }

    private function userAgent(?Request $request): ?string
    {
        $userAgent = (string) $request?->userAgent();

        return $userAgent === '' ? null : Str::limit($userAgent, 255, '');
    }
}
