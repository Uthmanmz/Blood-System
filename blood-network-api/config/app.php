<?php

/*
 * Committed defaults. Local overrides belong in app.local.php, which is
 * git-ignored, so a deployment URL never reaches version control.
 */

$config = [
    'frontend_url' => 'http://localhost:5173',

    /*
     * A call for 2 units accepts up to 4 bookings. Overbooking absorbs
     * no-shows, which are common with volunteer donors, without turning
     * willing donors away at the door.
     */
    'overbook_factor' => 2,

    /*
     * Ceiling on a single call's email batch. The shared Gmail account has a
     * daily sending limit, and this is the first place it would bite.
     */
    'max_notify_per_call' => 200,
];

$localFile = __DIR__ . '/app.local.php';

if (is_file($localFile)) {
    $config = array_merge($config, require $localFile);
}

return $config;
