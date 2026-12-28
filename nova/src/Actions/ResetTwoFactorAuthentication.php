<?php

declare(strict_types=1);

namespace Igne\Auth\Nova\Actions;

use Igne\Auth\TwoFactor\Actions\ResetTwoFactorAuthentication as ResetTwoFactorAuthenticationAction;
use Igne\Auth\TwoFactor\Contracts\TwoFactorAuthenticatable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Actions\DestructiveAction;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\Password;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Util;

final class ResetTwoFactorAuthentication extends DestructiveAction
{
    public function __construct()
    {
        $this->confirmText(__('authentication-nova::actions.reset_two_factor.confirm'));
        $this->confirmButtonText(__('authentication-nova::actions.reset_two_factor.button'));

        // With one selected user, the gate decides for that user; otherwise an
        // unsaved user stands in, and canRun() decides per selected user.
        $this->canSee(static fn (NovaRequest $request): bool => self::allows($request, $request->findModel(self::selectedResourceId($request))));

        $this->canRun(static fn (Request $request, mixed $target): bool => self::allows($request, $target));
    }

    /**
     * @return list<Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            Password::make(__('authentication-nova::actions.reset_two_factor.password'), 'password')
                ->rules('required', 'string', 'current_password:'.Util::userGuard())
                ->help(__('authentication-nova::actions.reset_two_factor.password_help')),
        ];
    }

    public function name(): string
    {
        return __('authentication-nova::actions.reset_two_factor.name');
    }

    /**
     * The URI key does not follow the translated name, so it is the same in
     * every locale.
     */
    public function uriKey(): string
    {
        return 'reset-two-factor-authentication';
    }

    /**
     * @param  Collection<int, mixed>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $resetBy = request()->user();
        $reset = app(ResetTwoFactorAuthenticationAction::class);

        $models->each(static function (mixed $user) use ($reset, $resetBy): void {
            if ($user instanceof TwoFactorAuthenticatable) {
                $reset($user, $resetBy instanceof Authenticatable ? $resetBy : null);
            }
        });

        return Action::message(__('authentication-nova::actions.reset_two_factor.done'));
    }

    /**
     * Mirrors how Nova's action controller finds the one selected user.
     */
    private static function selectedResourceId(NovaRequest $request): int|string|null
    {
        $resources = $request->input('resources');
        $resourceId = \is_array($resources) && \count($resources) === 1 ? ($resources[0] ?? null) : null;

        return \is_int($resourceId) || \is_string($resourceId) ? $resourceId : null;
    }

    private static function allows(Request $request, mixed $target): bool
    {
        $user = $request->user();

        return $user instanceof Authenticatable
            && $target instanceof TwoFactorAuthenticatable
            && Gate::forUser($user)->allows('resetTwoFactorAuthentication', [$target]);
    }
}
