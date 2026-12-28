<?php

declare(strict_types=1);

use Igne\Auth\EmailVerification\Notifications\VerifyEmailNotification;
use Igne\Auth\KnownDevices\Events\LoggedInOnNewDevice;
use Igne\Auth\NewDeviceNotification\Notifications\NewDeviceNotification;
use Igne\Auth\Tests\Fixtures\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Log in as a token client, optionally from a known device.
 */
function newDeviceLogin(User $user, ?string $knownDevice = null): TestResponse
{
    $response = test()->flushHeaders()
        ->withHeaders($knownDevice === null ? [] : ['X-Known-Device' => $knownDevice])
        ->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Firefox on a laptop']);

    app('auth')->forgetGuards();

    return $response;
}

final class CustomNewDeviceNotification extends BaseNotification
{
    public function __construct(public readonly string $deviceName) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }
}

beforeEach(function (): void {
    config(['authentication.contexts.default.features.new_device_notification' => true]);
    Notification::fake();
});

it('sends nothing unless the context turns the feature on', function (): void {
    config(['authentication.contexts.default.features.new_device_notification' => false]);
    Event::fake([LoggedInOnNewDevice::class]);
    $user = User::factory()->create();

    newDeviceLogin($user)->assertOk();

    Notification::assertNothingSent();
    Event::assertDispatched(LoggedInOnNewDevice::class);
});

it('mails the user about a login on a new device, with the device and the time', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();

    newDeviceLogin($user)->assertOk()->assertMatchesOpenApi('authentication.login');

    Notification::assertSentTo($user, NewDeviceNotification::class, function (NewDeviceNotification $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return $notification->deviceName === 'Firefox on a laptop'
            && $notification->loggedInAt->equalTo(now())
            && $mail instanceof MailMessage
            && $mail->subject === 'New login to your account'
            && str_contains((string) $mail->introLines[0], 'Firefox on a laptop')
            && str_contains((string) $mail->introLines[0], now()->toDayDateTimeString());
    });
});

it('does not mail again when the device logs in with its known device token', function (): void {
    $user = User::factory()->create();
    $knownDevice = newDeviceLogin($user)->json('known_device');

    newDeviceLogin($user, (string) $knownDevice)->assertOk();

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);
});

it('recognizes a session-mode device by its cookie', function (): void {
    $user = User::factory()->create();
    $knownDevice = $this->fromSpa()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->getCookie('known_device')?->getValue();
    $this->forgetAuthenticatedUsers();
    $this->flushSession();

    $this->fromSpa()->withCredentials()->withCookie('known_device', (string) $knownDevice)->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);
});

it('counts a login after a password change as one on a new device again', function (): void {
    $user = User::factory()->create();
    $knownDevice = newDeviceLogin($user)->json('known_device');
    $user->forceFill(['password' => Hash::make('password')])->save();

    newDeviceLogin($user, (string) $knownDevice)->assertOk();

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 2);
});

it('mails once the two-factor challenge is passed, not at the challenge', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();

    $challenge = $this->loginForChallenge($user);
    Notification::assertNotSentTo($user, NewDeviceNotification::class);
    $this->passChallenge($challenge, ['code' => $this->twoFactorCode($user)])->assertOk();

    Notification::assertSentToTimes($user, NewDeviceNotification::class, 1);
});

it('does not count a two-factor step-up of an access token as a login', function (): void {
    $user = User::factory()->withTwoFactorAuthentication()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/auth/two-factor-challenge', ['code' => $this->twoFactorCode($user)])->assertOk();

    Notification::assertNotSentTo($user, NewDeviceNotification::class);
});

it('does not mail about the login that verifies the email address', function (): void {
    $user = User::factory()->unverified()->create();
    $user->sendEmailVerificationNotification();

    $notification = Notification::sent($user, VerifyEmailNotification::class)->last();

    $this->postJson('/api/auth/verify-email', ['token' => Str::afterLast($notification->url, '/')])->assertOk();

    Notification::assertNotSentTo($user, NewDeviceNotification::class);
});

it('sends the notification the context sets', function (): void {
    config(['authentication.contexts.default.features.new_device_notification' => ['notification' => CustomNewDeviceNotification::class]]);
    $user = User::factory()->create();

    newDeviceLogin($user)->assertOk();

    Notification::assertSentTo($user, CustomNewDeviceNotification::class, fn (CustomNewDeviceNotification $notification): bool => $notification->deviceName === 'Firefox on a laptop');
    Notification::assertNotSentTo($user, NewDeviceNotification::class);
});

it('keeps Markdown in the device name from making a link in the mail', function (): void {
    $user = User::factory()->create();
    $notification = new NewDeviceNotification("[Reset your password](https://evil.example)\n# <b>Chrome</b> *on* `Mac`", now());

    $html = (string) $notification->toMail($user)->render();

    expect($html)->toContain('Reset your password(https://evil.example) # bChrome/b on Mac')
        ->not->toContain('href="https://evil.example"')
        ->not->toContain('<em>');
});

it('mails a device name with invalid UTF-8 from the user agent', function (): void {
    $user = User::factory()->create();
    $notification = new NewDeviceNotification("Chrome \xff  on Mac", now());

    $mail = $notification->toMail($user);

    expect((string) $mail->introLines[0])->toContain('Chrome ? on Mac')
        ->and((string) $mail->render())->toContain('Chrome ? on Mac');
});
