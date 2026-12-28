<?php

declare(strict_types=1);

namespace Igne\Auth\MailLinks;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use LogicException;
use SensitiveParameter;

/**
 * Builds the link a mail of a feature offers, from the current context's
 * "mail_links.{feature}.url". The frontend page it opens
 * finishes the flow with a POST; following the link never changes anything
 * by itself.
 */
final class MailLinkUrl
{
    public function __construct(private readonly Contexts $contexts) {}

    /**
     * Get the link with the placeholders that the context's
     * "mail_links.{feature}.placeholders" lists filled in, or
     * null when the feature has no link URL.
     *
     * @param  array<string, string>  $values  the values the feature offers, by placeholder name
     * @param  string  $urlKey  the key of the URL, for a feature with more than one link
     *
     * @throws LogicException when the config lists a placeholder the feature doesn't offer
     */
    public function for(Feature $feature, #[SensitiveParameter] array $values, string $urlKey = 'url'): ?string
    {
        $context = $this->contexts->current();
        $url = $context->mailLink($feature, $urlKey);

        if (! is_string($url) || $url === '') {
            return null;
        }

        $placeholders = $context->mailLink($feature, 'placeholders', array_keys($values));
        $replacements = [];

        foreach (is_array($placeholders) ? $placeholders : [] as $placeholder) {
            if (! is_string($placeholder) || ! array_key_exists($placeholder, $values)) {
                throw new LogicException(sprintf(
                    'The [mail_links.%s.placeholders] setting of the [%s] context lists [%s], but the feature only offers [%s].',
                    $feature->value,
                    $context->name,
                    is_scalar($placeholder) ? (string) $placeholder : get_debug_type($placeholder),
                    implode(', ', array_keys($values)),
                ));
            }

            $replacements['{'.$placeholder.'}'] = rawurlencode($values[$placeholder]);
        }

        return strtr($url, $replacements);
    }
}
