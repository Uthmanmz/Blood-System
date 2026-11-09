<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';

function requireHospitalScope(): int
{
    /*
     * An organisation admin has no hospital of its own, so it names one
     * per request instead of falling through to the session below.
     */
    if (
        ($_SESSION['role'] ?? null) ===
        'organisation_admin'
    ) {
        return requireOrganisationHospitalScope();
    }

    if (
        !isset($_SESSION['role']) ||
        !in_array(
            $_SESSION['role'],
            ['hospital_admin', 'personnel'],
            true
        )
    ) {
        jsonResponse(
            false,
            'Hospital access is not allowed for this account',
            [],
            403
        );
    }

    if (empty($_SESSION['hospital_id'])) {
        jsonResponse(
            false,
            'No hospital is assigned to this account',
            [],
            403
        );
    }

    $hospitalId = (int) $_SESSION['hospital_id'];

    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT
            id,
            status
        FROM hospitals
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $hospitalId
    ]);

    $hospital = $stmt->fetch();

    if (!$hospital) {
        jsonResponse(
            false,
            'Assigned hospital was not found',
            [],
            403
        );
    }

    if ($hospital['status'] !== 'Approved') {
        jsonResponse(
            false,
            'Your hospital is currently not approved for system operations',
            [
                'hospital_status' => $hospital['status']
            ],
            403
        );
    }

    return $hospitalId;
}


/*
 * The hospital a personnel member belongs to. An organisation admin is
 * not tied to one, so its edit is scoped to the target person's own
 * hospital rather than anything it sends. Everyone else keeps their own
 * assigned hospital.
 */
function resolvePersonnelScope(
    PDO $pdo,
    int $personnelUserId
): int {

    if (
        ($_SESSION['role'] ?? null) !==
        'organisation_admin'
    ) {
        return requireHospitalScope();
    }

    $stmt = $pdo->prepare("
        SELECT
            hospital_id
        FROM users
        WHERE id = ?
          AND role = 'personnel'
        LIMIT 1
    ");

    $stmt->execute([
        $personnelUserId
    ]);

    $personnel = $stmt->fetch();

    if (
        !$personnel ||
        $personnel['hospital_id'] === null
    ) {
        jsonResponse(
            false,
            'Personnel not found',
            [],
            404
        );
    }

    return (int) $personnel['hospital_id'];
}


/*
 * The hospital an organisation admin is acting on, taken from the request
 * rather than the session. Only this role may name a hospital: every other
 * caller keeps using its own assignment above, so a hospital admin that
 * supplies a hospital_id is ignored rather than trusted.
 *
 * Unlike the session path this does not require the hospital to be
 * approved, so an admin can still inspect a suspended or rejected one.
 */
function requireOrganisationHospitalScope(): int
{
    if (
        ($_SERVER['REQUEST_METHOD'] ?? 'GET') ===
        'GET'
    ) {
        $hospitalId = (int) (
            $_GET['hospital_id'] ?? 0
        );
    } else {
        $data = getJsonInput();

        $hospitalId = (int) (
            $data['hospital_id'] ?? 0
        );
    }

    if ($hospitalId <= 0) {
        jsonResponse(
            false,
            'A valid hospital_id is required',
            [],
            400
        );
    }

    $database = new Database();
    $pdo = $database->connect();

    $stmt = $pdo->prepare("
        SELECT
            id
        FROM hospitals
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $hospitalId
    ]);

    if (!$stmt->fetch()) {
        jsonResponse(
            false,
            'Hospital not found',
            [],
            404
        );
    }

    return $hospitalId;
}