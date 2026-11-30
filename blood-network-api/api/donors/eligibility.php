<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/eligibility.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

requireAuth();

requireRole(['donor']);

$database = new Database();
$pdo = $database->connect();

$stmt = $pdo->prepare("
    SELECT
        id,
        blood_group
    FROM donor_profiles
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([
    $_SESSION['user_id']
]);

$donor = $stmt->fetch();

if (!$donor) {
    jsonResponse(
        false,
        'Donor profile not found',
        [],
        404
    );
}

$eligibility = isEligibleToDonate(
    $pdo,
    (int) $donor['id']
);

jsonResponse(
    true,
    'Donor eligibility retrieved successfully',
    [
        'blood_group' => $donor['blood_group'],
        'eligible' => $eligibility['eligible'],
        'last_donation_date' =>
            $eligibility['last_donation_date'],
        'next_eligible_date' =>
            $eligibility['next_eligible_date'],
        'reason' => $eligibility['reason'],
        'interval_days' => donationIntervalDays()
    ]
);
