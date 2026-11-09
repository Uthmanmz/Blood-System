<?php

/*
 * Work registered with afterResponse() runs only after the response has
 * been flushed to the client, and only when that response reports success.
 * It exists for slow side effects such as SMTP and SMS delivery: the caller
 * gets its answer immediately, and a slow or failing send can no longer make
 * a record that was already saved look like a failure.
 */

$GLOBALS['deferredAfterResponse'] = [];


function afterResponse(callable $callback): void
{
    $GLOBALS['deferredAfterResponse'][] = $callback;
}


function jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void
{
    http_response_code($statusCode);

    $payload = json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);

    $deferred = $success
        ? $GLOBALS['deferredAfterResponse']
        : [];

    if (empty($deferred)) {
        echo $payload;

        exit;
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Length: ' . strlen($payload));
    header('Connection: close');

    // Keep running after the client has gone away.
    ignore_user_abort(true);
    set_time_limit(0);

    // Release the session lock so a slow send cannot block this user's
    // next request.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    echo $payload;

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        flush();
    }

    foreach ($deferred as $callback) {
        try {
            $callback();

        } catch (Throwable $e) {

            /*
             * The response is already sent, so nothing may be echoed here.
             */
            error_log(
                'Deferred task failed: ' . $e->getMessage()
            );
        }
    }

    exit;
}
