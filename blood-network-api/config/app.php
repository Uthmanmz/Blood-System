<?php

/*
 * Committed defaults. Local overrides belong in app.local.php, which is
 * git-ignored, so a deployment URL never reaches version control.
 */

$config = [
    'frontend_url' => 'http://localhost:5173',
];

$localFile = __DIR__ . '/app.local.php';

if (is_file($localFile)) {
    $config = array_merge($config, require $localFile);
}

return $config;
