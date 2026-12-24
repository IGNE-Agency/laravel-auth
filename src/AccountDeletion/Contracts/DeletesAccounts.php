<?php

declare(strict_types=1);

namespace Igne\Auth\AccountDeletion\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The app's own deletion of an account: what to delete, anonymise or keep is
 * the app's to decide.
 */
interface DeletesAccounts
{
    /**
     * The package already logged the user out everywhere; this runs in the
     * same transaction.
     */
    public function delete(Authenticatable $user): void;
}
