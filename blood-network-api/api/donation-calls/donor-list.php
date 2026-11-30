<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/compatibility.php';
require_once __DIR__ . '/../../helpers/eligibility.php';
require_once __DIR__ . '/../../helpers/donationCalls.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

requireAuth();

requireRole(['donor']);

$database = new Database();
$pdo = $database->connect();

$donorStmt = $pdo->prepare("
    SELECT
        d.id AS donor_id,
        d.blood_group
    FROM donor_profiles d
    WHERE d.user_id = ?
    LIMIT 1
");

$donorStmt->execute([
    $_SESSION['user_id']
]);

$donor = $donorStmt->fetch();

if (!$donor) {
    jsonResponse(
        false,
        'Donor profile not found',
        [],
        404
    );
}

$donorId = (int) $donor['donor_id'];
$donorGroup = $donor['blood_group'];

expireStaleCalls($pdo);

/*
 * The calls this donor can actually serve. compatibleDonorGroups() reads the
 * other direction — "who can give to X" — so the recipient groups are built
 * by asking which calls the donor's own group is allowed to give to.
 */
$servableGroups = array_values(
    array_filter(
        bloodGroupList(),
        fn ($recipientGroup) => canDonateTo($donorGroup, $recipientGroup)
    )
);

if (empty($servableGroups)) {
    jsonResponse(
        true,
        'Open calls for donation retrieved successfully',
        [
            'donor_blood_group' => $donorGroup,
            'calls' => []
        ]
    );
}

$placeholders = implode(
    ',',
    array_fill(0, count($servableGroups), '?')
);

$stmt = $pdo->prepare("
    SELECT
        dc.id,
        dc.blood_group,
        dc.units_needed,
        dc.units_fulfilled,
        dc.urgency,
        dc.closes_at,

        h.id AS hospital_id,
        h.name AS hospital_name,
        h.address,
        h.city,

        (
            SELECT COUNT(*)
            FROM appointments a
            WHERE a.donation_call_id = dc.id
              AND a.status = 'Scheduled'
        ) AS booked_count,

        (
            SELECT COUNT(*)
            FROM appointments a
            WHERE a.donation_call_id = dc.id
              AND a.donor_id = ?
              AND a.status = 'Scheduled'
        ) AS my_bookings

    FROM donation_calls dc

    INNER JOIN hospitals h
        ON h.id = dc.hospital_id

    WHERE dc.status = 'Open'
      AND dc.closes_at > NOW()
      AND h.status = 'Approved'
      AND h.state = 'Kano'
      AND dc.blood_group IN ({$placeholders})

    ORDER BY
        FIELD(dc.urgency, 'Urgent', 'Routine'),
        dc.closes_at ASC
");

$stmt->execute(
    array_merge([$donorId], $servableGroups)
);

$calls = $stmt->fetchAll();

$eligibility = isEligibleToDonate($pdo, $donorId);

$config = require __DIR__ . '/../../config/app.php';

$overbookFactor = (int) ($config['overbook_factor'] ?? 2);

foreach ($calls as &$call) {
    $call['units_needed'] = (int) $call['units_needed'];
    $call['units_fulfilled'] = (int) $call['units_fulfilled'];
    $call['booked_count'] = (int) $call['booked_count'];
    $call['already_booked'] =
        (int) $call['my_bookings'] > 0;

    unset($call['my_bookings']);

    $call['eligible'] = $eligibility['eligible'];
    $call['next_eligible_date'] =
        $eligibility['next_eligible_date'];

    $call['fully_booked'] =
        $call['booked_count'] >=
        $call['units_needed'] * $overbookFactor;

    $call['can_respond'] =
        $call['eligible'] &&
        !$call['already_booked'] &&
        !$call['fully_booked'];
}

unset($call);

jsonResponse(
    true,
    'Open calls for donation retrieved successfully',
    [
        'donor_blood_group' => $donorGroup,
        'eligibility' => $eligibility,
        'calls' => $calls
    ]
);
