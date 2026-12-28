<?php

declare(strict_types=1);

namespace Igne\Auth\OpenApi\Schemas;

use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type;
use Igne\Auth\Contexts\Contexts;
use Igne\Auth\Feature;
use Igne\Auth\Http\Channel;
use Igne\Auth\Http\ErrorCode;
use Laravel\Fortify\Fortify;

/**
 * The explicit request and response schemas of the package routes, by route
 * name. Scramble can't infer them: the routes run Fortify's controllers, which
 * answer through container-bound response classes.
 */
final class AuthenticationOperations
{
    public function __construct(
        private readonly SharedSchemas $schemas,
        private readonly Contexts $contexts,
    ) {}

    public function for(string $routeName): ?OperationSchema
    {
        return match ($routeName) {
            'authentication.login' => $this->login(),
            'authentication.register' => new OperationSchema(
                summary: 'Sign up',
                description: 'Creates the account with the app\'s sign-up action, which validates the other fields (such as "password"). The answer is always 202 with the same body: for an address that already has an account (it gets a mail that says so) and when rate-limited too, so it never reveals whether an account exists. The new user verifies their email address with the link from POST /auth/verify-email, which logs them in.',
                requestBody: $this->object([Fortify::username() => $this->email()]),
                responses: [$this->schemas->message(202, 'The sign-up was accepted')],
                validatesInput: true,
                throttled: false,
            ),
            'authentication.verification.verify' => new OperationSchema(
                summary: 'Verify the email address and log in',
                description: '"token" is the token from the link in the verification mail. Verifies the email address and logs the user in as POST /auth/login does: users with two-factor authentication get "two_factor": true and pass the challenge next. A used, expired or replaced link answers 422 on "token".',
                requestBody: $this->object([
                    'token' => (new StringType)->setMax(255),
                    'remember' => AuthenticationMode::mark(new BooleanType, Channel::Session),
                    'device_name' => AuthenticationMode::mark((new StringType)->setMax(255)->setDescription('The name of the access token; the user agent otherwise.'), Channel::Token),
                ], required: ['token']),
                responses: [
                    Response::make(200)
                        ->setDescription('Logged in, or the two-factor challenge must follow')
                        ->setContent('application/json', Schema::fromType($this->loginResponseBody())),
                ],
                validatesInput: true,
                throttled: true,
                errorCodes: [ErrorCode::AccountSuspended],
            ),
            'authentication.verification.send' => new OperationSchema(
                summary: 'Request a new verification link',
                description: 'Emails a new verification link when the account still needs to verify its email address; earlier links stop working. The answer is always 202 with the same body, so it never reveals whether an account exists.',
                requestBody: $this->object([Fortify::username() => $this->email()]),
                responses: [$this->schemas->message(202, 'The request was accepted')],
                validatesInput: true,
                throttled: false,
            ),
            'authentication.email-change.confirm' => new OperationSchema(
                summary: 'Confirm a new email address',
                description: '"token" is the token from the link in the mail to the new address. Changes the address and marks it verified; it logs no one in. A used, expired or replaced link answers 422 on "token", and so does an address another account took since the request.',
                requestBody: $this->object(['token' => (new StringType)->setMax(255)], required: ['token']),
                responses: [$this->schemas->message(200, 'The email address was changed')],
                validatesInput: true,
                throttled: true,
            ),
            'authentication.email-change.revert' => new OperationSchema(
                summary: 'Stop or undo an email change',
                description: '"token" is the token from the "this wasn\'t me" link in the mail to the old address; it works for 7 days. Stops a change that waits for confirmation, or puts the old address back. Either way it logs the user out everywhere, emails a password user a reset link, and resets two-factor authentication that changed since the request. It logs no one in. A used or expired link answers 422 on "token", and so does an old address another account took since.',
                requestBody: $this->object(['token' => (new StringType)->setMax(255)], required: ['token']),
                responses: [$this->schemas->message(200, 'The change was stopped or undone')],
                validatesInput: true,
                throttled: true,
            ),
            'authentication.logout' => new OperationSchema(
                summary: 'Log out',
                responses: [$this->schemas->empty(204, 'Logged out')],
                sessionDescription: 'Ends the session.',
                tokenDescription: 'Revokes the access token the request was sent with.',
            ),
            'authentication.magic-link' => new OperationSchema(
                summary: 'Request a magic link',
                description: 'Emails a one-time magic link when the account can log in with one. The answer is always 202 with the same body: for unknown accounts, for accounts that can\'t use codes and when rate-limited too, so it never reveals whether an account exists. Log in by sending the code as "password" to POST /auth/login. Unless the backend turned device binding off, the link and the code only log in on the device that asked for them.',
                requestBody: $this->object([Fortify::username() => $this->email()]),
                responses: [
                    Response::make(202)
                        ->setDescription('The request was accepted')
                        ->setContent('application/json', Schema::fromType((new ObjectType)
                            ->addProperty('message', new StringType)
                            ->addProperty('device', AuthenticationMode::mark((new StringType)->setDescription('The secret of this device, for the '.$this->magicLinkDeviceHeader().' header of the login with the code or the link. Absent when device binding is off.'), Channel::Token))
                            ->setRequired(['message']))),
                ],
                validatesInput: true,
                throttled: false,
                sessionDescription: 'Unless device binding is off, the answer sets the '.$this->magicLinkDeviceCookie().' cookie; the login with the code or the link only works with it.',
                tokenDescription: 'Unless device binding is off, the answer holds "device": send it as the '.$this->magicLinkDeviceHeader().' header with the login that uses the code or the link.',
            ),
            'authentication.password.email' => new OperationSchema(
                summary: 'Request a password reset link',
                description: 'Always answers with the same success for a valid email address, whether or not an account exists. Only users that can log in with a password get a link.',
                requestBody: $this->object(['email' => $this->email()]),
                responses: [$this->schemas->message(200, 'The request was accepted')],
                validatesInput: true,
                throttled: true,
            ),
            'authentication.password.update' => new OperationSchema(
                summary: 'Reset the password with a reset token',
                requestBody: $this->object([
                    'token' => (new StringType)->setMax(255),
                    'email' => $this->email(),
                    'password' => (new StringType)->setMax(1024),
                    'password_confirmation' => new StringType,
                ]),
                responses: [$this->schemas->message(200, 'The password was reset')],
                validatesInput: true,
            ),
            'authentication.user' => new OperationSchema(
                summary: 'Get the authenticated user',
                responses: [
                    Response::make(200)
                        ->setDescription('The authenticated user')
                        ->setContent('application/json', Schema::fromType($this->schemas->authenticatable())),
                ],
            ),
            'authentication.user.destroy' => new OperationSchema(
                summary: 'Delete the account',
                description: 'Needs a recent identity confirmation. Logs the user out everywhere (every cookie session, access token and trusted device, the current one too) and deletes the account with the app\'s own deletion.',
                responses: [$this->schemas->empty(204, 'The account was deleted')],
            ),
            'authentication.user-password.update' => new OperationSchema(
                summary: 'Change the password',
                description: 'Only for users that log in with a password.',
                requestBody: $this->object([
                    'current_password' => (new StringType)->setMax(1024),
                    'password' => (new StringType)->setMax(1024),
                    'password_confirmation' => new StringType,
                ]),
                responses: [$this->schemas->empty(200, 'The password was changed')],
                validatesInput: true,
                errorCodes: [ErrorCode::PasswordUnavailable],
            ),
            'authentication.user-email.update' => new OperationSchema(
                summary: 'Change the email address',
                description: 'Needs a recent identity confirmation. Emails a confirmation link to the new address (POST /auth/email-change/confirm) and a "this wasn\'t me" link to the old one (POST /auth/email-change/revert); the address changes once the new one confirms. The answer is always 202 with the same body, also when another account uses the new address (which then gets no mail), so it never reveals whether an account exists. The current address answers 422.',
                requestBody: $this->object(['email' => $this->email()]),
                responses: [$this->schemas->message(202, 'The change was requested')],
                validatesInput: true,
                throttled: true,
            ),
            'authentication.password.confirm.store' => new OperationSchema(
                summary: 'Confirm the password',
                description: 'Starts the password confirmation window that routes requiring a recent confirmation (423) check. "password" is what the user\'s "confirmation_method" says: their password, a code from their authenticator app, or an emailed code from POST /user/confirm-password/code.',
                requestBody: $this->object(['password' => (new StringType)->setMax(1024)]),
                responses: [$this->schemas->empty(201, 'The password was confirmed')],
                validatesInput: true,
                sessionDescription: 'The window is kept in the session.',
                tokenDescription: 'The window is kept per access token.',
            ),
            'authentication.password.confirmation' => new OperationSchema(
                summary: 'Get the password confirmation status',
                responses: [
                    Response::make(200)
                        ->setDescription('Whether the password was confirmed recently')
                        ->setContent('application/json', Schema::fromType(
                            (new ObjectType)->addProperty('confirmed', new BooleanType)->setRequired(['confirmed']),
                        )),
                ],
                parameters: [
                    Parameter::make('seconds', 'query')
                        ->description('The confirmation window in seconds. Defaults to the app\'s password timeout.')
                        ->setSchema(Schema::fromType(new IntegerType)),
                ],
            ),
            'authentication.password.confirm.code' => new OperationSchema(
                summary: 'Request a confirmation code',
                description: 'Emails a one-time code to a user whose "confirmation_method" is "magic_link". Confirm by sending it as "password" to POST /user/confirm-password.',
                responses: [$this->schemas->message(202, 'The code was sent')],
                errorCodes: [ErrorCode::MagicLinkUnavailable],
            ),
            'authentication.two-factor.challenge' => $this->twoFactorChallenge(),
            'authentication.two-factor.enable' => new OperationSchema(
                summary: 'Set up two-factor authentication',
                description: 'Creates a new authenticator secret and recovery codes. Show the QR code from GET /user/two-factor-qr-code, then confirm a code from the authenticator app with POST /user/confirmed-two-factor-authentication. "force" replaces an existing secret.',
                requestBody: $this->object(['force' => new BooleanType], required: []),
                responses: [$this->schemas->empty(200, 'The secret was created')],
            ),
            'authentication.two-factor.confirm' => new OperationSchema(
                summary: 'Confirm two-factor authentication',
                description: 'Finishes the setup with a code from the authenticator app.',
                requestBody: $this->object(['code' => new StringType]),
                responses: [$this->schemas->empty(200, 'Two-factor authentication is set up')],
                validatesInput: true,
                sessionDescription: 'The session the request is sent with is trusted from then on.',
                tokenDescription: 'The access token the request is sent with is trusted from then on.',
            ),
            'authentication.two-factor.disable' => new OperationSchema(
                summary: 'Disable two-factor authentication',
                description: 'Removes the secret and recovery codes, and revokes the other trusted devices.',
                responses: [$this->schemas->empty(200, 'Two-factor authentication is disabled')],
            ),
            'authentication.two-factor.qr-code' => new OperationSchema(
                summary: 'Get the QR code of the authenticator secret',
                responses: [
                    Response::make(200)
                        ->setDescription('The QR code as SVG and its otpauth URL; an empty array before the setup started')
                        ->setContent('application/json', Schema::fromType($this->object(['svg' => new StringType, 'url' => new StringType]))),
                ],
            ),
            'authentication.two-factor.secret-key' => new OperationSchema(
                summary: 'Get the authenticator secret',
                description: 'For entering the secret in an authenticator app by hand.',
                responses: [
                    Response::make(200)
                        ->setDescription('The secret')
                        ->setContent('application/json', Schema::fromType($this->object(['secretKey' => new StringType]))),
                    $this->schemas->message(404, 'Two-factor authentication is not set up'),
                ],
            ),
            'authentication.two-factor.recovery-codes' => new OperationSchema(
                summary: 'Get the recovery codes',
                responses: [
                    Response::make(200)
                        ->setDescription('The unused recovery codes')
                        ->setContent('application/json', Schema::fromType((new ArrayType)->setItems(new StringType))),
                ],
            ),
            'authentication.two-factor.regenerate-recovery-codes' => new OperationSchema(
                summary: 'Replace the recovery codes',
                responses: [$this->schemas->empty(200, 'New recovery codes were made')],
            ),
            'authentication.devices.index' => new OperationSchema(
                summary: 'List the trusted devices',
                description: 'The devices and access tokens the user passed the two-factor challenge on, that are still trusted, newest first.',
                responses: [$this->list('The trusted devices', $this->schemas->trustedDevice())],
            ),
            'authentication.devices.destroy' => new OperationSchema(
                summary: 'Revoke a trusted device',
                description: 'The device must pass the two-factor challenge again at its next login; when the request comes from it, at its next request.',
                responses: [
                    $this->schemas->empty(204, 'The device is no longer trusted'),
                    $this->schemas->message(404, 'The user has no such device'),
                ],
                parameters: [
                    Parameter::make('trustedDevice', 'path')
                        ->description('The "id" from GET /user/devices.')
                        ->required(true)
                        ->setSchema(Schema::fromType(new StringType)),
                ],
            ),
            'authentication.sessions.index' => new OperationSchema(
                summary: 'List the sessions',
                description: 'The places the user is logged in: cookie sessions (only with the "database" session driver) and access tokens. The one the request comes from is first, then the most recently active.',
                responses: [$this->list('The sessions and access tokens', $this->schemas->activeSession())],
            ),
            'authentication.sessions.destroy' => new OperationSchema(
                summary: 'Revoke a session',
                description: 'Ends a cookie session or revokes an access token. Ending a cookie session also ends "remember me" logins on other browsers. The session or access token the request comes from can\'t be revoked here: log out instead.',
                responses: [
                    $this->schemas->empty(204, 'The session or access token was revoked'),
                    $this->schemas->message(404, 'The user has no such session or access token'),
                ],
                parameters: [
                    Parameter::make('session', 'path')
                        ->description('The "id" from GET /user/sessions: "session:{hash}" or "token:{id}".')
                        ->required(true)
                        ->setSchema(Schema::fromType(new StringType)),
                ],
                errorCodes: [ErrorCode::CurrentSession],
            ),
            'authentication.sessions.destroy-others' => new OperationSchema(
                summary: 'Revoke all other sessions',
                description: 'Ends every cookie session and revokes every access token of the user, except the one the request comes from. "Remember me" logins end too.',
                responses: [$this->schemas->empty(204, 'The other sessions and access tokens were revoked')],
            ),
            default => null,
        };
    }

