<?php

declare(strict_types=1);

namespace Sunnysideup\ComposerAuditAlert;

use RuntimeException;

/** Runs `composer audit` on what is installed in vendor/ and turns its report into a Result. */
final class Auditor
{
    private const MAX_LISTED = 15;
    private const RANK = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    public function __construct(private readonly Config $config)
    {
    }

    public function run(): Result
    {
        $file = "{$this->config->vendorDir()}/composer/installed.json";
        $installed = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($installed)) {
            return new Result(Result::ERROR, "cannot read `$file`, so it was not checked.");
        }

        [$output, $errors] = $this->composerAudit();

        // Composer exits non-zero for findings AND for errors, so judge by the JSON.
        $report = json_decode($output, true);
        if (!is_array($report) || !is_array($report['advisories'] ?? null)) {
            $detail = substr(trim($errors), -800) ?: 'Could not run Composer.';

            return new Result(Result::ERROR, "the audit failed, so it was not checked.\n```" . Slack::escape($detail) . '```');
        }

        $found = array_merge(...array_values(array_map('array_values', $report['advisories'])));

        return $found === []
            ? new Result(Result::CLEAN, 'checked, no known vulnerabilities.')
            : $this->describe($found, array_column($installed['packages'] ?? [], 'version', 'name'));
    }

    /** @return array{0: string, 1: string} stdout, stderr */
    private function composerAudit(): array
    {
        // www-data often has no writable home folder, so give Composer one.
        $env = getenv();
        if (!isset($env['COMPOSER_HOME']) && !is_writable($env['HOME'] ?? '')) {
            $env['COMPOSER_HOME'] = "{$this->config->stateDir}/composer";
        }

        $composer = str_ends_with($this->config->composer, '.phar')
            ? [PHP_BINARY, $this->config->composer]
            : [$this->config->composer];

        $errors = tmpfile() ?: throw new RuntimeException('cannot create a temporary file');
        $process = @proc_open(
            [
                ...$composer, 'audit', "--working-dir={$this->config->path}", '--no-dev',
                '--abandoned=ignore', '--format=json', '--no-interaction', '--no-plugins',
            ],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => $errors],
            $pipes,
            null,
            $env,
        );
        if (!is_resource($process)) {
            return ['', ''];
        }
        $output = (string) stream_get_contents($pipes[1]);
        proc_close($process);
        rewind($errors);

        return [$output, (string) stream_get_contents($errors)];
    }

    /**
     * @param list<array<string, mixed>> $found
     * @param array<string, string> $installed
     */
    private function describe(array $found, array $installed): Result
    {
        $rank = static fn(array $item): int => self::RANK[$item['severity'] ?? ''] ?? 4;
        usort($found, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        $count = count($found);
        $lines = ["$count known " . ($count === 1 ? 'vulnerability' : 'vulnerabilities')];
        foreach (array_slice($found, 0, self::MAX_LISTED) as $item) {
            $lines[] = '• *' . strtoupper($item['severity'] ?? 'unrated') . "* `{$item['packageName']}` "
                . ($installed[$item['packageName']] ?? '?') . ' - ' . Slack::escape($item['title'] ?? 'No title')
                . (empty($item['cve']) ? '' : " ({$item['cve']})")
                . (empty($item['link']) ? '' : " <{$item['link']}|details>");
        }
        if ($count > self::MAX_LISTED) {
            $lines[] = '…and ' . ($count - self::MAX_LISTED) . ' more';
        }

        $ids = array_column($found, 'advisoryId');
        sort($ids);

        return new Result(hash('sha256', implode(',', $ids)), implode("\n", $lines));
    }
}
