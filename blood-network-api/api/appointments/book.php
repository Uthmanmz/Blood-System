<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../helpers/notificationDelivery.php';
require_once __DIR__ . '/../../helpers/compatibility.php';
require_once __DIR__ . '/../../helpers/eligibility.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

requireAuth();
requireRole(['donor']);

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
    'appointment_date',
    'appointment_time'
]);

if (!empty($missing)) {
    jsonResponse(
        false,
        'Appointment date and time are required',
        [
            'missing_fields' => $missing
        ],
        400
    );
}

/*
 * A donor may no longer book against a hospital of their own choosing.
 * Every appointment answers a call, which is what ties the booking to a
 * blood group, a hospital and a real shortage.
 */
if (
    !isset($data['donation_call_id']) ||
    (int) $data['donation_call_id'] <= 0
) {
    jsonResponse(
        false,
        'Appointments must be made from an open call for donation',
        [],
        422
    );
}

$callId = (int) $data['donation_call_id'];

$appointmentDate = trim($data['appointment_date']);
$appointmentTime = trim($data['appointment_time']);

$note = isset($data['note'])
    ? trim($data['note'])
    : null;
$deliveryChannel = isset($data['delivery_channel'])
    ? trim($data['delivery_channel'])
    : 'Both';

$allowedChannels = [
    'SMS',
    'Email',
    'Both'
];

if (!in_array($deliveryChannel, $allowedChannels, true)) {
    jsonResponse(
        false,
        'Delivery channel must be SMS, Email or Both',
        [],
        400
    );
}


/*
|--------------------------------------------------------------------------
| VALIDATE DATE
|--------------------------------------------------------------------------
*/

$dateObject = DateTime::createFromFormat(
    'Y-m-d',
    $appointmentDate
);

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $appointmentDate
) {
    jsonResponse(
        false,
        'Invalid appointment date',
        [],
        400
    );
}


/*
|--------------------------------------------------------------------------
| VALIDATE TIME
|--------------------------------------------------------------------------
*/

if (!preg_match('/^\d{2}:\d{2}$/', $appointmentTime)) {
    jsonResponse(
        false,
        'Invalid appointment time',
        [],
        400
    );
}

[$hour, $minute] = array_map(
    'intval',
    explode(':', $appointmentTime)
);

if (
    $hour < 0 ||
    $hour > 23 ||
    $minute < 0 ||
    $minute > 59
) {
    jsonResponse(
        false,
        'Invalid appointment time',
        [],
        400
    );
}


/*
|--------------------------------------------------------------------------
| ALLOWED BOOKING HOURS: 7AM - 10PM
|--------------------------------------------------------------------------
*/

$totalMinutes = ($hour * 60) + $minute;

$openingTime = 7 * 60;
$closingTime = 22 * 60;

if (
    $totalMinutes < $openingTime ||
    $totalMinutes > $closingTime
) {
    jsonResponse(
        false,
        'Appointments can only be booked between 7:00 AM and 10:00 PM',
        [],
        400
    );
}


/*
|--------------------------------------------------------------------------
| APPOINTMENT MUST BE IN THE FUTURE
|--------------------------------------------------------------------------
*/

$appointmentDateTime = DateTime::createFromFormat(
    'Y-m-d H:i',
    $appointmentDate . ' ' . $appointmentTime
);

$now = new DateTime();

if ($appointmentDateTime <= $now) {
    jsonResponse(
        false,
        'Appointment date and time must be in the future',
        [],
        400
    );
}


$database = new Database();
$pdo = $database->connect();


/*
|--------------------------------------------------------------------------
| GET LOGGED-IN DONOR PROFILE
|--------------------------------------------------------------------------
|
| The donor's own hospital is no longer needed to book: the hospital comes
| from the call below. The registration hospital is only read, never
| required, so a donor whose hospital was cleared can still respond.
|
*/