    private function list(string $description, Type $item): Response
    {
        return Response::make(200)
            ->setDescription($description)
            ->setContent('application/json', Schema::fromType(
                $this->object(['data' => (new ArrayType)->setItems($item)]),
            ));
    }

    private function twoFactorChallenge(): OperationSchema
    {
        $tokenModeBody = (new ObjectType)
            ->addProperty('token', (new StringType)->setDescription('After a login: the access token for the Authorization: Bearer header.'))
            ->addProperty('expires_at', (new StringType)->format('date-time')->nullable(true)->setDescription('After a login: when the access token expires, or null when it does not.'))
            ->addProperty('device_token', (new StringType)->nullable(true)->setDescription('The device token for the '.$this->deviceHeader().' header, which skips the challenge at the next logins; null when the trust only lasts as long as the access token.'))
            ->addProperty('known_device', (new StringType)->setDescription('After a login: '.$this->knownDeviceDescription()))
            ->setRequired(['device_token']);

        return new OperationSchema(
            summary: 'Pass the two-factor challenge',
            description: 'Send a code from the authenticator app ("code") or a recovery code ("recovery_code"). A challenge works once. A recovery code never trusts the device for longer ("remember_device"). After too many wrong codes in a row (codes and recovery codes together), the challenge answers 429 with Retry-After for every code until the lock ends. A login that waits for the challenge ends when the password changes (422, log in again) or the account is suspended (403 "account_suspended").',
            requestBody: $this->object([
                'code' => (new StringType)->setMax(255),
                'recovery_code' => (new StringType)->setMax(255),
                'remember_device' => new BooleanType,
                'device_name' => (new StringType)->setMax(255),
            ], required: []),
            responses: [
                AuthenticationMode::mark(
                    Response::make(200)
                        ->setDescription('The challenge was passed')
                        ->setContent('application/json', Schema::fromType($tokenModeBody)),
                    Channel::Token,
                ),
                AuthenticationMode::mark($this->schemas->empty(204, 'The challenge was passed'), Channel::Session),
            ],
            parameters: [
                AuthenticationMode::mark(
                    Parameter::make($this->challengeHeader(), 'header')
                        ->description('After a login: the "challenge" from the login answer.')
                        ->setSchema(Schema::fromType(new StringType)),
                    Channel::Token,
                ),
            ],
            validatesInput: true,
            errorCodes: [ErrorCode::AccountSuspended],
            sessionDescription: 'After a login that answered "two_factor": true, send the session cookie. A logged-in user whose browser is not trusted (403 "two_factor_required") steps up with their session. "remember_device" trusts the browser for longer than the session, with the '.$this->deviceCookie().' cookie. After a login it sets the '.$this->knownDeviceCookie().' cookie.',
            tokenDescription: 'After a login that answered "two_factor": true, send the "challenge" in the '.$this->challengeHeader().' header. A logged-in user whose access token is not trusted (403 "two_factor_required") steps up with that token. "remember_device" trusts the device for longer than the access token, with the "device_token" of the answer.',
        );
    }

