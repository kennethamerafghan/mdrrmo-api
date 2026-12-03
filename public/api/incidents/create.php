<?php

/**
 * MDRRMO Emergency Reporting System
 * POST /api/incidents/create.php
 *
 * Saves emergency reports and uploaded photos to PostgreSQL.
 */

// ==========================================
// 1. CORS CONFIGURATION
// ==========================================

$allowedOrigins = [
    'https://mdrrmo-constituents-o2lq.hatchable.site',
    'https://mdrrmo-emergency-uyf0.hatchable.site',
    'https://mdrrmo-command-erf0.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

header('Vary: Origin');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

// ==========================================
// 2. HANDLE OPTIONS REQUEST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ==========================================
// 3. JSON RESPONSE FUNCTION
// ==========================================

function sendResponse(int $statusCode, array $data): void
{
    http_response_code($statusCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// ==========================================
// 4. CHECK REQUEST METHOD
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');

    sendResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Please use POST.'
    ]);
}

try {

    // ==========================================
    // 5. DATABASE CONNECTION
    // ==========================================

    $dbHelper = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($dbHelper) || !is_readable($dbHelper)) {
        throw new RuntimeException('Database helper not found.');
    }

    require_once $dbHelper;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection function is missing.');
    }

    $pdo = getDatabaseConnection();

    // ==========================================
    // 6. READ INPUT
    // ==========================================

    $input = $_POST;

    if (empty($input)) {
        $rawBody = file_get_contents('php://input');

        if ($rawBody !== false && trim($rawBody) !== '') {
            $jsonData = json_decode($rawBody, true);

            if (!is_array($jsonData)) {
                sendResponse(400, [
                    'success' => false,
                    'message' => 'Invalid JSON request.'
                ]);
            }

            $input = $jsonData;
        }
    }

    $emergencyType = trim((string)($input['emergency_type'] ?? ''));
    $description = trim((string)($input['description'] ?? ''));

    $personsAffected = filter_var(
        $input['persons_affected'] ?? null,
        FILTER_VALIDATE_INT
    );

    $latitudeInput = $input['latitude'] ?? null;
    $longitudeInput = $input['longitude'] ?? null;
    $accuracyInput = $input['gps_accuracy'] ?? null;

    // ==========================================
    // 7. VALIDATE EMERGENCY TYPE
    // ==========================================

    $allowedTypes = [
        'Flood',
        'Fire',
        'Landslide',
        'Road Accident',
        'Medical Emergency',
        'Storm/Typhoon',
        'Earthquake',
        'Other'
    ];

    if (!in_array($emergencyType, $allowedTypes, true)) {
        sendResponse(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.'
        ]);
    }

    // ==========================================
    // 8. VALIDATE DESCRIPTION
    // ==========================================

    if ($description === '' || mb_strlen($description) > 5000) {
        sendResponse(422, [
            'success' => false,
            'message' => 'Description is required and must not exceed 5000 characters.'
        ]);
    }

    // ==========================================
    // 9. VALIDATE PERSONS AFFECTED
    // ==========================================

    if ($personsAffected === false || $personsAffected < 0) {
        sendResponse(422, [
            'success' => false,
            'message' => 'Persons affected must be a valid non-negative integer.'
        ]);
    }

    // ==========================================
    // 10. VALIDATE GPS COORDINATES
    // ==========================================

    if (
        $latitudeInput === null ||
        $longitudeInput === null ||
        !is_numeric($latitudeInput) ||
        !is_numeric($longitudeInput)
    ) {
        sendResponse(422, [
            'success' => false,
            'message' => 'Valid latitude and longitude are required.'
        ]);
    }

    $latitude = (float)$latitudeInput;
    $longitude = (float)$longitudeInput;

    if (
        !is_finite($latitude) ||
        !is_finite($longitude) ||
        $latitude < -90 ||
        $latitude > 90 ||
        $longitude < -180 ||
        $longitude > 180
    ) {
        sendResponse(422, [
            'success' => false,
            'message' => 'GPS coordinates are outside the valid range.'
        ]);
    }

    // ==========================================
    // 11. VALIDATE GPS ACCURACY
    // ==========================================

    $gpsAccuracy = null;

    if ($accuracyInput !== null && $accuracyInput !== '') {
        if (!is_numeric($accuracyInput)) {
            sendResponse(422, [
                'success' => false,
                'message' => 'GPS accuracy must be numeric.'
            ]);
        }

        $gpsAccuracy = (float)$accuracyInput;

        if (!is_finite($gpsAccuracy) || $gpsAccuracy < 0) {
            sendResponse(422, [
                'success' => false,
                'message' => 'GPS accuracy must be non-negative.'
            ]);
        }
    }

    // ==========================================
    // 12. PROCESS OPTIONAL PHOTO
    // ==========================================

    $photoData = null;
    $photoMime = null;
    $photoFilename = null;

    if (
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $photo = $_FILES['photo'];

        if ($photo['error'] !== UPLOAD_ERR_OK) {
            sendResponse(422, [
                'success' => false,
                'message' => 'Photo upload failed.'
            ]);
        }

        if (!is_uploaded_file($photo['tmp_name'])) {
            sendResponse(422, [
                'success' => false,
                'message' => 'Invalid uploaded photo.'
            ]);
        }

        if ($photo['size'] > 5 * 1024 * 1024) {
            sendResponse(422, [
                'success' => false,
                'message' => 'Photo must not exceed 5 MB.'
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($photo['tmp_name']);

        $allowedMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif'
        ];

        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            sendResponse(422, [
                'success' => false,
                'message' => 'Only JPG, PNG, WEBP, and GIF photos are allowed.'
            ]);
        }

        if (@getimagesize($photo['tmp_name']) === false) {
            sendResponse(422, [
                'success' => false,
                'message' => 'The uploaded file is not a valid image.'
            ]);
        }

        $binaryPhoto = file_get_contents($photo['tmp_name']);

        if ($binaryPhoto === false) {
            throw new RuntimeException('Unable to read uploaded photo.');
        }

        // Convert image bytes to Base64 for PostgreSQL BYTEA storage.
        $photoData = base64_encode($binaryPhoto);
        $photoMime = $mimeType;
        $photoFilename = basename($photo['name']);
    }

    // ==========================================
    // 13. SAVE INCIDENT AND PHOTO
    // ==========================================

    $sql = "
        INSERT INTO public.emergency_incidents (
            emergency_type,
            latitude,
            longitude,
            gps_accuracy,
            geom,
            description,
            persons_affected,
            photo_data,
            photo_mime,
            photo_filename,
            status,
            reported_at,
            updated_at
        )
        VALUES (
            :emergency_type,
            :latitude,
            :longitude,
            :gps_accuracy,
            ST_SetSRID(
                ST_MakePoint(:longitude_geom, :latitude_geom),
                4326
            ),
            :description,
            :persons_affected,
            decode(:photo_data, 'base64'),
            :photo_mime,
            :photo_filename,
            'reported',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
        RETURNING incident_id, reported_at
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':emergency_type' => $emergencyType,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':gps_accuracy' => $gpsAccuracy,
        ':longitude_geom' => $longitude,
        ':latitude_geom' => $latitude,
        ':description' => $description,
        ':persons_affected' => $personsAffected,
        ':photo_data' => $photoData,
        ':photo_mime' => $photoMime,
        ':photo_filename' => $photoFilename
    ]);

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        throw new RuntimeException('Incident was not returned after insertion.');
    }

    // ==========================================
    // 14. SUCCESS RESPONSE
    // ==========================================

    sendResponse(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'data' => [
            'incident_id' => (int)$incident['incident_id'],
            'emergency_type' => $emergencyType,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'persons_affected' => $personsAffected,
            'status' => 'reported',
            'has_photo' => $photoData !== null,
            'photo_url' => $photoData !== null
                ? 'https://mdrrmo-api-6trw.onrender.com/api/incidents/view.php?id=' .
                    (int)$incident['incident_id']
                : null,
            'reported_at' => $incident['reported_at']
        ]
    ]);

} catch (Throwable $e) {

    error_log(
        'MDRRMO Create Incident API Error: ' . $e->getMessage()
    );

    sendResponse(500, [
        'success' => false,
        'message' => 'Unable to submit the emergency report. Please try again.'
    ]);
}
