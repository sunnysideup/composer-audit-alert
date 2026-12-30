<?php

declare(strict_types=1);

namespace Sunnysideup\ComposerAuditAlert;

use RuntimeException;

/** Settings from real environment variables, falling back to the project's .env file. */
final class Config
{
    private const PREFIX = 'AUDIT_ALERT_';

    private function __construct(
        public readonly string $path,
        public readonly string $siteName,
        public readonly string $slackWebhook,
        public readonly string $heartbeatUrl,
        public readonly int $remindDays,
        public readonly string $stateDir,
        public readonly string $composer,
    ) {
    }

    public static function load(string $path, bool $needsSlack = true): self
    {
        $file = self::readEnvFile("$path/.env");
        $get = static function (string $key, string $default = '') use ($file): string {
            $value = getenv(self::PREFIX . $key);

            return ($value ?: null) ?? (($file[self::PREFIX . $key] ?? '') ?: $default);
        };

        $webhook = $get('SLACK_WEBHOOK');
        if ($webhook === '' && $needsSlack) {
            throw new RuntimeException("AUDIT_ALERT_SLACK_WEBHOOK is not set (looked in the environment and $path/.env)");
        }

        return new self(
            $path,
            $get('SITE_NAME', basename($path) . ' on ' . gethostname()),
            $webhook,
            $get('HEARTBEAT_URL'),
            max(1, (int) $get('REMIND_DAYS', '7')),
            $get('STATE_DIR', "$path/.composer-audit-alert"),
            $get('COMPOSER', 'composer'),
        );
    }

    public function vendorDir(): string
    {
        $file = "$this->path/composer.json";
        $json = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;

        return $this->path . '/' . trim($json['config']['vendor-dir'] ?? 'vendor', '/');
    }

    /**
     * Reads only our own keys, so odd syntax elsewhere in the file does not matter.
     *
     * @return array<string, string>
     */
    private static function readEnvFile(string $file): array
    {
        $values = [];
        if (!is_readable($file)) {
            return $values;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^\s*(?:export\s+)?(' . self::PREFIX . '[A-Z_]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s#]*))/', $line, $m, PREG_UNMATCHED_AS_NULL)) {
                $values[$m[1]] = $m[2] ?? $m[3] ?? $m[4] ?? '';
            }
        }

        return $values;
    }
}
