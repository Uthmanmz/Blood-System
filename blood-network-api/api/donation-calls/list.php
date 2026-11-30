<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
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

$database = new Database();
$pdo = $database->connect();

expireStaleCalls($pdo);

$stmt = $pdo->prepare("
    SELECT
        dc.id,
        dc.blood_group,
        dc.units_needed,
        dc.units_fulfilled,
        dc.urgency,
        dc.source,
        dc.status,
        dc.closes_at,
        dc.closed_at,
        dc.created_at,

        (
            SELECT COUNT(*)
            FROM appointments a
            WHERE a.donation_call_id = dc.id
              AND a.status = 'Scheduled'
        ) AS booked_count,

        (
            SELECT COUNT(*)
            FROM notifications n
            WHERE n.donation_call_id = dc.id
              AND n.email_status = 'Sent'
        ) AS emails_sent,

        (
            SELECT COUNT(*)
            FROM notifications n
            WHERE n.donation_call_id = dc.id
              AND n.email_status = 'Failed'
        ) AS emails_failed,

        (
            SELECT COUNT(*)
            FROM notifications n
            WHERE n.donation_call_id = dc.id
              AND n.email_status = 'Pending'
        ) AS emails_pending

    FROM donation_calls dc

    WHERE dc.hospital_id = ?

    ORDER BY
        FIELD(dc.status, 'Open', 'Fulfilled', 'Cancelled', 'Expired'),
        dc.created_at DESC
");

$stmt->execute([$hospitalId]);

$calls = $stmt->fetchAll();

foreach ($calls as &$call) {
    $call['units_needed'] = (int) $call['units_needed'];
    $call['units_fulfilled'] = (int) $call['units_fulfilled'];
    $call['booked_count'] = (int) $call['booked_count'];
    $call['emails_sent'] = (int) $call['emails_sent'];
    $call['emails_failed'] = (int) $call['emails_failed'];
    $call['emails_pending'] = (int) $call['emails_pending'];
}

unset($call);

jsonResponse(
    true,
    'Donation calls retrieved successfully',
    [
        'hospital_id' => $hospitalId,
        'calls' => $calls
    ]
);
