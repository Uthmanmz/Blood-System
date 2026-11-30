<?php

/*
 * Red-cell compatibility. The donor side of the matrix is what matters here:
 * for a call for A+, the donors who can serve it are A+, A-, O+ and O-.
 *
 * A call for AB+ therefore reaches every donor group, which is the point.
 * Matching on equality instead would notify only AB+ donors and leave the
 * O- pool — the donors who can serve everyone — untouched during a shortage.
 */

function bloodGroupList(): array
{
    return ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
}

function bloodCompatibilityMatrix(): array
{
    static $matrix = [
        'O-'  => ['O-'],
        'O+'  => ['O+', 'O-'],
        'A-'  => ['A-', 'O-'],
        'A+'  => ['A+', 'A-', 'O+', 'O-'],
        'B-'  => ['B-', 'O-'],
        'B+'  => ['B+', 'B-', 'O+', 'O-'],
        'AB-' => ['AB-', 'A-', 'B-', 'O-'],
        'AB+' => ['AB+', 'AB-', 'A+', 'A-', 'B+', 'B-', 'O+', 'O-'],
    ];

    return $matrix;
}

/*
 * The blood groups a donor may hold in order to serve $recipientGroup.
 * An unknown group returns an empty list rather than everything.
 */
function compatibleDonorGroups(string $recipientGroup): array
{
    $matrix = bloodCompatibilityMatrix();

    return $matrix[$recipientGroup] ?? [];
}

function canDonateTo(string $donorGroup, string $recipientGroup): bool
{
    return in_array($donorGroup, compatibleDonorGroups($recipientGroup), true);
}

function isValidBloodGroup(string $bloodGroup): bool
{
    return in_array($bloodGroup, bloodGroupList(), true);
}
