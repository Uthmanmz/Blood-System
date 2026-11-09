<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';

/*
 * Deliberately does not call requireAuth(): a hospital with a temporary
 * password is blocked from every other endpoint, and this is the one that
 * clears that block.
 */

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
    'new_password'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'A new password is required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

$newPassword = (string) $data['new_password'];

$token = isset($data['token'])
    ? trim((string) $data['token'])
    : '';

$temporaryPassword = isset($data['temporary_password'])
    ? (string) $data['temporary_password']
    : '';

$currentPassword = isset($data['current_password'])
    ? (string) $data['current_password']
    : '';

if (strlen($newPassword) < 8) {
    jsonResponse(
        false,
        'Password must be at least 8 characters',
        [],
        400
    );
}

$database = new Database();
$pdo = $database->connect();


/*
 * Identity is proven either by the emailed token plus the temporary
 * password, or by the session plus the current password.
 */
if ($token !== '') {

    $stmt = $pdo->prepare("
        SELECT
            prt.user_id,
            u.password_hash

        FROM password_reset_tokens prt

        INNER JOIN users u
            ON u.id = prt.user_id

        WHERE prt.token_hash = ?
          AND prt.used_at IS NULL
          AND prt.expires_at > NOW()

        LIMIT 1
    ");

    $stmt->execute([
        hash('sha256', $token)
    ]);

    $record = $stmt->fetch();

    if (!$record) {
        jsonResponse(
            false,
            'This reset link is invalid or has expired',
            [],
            400
        );
    }

    if (
        !password_verify(
            $temporaryPassword,
            $record['password_hash']
        )
    ) {
        jsonResponse(
            false,
            'The temporary password is not correct',
            [],
            401
        );
    }

    $userId = (int) $record['user_id'];

} else {

    if (!isset($_SESSION['user_id'])) {
        jsonResponse(
            false,
            'Authentication required',
            [],
            401
        );
    }

    $userId = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare("
        SELECT
            password_hash
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $userId
    ]);

    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(
            false,
            'Account not found',
            [],
            404
        );
    }

    if (
        !password_verify(
            $currentPassword,
            $user['password_hash']
        )
    ) {
        jsonResponse(
            false,
            'The current password is not correct',
            [],
            401
        );
    }
}


$update = $pdo->prepare("
    UPDATE users
    SET
        password_hash = ?,
        must_change_password = 0
    WHERE id = ?
");

$update->execute([
    password_hash(
        $newPassword,
        PASSWORD_DEFAULT
    ),
    $userId
]);


/*
 * Burn every outstanding link once the password has been changed.
 */
$clear = $pdo->prepare("
    UPDATE password_reset_tokens
    SET used_at = NOW()
    WHERE user_id = ?
      AND used_at IS NULL
");

$clear->execute([
    $userId
]);

jsonResponse(
    true,
    'Password updated successfully. You can now log in.',
    [
        'user_id' => $userId
    ]
);
