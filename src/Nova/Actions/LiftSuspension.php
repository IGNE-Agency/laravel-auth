<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Actions;

use Igne\Auth\Suspension\Actions\LiftSuspension as LiftSuspensionAction;
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;

/**
 * Lifts the suspension of the selected accounts. The "suspendAccount" gate
 * decides who may see and run it, per target user.
 */
final class LiftSuspension extends Action
{
    use AuthorizesSelectedUsers;

    public function __construct()
    {
        $this->confirmText(__('authentication::messages.lift_suspension_action.confirm'));
        $this->confirmButtonText(__('authentication::messages.lift_suspension_action.button'));
        $this->authorizeSelectedUsers();
    }

    public function name(): string
    {
        return __('authentication::messages.lift_suspension_action.name');
    }

    public function uriKey(): string
    {
        return 'lift-suspension';
    }

    /**
     * @param  Collection<int, mixed>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $liftedBy = request()->user();
        $lift = app(LiftSuspensionAction::class);

        $models->each(static function (mixed $user) use ($lift, $liftedBy): void {
            if ($user instanceof CanBeSuspended) {
                $lift->execute($user, $liftedBy instanceof Authenticatable ? $liftedBy : null);
            }
        });

        return Action::message(__('authentication::messages.lift_suspension_action.done'));
    }

    protected static function gate(): string
    {
        return 'suspendAccount';
    }

    protected static function targetContract(): string
    {
        return CanBeSuspended::class;
    }
}
