<?php

declare(strict_types=1);

namespace Igne\Auth\TwoFactor;

/**
 * The two-factor trust a cookie session keeps when it lasts only the session.
 * The session stores it as an array, so it works with every session
 * serialization.
 */
final readonly class SessionTrust
{
    /**
     * @param  string  $enrollment  the fingerprint of the two-factor secret it was verified with
     * @param  int  $verifiedAt  a Unix timestamp
     */
    public function __construct(
        public string $userType,
        public string $userId,
        public string $enrollment,
        public int $verifiedAt,
    ) {}

    /**
     * Null for anything but a trust the session stored.
     */
    public static function fromSession(mixed $stored): ?self
    {
        if (! \is_array($stored)) {
            return null;
        }

        $userType = $stored['type'] ?? null;
        $userId = $stored['user'] ?? null;
        $enrollment = $stored['enrollment'] ?? null;
        $verifiedAt = $stored['verified_at'] ?? null;

        if (! \is_string($userType) || ! \is_string($userId) || ! \is_string($enrollment) || ! \is_int($verifiedAt)) {
            return null;
        }

        return new self($userType, $userId, $enrollment, $verifiedAt);
    }

    /**
     * @return array{type: string, user: string, enrollment: string, verified_at: int}
     */
    public function toSession(): array
    {
        return [
            'type' => $this->userType,
            'user' => $this->userId,
            'enrollment' => $this->enrollment,
            'verified_at' => $this->verifiedAt,
        ];
    }
}
