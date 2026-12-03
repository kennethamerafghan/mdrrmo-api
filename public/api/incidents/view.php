<?php

/**
 * MDRRMO Emergency Reporting System
 * GET /api/incidents/view.php?id=5
 *
 * Displays an incident photo.
 * Add &format=json to retrieve incident details instead.
 */

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$allowedOrigins = [
    'https://mdrrmo-constituents-o2lq.hatchable.site',
    'https://mdrrmo-emergency-uyf0.hatchable.site',
    'https://mdrrmo-command-erf0.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
}

function viewError(int $statusCode, string $message): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'message' => $message
    ]);

    exit;
}

// ==========================================
// 1. VALIDATE INCIDENT ID
// ==========================================

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    viewError(400, 'A valid incident ID is required.');
}

try {

    // ==========================================
    // 2. DATABASE CONNECTION
    // ==========================================

    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException('Database helper not found.');
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection function is missing.');
    }

    $pdo = getDatabaseConnection();

    // ==========================================
    // 3. GET INCIDENT AND PHOTO
    // ==========================================

    $sql = "
        SELECT
            incident_id,
            emergency_type,
            description,
            latitude,
            longitude,
            persons_affected,
            gps_accuracy,
            status,
            reported_at,
            photo_mime,
            photo_filename,
            encode(photo_data, 'base64') AS photo_base64
        FROM public.emergency_incidents
        WHERE incident_id = :id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        viewError(404, 'Incident not found.');
    }

    // ==========================================
    // 4. RETURN JSON DETAILS IF REQUESTED
    // ==========================================

    if (($_GET['format'] ?? '') === 'json') {
        header('Content-Type: application/json; charset=utf-8');

        unset($incident['photo_base64']);

        $incident['incident_id'] = (int)$incident['incident_id'];
        $incident['persons_affected'] = (int)$incident['persons_affected'];

        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if ($incident[$field] !== null) {
                $incident[$field] = (float)$incident[$field];
            }
        }

        $incident['has_photo'] = !empty($incident['photo_mime']);

        $incident['photo_url'] = $incident['has_photo']
            ? 'https://mdrrmo-api-6trw.onrender.com/api/incidents/view.php?id=' . $id
            : null;

        echo json_encode([
            'success' => true,
            'data' => $incident
        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        exit;
    }

    // ==========================================
    // 5. CHECK IF PHOTO EXISTS
    // ==========================================

    if (
        empty($incident['photo_base64']) ||
        empty($incident['photo_mime'])
    ) {
        viewError(404, 'No photo is available for this incident.');
    }

    // ==========================================
    // 6. VALIDATE PHOTO TYPE
    // ==========================================

    $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif'
    ];

    if (!in_array($incident['photo_mime'], $allowedMimeTypes, true)) {
        viewError(415, 'Unsupported image type.');
    }

    // ==========================================
    // 7. DECODE AND DISPLAY PHOTO
    // ==========================================

    $imageData = base64_decode($incident['photo_base64'], true);

    if ($imageData === false) {
        throw new RuntimeException('Unable to decode the stored photo.');
    }

    header('Content-Type: ' . $incident['photo_mime']);
    header('Content-Length: ' . strlen($imageData));
    header('X-Content-Type-Options: nosniff');

    echo $imageData;
    exit;

} catch (Throwable $e) {

    error_log(
        'MDRRMO View Incident API Error: ' . $e->getMessage()
    );

    viewError(500, 'Unable to retrieve incident information.');
}
