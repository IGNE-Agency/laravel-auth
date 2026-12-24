<?php

declare(strict_types=1);

namespace Igne\Auth\Http\Exceptions;

use Igne\Auth\Http\ErrorCode;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

abstract class AuthenticationException extends RuntimeException implements Responsable, ShouldntReport
{
    abstract public function errorCode(): ErrorCode;

    public function status(): int
    {
        return Response::HTTP_FORBIDDEN;
    }

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $this->toJsonResponse();
    }

    public function toJsonResponse(): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->getMessage(),
            'code' => $this->errorCode()->value,
        ], $this->status());
    }
}
