<?php

/**
 * MDRRMO Emergency Reporting System
 * GET /api/incidents/list.php
 */

// ==========================================
// 1. RESPONSE FUNCTION
// ==========================================

if (!function_exists('mdrrmoIncidentListResponse')) {
    function mdrrmoIncidentListResponse(
        int $statusCode,
        array $payload
    ): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );

        exit;
    }
}

// ==========================================
// 2. CORS CONFIGURATION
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
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

// ==========================================
// 3. HANDLE OPTIONS REQUEST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ==========================================
// 4. CHECK REQUEST METHOD
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');

    mdrrmoIncidentListResponse(405, [
        'success' => false,
        'message' => 'Use GET to retrieve incidents.'
    ]);
}

try {

    // ==========================================
    // 5. DATABASE CONNECTION
    // ==========================================

    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException('Database helper not found.');
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() function is missing.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Invalid database connection.');
    }

    // ==========================================
    // 6. BUILD INCIDENT QUERY
    // ==========================================

    $sql = "
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            reported_at,
            (photo_data IS NOT NULL) AS has_photo
        FROM public.emergency_incidents
        WHERE 1 = 1
    ";

    $params = [];

    // Filter by status
    if (
        isset($_GET['status']) &&
        trim((string) $_GET['status']) !== ''
    ) {
        $sql .= ' AND LOWER(status) = LOWER(:status)';
        $params['status'] = trim((string) $_GET['status']);
    }

    // Filter by emergency type
    if (
        isset($_GET['type']) &&
        trim((string) $_GET['type']) !== ''
    ) {
        $sql .= ' AND LOWER(emergency_type) = LOWER(:type)';
        $params['type'] = trim((string) $_GET['type']);
    }

    // ==========================================
    // 7. LIMIT RESULTS
    // ==========================================

    $requestedLimit = filter_var(
        $_GET['limit'] ?? 100,
        FILTER_VALIDATE_INT
    );

    if ($requestedLimit === false) {
        $requestedLimit = 100;
    }

    $limit = max(1, min(500, $requestedLimit));

    $sql .= "
        ORDER BY reported_at DESC NULLS LAST, incident_id DESC
        LIMIT " . $limit;

    // ==========================================
    // 8. EXECUTE QUERY
    // ==========================================

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // 9. FORMAT INCIDENT DATA
    // ==========================================

    foreach ($incidents as &$incident) {

        $incident['incident_id'] =
            (int) $incident['incident_id'];

        $incident['persons_affected'] =
            (int) $incident['persons_affected'];

        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if ($incident[$field] !== null) {
                $incident[$field] = (float) $incident[$field];
            }
        }

        $hasPhoto = in_array(
            $incident['has_photo'],
            [true, 1, '1', 't', 'true'],
            true
        );

        $incident['has_photo'] = $hasPhoto;

        $incident['photo_url'] = $hasPhoto
            ? 'https://mdrrmo-api-6trw.onrender.com/api/incidents/view.php?id='
                . $incident['incident_id']
            : null;
    }

    unset($incident);

    // ==========================================
    // 10. SUCCESS RESPONSE
    // ==========================================

    mdrrmoIncidentListResponse(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents
    ]);

} catch (Throwable $e) {

    error_log(
        'MDRRMO incident list API error: ' . $e->getMessage()
    );

    mdrrmoIncidentListResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports.'
    ]);
}
