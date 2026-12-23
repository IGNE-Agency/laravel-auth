<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\Suspension\Actions\SuspendAccount as SuspendAccountAction;
use Igne\Auth\Suspension\Contracts\CanBeSuspended;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Actions\DestructiveAction;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Suspends the selected accounts and logs them out everywhere, until an
 * optional end. The "suspendAccount" gate decides who may see and run it,
 * per target user.
 */
final class SuspendAccount extends DestructiveAction
{
    use AuthorizesSelectedUsers;

    public function __construct()
    {
        $this->confirmText(__('authentication::messages.suspend_account_action.confirm'));
        $this->confirmButtonText(__('authentication::messages.suspend_account_action.button'));
        $this->authorizeSelectedUsers();
    }

    /**
     * @return list<Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            DateTime::make(__('authentication::messages.suspend_account_action.ends_at'), 'ends_at')
                ->nullable()
                ->rules('nullable', 'date', 'after:now')
                ->help(__('authentication::messages.suspend_account_action.ends_at_help')),
            Textarea::make(__('authentication::messages.suspend_account_action.reason'), 'reason')
                ->nullable()
                ->rules('nullable', 'string', 'max:2000')
                ->help(__('authentication::messages.suspend_account_action.reason_help')),
        ];
    }

    public function name(): string
    {
        return __('authentication::messages.suspend_account_action.name');
    }

    public function uriKey(): string
    {
        return 'suspend-account';
    }

    /**
     * @param  Collection<int, mixed>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $suspendedBy = request()->user();
        $suspend = app(SuspendAccountAction::class);
        $endsAt = self::endsAt($fields->get('ends_at'));
        $reason = $fields->get('reason');

        $models->each(static function (mixed $user) use ($suspend, $endsAt, $reason, $suspendedBy): void {
            if ($user instanceof CanBeSuspended) {
                $suspend->execute($user, $endsAt, is_string($reason) && $reason !== '' ? $reason : null, $suspendedBy instanceof Authenticatable ? $suspendedBy : null);
            }
        });

        return Action::message(__('authentication::messages.suspend_account_action.done'));
    }

    protected static function gate(): string
    {
        return 'suspendAccount';
    }

    protected static function targetContract(): string
    {
        return CanBeSuspended::class;
    }

    private static function endsAt(mixed $value): ?CarbonInterface
    {
        return match (true) {
            $value instanceof CarbonInterface => $value,
            is_string($value) && $value !== '' => Date::parse($value),
            default => null,
        };
    }
}
