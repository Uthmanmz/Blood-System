<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../middleware/hospitalScope.php';

requireAuth();

requireRole([
    'organisation_admin'
]);

$hospitalId = requireHospitalScope();

$database = new Database();
$pdo = $database->connect();

/*
 * A seeker has no hospital of its own -- the only link is the requests
 * it has sent -- so this lists the seekers who have requested at the
 * selected hospital. The same seeker legitimately appears under more
 * than one hospital.
 */
$stmt = $pdo->prepare("
    SELECT
        u.id AS user_id,
        sp.id AS seeker_id,
        u.full_name,
        u.email,
        u.phone,
        u.account_status,

        sp.address,

        COUNT(br.id) AS request_count,
        MAX(br.created_at) AS last_request_at

    FROM seeker_profiles sp

    INNER JOIN users u
        ON u.id = sp.user_id

    INNER JOIN blood_requests br
        ON br.seeker_id = sp.id

    WHERE br.hospital_id = ?

    GROUP BY
        sp.id,
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.account_status,
        sp.address

    ORDER BY u.full_name ASC
");

$stmt->execute([
    $hospitalId
]);

$seekers = $stmt->fetchAll();

jsonResponse(
    true,
    'Hospital seekers retrieved successfully',
    [
        'hospital_id' => $hospitalId,
        'seekers' => $seekers
    ]
);
