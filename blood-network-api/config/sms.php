<?php

/*
 * Committed defaults. Real credentials belong in sms.local.php,
 * which is git-ignored, so they never reach version control.
 */

$config = [
    'base_url' => 'https://api.ebulksms.com',
    'username' => '',
    'api_key' => '',
    'sender_id' => 'EVOLTRA',
    'flash' => '0',
];

$localFile = __DIR__ . '/sms.local.php';

if (is_file($localFile)) {
    $config = array_merge($config, require $localFile);
}

return $config;
