<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/donationCalls.php';

$callId = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($callId <= 0) {
    jsonResponse(
        false,
        'A valid call id is required',
        [],
        400
    );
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
        dc.status,
        dc.closes_at,
        dc.created_at,

        h.id AS hospital_id,
        h.name AS hospital_name,
        h.address,
        h.city,
        h.state,
        h.phone,
        h.email

    FROM donation_calls dc

    INNER JOIN hospitals h
        ON h.id = dc.hospital_id

    WHERE dc.id = ?
      AND h.status = 'Approved'
      AND h.state = 'Kano'

    LIMIT 1
");

$stmt->execute([$callId]);

$call = $stmt->fetch();

if (!$call) {
    jsonResponse(
        false,
        'Call for donation not found',
        [],
        404
    );
}

$call['units_needed'] = (int) $call['units_needed'];
$call['units_fulfilled'] = (int) $call['units_fulfilled'];

/*
 * A closed call is still readable by id so a donor following an old email
 * link is told why it is gone, rather than shown a bare 404.
 */
if ($call['status'] === 'Open') {
    $call['accepting_bookings'] = true;

} else {
    $call['accepting_bookings'] = false;
}

jsonResponse(
    true,
    'Call for donation retrieved successfully',
    [
        'call' => $call
    ]
);
