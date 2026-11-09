<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

requireAuth();
requireRole(['organisation_admin']);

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
    'user_id',
    'status'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'User ID and status are required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

$userId = (int) $data['user_id'];
$status = trim($data['status']);

$allowedStatuses = [
    'Active',
    'Disabled'
];

if (!in_array($status, $allowedStatuses, true)) {
    jsonResponse(
        false,
        'Status must be Active or Disabled',
        [],
        400
    );
}

$database = new Database();
$pdo = $database->connect();

/*
 * Donors and seekers only, enforced in the query rather than by a role
 * check above it: this is what stops an organisation admin disabling
 * itself or any other administrator's account.
 */
$check = $pdo->prepare("
    SELECT
        id,
        full_name,
        role,
        account_status
    FROM users
    WHERE id = ?
      AND role IN ('donor', 'seeker')
    LIMIT 1
");

$check->execute([
    $userId
]);

$account = $check->fetch();

if (!$account) {
    jsonResponse(
        false,
        'Account not found or cannot be moderated',
        [],
        404
    );
}

$update = $pdo->prepare("
    UPDATE users
    SET account_status = ?
    WHERE id = ?
      AND role IN ('donor', 'seeker')
");

$update->execute([
    $status,
    $userId
]);

jsonResponse(
    true,
    $status === 'Disabled'
        ? 'Account disabled successfully'
        : 'Account activated successfully',
    [
        'user_id' => $userId,
        'full_name' => $account['full_name'],
        'role' => $account['role'],
        'status' => $status
    ]
);
