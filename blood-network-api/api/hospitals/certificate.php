<?php

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

require_once __DIR__ . '/../../helpers/response.php';

require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';


requireAuth();
requireRole(['organisation_admin']);


if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(
        false,
        'Only GET requests are allowed',
        [],
        405
    );
}


$hospitalId = (int) ($_GET['hospital_id'] ?? 0);

if ($hospitalId <= 0) {
    jsonResponse(
        false,
        'Hospital ID is required',
        [],
        400
    );
}


$database = new Database();
$pdo = $database->connect();

$stmt = $pdo->prepare("
    SELECT
        certificate_path,
        certificate_original_name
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
        'Hospital not found',
        [],
        404
    );
}

if (empty($hospital['certificate_path'])) {
    jsonResponse(
        false,
        'No certificate has been uploaded for this hospital',
        [],
        404
    );
}


$baseDirectory = realpath(
    __DIR__ . '/../../uploads/hospital-certificates'
);

$filePath = realpath(
    __DIR__ . '/../../' . $hospital['certificate_path']
);

/*
 * Only files inside the certificate folder may be streamed, so a stored
 * path can never be used to read anything else on the server.
 */
if (
    $baseDirectory === false ||
    $filePath === false ||
    !str_starts_with($filePath, $baseDirectory . DIRECTORY_SEPARATOR) ||
    !is_file($filePath)
) {
    jsonResponse(
        false,
        'Certificate file not found',
        [],
        404
    );
}


$imageInfo = @getimagesize($filePath);

$allowedMimeTypes = [
    'image/jpeg',
    'image/png'
];

if (
    !$imageInfo ||
    !in_array($imageInfo['mime'], $allowedMimeTypes, true)
) {
    jsonResponse(
        false,
        'Certificate file is not a valid image',
        [],
        404
    );
}


$downloadName = $hospital['certificate_original_name']
    ?: basename($filePath);

header('Content-Type: ' . $imageInfo['mime']);
header('Content-Length: ' . filesize($filePath));
header(
    'Content-Disposition: inline; filename="' .
    basename(str_replace(['"', "\r", "\n"], '', $downloadName)) .
    '"'
);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');

readfile($filePath);

exit;