    private function challengeHeader(): string
    {
        return config()->string('authentication.header_sessions.challenge_header', 'X-Auth-Challenge');
    }

    private function deviceCookie(): string
    {
        return $this->contexts->default()->stringOption(Feature::TwoFactor, 'device_trust.cookie', 'two_factor_device');
    }

    private function magicLinkDeviceCookie(): string
    {
        return $this->contexts->default()->stringOption(Feature::MagicLink, 'device_binding.cookie', 'magic_link_device');
    }

    private function magicLinkDeviceHeader(): string
    {
        return $this->contexts->default()->stringOption(Feature::MagicLink, 'device_binding.header', 'X-Magic-Link-Device');
    }

    private function knownDeviceCookie(): string
    {
        return config()->string('authentication.lockout.known_device.cookie', 'known_device');
    }

    private function knownDeviceHeader(): string
    {
        return config()->string('authentication.lockout.known_device.header', 'X-Known-Device');
    }

    private function deviceHeader(): string
    {
        return $this->contexts->default()->stringOption(Feature::TwoFactor, 'device_trust.header', 'X-Two-Factor-Device');
    }

    private function knownDeviceDescription(): string
    {
        return 'the device token for the '.$this->knownDeviceHeader().' header, which keeps the password lockout and the per-email login limit from stopping this device, and its next logins from counting as ones on a new device. Replace the stored one with it.';
    }