$donorStmt = $pdo->prepare("
    SELECT
        d.id AS donor_id,
        d.blood_group,
        d.registration_hospital_id,

        u.id AS user_id,
        u.full_name,
        u.email,
        u.phone

    FROM donor_profiles d

    INNER JOIN users u
        ON u.id = d.user_id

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


/*
|--------------------------------------------------------------------------
| THE CALL BEING ANSWERED
|--------------------------------------------------------------------------
*/

$callStmt = $pdo->prepare("
    SELECT
        dc.id,
        dc.hospital_id,
        dc.blood_group,
        dc.units_needed,
        dc.status,
        dc.closes_at,

        h.name AS hospital_name,
        h.status AS hospital_status

    FROM donation_calls dc

    INNER JOIN hospitals h
        ON h.id = dc.hospital_id

    WHERE dc.id = ?

    LIMIT 1
");

$callStmt->execute([$callId]);

$call = $callStmt->fetch();

if (!$call) {
    jsonResponse(
        false,
        'Call for donation not found',
        [],
        404
    );
}

if ($call['status'] !== 'Open') {
    jsonResponse(
        false,
        'This call is no longer open',
        [
            'status' => $call['status']
        ],
        422
    );
}

if (strtotime($call['closes_at']) < time()) {
    jsonResponse(
        false,
        'This call has already closed',
        [],
        422
    );
}

if ($call['hospital_status'] !== 'Approved') {
    jsonResponse(
        false,
        'This hospital is not currently accepting donations',
        [],
        403
    );
}

if (!canDonateTo($donor['blood_group'], $call['blood_group'])) {
    jsonResponse(
        false,
        'Your blood group cannot be used for this call',
        [
            'donor_blood_group' => $donor['blood_group'],
            'call_blood_group' => $call['blood_group']
        ],
        422
    );
}

$eligibility = isEligibleToDonate($pdo, $donorId);

if (!$eligibility['eligible']) {
    jsonResponse(
        false,
        $eligibility['reason'],
        [
            'eligible' => false,
            'next_eligible_date' =>
                $eligibility['next_eligible_date'],
            'last_donation_date' =>
                $eligibility['last_donation_date']
        ],
        422
    );
}


/*
|--------------------------------------------------------------------------
| ONE BOOKING PER DONOR PER CALL
|--------------------------------------------------------------------------
*/

$existingStmt = $pdo->prepare("
    SELECT id
    FROM appointments
    WHERE donor_id = ?
      AND donation_call_id = ?
      AND status = 'Scheduled'
    LIMIT 1
");

$existingStmt->execute([$donorId, $callId]);

if ($existingStmt->fetch()) {
    jsonResponse(
        false,
        'You have already booked this call',
        [],
        409
    );
}


/*
|--------------------------------------------------------------------------
| PREVENT TWO APPOINTMENTS ON THE SAME DATE
|--------------------------------------------------------------------------
*/

$duplicateStmt = $pdo->prepare("
    SELECT id
    FROM appointments
    WHERE donor_id = ?
      AND appointment_date = ?
      AND status = 'Scheduled'
    LIMIT 1
");

$duplicateStmt->execute([
    $donorId,
    $appointmentDate
]);

if ($duplicateStmt->fetch()) {
    jsonResponse(
        false,
        'You already have a scheduled appointment on this date',
        [],
        409
    );
}


/*
|--------------------------------------------------------------------------
| CAPACITY, THEN BOOKING
|--------------------------------------------------------------------------
|
| Overbooking absorbs no-shows. The recount and the insert share one
| transaction with the call row locked, so two donors booking at the same
| moment cannot both slip past the last place.
|
*/

$config = require __DIR__ . '/../../config/app.php';

$overbookFactor = (int) ($config['overbook_factor'] ?? 2);

$capacity = (int) $call['units_needed'] * $overbookFactor;

$hospitalId = (int) $call['hospital_id'];

try {
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare("
        SELECT status, closes_at
        FROM donation_calls
        WHERE id = ?
        FOR UPDATE
    ");

    $lockStmt->execute([$callId]);

    $locked = $lockStmt->fetch();

    if (
        !$locked ||
        $locked['status'] !== 'Open' ||
        strtotime($locked['closes_at']) < time()
    ) {
        $pdo->rollBack();

        jsonResponse(
            false,
            'This call is no longer open',
            [],
            409
        );
    }

    $countStmt = $pdo->prepare("
        SELECT COUNT(*) AS booked
        FROM appointments
        WHERE donation_call_id = ?
          AND status = 'Scheduled'
    ");

    $countStmt->execute([$callId]);

    if ((int) $countStmt->fetchColumn() >= $capacity) {
        $pdo->rollBack();

        jsonResponse(
            false,
            'This call is fully booked',
            [
                'capacity' => $capacity
            ],
            409
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO appointments (
            hospital_id,
            donor_id,
            donation_call_id,
            appointment_date,
            appointment_time,
            note,
            delivery_channel,
            status
        )
        VALUES (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'Scheduled'
        )
    ");

    $stmt->execute([
        $hospitalId,
        $donorId,
        $callId,
        $appointmentDate,
        $appointmentTime,
        $note ?: null,
        $deliveryChannel
    ]);

    $appointmentId = (int) $pdo->lastInsertId();

    $pdo->commit();

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonResponse(
        false,
        'Unable to book appointment',
        [],
        500
    );
}


$smsStatus =
    in_array($deliveryChannel, ['SMS', 'Both'], true)
        ? 'Pending'
        : 'Not Selected';

$emailStatus =
    in_array($deliveryChannel, ['Email', 'Both'], true)
        ? 'Pending'
        : 'Not Selected';

$notificationStmt = $pdo->prepare("
    INSERT INTO notifications (
        recipient_user_id,
        sent_by,
        notification_type,
        subject,
        message,
        delivery_channel,
        phone_number,
        email_address,
        sms_status,
        email_status,
        appointment_id
    )
    VALUES (
        ?,
        NULL,
        'Appointment Update',
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?
    )
");

$subject = 'Donation Appointment Booked';

$message =
    'Your donation appointment has been booked successfully at ' .
    $call['hospital_name'] .
    ' for ' .
    $appointmentDate .
    ' at ' .
    $appointmentTime .
    '. You are responding to the open call for ' .
    $call['blood_group'] .
    ' blood.';

$notificationStmt->execute([
    $donor['user_id'],
    $subject,
    $message,
    $deliveryChannel,
    $donor['phone'],
    $donor['email'],
    $smsStatus,
    $emailStatus,
    $appointmentId
]);

$notificationId =
    (int) $pdo->lastInsertId();

afterResponse(function () use ($pdo, $notificationId) {
    deliverNotification($pdo, $notificationId);
});

jsonResponse(
    true,
    'Appointment booked successfully',
    [
        'appointment_id' => $appointmentId,
        'hospital_id' => $hospitalId,
        'hospital_name' => $call['hospital_name'],
        'donation_call_id' => $callId,
        'appointment_date' => $appointmentDate,
        'appointment_time' => $appointmentTime,
        'delivery_channel' => $deliveryChannel,
        'status' => 'Scheduled'
    ],
    201
);
