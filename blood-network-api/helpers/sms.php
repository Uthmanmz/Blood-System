<?php

function normalizeNigerianPhone(string $phone): string
{
    // Remove spaces, brackets, hyphens, etc.
    $phone = preg_replace('/[^0-9+]/', '', $phone);

    // +2348012345678 -> 2348012345678
    if (str_starts_with($phone, '+234')) {
        return substr($phone, 1);
    }

    // 08012345678 -> 2348012345678
    if (str_starts_with($phone, '0')) {
        return '234' . substr($phone, 1);
    }

    return $phone;
}


function sendSMS(
    string $phone,
    string $message
): array {

    $config = require __DIR__ . '/../config/sms.php';

    /*
     * eBulkSMS authenticates with an account username and API key
     * sent inside the request body, not a bearer token.
     */
    if (
        empty($config['username']) ||
        empty($config['api_key'])
    ) {
        return [
            'success' => false,
            'configured' => false,
            'message' => 'eBulkSMS username and API key are not configured'
        ];
    }

    $phone = normalizeNigerianPhone($phone);

    $payload = [
        'SMS' => [
            'auth' => [
                'username' => $config['username'],
                'apikey' => $config['api_key']
            ],

            'message' => [
                'sender' => $config['sender_id'],
                'messagetext' => $message,
                'flash' => $config['flash']
            ],

            'recipients' => [
                'gsm' => [
                    [
                        'msidn' => $phone,
                        'msgid' => '1'
                    ]
                ]
            ],

            'dndsender' => 0
        ]
    ];

    $url =
        rtrim($config['base_url'], '/') .
        '/sendsms.json';

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json'
        ],

        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $curlError = curl_error($ch);

    curl_close($ch);


    if ($curlError) {
        return [
            'success' => false,
            'configured' => true,
            'message' => $curlError
        ];
    }


    $result = json_decode(
        $response,
        true
    );

    $status = is_array($result)
        ? ($result['response']['status'] ?? null)
        : null;

    /*
     * A rejected request answers with a bare status string such as
     * AUTH_FAILURE instead of the JSON envelope, so fall back to the
     * raw body when no status field comes back.
     */
    if ($status === null) {
        $status = trim((string) $response);
    }


    if (
        $httpCode >= 200 &&
        $httpCode < 300 &&
        stripos($status, 'SUCCESS') !== false
    ) {
        return [
            'success' => true,
            'configured' => true,
            'message' => 'SMS sent successfully',
            'data' => $result['response'] ?? null
        ];
    }


    return [
        'success' => false,
        'configured' => true,
        'message' => $status !== ''
            ? $status
            : 'SMS sending failed',
        'response' => $result
    ];
}
