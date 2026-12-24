<?php

declare(strict_types=1);

namespace Igne\Auth\EmailTokens\Actions;

use Carbon\CarbonInterface;
use Igne\Auth\EmailTokens\Contracts\HasEmailTokens;
use Igne\Auth\EmailTokens\EmailTokenPurpose;
use Igne\Auth\EmailTokens\IssuedEmailToken;
use Igne\Auth\EmailTokens\Models\EmailToken;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Stores a token to email: a code to type, a link token, or both on one row,
 * so using either one uses up the other. Only their HMACs are stored.
 */
final class IssueEmailToken
{
    /**
     * The length of a link token: 64 random characters.
     */
    public const int TOKEN_LENGTH = 64;

    /**
     * @param  string|null  $code  the code to type, or null for a link only
     * @param  bool  $withToken  whether the token gets a link token
     * @param  string|null  $email  the address the token is about, for an email change and its revert
     * @param  bool  $replaceActive  whether the user's unused tokens for the purpose stop working
     * @param  string|null  $deviceSecret  the secret of the device the token only works on, or null for any device
     */
    public function execute(
        HasEmailTokens $user,
        EmailTokenPurpose $purpose,
        CarbonInterface $expiresAt,
        #[SensitiveParameter] ?string $code,
        bool $withToken,
        ?string $email = null,
        ?Request $request = null,
        bool $replaceActive = true,
        #[SensitiveParameter] ?string $deviceSecret = null,
    ): IssuedEmailToken {
        if ($replaceActive) {
            $user->emailTokens()->where('purpose', $purpose)->whereNull('consumed_at')->delete();
        }

        $token = $withToken ? Str::random(self::TOKEN_LENGTH) : null;

        $emailToken = $user->emailTokens()->make([
            'purpose' => $purpose,
            'code_hash' => $code === null ? null : EmailToken::hashFor($code),
            'token_hash' => $token === null ? null : EmailToken::hashFor($token),
            'device_hash' => $deviceSecret === null ? null : EmailToken::hashFor($deviceSecret),
            'email' => $email,
            'expires_at' => $expiresAt,
            'ip_address' => $request?->ip(),
            'user_agent' => $this->userAgent($request),
        ]);
        $emailToken->save();

        return new IssuedEmailToken($emailToken, $code, $token);
    }

    private function userAgent(?Request $request): ?string
    {
        $userAgent = (string) $request?->userAgent();

        return $userAgent === '' ? null : Str::limit($userAgent, 255, '');
    }
}
