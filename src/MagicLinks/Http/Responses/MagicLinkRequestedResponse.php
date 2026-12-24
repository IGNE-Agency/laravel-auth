<?php

declare(strict_types=1);

namespace Igne\Auth\MagicLinks\Http\Responses;

use Igne\Auth\MagicLinks\MagicLinkDevice;
use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one answer to a magic link request: whether or not the account exists,
 * can log in with a code or asked too often, so the response reveals none of
 * it. Each one gives the device its magic link secret (see MagicLinkDevice).
 */
final class MagicLinkRequestedResponse implements Responsable
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse
    {
        $response = new JsonResponse(
            ['message' => __('authentication::messages.magic_link_sent')],
            Response::HTTP_ACCEPTED,
        );

        Container::getInstance()->make(MagicLinkDevice::class)->attachTo($request, $response);

        return $response;
    }
}
