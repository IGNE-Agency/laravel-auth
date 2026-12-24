# Account deletion

- [Introduction](#introduction)
- [Configuration](#configuration)
- [Usage](#usage)

## Introduction

Users delete their own account behind an [identity confirmation](identity-confirmation.md). The package [logs them out everywhere](sessions-and-devices.md#logging-out-everywhere) and calls the app's own deletion in one transaction: when the deletion throws, nothing changes. What deleting means (delete the row, anonymise it, keep invoices) is the app's to decide.

## Configuration

Turn it on with `features.account_deletion` in a [context](../contexts.md). The package refuses to boot when a context turns it on without a `DeletesAccounts` binding.

## Usage

```php
namespace App\Actions;

use App\Models\User;
use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

final class DeleteAccount implements DeletesAccounts
{
    public function delete(Authenticatable $user): void
    {
        if (! $user instanceof User) {
            throw new InvalidArgumentException('Only users delete their account.');
        }

        $user->orders()->update(['customer_name' => null]);
        $user->delete();
    }
}
```

```php
// AppServiceProvider::register()
$this->app->bind(DeletesAccounts::class, DeleteAccount::class);
```

The frontend asks "Are you sure?" and sends:

```http
DELETE /api/user
```

It answers 204. The audit log keeps the entry after the user is gone.
