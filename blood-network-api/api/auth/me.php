<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';

if (!isset($_SESSION['user_id'])) {
    jsonResponse(
        false,
        'Not authenticated',
        [],
        401
    );
}

$database = new Database();
$pdo = $database->connect();

$stmt = $pdo->prepare("
    SELECT
        must_change_password
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $_SESSION['user_id']
]);

$account = $stmt->fetch();

jsonResponse(
    true,
    'Authenticated user found',
    [
        'user' => [
            'id' => $_SESSION['user_id'],
            'role' => $_SESSION['role'],
            'hospital_id' => $_SESSION['hospital_id'],
            'must_change_password' => $account
                ? (int) $account['must_change_password'] === 1
                : false
        ]
    ]
);
