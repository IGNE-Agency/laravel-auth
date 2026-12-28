<?php

declare(strict_types=1);

use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Str;

afterEach(function (): void {
    ResetPassword::$toMailCallback = null;
});

it('sends Nova\'s own reset mail, which the queue worker does not know', function (): void {
    config(['queue.default' => 'null', 'queue.connections.null' => ['driver' => 'null']]);
    $user = User::factory()->create();

    $this->post(route('nova.password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

    $mail = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($mail->getHtmlBody())->toContain(Str::before(route('nova.pages.password.reset', ['token' => 'TOKEN']), 'TOKEN'));
});
