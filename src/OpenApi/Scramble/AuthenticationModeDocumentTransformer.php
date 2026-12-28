<?php

declare(strict_types=1);

namespace Igne\Auth\OpenApi\Scramble;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\MediaType;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Igne\Auth\Http\Channel;
use Igne\Auth\OpenApi\Schemas\AuthenticationMode;

/**
 * Turns the document into the document of one authentication mode, leaving
 * out the parts marked with the other mode ({@see AuthenticationMode}).
 */
final readonly class AuthenticationModeDocumentTransformer implements DocumentTransformer
{
    public function __construct(private Channel $mode) {}

    /**
     * Scramble only accepts a configured transformer instance as a callable.
     */
    public function __invoke(OpenApi $document, OpenApiContext $context): void
    {
        $this->handle($document, $context);
    }

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $components = $document->components;
        $removedSchemes = array_keys(array_filter($components->securitySchemes, $this->isOtherMode(...)));
        $components->securitySchemes = array_diff_key($components->securitySchemes, array_flip($removedSchemes));

        collect($components->schemas)->whereInstanceOf(Schema::class)->each(fn (Schema $schema) => $this->removeFromSchema($schema));
        collect($components->responses)->whereInstanceOf(Response::class)->each(fn (Response $response) => $this->removeFromContent($response));
        collect($document->paths)->each(fn (Path $path) => $this->removeFromPath($path, $removedSchemes));
    }

    /**
     * @param  list<string>  $removedSchemes
     */
    private function removeFromPath(Path $path, array $removedSchemes): void
    {
        foreach ($path->operations as $operation) {
            $this->describe($operation);

            if ($operation->security !== null) {
                $operation->security = collect($operation->security)
                    ->reject(fn (SecurityRequirement $requirement): bool => collect(array_keys((array) $requirement->toArray()))->intersect($removedSchemes)->isNotEmpty())
                    ->values()
                    ->all();
            }

            $operation->parameters = collect($operation->parameters)
                ->reject(fn (Parameter|Reference $parameter): bool => $parameter instanceof Parameter && $this->isOtherMode($parameter))
                ->values()
                ->all();

            if ($operation->requestBodyObject instanceof RequestBodyObject) {
                $this->removeFromContent($operation->requestBodyObject);
            }

            $responses = collect($operation->responses ?? [])
                ->reject(fn (Response|Reference $response): bool => $response instanceof Response && $this->isOtherMode($response))
                ->values();

            $operation->responses = $responses->all();
            $responses->whereInstanceOf(Response::class)->each(fn (Response $response) => $this->removeFromContent($response));
        }
    }

    private function describe(Operation $operation): void
    {
        $descriptions = $operation->getAttribute(AuthenticationOperationTransformer::MODE_DESCRIPTIONS_ATTRIBUTE);

        if (\is_array($descriptions) && \is_string($descriptions[$this->mode->value] ?? null)) {
            $operation->description($descriptions[$this->mode->value]);
        }
    }

    private function removeFromContent(Response|RequestBodyObject $part): void
    {
        collect($part->content)
            ->map(fn (mixed $content): mixed => $content instanceof MediaType ? $content->schema : $content)
            ->whereInstanceOf(Schema::class)
            ->each(fn (Schema $schema) => $this->removeFromSchema($schema));
    }

    private function removeFromSchema(Schema $schema): void
    {
        $this->removeFromType($schema->type);
    }

    private function removeFromType(Type $type): void
    {
        if ($type instanceof ArrayType) {
            $this->removeFromType($type->items);

            return;
        }

        if (! $type instanceof ObjectType) {
            return;
        }

        foreach ($type->properties as $name => $property) {
            if ($property === null) {
                continue;
            }

            if ($this->isOtherMode($property)) {
                unset($type->properties[$name]);
                $type->required = array_values(array_diff($type->required, [$name]));

                continue;
            }

            $this->removeFromType($property);
        }
    }

    private function isOtherMode(Type|Parameter|Response|SecurityScheme $part): bool
    {
        $mode = AuthenticationMode::of($part);

        return $mode !== null && $mode !== $this->mode;
    }
}
