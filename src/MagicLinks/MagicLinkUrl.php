<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks;

use Igne\Auth\MagicLinks\Contracts\MagicLinkAuthenticatable;
use Illuminate\Contracts\Config\Repository;
use Laravel\Fortify\Fortify;
use SensitiveParameter;

/**
 * Builds the link a magic link mail offers next to the code, from
 * "authentication.magic_link.link_url". The frontend page it opens posts the
 * code to the login route; following the link never logs in by itself.
 */
final class MagicLinkUrl
{
    public function __construct(private readonly Repository $config) {}

    /**
     * Get the link for the user's code with the "{email}" and "{code}"
     * placeholders filled in, or null when no link URL is configured.
     */
    public function for(MagicLinkAuthenticatable $user, #[SensitiveParameter] string $code): ?string
    {
        $url = $this->config->get('authentication.magic_link.link_url');

        if (! is_string($url) || $url === '') {
            return null;
        }

        $email = data_get($user, Fortify::username());

        return strtr($url, [
            '{email}' => rawurlencode(is_scalar($email) ? (string) $email : ''),
            '{code}' => rawurlencode($code),
        ]);
    }
}
