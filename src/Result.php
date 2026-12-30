<?php

declare(strict_types=1);

namespace Sunnysideup\ComposerAuditAlert;

final class Result
{
    public const CLEAN = 'clean';
    public const ERROR = 'error';

    /** @param string $fingerprint CLEAN, ERROR, or a hash of the advisory ids found */
    public function __construct(
        public readonly string $fingerprint,
        public readonly string $message,
    ) {
    }

    public function icon(): string
    {
        return match ($this->fingerprint) {
            self::CLEAN => ':white_check_mark:',
            self::ERROR => ':warning:',
            default => ':rotating_light:',
        };
    }
}
