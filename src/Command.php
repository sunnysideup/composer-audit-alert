<?php

declare(strict_types=1);

namespace Sunnysideup\ComposerAuditAlert;

use Composer\InstalledVersions;
use RuntimeException;
use Throwable;

final class Command
{
    private const USAGE = <<<'TXT'
        Usage: composer-audit-alert [--dry-run] [--test] [--path=/path/to/project]

          --dry-run   run the check and show the result here, without using Slack
          --test      send a test message to Slack and stop
          --path      project to check (default: the project this is installed in)

        TXT;

    /** @param list<string> $args */
    public static function main(array $args): int
    {
        $path = null;
        $test = false;
        $dryRun = false;
        foreach ($args as $arg) {
            if ($arg === '--test') {
                $test = true;
            } elseif ($arg === '--dry-run') {
                $dryRun = true;
            } elseif (str_starts_with($arg, '--path=')) {
                $path = substr($arg, 7);
            } else {
                echo self::USAGE;

                return $arg === '--help' ? 0 : 1;
            }
        }

        try {
            $path ??= InstalledVersions::getRootPackage()['install_path'];
            $config = Config::load(realpath($path) ?: throw new RuntimeException("no such folder: $path"), !$dryRun);
            if ($dryRun) {
                $result = (new Auditor($config))->run();
                echo "$config->siteName: " . Slack::toPlainText($result->message) . "\n";

                return $result->fingerprint === Result::ERROR ? 1 : 0;
            }
            $slack = new Slack($config->slackWebhook);
            if ($test) {
                $slack->send(':wave: composer-audit-alert test from *' . Slack::escape($config->siteName) . '*.');
                echo "Sent.\n";

                return 0;
            }
            echo 'composer-audit-alert: ' . self::check($config, $slack) . "\n";

            return 0;
        } catch (Throwable $e) {
            fwrite(STDERR, "composer-audit-alert: {$e->getMessage()}\n");

            return 1;
        }
    }

    private static function check(Config $config, Slack $slack): string
    {
        $dir = $config->stateDir;
        is_dir($dir) || @mkdir($dir, 0700, true) || throw new RuntimeException("cannot create $dir");
        $lock = @fopen("$dir/lock", 'c') ?: throw new RuntimeException("cannot write to $dir");
        flock($lock, LOCK_EX | LOCK_NB) || throw new RuntimeException('another run is in progress');

        $result = (new Auditor($config))->run();

        $file = "$dir/last.json";
        $last = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $changed = $result->fingerprint !== ($last['fingerprint'] ?? Result::CLEAN);
        $reminderDue = $result->fingerprint !== Result::CLEAN
            && time() - ($last['time'] ?? 0) >= $config->remindDays * 86400;

        if ($changed || $reminderDue) {
            // State is saved only once Slack accepts the message, so failures are retried.
            $slack->send("{$result->icon()} *" . Slack::escape($config->siteName) . "*: $result->message");
            file_put_contents($file, json_encode(['fingerprint' => $result->fingerprint, 'time' => time()])) !== false
                || throw new RuntimeException("cannot write $file");
        }

        if ($result->fingerprint === Result::ERROR) {
            throw new RuntimeException('the check could not be completed, see Slack');
        }

        // Only ping after a completed check, so a broken one raises the alarm.
        if ($config->heartbeatUrl !== '' && !Slack::request($config->heartbeatUrl)) {
            throw new RuntimeException('the heartbeat ping failed');
        }

        return $result->fingerprint === Result::CLEAN ? 'no known vulnerabilities' : 'vulnerabilities found, see Slack';
    }
}
