<?php

declare(strict_types=1);

use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Nova\NovaAuthenticationServiceProvider;
use Illuminate\Support\ServiceProvider;

it('merges its config', function (): void {
    expect(config('authentication-nova'))->toBe(['features' => [], 'mail_links' => []]);
});

it('publishes its config and translations under their own tags', function (): void {
    $novaPath = dirname(__DIR__, 2).'/nova';

    expect(ServiceProvider::pathsToPublish(NovaAuthenticationServiceProvider::class, 'authentication-nova-config'))->toBe([
        $novaPath.'/config/authentication-nova.php' => config_path('authentication-nova.php'),
    ])->and(ServiceProvider::pathsToPublish(NovaAuthenticationServiceProvider::class, 'authentication-nova-lang'))->toBe([
        $novaPath.'/lang' => lang_path('vendor/authentication-nova'),
    ]);
});

it('adds the Nova context', function (): void {
    expect(app(Contexts::class)->get('nova')->name)->toBe('nova');
});

it('translates the account actions', function (): void {
    expect(__('authentication-nova::actions.suspend_account.name'))->toBe('Suspend account')
        ->and(__('authentication-nova::actions.suspend_account.name', [], 'nl'))->toBe('Account blokkeren');
});
