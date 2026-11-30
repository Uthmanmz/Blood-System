<?php

/*
 * CLI test for the Call for Donation helpers.
 *
 *   php tests/callHelpersTest.php
 *
 * The database section runs inside a transaction that is always rolled back,
 * so it neither leaves rows behind nor sends anything: queueCallNotifications
 * only writes queued rows, it never calls the mailer.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/compatibility.php';
require_once __DIR__ . '/../helpers/eligibility.php';
require_once __DIR__ . '/../helpers/donationCalls.php';

$failures = 0;
$checks = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $failures, $checks;

    $checks++;

    if ($condition) {
        echo "  PASS  {$label}\n";
        return;
    }

    $failures++;

    echo "  FAIL  {$label}" . ($detail !== '' ? "  ({$detail})" : '') . "\n";
}

echo "\nCompatibility\n";

check('eight blood groups', count(bloodGroupList()) === 8);

check('AB+ accepts every group', count(compatibleDonorGroups('AB+')) === 8);

check('O- accepts only O-', compatibleDonorGroups('O-') === ['O-']);

check('A+ accepts A+, A-, O+, O-', compatibleDonorGroups('A+') === ['A+', 'A-', 'O+', 'O-']);

check('O- donor can serve A+', canDonateTo('O-', 'A+'));

check('A+ donor cannot serve O+', !canDonateTo('A+', 'O+'));

check('B+ donor can serve AB+', canDonateTo('B+', 'AB+'));

check('unknown recipient group accepts nobody', compatibleDonorGroups('C+') === []);

check('O- donor serves all eight groups', count(array_filter(
    bloodGroupList(),
    fn ($recipient) => canDonateTo('O-', $recipient)
)) === 8);

check('valid group recognised', isValidBloodGroup('AB-') && !isValidBloodGroup('AB+' . 'X'));

/*
 * Cross-check the matrix against itself: a donor group must appear in the
 * recipient's list exactly when canDonateTo() agrees.
 */
$consistent = true;

foreach (bloodGroupList() as $recipient) {
    foreach (bloodGroupList() as $donor) {
        $inList = in_array($donor, compatibleDonorGroups($recipient), true);

        if ($inList !== canDonateTo($donor, $recipient)) {
            $consistent = false;
        }
    }
}

check('matrix agrees with canDonateTo for all 64 pairs', $consistent);

echo "\nEligibility rules\n";

$never = eligibilityFromLastDonation(null);
check('never donated is eligible', $never['eligible'] === true);

$today = new DateTimeImmutable('today');

$fourMonthsAgo = $today->sub(new DateInterval('P120D'))->format('Y-m-d');
$four = eligibilityFromLastDonation($fourMonthsAgo);
$expected = $today->sub(new DateInterval('P120D'))
    ->add(new DateInterval('P180D'))
    ->format('Y-m-d');

check('four months ago blocks donation', $four['eligible'] === false);
check('next eligible date is last donation + 180 days', $four['next_eligible_date'] === $expected, (string) $four['next_eligible_date']);

$sevenMonthsAgo = $today->sub(new DateInterval('P210D'))->format('Y-m-d');
check('seven months ago allows donation', eligibilityFromLastDonation($sevenMonthsAgo)['eligible'] === true);

$exactlyInterval = $today->sub(new DateInterval('P180D'))->format('Y-m-d');
check('exactly 180 days ago allows donation', eligibilityFromLastDonation($exactlyInterval)['eligible'] === true);

check('reason names the date', str_contains($four['reason'], 'donate again from'));

echo "\nDatabase\n";

$pdo = (new Database())->connect();

