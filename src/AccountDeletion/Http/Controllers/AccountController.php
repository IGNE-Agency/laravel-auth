<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Http\Controllers;

use Igne\Auth\AccountDeletion\Actions\DeleteAccount;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;

final class AccountController
{
    /**
     * @throws LogicException without an authenticated user
     */
    public function destroy(Request $request, DeleteAccount $deleteAccount): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            throw new LogicException('Deleting an account needs an authenticated user.');
        }

        $deleteAccount->execute($user);

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
