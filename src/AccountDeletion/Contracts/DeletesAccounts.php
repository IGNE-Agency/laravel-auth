<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The app's own deletion of an account: what to delete, anonymise or keep is
 * the app's to decide. Bind it in a service provider when a context turns on
 * the "account_deletion" feature; the package refuses to boot without it.
 */
interface DeletesAccounts
{
    /**
     * Delete the account. The package already logged the user out
     * everywhere; this runs in the same transaction.
     */
    public function delete(Authenticatable $user): void;
}
