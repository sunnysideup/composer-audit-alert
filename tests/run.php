<?php

/**
 * End-to-end tests with a fake Composer and a fake Slack. Nothing leaves this machine.
 * Run with: composer test
 */

declare(strict_types=1);

$dir = sys_get_temp_dir() . '/composer-audit-alert-' . bin2hex(random_bytes(6));
$state = "$dir/.composer-audit-alert/last.json";
mkdir("$dir/vendor/composer", 0700, true);
file_put_contents("$dir/composer.json", '{}');
file_put_contents("$dir/vendor/composer/installed.json", '{"packages":[{"name":"a/b","version":"1.2.3"}]}');

$port = random_int(20000, 60000);
file_put_contents("$dir/.env", <<<ENV
    OTHER="something (odd"
    AUDIT_ALERT_SLACK_WEBHOOK="http://127.0.0.1:$port/slack"
    AUDIT_ALERT_SITE_NAME='Kate & Co' # a comment
    AUDIT_ALERT_HEARTBEAT_URL=http://127.0.0.1:$port/beat
    ENV);

$env = ['TEST_DIR' => $dir, 'AUDIT_ALERT_COMPOSER' => __DIR__ . '/fake-composer', 'NO_PROXY' => '127.0.0.1', 'no_proxy' => '127.0.0.1'] + getenv();
$null = ['file', '/dev/null', 'w'];
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/server.php'], [1 => $null, 2 => $null], $pipes, null, $env);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

$failures = 0;

/** @return array{0: int, 1: string} exit code, everything sent to Slack and the heartbeat */
$run = static function (string $audit, string ...$args) use ($dir, $env, $null): array {
    file_put_contents("$dir/log", '');
    $process = proc_open(
        [PHP_BINARY, __DIR__ . '/../bin/composer-audit-alert', "--path=$dir", ...$args],
        [1 => $null, 2 => $null],
        $pipes,
        null,
        ['FAKE_AUDIT' => $audit] + $env,
    );

    return [proc_close($process), (string) file_get_contents("$dir/log")];
};

$check = static function (string $name, array $actual, int $exit, string ...$contains) use (&$failures): void {
    [$code, $log] = $actual;
    $ok = $code === $exit && ($contains !== [] || $log === '');
    foreach ($contains as $text) {
        $ok = $ok && str_contains($log, $text);
    }
    echo ($ok ? 'ok    ' : 'FAIL  ') . $name . "\n";
    if (!$ok) {
        $failures++;
        echo "      exit $code, received: $log\n";
    }
};

$advisories = static function (int $count): string {
    $items = [];
    for ($i = 1; $i <= $count; $i++) {
        $items[] = [
            'advisoryId' => "PKSA-$i", 'packageName' => 'a/b', 'title' => "Bad <thing> $i", 'cve' => "CVE-$i",
            'link' => 'https://example.com', 'severity' => $i === 1 ? 'low' : 'critical',
        ];
    }

    return json_encode(['advisories' => ['a/b' => $items]]);
};
$clean = '{"advisories":[]}';

$dry = static function (string $audit) use ($dir, $env): array {
    $env = ['FAKE_AUDIT' => $audit] + $env;
    $process = proc_open([PHP_BINARY, __DIR__ . '/../bin/composer-audit-alert', "--path=$dir", '--dry-run'], [1 => ['pipe', 'w']], $pipes, null, $env);
    $output = (string) stream_get_contents($pipes[1]);

    return [proc_close($process), $output];
};
file_put_contents("$dir/log", '');
$check('dry run shows findings', $dry($advisories(2)), 0, 'Kate & Co: 2 known vulnerabilities', 'CRITICAL a/b 1.2.3 - Bad <thing> 2 (CVE-2)');
$check('dry run shows all clear', $dry($clean), 0, 'no known vulnerabilities');
$check('dry run sends and saves nothing', [is_file($state) ? 1 : 0, (string) file_get_contents("$dir/log")], 0);

$check('test message', $run($clean, '--test'), 0, 'test from *Kate &amp; Co*');

$first = $run($clean);
$check('clean from the start says nothing', [$first[0], str_replace("HEARTBEAT\n", '', $first[1])], 0);
$check('heartbeat is sent', $first, 0, 'HEARTBEAT');

touch("$dir/slack-down");
$check('Slack down is an error', $run($advisories(2)), 1);
unlink("$dir/slack-down");

$found = $run($advisories(2));
$check('alert is retried', $found, 0, '2 known vulnerabilities', '`a/b` 1.2.3 - Bad &lt;thing&gt; 1 (CVE-1)');
$check('worst comes first', [strpos($found[1], 'CRITICAL') < strpos($found[1], 'LOW') ? 0 : 1, 'x'], 0, 'x');

$same = $run($advisories(2));
$check('no repeat when nothing changed', [$same[0], str_replace("HEARTBEAT\n", '', $same[1])], 0);

file_put_contents($state, json_encode(['time' => 1] + json_decode((string) file_get_contents($state), true)));
$check('reminder after a week', $run($advisories(2)), 0, '2 known vulnerabilities');
$check('new finding alerts again', $run($advisories(17)), 0, '17 known vulnerabilities', '…and 2 more');

$failed = $run('fail');
$check('failed audit warns', $failed, 1, 'the audit failed', '&lt;packagist.org&gt;');
$check('failed audit skips the heartbeat', [str_contains($failed[1], 'HEARTBEAT') ? 1 : 0, 'x'], 0, 'x');
$check('all clear', $run($clean), 0, 'checked, no known vulnerabilities');

rename("$dir/vendor", "$dir/gone");
$check('missing vendor folder warns', $run($clean), 1, 'cannot read');

proc_terminate($server);
echo $failures === 0 ? "\nAll passed.\n" : "\n$failures failed.\n";
exit($failures === 0 ? 0 : 1);
