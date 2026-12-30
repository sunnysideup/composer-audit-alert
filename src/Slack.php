<?php

declare(strict_types=1);

namespace Sunnysideup\ComposerAuditAlert;

use RuntimeException;

final class Slack
{
    public function __construct(private readonly string $webhook)
    {
    }

    public function send(string $text): void
    {
        self::request($this->webhook, ['text' => $text]) || throw new RuntimeException('Slack did not accept the message');
    }

    /** Slack needs these three characters escaped. */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    /** Turns a Slack message into something readable in a terminal. */
    public static function toPlainText(string $text): string
    {
        $text = (string) preg_replace('/<([^|>]+)\|[^>]*>/', "\n    $1", $text);

        return str_replace(['*', '`', '&lt;', '&gt;', '&amp;'], ['', '', '<', '>', '&'], $text);
    }

    /** @param array<string, mixed>|null $json Sent as a POST when given */
    public static function request(string $url, ?array $json = null): bool
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20]);
        if ($json !== null) {
            curl_setopt_array($curl, [
                CURLOPT_POSTFIELDS => json_encode($json, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
        }
        $ok = curl_exec($curl) !== false;
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return $ok && $status >= 200 && $status < 300;
    }
}
