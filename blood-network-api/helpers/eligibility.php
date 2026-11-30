<?php

/*
 * Donor eligibility is derived from donations that actually completed. It is
 * deliberately not stored on donor_profiles: a stored "next eligible" date
 * goes stale the moment a donation is corrected, cancelled or recorded late.
 */

function donationIntervalDays(): int
{
    return 180;
}

function lastCompletedDonation(PDO $pdo, int $donorProfileId): ?string
{
    $stmt = $pdo->prepare("
        SELECT MAX(donation_date) AS last_donation_date
        FROM donations
        WHERE donor_id = ?
          AND status = 'Completed'
    ");

    $stmt->execute([$donorProfileId]);

    $row = $stmt->fetch();

    if (!$row || $row['last_donation_date'] === null) {
        return null;
    }

    return (string) $row['last_donation_date'];
}

function nextEligibleFromDate(string $lastDonationDate): ?string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $lastDonationDate);

    if ($date === false) {
        return null;
    }

    return $date
        ->add(new DateInterval('P' . donationIntervalDays() . 'D'))
        ->format('Y-m-d');
}

function nextEligibleDate(PDO $pdo, int $donorProfileId): ?string
{
    $lastDonation = lastCompletedDonation($pdo, $donorProfileId);

    if ($lastDonation === null) {
        return null;
    }

    return nextEligibleFromDate($lastDonation);
}

/*
 * The single place the interval is applied. isEligibleToDonate() and the
 * notification fan-out both go through here, so a change to the rule cannot
 * leave one of them behind.
 */
function eligibilityFromLastDonation(?string $lastDonationDate): array
{
    if ($lastDonationDate === null) {
        return [
            'eligible' => true,
            'last_donation_date' => null,
            'next_eligible_date' => null,
            'reason' => 'You have not donated yet'
        ];
    }

    $nextEligible = nextEligibleFromDate($lastDonationDate);

    if ($nextEligible === null) {
        return [
            'eligible' => false,
            'last_donation_date' => $lastDonationDate,
            'next_eligible_date' => null,
            'reason' => 'Your last donation date could not be read'
        ];
    }

    /*
     * Compare calendar dates, not timestamps. createFromFormat() without a
     * leading "!" keeps the current clock time, which would push a donor whose
     * 180 days fall due today to "ineligible" until the same time tomorrow.
     */
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');

    if ($nextEligible <= $today) {
        return [
            'eligible' => true,
            'last_donation_date' => $lastDonationDate,
            'next_eligible_date' => $nextEligible,
            'reason' => 'You are eligible to donate'
        ];
    }

    $readable = DateTimeImmutable::createFromFormat('!Y-m-d', $nextEligible);

    return [
        'eligible' => false,
        'last_donation_date' => $lastDonationDate,
        'next_eligible_date' => $nextEligible,
        'reason' =>
            'You can donate again from ' .
            ($readable !== false ? $readable->format('j F Y') : $nextEligible)
    ];
}

function isEligibleToDonate(PDO $pdo, int $donorProfileId): array
{
    return eligibilityFromLastDonation(
        lastCompletedDonation($pdo, $donorProfileId)
    );
}
