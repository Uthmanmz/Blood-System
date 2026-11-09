<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../middleware/hospitalScope.php';
require_once __DIR__ . '/../../middleware/permission.php';

requireAuth();
requireRole(['personnel']);

$hospitalId = requireHospitalScope();

requirePermission('MANAGE_INVENTORY');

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
    'blood_unit_id',
    'status'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'Blood unit ID and status are required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

$bloodUnitId = (int) $data['blood_unit_id'];
$status = trim($data['status']);

/*
 * Which statuses a unit may move to, and from where. Discarded is not
 * listed: discard.php handles it and requires a reason.
 */
$allowedTransitions = [
    'Reserved' => ['Available'],
    'Issued' => ['Available', 'Reserved'],
    'Expired' => ['Available', 'Reserved'],
];

if (!isset($allowedTransitions[$status])) {
    jsonResponse(
        false,
        'Status must be Reserved, Issued or Expired',
        [
            'allowed_statuses' => array_keys(
                $allowedTransitions
            )
        ],
        400
    );
}

$database = new Database();
$pdo = $database->connect();

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            id,
            unit_code,
            status

        FROM blood_units

        WHERE id = ?
          AND hospital_id = ?

        LIMIT 1

        FOR UPDATE
    ");

    $stmt->execute([
        $bloodUnitId,
        $hospitalId
    ]);

    $unit = $stmt->fetch();

    if (!$unit) {
        $pdo->rollBack();

        jsonResponse(
            false,
            'Blood unit not found in your hospital',
            [],
            404
        );
    }

    if (
        !in_array(
            $unit['status'],
            $allowedTransitions[$status],
            true
        )
    ) {
        $pdo->rollBack();

        jsonResponse(
            false,
            'A ' . $unit['status'] . ' blood unit cannot be marked as ' . $status,
            [
                'current_status' => $unit['status'],
                'allowed_from' => $allowedTransitions[$status]
            ],
            400
        );
    }

    $oldStatus = $unit['status'];

    $updateStmt = $pdo->prepare("
        UPDATE blood_units

        SET status = ?

        WHERE id = ?
          AND hospital_id = ?
    ");

    $updateStmt->execute([
        $status,
        $bloodUnitId,
        $hospitalId
    ]);

    $historyStmt = $pdo->prepare("
        INSERT INTO blood_unit_history (
            blood_unit_id,
            old_status,
            new_status,
            changed_by,
            note
        )
        VALUES (
            ?,
            ?,
            ?,
            ?,
            ?
        )
    ");

    $historyStmt->execute([
        $bloodUnitId,
        $oldStatus,
        $status,
        $_SESSION['user_id'],
        'Status changed from ' . $oldStatus . ' to ' . $status
    ]);

    $pdo->commit();

    jsonResponse(
        true,
        'Blood unit marked as ' . $status,
        [
            'blood_unit_id' => $bloodUnitId,
            'unit_code' => $unit['unit_code'],
            'previous_status' => $oldStatus,
            'status' => $status
        ]
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonResponse(
        false,
        'Unable to update blood unit status',
        [],
        500
    );
}
