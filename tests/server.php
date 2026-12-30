<?php

// Stands in for Slack and the heartbeat service: logs what it receives.
$dir = getenv('TEST_DIR');
if ($_SERVER['REQUEST_URI'] === '/slack') {
    if (is_file("$dir/slack-down")) {
        http_response_code(500);
        return;
    }
    $text = json_decode((string) file_get_contents('php://input'), true)['text'];
} else {
    $text = 'HEARTBEAT';
}
file_put_contents("$dir/log", $text . "\n", FILE_APPEND);
