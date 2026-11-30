<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/compatibility.php';
require_once __DIR__ . '/../../helpers/donationCalls.php';

/*
 * Public. No session is read here, and nothing that could identify a patient,
 * a seeker or a donor is selected: a call posted from a blood request keeps
 * its patient name on the request, never on the call.
 */

$database = new Database();
$pdo = $database->connect();

expireStaleCalls($pdo);

$where = [
    "dc.status = 'Open'",
    'dc.closes_at > NOW()',
    "h.status = 'Approved'",
    "h.state = 'Kano'",
];

$params = [];


$bloodGroup = isset($_GET['blood_group'])
    ? strtoupper(trim((string) $_GET['blood_group']))
    : '';

if ($bloodGroup !== '') {
    if (!isValidBloodGroup($bloodGroup)) {
        jsonResponse(
            false,
            'Invalid blood group',
            [],
            400
        );
    }

    $where[] = 'dc.blood_group = ?';
    $params[] = $bloodGroup;
}


$city = isset($_GET['city'])
    ? trim((string) $_GET['city'])
    : '';

if ($city !== '') {
    $where[] = 'h.city = ?';
    $params[] = $city;
}


$limit = isset($_GET['limit'])
    ? (int) $_GET['limit']
    : 50;

if ($limit < 1) {
    $limit = 50;
}

if ($limit > 100) {
    $limit = 100;
}


/*
 * The limit is interpolated rather than bound: with emulated prepares off,
 * MySQL rejects a placeholder in LIMIT. $limit is an int above, so there is
 * nothing here that could carry SQL.
 */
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
        h.city,
        h.state

    FROM donation_calls dc

    INNER JOIN hospitals h
        ON h.id = dc.hospital_id

    WHERE " . implode(' AND ', $where) . "

    ORDER BY
        FIELD(dc.urgency, 'Urgent', 'Routine'),
        dc.closes_at ASC

    LIMIT {$limit}
");

$stmt->execute($params);

$calls = $stmt->fetchAll();

foreach ($calls as &$call) {
    $call['units_needed'] = (int) $call['units_needed'];
    $call['units_fulfilled'] = (int) $call['units_fulfilled'];
}

unset($call);

jsonResponse(
    true,
    'Open calls for donation retrieved successfully',
    [
        'calls' => $calls,
        'count' => count($calls)
    ]
);
