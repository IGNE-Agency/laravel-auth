<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\TwoFactor\Contracts\RespondsToMissingTwoFactor;
use Igne\Auth\TwoFactor\Responders\JsonResponder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * The routes the two-factor enforcement skips, and the responders that answer
 * a request whose user must set up or pass two-factor authentication.
 *
 * Setup exemptions skip only the setup check, so users without two-factor
 * authentication can reach the screens that set it up. The context's options
 * are read on every check, so a changed config applies at once.
 */
final class TwoFactorEnforcement
{
    /**
     * @var list<string>
     */
    private array $except = [];

    /**
     * @var list<string>
     */
    private array $exceptSetup = [];

    /**
     * @var list<RespondsToMissingTwoFactor>
     */
    private array $responders = [];

    public function __construct(private readonly Contexts $contexts) {}

    public function except(string ...$patterns): void
    {
        $this->except = array_values(array_unique([...$this->except, ...$patterns]));
    }

    public function exceptSetup(string ...$patterns): void
    {
        $this->exceptSetup = array_values(array_unique([...$this->exceptSetup, ...$patterns]));
    }

    /**
     * A responder goes before the responders registered earlier.
     */
    public function respondUsing(RespondsToMissingTwoFactor $responder): void
    {
        array_unshift($this->responders, $responder);
    }

    public function isExempt(Request $request): bool
    {
        return $this->matches($request->route()?->getName(), $request->decodedPath(), $this->patterns('except'));
    }

    public function isExemptFromSetup(Request $request): bool
    {
        return $this->isExempt($request)
            || $this->matches($request->route()?->getName(), $request->decodedPath(), $this->patterns('except_setup'));
    }

    public function isRouteExempt(Route $route): bool
    {
        return $this->matches($route->getName(), $route->uri(), $this->patterns('except'));
    }

    public function isRouteExemptFromSetup(Route $route): bool
    {
        return $this->isRouteExempt($route)
            || $this->matches($route->getName(), $route->uri(), $this->patterns('except_setup'));
    }

    public function responderFor(Request $request): RespondsToMissingTwoFactor
    {
        foreach ($this->responders as $responder) {
            if ($responder->handles($request)) {
                return $responder;
            }
        }

        return new JsonResponder;
    }

    /**
     * @param  'except'|'except_setup'  $list
     * @return list<string>
     */
    private function patterns(string $list): array
    {
        $configured = $this->contexts->current()->option(Feature::TwoFactor, $list, []);

        return [
            ...($list === 'except' ? $this->except : $this->exceptSetup),
            ...array_values(array_filter(\is_array($configured) ? $configured : [], is_string(...))),
        ];
    }

    /**
     * @param  list<string>  $patterns
     */
    private function matches(?string $routeName, string $path, array $patterns): bool
    {
        $path = trim($path, '/');

        foreach ($patterns as $pattern) {
            if (($routeName !== null && Str::is($pattern, $routeName)) || Str::is(trim($pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }
}
