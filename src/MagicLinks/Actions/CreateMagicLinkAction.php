<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Igne\Auth\MagicLinks\Generators\MagicLinkCodeGenerator;
use Igne\Auth\MagicLinks\MagicLinkPurpose;
use Igne\Auth\MagicLinks\MagicLinkUrl;
use Igne\Auth\MagicLinks\Models\MagicLink;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;

/**
 * Creates an emailed code for a user and sends it. Only an HMAC of the code is
 * stored. Swap it in "authentication.magic_link.actions.create_magic_link".
 */
class CreateMagicLinkAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly Container $container,
        private readonly NotificationDispatcher $notifications,
        private readonly MagicLinkUrl $urls,
    ) {}

    /**
     * Create a code for the purpose and send it to the user. When only one
     * active code per user is allowed, the user's unused codes for the same
     * purpose stop working.
     */
    public function execute(MagicLinkAuthenticatable $user, MagicLinkPurpose $purpose, ?Request $request = null): MagicLink
    {
        $code = $this->generator()->generate($this->config->integer('authentication.magic_link.code_length', 6));
        $expiresAt = Date::now()->addMinutes($this->config->integer('authentication.magic_link.default_expires_in_minutes', 10));

        if ($this->config->get('authentication.magic_link.only_one_active_magic_link_per_user', true)) {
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

        $url = $purpose === MagicLinkPurpose::Login ? $this->urls->for($user, $code) : null;

        $this->notifications->send($user, $this->notification($code, $expiresAt, $url, $purpose));

        return $magicLink;
    }

    private function generator(): MagicLinkCodeGenerator
    {
        $generatorClass = $this->config->string('authentication.magic_link.code_generator');
        $generator = $this->container->make($generatorClass);

        if (! $generator instanceof MagicLinkCodeGenerator) {
            throw new LogicException("The magic link generator [{$generatorClass}] must implement [".MagicLinkCodeGenerator::class.'].');
        }

        return $generator;
    }

    /**
     * Build the notification configured in "authentication.magic_link.notification".
     * It takes the same constructor arguments as the default MagicLinkNotification.
     *
     * @throws LogicException
     */
    private function notification(#[SensitiveParameter] string $code, CarbonInterface $expiresAt, ?string $url, MagicLinkPurpose $purpose): Notification
    {
        $class = $this->config->string('authentication.magic_link.notification');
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