$hospitalId = (int) $pdo->query("
    SELECT id FROM hospitals WHERE status = 'Approved' ORDER BY id LIMIT 1
")->fetchColumn();

$donorId = (int) $pdo->query("
    SELECT id FROM donor_profiles ORDER BY id LIMIT 1
")->fetchColumn();

if ($hospitalId <= 0 || $donorId <= 0) {
    echo "  SKIP  no approved hospital or donor profile to test against\n";
    echo "\n{$checks} checks, {$failures} failed\n";
    exit($failures === 0 ? 0 : 1);
}

$pdo->beginTransaction();

try {
    $insertCall = $pdo->prepare("
        INSERT INTO donation_calls
            (hospital_id, blood_group, units_needed, urgency, source, status, closes_at)
        VALUES (?, ?, ?, ?, 'Hospital', ?, ?)
    ");

    // An open call already past its closing date.
    $insertCall->execute([
        $hospitalId,
        'O+',
        2,
        'Routine',
        'Open',
        (new DateTimeImmutable('yesterday'))->format('Y-m-d H:i:s')
    ]);

    $staleId = (int) $pdo->lastInsertId();

    expireStaleCalls($pdo);

    $statusStmt = $pdo->prepare("SELECT status FROM donation_calls WHERE id = ?");
    $statusStmt->execute([$staleId]);

    check('stale call is expired on read', $statusStmt->fetchColumn() === 'Expired');

    // A call still inside its window.
    $insertCall->execute([
        $hospitalId,
        'A+',
        2,
        'Urgent',
        'Open',
        (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s')
    ]);

    $liveId = (int) $pdo->lastInsertId();

    $found = openCallFor($pdo, $hospitalId, 'A+');

    check('open call is found for its hospital and group', $found !== null && (int) $found['id'] === $liveId);

    check('open call lookup misses other groups', openCallFor($pdo, $hospitalId, 'B-') === null);

    $queued = queueCallNotifications($pdo, $found);

    $queuedStmt = $pdo->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE donation_call_id = ? AND notification_type = 'Donation Invitation'
    ");
    $queuedStmt->execute([$liveId]);

    check('queued count matches stored invitations', (int) $queuedStmt->fetchColumn() === $queued);

    if ($queued > 0) {
        $sampleStmt = $pdo->prepare("
            SELECT email_status, delivery_channel, email_address, subject
            FROM notifications
            WHERE donation_call_id = ?
            LIMIT 1
        ");
        $sampleStmt->execute([$liveId]);

        $sample = $sampleStmt->fetch();

        check('invitation is email, pending', $sample['email_status'] === 'Pending' && $sample['delivery_channel'] === 'Email');
        check('invitation has a recipient address', !empty($sample['email_address']));
        check('invitation subject carries the group', str_contains($sample['subject'], 'A+'));
    } else {
        echo "  NOTE  no compatible eligible donors in this database; fan-out not exercised\n";
    }

    // One completed donation against one booked appointment should fulfil a
    // call that needed a single unit.
    $insertCall->execute([
        $hospitalId,
        'O-',
        1,
        'Urgent',
        'Open',
        (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s')
    ]);

    $fulfilCallId = (int) $pdo->lastInsertId();

    $pdo->prepare("
        INSERT INTO appointments
            (hospital_id, donor_id, donation_call_id, appointment_date, appointment_time, status)
        VALUES (?, ?, ?, CURDATE(), '09:00:00', 'Completed')
    ")->execute([$hospitalId, $donorId, $fulfilCallId]);

    $appointmentId = (int) $pdo->lastInsertId();

    $pdo->prepare("
        INSERT INTO donations
            (hospital_id, donor_id, appointment_id, donation_reference, donation_date, status, entry_method, completed_at)
        VALUES (?, ?, ?, ?, CURDATE(), 'Completed', 'Appointment', NOW())
    ")->execute([
        $hospitalId,
        $donorId,
        $appointmentId,
        'TEST-' . bin2hex(random_bytes(4))
    ]);

    refreshCallFulfilment($pdo, $fulfilCallId);

    $fulfilStmt = $pdo->prepare("
        SELECT units_fulfilled, status, closed_at FROM donation_calls WHERE id = ?
    ");
    $fulfilStmt->execute([$fulfilCallId]);

    $fulfilled = $fulfilStmt->fetch();

    check('units_fulfilled counts completed donations', (int) $fulfilled['units_fulfilled'] === 1);
    check('call flips to Fulfilled at target', $fulfilled['status'] === 'Fulfilled');
    check('fulfilled call records a closing time', $fulfilled['closed_at'] !== null);

    // A booked-but-not-completed appointment must not count.
    $insertCall->execute([
        $hospitalId,
        'B+',
        1,
        'Routine',
        'Open',
        (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s')
    ]);

    $bookedOnlyId = (int) $pdo->lastInsertId();

    $pdo->prepare("
        INSERT INTO appointments
            (hospital_id, donor_id, donation_call_id, appointment_date, appointment_time, status)
        VALUES (?, ?, ?, CURDATE(), '10:00:00', 'Scheduled')
    ")->execute([$hospitalId, $donorId, $bookedOnlyId]);

    refreshCallFulfilment($pdo, $bookedOnlyId);

    $bookedStmt = $pdo->prepare("SELECT units_fulfilled, status FROM donation_calls WHERE id = ?");
    $bookedStmt->execute([$bookedOnlyId]);

    $booked = $bookedStmt->fetch();

    check('bookings alone do not fulfil a call', (int) $booked['units_fulfilled'] === 0 && $booked['status'] === 'Open');

} catch (Throwable $e) {
    $failures++;
    $checks++;

    echo "  FAIL  database section threw: " . $e->getMessage() . "\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo "\n{$checks} checks, {$failures} failed\n";

exit($failures === 0 ? 0 : 1);