    private function loginResponseBody(): ObjectType
    {
        return (new ObjectType)
            ->addProperty('two_factor', (new BooleanType)->setDescription('Whether a two-factor challenge must follow (POST /auth/two-factor-challenge).'))
            ->addProperty('challenge', AuthenticationMode::mark((new StringType)->setDescription('With "two_factor": true: the challenge id for the '.$this->challengeHeader().' header.'), Channel::Token))
            ->addProperty('token', AuthenticationMode::mark((new StringType)->setDescription('With "two_factor": false: the access token for the Authorization: Bearer header.'), Channel::Token))
            ->addProperty('expires_at', AuthenticationMode::mark((new StringType)->format('date-time')->nullable(true)->setDescription('When the access token expires, or null when it does not.'), Channel::Token))
            ->addProperty('known_device', AuthenticationMode::mark((new StringType)->setDescription('With "two_factor": false: '.$this->knownDeviceDescription()), Channel::Token))
            ->setRequired(['two_factor']);
    }

    private function login(): OperationSchema
    {
        $body = $this->loginResponseBody();

        return new OperationSchema(
            summary: 'Log in with email and password or magic link',
            description: 'Send "email" and "password", or "token" alone. "password" is the user\'s password, or the code from a magic link mail (POST /auth/magic-link) for users that log in with magic links; "token" is the token from the link in that mail. Users with two-factor authentication get "two_factor": true and pass the challenge next, unless the device is remembered. After too many wrong passwords in a row, the password stops working for a while on devices that never logged in to the account, and the login fails like a wrong password; the user gets a mail.',
            requestBody: $this->object([
                Fortify::username() => $this->email()->setDescription('Required without "token".'),
                'password' => (new StringType)->setMax(1024)->setDescription('Required without "token".'),
                'token' => (new StringType)->setMax(255)->setDescription('The token from the link in a magic link mail, in place of "email" and "password".'),
                'remember' => AuthenticationMode::mark(new BooleanType, Channel::Session),
                'device_name' => AuthenticationMode::mark((new StringType)->setMax(255)->setDescription('The name of the access token; the user agent otherwise.'), Channel::Token),
            ], required: []),
            responses: [
                Response::make(200)
                    ->setDescription('Logged in, or the two-factor challenge must follow')
                    ->setContent('application/json', Schema::fromType($body)),
            ],
            parameters: [
                AuthenticationMode::mark(
                    Parameter::make($this->deviceHeader(), 'header')
                        ->description('The device token of a remembered device, which skips the two-factor challenge.')
                        ->setSchema(Schema::fromType(new StringType)),
                    Channel::Token,
                ),
                AuthenticationMode::mark(
                    Parameter::make($this->magicLinkDeviceHeader(), 'header')
                        ->description('The "device" from the magic link request on this device, needed to log in with its code or link unless device binding is off.')
                        ->setSchema(Schema::fromType(new StringType)),
                    Channel::Token,
                ),
                AuthenticationMode::mark(
                    Parameter::make($this->knownDeviceHeader(), 'header')
                        ->description('The "known_device" token of an earlier login on this device, which keeps the password lockout and the per-email login limit from stopping it, and the login from counting as one on a new device.')
                        ->setSchema(Schema::fromType(new StringType)),
                    Channel::Token,
                ),
            ],
            validatesInput: true,
            throttled: true,
            errorCodes: [ErrorCode::EmailUnverified, ErrorCode::AccountSuspended, ErrorCode::MagicLinkOtherDevice],
            sessionDescription: 'For an SPA whose requests run through Sanctum\'s stateful stack: logs in to the cookie session. A remembered device comes along as the '.$this->deviceCookie().' cookie; every completed login sets the '.$this->knownDeviceCookie().' cookie.',
            tokenDescription: 'Answers with an access token. A remembered device sends its device token in the '.$this->deviceHeader().' header, and a device that logged in before sends its "known_device" in the '.$this->knownDeviceHeader().' header.',
        );
    }

    private function email(): StringType
    {
        $email = new StringType;
        $email->format('email');

        return $email->setMax(255);
    }

    /**
     * @param  array<string, Type>  $properties
     * @param  list<string>|null  $required  all properties when null
     */
    private function object(array $properties, ?array $required = null): ObjectType
    {
        $object = new ObjectType;

        foreach ($properties as $name => $type) {
            $object->addProperty($name, $type);
        }

        return $object->setRequired($required ?? array_keys($properties));
    }
}
