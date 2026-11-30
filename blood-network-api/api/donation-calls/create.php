<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../helpers/notificationDelivery.php';
require_once __DIR__ . '/../../helpers/compatibility.php';
require_once __DIR__ . '/../../helpers/donationCalls.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../middleware/hospitalScope.php';
require_once __DIR__ . '/../../middleware/permission.php';

requireAuth();

requireRole([
    'hospital_admin',
    'personnel'
]);

$hospitalId = requireHospitalScope();

if ($_SESSION['role'] === 'personnel') {
    requirePermission('MANAGE_APPOINTMENTS');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(
        false,
        'Only POST requests are allowed',
        [],
        405
    );
}

$data = getJsonInput();

$missing = requiredFields($data, [
    'blood_group',
    'units_needed',
    'closes_at'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'Blood group, units needed and a closing date are required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

$bloodGroup = strtoupper(trim((string) $data['blood_group']));

if (!isValidBloodGroup($bloodGroup)) {
    jsonResponse(
        false,
        'Invalid blood group',
        [],
        400
    );
}

$unitsNeeded = (int) $data['units_needed'];

if ($unitsNeeded < 1 || $unitsNeeded > 20) {
    jsonResponse(
        false,
        'Units needed must be between 1 and 20',
        [],
        400
    );
}

$urgency = isset($data['urgency'])
    ? trim((string) $data['urgency'])
    : 'Routine';

if (!in_array($urgency, ['Routine', 'Urgent'], true)) {
    jsonResponse(
        false,
        'Urgency must be Routine or Urgent',
        [],
        400
    );
}

/*
|--------------------------------------------------------------------------
| CLOSING DATE
|--------------------------------------------------------------------------
|
| datetime-local sends "YYYY-MM-DDTHH:MM". Accept that as well as a plain
| MySQL datetime so the endpoint is usable from a form or a script.
|
*/

$closesRaw = str_replace(
    'T',
    ' ',
    trim((string) $data['closes_at'])
);

if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $closesRaw)) {
    $closesRaw .= ':00';
}

$closesAt = DateTimeImmutable::createFromFormat(
    'Y-m-d H:i:s',
    $closesRaw
);

if (
    $closesAt === false ||
    $closesAt->format('Y-m-d H:i:s') !== $closesRaw
) {
    jsonResponse(
        false,
        'Invalid closing date and time',
        [],
        400
    );
}

if ($closesAt <= new DateTimeImmutable()) {
    jsonResponse(
        false,
        'The closing date and time must be in the future',
        [],
        400
    );
}

$database = new Database();
$pdo = $database->connect();

/*
|--------------------------------------------------------------------------
| ONE OPEN CALL PER HOSPITAL AND BLOOD GROUP
|--------------------------------------------------------------------------
|
| A second open call for the same group would split the same donor pool
| across two cards. The existing call is returned instead so the caller
| can point at it.
|
*/

$existing = openCallFor($pdo, $hospitalId, $bloodGroup);

if ($existing !== null) {
    jsonResponse(
        true,
        'An open call for this blood group already exists',
        [
            'created' => false,
            'call' => [
                'id' => (int) $existing['id'],
                'blood_group' => $existing['blood_group'],
                'units_needed' => (int) $existing['units_needed'],
                'units_fulfilled' => (int) $existing['units_fulfilled'],
                'urgency' => $existing['urgency'],
                'status' => $existing['status'],
                'closes_at' => $existing['closes_at']
            ],
            'notified' => 0
        ],
        200
    );
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO donation_calls (
            hospital_id,
            blood_group,
            units_needed,
            urgency,
            source,
            status,
            closes_at,
            created_by
        )
        VALUES (
            ?,
            ?,
            ?,
            ?,
            'Hospital',
            'Open',
            ?,
            ?
        )
    ");

    $stmt->execute([
        $hospitalId,
        $bloodGroup,
        $unitsNeeded,
        $urgency,
        $closesAt->format('Y-m-d H:i:s'),
        (int) $_SESSION['user_id']
    ]);

    $callId = (int) $pdo->lastInsertId();

} catch (PDOException $e) {
    jsonResponse(
        false,
        'Unable to create the call for donation',
        [],
        500
    );
}

$call = [
    'id' => $callId,
    'hospital_id' => $hospitalId,
    'blood_group' => $bloodGroup,
    'units_needed' => $unitsNeeded,
    'urgency' => $urgency,
    'closes_at' => $closesAt->format('Y-m-d H:i:s')
];

$notified = 0;

try {
    $notified = queueCallNotifications($pdo, $call);

} catch (Throwable $e) {
    /*
     * The call itself is already saved. A failure to queue invitations must
     * not make the hospital think the call was not created.
     */
    error_log(
        "donation_call {$callId}: queueing invitations failed: " .
        $e->getMessage()
    );
}

if ($notified > 0) {
    $pendingStmt = $pdo->prepare("
        SELECT id
        FROM notifications
        WHERE donation_call_id = ?
          AND email_status = 'Pending'
        ORDER BY id
    ");

    $pendingStmt->execute([$callId]);

    $notificationIds = array_map(
        'intval',
        $pendingStmt->fetchAll(PDO::FETCH_COLUMN)
    );

    afterResponse(function () use ($pdo, $notificationIds) {
        foreach ($notificationIds as $notificationId) {
            try {
                deliverNotification($pdo, $notificationId);

            } catch (Throwable $e) {
                /*
                 * One bad address must not abandon the rest of the batch.
                 * deliverNotification() records its own failure on the row.
                 */
                error_log(
                    "donation invitation {$notificationId} failed: " .
                    $e->getMessage()
                );
            }

            // Stay well inside the SMTP provider's rate limits.
            usleep(200000);
        }
    });
}

jsonResponse(
    true,
    'Call for donation created successfully',
    [
        'created' => true,
        'notified' => $notified,
        'call' => [
            'id' => $callId,
            'blood_group' => $bloodGroup,
            'units_needed' => $unitsNeeded,
            'units_fulfilled' => 0,
            'urgency' => $urgency,
            'status' => 'Open',
            'closes_at' => $closesAt->format('Y-m-d H:i:s')
        ]
    ],
    201
);
