<?php

require_once __DIR__ . '/compatibility.php';
require_once __DIR__ . '/eligibility.php';

/*
 * A call has one end date and it is mandatory, so an open call can only ever
 * be expired, never left behind. Expiry is applied lazily on read rather than
 * by a scheduled job: there is no cron on this deployment, and a call that is
 * past its date must not appear on a public page even once.
 */
function expireStaleCalls(PDO $pdo): void
{
    $pdo->exec("
        UPDATE donation_calls
        SET status = 'Expired',
            closed_at = NOW()
        WHERE status = 'Open'
          AND closes_at < NOW()
    ");
}

/*
 * Units across the network that could serve $bloodGroup, counting every
 * compatible donor group rather than an exact match. A request for A+ is
 * covered by A+, A-, O+ and O- stock, so an exact-match count would
 * overstate the shortfall and post a call for blood that is already there.
 */
function compatibleAvailableUnits(
    PDO $pdo,
    string $bloodGroup,
    ?string $state = null
): int {
    $groups = compatibleDonorGroups($bloodGroup);

    if (empty($groups)) {
        return 0;
    }

    $placeholders = implode(
        ',',
        array_fill(0, count($groups), '?')
    );

    $sql = "
        SELECT COUNT(*)
        FROM blood_units bu
        INNER JOIN hospitals h
            ON h.id = bu.hospital_id
        WHERE bu.status = 'Available'
          AND bu.expiry_date >= CURDATE()
          AND h.status = 'Approved'
          AND bu.blood_group IN ({$placeholders})
    ";

    $params = $groups;

    if ($state !== null && $state !== '') {
        $sql .= ' AND h.state = ?';
        $params[] = $state;
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function openCallFor(PDO $pdo, int $hospitalId, string $bloodGroup): ?array
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM donation_calls
        WHERE hospital_id = ?
          AND blood_group = ?
          AND status = 'Open'
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([$hospitalId, $bloodGroup]);

    $call = $stmt->fetch();

    return $call ?: null;
}

/*
 * Fulfilment is counted from units collected, never from appointments booked.
 * Booking a donor is only a promise; closing the appeal on promises would end
 * it while the shortage is still there.
 */
function refreshCallFulfilment(PDO $pdo, int $callId): void
{
    $countStmt = $pdo->prepare("
        SELECT COUNT(*) AS completed_units
        FROM donations d
        INNER JOIN appointments a
            ON a.id = d.appointment_id
        WHERE a.donation_call_id = ?
          AND d.status = 'Completed'
    ");

    $countStmt->execute([$callId]);

    $completedUnits = (int) $countStmt->fetchColumn();

    $callStmt = $pdo->prepare("
        SELECT units_needed, status
        FROM donation_calls
        WHERE id = ?
        LIMIT 1
    ");

    $callStmt->execute([$callId]);

    $call = $callStmt->fetch();

    if (!$call) {
        return;
    }

    $targetReached =
        $completedUnits >= (int) $call['units_needed'];

    if ($targetReached && $call['status'] === 'Open') {
        $stmt = $pdo->prepare("
            UPDATE donation_calls
            SET units_fulfilled = ?,
                status = 'Fulfilled',
                closed_at = NOW()
            WHERE id = ?
        ");

        $stmt->execute([$completedUnits, $callId]);

        return;
    }

    $stmt = $pdo->prepare("
        UPDATE donation_calls
        SET units_fulfilled = ?
        WHERE id = ?
    ");

    $stmt->execute([$completedUnits, $callId]);
}

/*
 * Queues one email notification per compatible, eligible donor. Nothing is
 * sent here: the caller registers afterResponse() work that walks the returned
 * ids through deliverNotification(), so a slow SMTP server cannot delay the
 * hospital's response.
 */
function queueCallNotifications(PDO $pdo, array $call): int
{
    $callId = isset($call['id']) ? (int) $call['id'] : 0;
    $bloodGroup = isset($call['blood_group']) ? (string) $call['blood_group'] : '';
    $hospitalId = isset($call['hospital_id']) ? (int) $call['hospital_id'] : 0;

    if ($callId <= 0 || $hospitalId <= 0 || !isValidBloodGroup($bloodGroup)) {
        return 0;
    }

    $donorGroups = compatibleDonorGroups($bloodGroup);

    if (empty($donorGroups)) {
        return 0;
    }

    $config = require __DIR__ . '/../config/app.php';

    $maxRecipients = (int) ($config['max_notify_per_call'] ?? 200);
    $frontendUrl = rtrim((string) ($config['frontend_url'] ?? ''), '/');

    $hospitalStmt = $pdo->prepare("
        SELECT name, address, city
        FROM hospitals
        WHERE id = ?
        LIMIT 1
    ");

    $hospitalStmt->execute([$hospitalId]);

    $hospital = $hospitalStmt->fetch();

    if (!$hospital) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($donorGroups), '?'));

    $donorStmt = $pdo->prepare("
        SELECT
            u.id AS user_id,
            u.email,
            dp.id AS donor_profile_id,
            (
                SELECT MAX(d.donation_date)
                FROM donations d
                WHERE d.donor_id = dp.id
                  AND d.status = 'Completed'
            ) AS last_donation_date
        FROM donor_profiles dp
        INNER JOIN users u
            ON u.id = dp.user_id
        WHERE u.role = 'donor'
          AND u.account_status = 'Active'
          AND u.email IS NOT NULL
          AND u.email <> ''
          AND dp.blood_group IN ({$placeholders})
        ORDER BY dp.id
    ");

    $donorStmt->execute($donorGroups);

    $recipients = [];

    foreach ($donorStmt->fetchAll() as $donor) {
        $eligibility = eligibilityFromLastDonation(
            $donor['last_donation_date'] !== null
                ? (string) $donor['last_donation_date']
                : null
        );

        if ($eligibility['eligible']) {
            $recipients[] = $donor;
        }
    }

    $totalEligible = count($recipients);

    if ($totalEligible > $maxRecipients) {
        error_log(
            "donation_call {$callId}: {$totalEligible} eligible donors, " .
            "capped at {$maxRecipients}"
        );

        $recipients = array_slice($recipients, 0, $maxRecipients);
    }

    if (empty($recipients)) {
        return 0;
    }

    $urgency = (string) ($call['urgency'] ?? 'Routine');
    $unitsNeeded = isset($call['units_needed'])
        ? (int) $call['units_needed']
        : 0;

    $city = trim((string) ($hospital['city'] ?? ''));

    $location = $hospital['name'] . ($city !== '' ? ', ' . $city : '');

    $subject = $urgency === 'Urgent'
        ? "Urgent: {$bloodGroup} blood needed at {$location}"
        : "{$bloodGroup} blood needed at {$location}";

    $closesAt = isset($call['closes_at'])
        ? substr((string) $call['closes_at'], 0, 10)
        : '';

    $closingDate = $closesAt !== ''
        ? DateTimeImmutable::createFromFormat('Y-m-d', $closesAt)
        : false;

    $closingText = $closingDate !== false
        ? $closingDate->format('j F Y')
        : $closesAt;

    $message =
        ($urgency === 'Urgent' ? 'Urgent request. ' : '') .
        "{$hospital['name']} needs {$unitsNeeded} unit(s) of {$bloodGroup} blood.\n\n" .
        'Blood group: ' . $bloodGroup . "\n" .
        'Units needed: ' . $unitsNeeded . "\n" .
        'Hospital: ' . $hospital['name'] . "\n" .
        'Address: ' . $hospital['address'] . "\n" .
        'Urgency: ' . $urgency . "\n" .
        'Closes: ' . $closingText . "\n\n" .
        'If you are able to donate, open the call and book an appointment:' . "\n" .
        $frontendUrl . '/calls';

    $insertStmt = $pdo->prepare("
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
            donation_call_id
        )
        VALUES (
            ?,
            NULL,
            'Donation Invitation',
            ?,
            ?,
            'Email',
            NULL,
            ?,
            'Not Selected',
            'Pending',
            ?
        )
    ");

    $ownTransaction = !$pdo->inTransaction();

    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $queued = 0;

        foreach ($recipients as $recipient) {
            $insertStmt->execute([
                (int) $recipient['user_id'],
                $subject,
                $message,
                $recipient['email'],
                $callId
            ]);

            $queued++;
        }

        if ($ownTransaction) {
            $pdo->commit();
        }

        return $queued;

    } catch (Throwable $e) {
        if ($ownTransaction) {
            $pdo->rollBack();
        }

        throw $e;
    }
}
