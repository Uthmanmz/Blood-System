<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(
        false,
        'Only POST requests are allowed',
        [],
        405
    );
}


$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

/*
 * The application is submitted as multipart/form-data so the certificate
 * image can travel with it. Plain JSON is still accepted for text only.
 */
$data = stripos($contentType, 'multipart/form-data') !== false
    ? $_POST
    : getJsonInput();


$missing = requiredFields($data, [
    'name',
    'registration_number',
    'email',
    'phone',
    'address'
]);


if (!empty($missing)) {
    jsonResponse(
        false,
        'Please provide all required hospital information',
        [
            'missing_fields' => $missing
        ],
        400
    );
}


$name = trim($data['name']);
$registrationNumber = trim($data['registration_number']);
$address = trim($data['address']);
$email = trim($data['email']);
$phone = trim($data['phone']);


if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(
        false,
        'Hospital email address is invalid',
        [],
        400
    );
}


/*
 * The identification certificate / license is reviewed by the Admin
 * during approval, so every application must carry a JPG or PNG no
 * larger than 1 MB.
 */
$maxCertificateBytes = 1024 * 1024;

$certificate = $_FILES['certificate'] ?? null;

if (!$certificate || (int) $certificate['error'] === UPLOAD_ERR_NO_FILE) {
    jsonResponse(
        false,
        'Please attach the hospital identification certificate or license (JPG or PNG, maximum 1MB)',
        [],
        400
    );
}

if ((int) $certificate['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(
        false,
        in_array(
            (int) $certificate['error'],
            [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE],
            true
        )
            ? 'The certificate image must be 1MB or smaller'
            : 'The certificate image could not be uploaded',
        [],
        400
    );
}

if ((int) $certificate['size'] > $maxCertificateBytes) {
    jsonResponse(
        false,
        'The certificate image must be 1MB or smaller',
        [],
        400
    );
}

if (!is_uploaded_file($certificate['tmp_name'])) {
    jsonResponse(
        false,
        'The certificate image could not be uploaded',
        [],
        400
    );
}

$imageInfo = @getimagesize($certificate['tmp_name']);

$allowedCertificateTypes = [
    IMAGETYPE_JPEG => 'jpg',
    IMAGETYPE_PNG => 'png'
];

if (
    !$imageInfo ||
    !isset($allowedCertificateTypes[$imageInfo[2]])
) {
    jsonResponse(
        false,
        'The certificate must be a JPG or PNG image',
        [],
        400
    );
}

$certificateExtension = $allowedCertificateTypes[$imageInfo[2]];

$originalCertificateName = preg_replace(
    '/[^\w.\- ]+/',
    '_',
    basename(
        str_replace('\\', '/', (string) $certificate['name'])
    )
);

if (!$originalCertificateName) {
    $originalCertificateName = 'certificate.' . $certificateExtension;
}

$originalCertificateName = mb_substr($originalCertificateName, 0, 200);

$database = new Database();
$pdo = $database->connect();


$check = $pdo->prepare("
    SELECT
        id,
        status
    FROM hospitals
    WHERE email = ?
    LIMIT 1
");

$check->execute([
    $email
]);

$existing = $check->fetch();


if ($existing) {
    jsonResponse(
        false,
        'A hospital application with this email already exists',
        [
            'status' => $existing['status']
        ],
        409
    );
}


$registrationCheck = $pdo->prepare("
    SELECT
        id
    FROM hospitals
    WHERE registration_number = ?
    LIMIT 1
");

$registrationCheck->execute([
    $registrationNumber
]);

if ($registrationCheck->fetch()) {
    jsonResponse(
        false,
        'A hospital with this registration number already exists',
        [],
        409
    );
}


$certificateDirectory = __DIR__ . '/../../uploads/hospital-certificates';

if (
    !is_dir($certificateDirectory) &&
    !mkdir($certificateDirectory, 0775, true) &&
    !is_dir($certificateDirectory)
) {
    jsonResponse(
        false,
        'Unable to store the certificate image',
        [],
        500
    );
}

$certificateFileName =
    'hospital-' . bin2hex(random_bytes(16)) . '.' . $certificateExtension;

$certificateRelativePath =
    'uploads/hospital-certificates/' . $certificateFileName;

$certificateFullPath = $certificateDirectory . '/' . $certificateFileName;

if (!move_uploaded_file($certificate['tmp_name'], $certificateFullPath)) {
    jsonResponse(
        false,
        'Unable to store the certificate image',
        [],
        500
    );
}


try {

    $pdo->beginTransaction();


    $stmt = $pdo->prepare("
        INSERT INTO hospitals (
            name,
            registration_number,
            address,
            email,
            phone,
            certificate_path,
            certificate_original_name,
            certificate_uploaded_at,
            status,
            reviewed_at
        )
        VALUES (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            NOW(),
            'Pending',
            NULL
        )
    ");


    $stmt->execute([
        $name,
        $registrationNumber,
        $address,
        $email,
        $phone,
        $certificateRelativePath,
        $originalCertificateName
    ]);


    $hospitalId =
        (int) $pdo->lastInsertId();


    /*
     * Keep a status history record for
     * the initial public application.
     *
     * changed_by is intentionally NULL
     * because no authenticated admin
     * performed this action.
     */
    $history = $pdo->prepare("
        INSERT INTO hospital_status_history (
            hospital_id,
            old_status,
            new_status,
            changed_by,
            reason
        )
        VALUES (
            ?,
            NULL,
            'Pending',
            NULL,
            ?
        )
    ");


    $history->execute([
        $hospitalId,
        'Hospital submitted a public registration application'
    ]);


    $pdo->commit();


    jsonResponse(
        true,
        'Hospital application submitted successfully. An Admin will review your application.',
        [
            'hospital_id' => $hospitalId,
            'status' => 'Pending'
        ],
        201
    );


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (is_file($certificateFullPath)) {
        @unlink($certificateFullPath);
    }


    jsonResponse(
        false,
        'Unable to submit hospital application',
        [],
        500
    );
}