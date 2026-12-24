<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Actions;

use Igne\Auth\Sessions\Actions\LogOutEverywhere as LogOutEverywhereAction;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Actions\DestructiveAction;
use Laravel\Nova\Fields\ActionFields;

/**
 * Logs the selected users out everywhere: every web session, access token
 * and trusted device. The "logOutEverywhere" gate decides who may see and
 * run it, per target user.
 */
final class LogOutEverywhere extends DestructiveAction
{
    use AuthorizesSelectedUsers;

    public function __construct()
    {
        $this->confirmText(__('authentication-nova::actions.log_out_everywhere.confirm'));
        $this->confirmButtonText(__('authentication-nova::actions.log_out_everywhere.button'));
        $this->authorizeSelectedUsers();
    }

    public function name(): string
    {
        return __('authentication-nova::actions.log_out_everywhere.name');
    }

    public function uriKey(): string
    {
        return 'log-out-everywhere';
    }

    /**
     * @param  Collection<int, mixed>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $logOutEverywhere = app(LogOutEverywhereAction::class);

        $models->each(static function (mixed $user) use ($logOutEverywhere): void {
            if ($user instanceof Authenticatable) {
                $logOutEverywhere->execute($user, 'admin_logout');
            }
        });

        return Action::message(__('authentication-nova::actions.log_out_everywhere.done'));
    }

    protected static function gate(): string
    {
        return 'logOutEverywhere';
    }

    protected static function targetContract(): string
    {
        return Authenticatable::class;
    }
}
