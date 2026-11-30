<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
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
    'call_id',
    'status'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'Call id and a closing status are required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

$callId = (int) $data['call_id'];

if ($callId <= 0) {
    jsonResponse(
        false,
        'Invalid call id',
        [],
        400
    );
}

$status = trim((string) $data['status']);

if (!in_array($status, ['Cancelled', 'Fulfilled'], true)) {
    jsonResponse(
        false,
        'A call can only be closed as Cancelled or Fulfilled',
        [],
        400
    );
}

$database = new Database();
$pdo = $database->connect();

$stmt = $pdo->prepare("
    SELECT
        id,
        hospital_id,
        status,
        units_needed,
        units_fulfilled
    FROM donation_calls
    WHERE id = ?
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

/*
 * Scope is checked against the call's own hospital rather than the request,
 * so a hospital admin cannot close another hospital's call by guessing ids.
 */
if ((int) $call['hospital_id'] !== $hospitalId) {
    jsonResponse(
        false,
        'This call belongs to another hospital',
        [],
        403
    );
}

if ($call['status'] !== 'Open') {
    jsonResponse(
        false,
        'Only an open call can be closed',
        [
            'status' => $call['status']
        ],
        409
    );
}

$updateStmt = $pdo->prepare("
    UPDATE donation_calls
    SET status = ?,
        closed_at = NOW()
    WHERE id = ?
      AND status = 'Open'
");

$updateStmt->execute([
    $status,
    $callId
]);

if ($updateStmt->rowCount() === 0) {
    jsonResponse(
        false,
        'The call was already closed',
        [],
        409
    );
}

jsonResponse(
    true,
    $status === 'Cancelled'
        ? 'Call for donation cancelled'
        : 'Call for donation marked as fulfilled',
    [
        'call' => [
            'id' => $callId,
            'status' => $status,
            'units_needed' => (int) $call['units_needed'],
            'units_fulfilled' => (int) $call['units_fulfilled']
        ]
    ]
);
