<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Data;

use Spatie\LaravelData\Data;

class ResolvedPasswordPolicySettingsData extends Data
{
    /** NIST SP 800-63B: verifiers should permit at least 64 characters. */
    public const int MINIMUM_ALLOWED_MAXIMUM_LENGTH = 64;

    public const int DEFAULT_MAXIMUM_PASSWORD_LENGTH = 128;

    public function __construct(
        public bool $passwordExpiryEnabled = false,
        public int $passwordExpiryDays = 90,
        public bool $passwordExpiryWarningNotificationsEnabled = false,
        public int $passwordExpiryWarningDays = 7,
        public bool $forceChangeEnabled = false,
        public int $minimumPasswordLength = 8,
        public int $maximumPasswordLength = self::DEFAULT_MAXIMUM_PASSWORD_LENGTH,
        public bool $blockContextWords = false,
        public bool $requireMixedCase = false,
        public bool $requireNumbers = false,
        public bool $requireSymbols = false,
        public bool $compromisedPasswordChecksEnabled = false,
        public bool $passwordHistoryEnabled = false,
        public int $passwordHistoryCount = 5,
    ) {}
}
