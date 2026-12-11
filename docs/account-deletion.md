# Account deletion

A feature of a context, off by default. What deleting an account means is the app's to decide (delete the row, anonymise it, keep invoices), so the app binds its own action:

```php
// config/authentication.php
'contexts' => [
    'default' => [
        'features' => [
            // ...
            'account_deletion' => true,
        ],
    ],
],
```

```php
namespace App\Actions;

use App\Models\User;
use Igne\Auth\AccountDeletion\Contracts\DeletesAccounts;
use Illuminate\Contracts\Auth\Authenticatable;

final class DeleteAccount implements DeletesAccounts
{
    public function delete(Authenticatable $user): void
    {
        if (! $user instanceof User) {
            throw new \LogicException('Only users delete their account.');
        }

        $user->orders()->update(['customer_name' => null]);
        $user->delete();
    }
}

// AppServiceProvider::register()
$this->app->bind(DeletesAccounts::class, DeleteAccount::class);
```

The package refuses to boot when a context turns the feature on without the binding.

## The route

`DELETE user` needs a recent [identity confirmation](frontend.md#confirm-identity) (423 without one). In one transaction it logs the user out everywhere (every cookie session with the `database` session driver, access token and trusted device, reason `account_deleted`) and calls `DeletesAccounts::delete()`; when that throws, nothing changes. It then ends the cookie session the request comes from, fires `AccountDeleted` and answers 204.

The audit log records `account.deleted` with the user's type and id, so the entry outlives the user.
