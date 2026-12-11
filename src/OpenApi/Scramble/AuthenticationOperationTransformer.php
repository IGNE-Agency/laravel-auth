<?php

declare(strict_types=1);

namespace Igne\Auth\OpenApi\Scramble;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\RouteInfo;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Http\Channel;
use Igne\Auth\Http\ErrorCode;
use Igne\Auth\OpenApi\Schemas\AuthenticationOperations;
use Igne\Auth\OpenApi\Schemas\OperationSchema;
use Igne\Auth\OpenApi\Schemas\SharedSchemas;
use Igne\Auth\TwoFactor\TwoFactorEnforcement;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * Documents the package routes with explicit schemas, and marks every route
 * behind "auth:sanctum" as authenticated by a bearer token or by the session
 * cookie plus the XSRF header.
 */
final class AuthenticationOperationTransformer implements OperationTransformer
{
    /**
     * The operation attribute that lists the component schemas the inferred
     * documentation referenced before the explicit schemas replaced it.
     */
    public const string REPLACED_SCHEMAS_ATTRIBUTE = 'authentication.replaced_schemas';

    /**
     * The operation attribute that holds its description for one
     * authentication mode, by mode.
     */
    public const string MODE_DESCRIPTIONS_ATTRIBUTE = 'authentication.mode_descriptions';

    public function __construct(
        private readonly OpenApi $openApi,
        private readonly TwoFactorEnforcement $twoFactorEnforcement,
        private readonly Contexts $contexts,
    ) {}

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $middleware = collect($routeInfo->route->gatherMiddleware())->filter(fn (mixed $name): bool => is_string($name));

        if ($middleware->contains(static fn (string $name): bool => str_starts_with($name, 'auth:'))) {
            $operation->security = [
                new SecurityRequirement([SecuritySchemesDocumentTransformer::BEARER => []]),
                new SecurityRequirement([SecuritySchemesDocumentTransformer::SESSION => [], SecuritySchemesDocumentTransformer::XSRF => []]),
            ];
        }

        $routeName = $this->operationName($routeInfo->route);
        $schemas = new SharedSchemas($this->openApi->components);
        $definition = $routeName !== null ? (new AuthenticationOperations($schemas))->for($routeName) : null;

        if ($definition === null) {
            return;
        }

        $operation->setAttribute(self::REPLACED_SCHEMAS_ATTRIBUTE, $this->referencedSchemaNames($operation));

        $operation->summary($definition->summary);
        $operation->description(self::describe($definition->description, [
            'Session mode' => $definition->sessionDescription,
            'Token mode' => $definition->tokenDescription,
        ]));
        $operation->setAttribute(self::MODE_DESCRIPTIONS_ATTRIBUTE, [
            Channel::Session->value => self::describe($definition->description, [$definition->sessionDescription]),
            Channel::Token->value => self::describe($definition->description, [$definition->tokenDescription]),
        ]);
        $operation->setTags(['Authentication']);
        $definedPathParameters = array_map(
            fn (Parameter $parameter): string => $parameter->name,
            array_filter($definition->parameters, fn (Parameter $parameter): bool => $parameter->in === 'path'),
        );
        $operation->parameters = [
            ...array_values(array_filter(
                $operation->parameters,
                fn (Parameter|Reference $parameter): bool => $parameter instanceof Parameter && $parameter->in === 'path' && ! in_array($parameter->name, $definedPathParameters, true),
            )),
            ...$definition->parameters,
        ];
        $operation->requestBodyObject = $definition->requestBody === null
            ? null
            : RequestBodyObject::make()->required()->setContent('application/json', Schema::fromType($definition->requestBody));
        $operation->responses = [
            ...$definition->responses,
            ...$this->errorResponses($definition, $routeInfo->route, $middleware->all(), $schemas),
        ];
    }

    /**
     * Get the name the route's operation is documented under: its name in the
     * default context ("authentication.login" for "authentication.admin.login").
     */
    private function operationName(Route $route): ?string
    {
        $routeName = $route->getName();
        $context = $this->contexts->forRoute($route);

        if ($routeName === null || $context === null || ! $context->configuresFortify || ! str_starts_with($routeName, $context->routeNamePrefix())) {
            return $routeName;
        }

        return 'authentication.'.substr($routeName, strlen($context->routeNamePrefix()));
    }

    /**
     * Join the description that holds in both modes with the mode-specific
     * ones, each as a paragraph, labelled by its key when it is a string.
     *
     * @param  array<int|string, string>  $modeDescriptions
     */
    private static function describe(string $description, array $modeDescriptions): string
    {
        $paragraphs = [$description];

        foreach ($modeDescriptions as $label => $modeDescription) {
            $paragraphs[] = $modeDescription === '' || is_int($label) ? $modeDescription : "**{$label}:** {$modeDescription}";
        }

        return implode("\n\n", array_filter($paragraphs, fn (string $paragraph): bool => $paragraph !== ''));
    }

    /**
     * Get the names of the component schemas the operation's request body and
     * responses reference.
     *
     * @return list<string>
     */
    private function referencedSchemaNames(Operation $operation): array
    {
        $serialized = (string) json_encode([
            $operation->requestBodyObject?->serializeAs31(),
            array_map(fn (Response|Reference $response): mixed => $response->serializeAs31(), $operation->responses ?? []),
        ], JSON_UNESCAPED_SLASHES);

        preg_match_all('~"#/components/schemas/([^"]+)"~', $serialized, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Get the error responses that follow from the route's middleware and
     * request body.
     *
     * @param  array<int|string, string>  $middleware
     * @return list<Response|Reference>
     */
    private function errorResponses(OperationSchema $definition, Route $route, array $middleware, SharedSchemas $schemas): array
    {
        $has = fn (string $pattern): bool => collect($middleware)->contains(fn (string $name): bool => Str::is($pattern, $name));
        $forbiddenCodes = [...$definition->errorCodes, ...($has('auth:*') ? $this->twoFactorErrorCodes($route) : [])];

        return array_values(array_filter([
            $has('auth:*') ? $schemas->unauthenticated() : null,
            $forbiddenCodes === [] ? null : $schemas->forbidden($forbiddenCodes),
            $definition->validatesInput ? $schemas->validationError() : null,
            $has('authentication.confirmed*') ? $schemas->identityConfirmationRequired() : null,
            ($definition->throttled ?? $has('throttle:*')) ? $schemas->tooManyRequests() : null,
        ]));
    }

    /**
     * Get the codes the two-factor enforcement can answer an authenticated
     * route with.
     *
     * @return list<ErrorCode>
     */
    private function twoFactorErrorCodes(Route $route): array
    {
        if ($this->twoFactorEnforcement->isRouteExempt($route)) {
            return [];
        }

        return $this->twoFactorEnforcement->isRouteExemptFromSetup($route)
            ? [ErrorCode::TwoFactorRequired]
            : [ErrorCode::TwoFactorSetupRequired, ErrorCode::TwoFactorRequired];
    }
}
