
<?php
declare(strict_types=1);

ob_start();

/**
 * MDRRMO Emergency Reporting System
 * POST /api/incidents/create.php
 */

$allowedOrigins = [
    'https://mdrrmo-constituents-o2lq.hatchable.site',
    'https://mdrrmo-emergency-uyf0.hatchable.site',
    'https://mdrrmo-command-erf0.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

header('Vary: Origin');

if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept, X-Requested-With');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond(int $status, array $data): never
{
    http_response_code($status);

    echo json_encode($data, JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');

    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.'
    ]);
}

try {
    // DATABASE CONNECTION
    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile)) {
        throw new RuntimeException('Database helper not found.');
    }

    require_once $databaseFile;

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Invalid database connection.');
    }

    // FORM DATA
    $emergencyType = trim((string)($_POST['emergency_type'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));

    $personsRaw = $_POST['persons_affected'] ?? null;
    $latitudeRaw = $_POST['latitude'] ?? null;
    $longitudeRaw = $_POST['longitude'] ?? null;
    $accuracyRaw = $_POST['gps_accuracy'] ?? null;

    // EMERGENCY TYPE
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
        respond(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.'
        ]);
    }

    // DESCRIPTION
    if ($description === '' || strlen($description) > 5000) {
        respond(422, [
            'success' => false,
            'message' => 'Description is required and must not exceed 5000 characters.'
        ]);
    }

    // PERSONS AFFECTED
    if (
        $personsRaw === null ||
        filter_var($personsRaw, FILTER_VALIDATE_INT) === false ||
        (int)$personsRaw < 0
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Enter a valid number of persons affected.'
        ]);
    }

    $personsAffected = (int)$personsRaw;

    // GPS COORDINATES
    if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
        respond(422, [
            'success' => false,
            'message' => 'Valid GPS coordinates are required.'
        ]);
    }

    $latitude = (float)$latitudeRaw;
    $longitude = (float)$longitudeRaw;

    if (
        !is_finite($latitude) ||
        !is_finite($longitude) ||
        $latitude < -90 || $latitude > 90 ||
        $longitude < -180 || $longitude > 180
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Invalid GPS coordinates.'
        ]);
    }

    // GPS ACCURACY
    $accuracy = null;

    if ($accuracyRaw !== null && $accuracyRaw !== '') {
        if (!is_numeric($accuracyRaw) || (float)$accuracyRaw < 0) {
            respond(422, [
                'success' => false,
                'message' => 'Invalid GPS accuracy.'
            ]);
        }

        $accuracy = (float)$accuracyRaw;
    }

    // PHOTO STORAGE
    $photoData = null;
    $photoMime = null;
    $photoFilename = null;

    if (
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $file = $_FILES['photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            respond(422, [
                'success' => false,
                'message' => 'Photo upload failed.'
            ]);
        }

        if ($file['size'] > 5 * 1024 * 1024) {
            respond(422, [
                'success' => false,
                'message' => 'Photo must not exceed 5 MB.'
            ]);
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            respond(422, [
                'success' => false,
                'message' => 'Invalid uploaded photo.'
            ]);
        }

        if (!class_exists('finfo')) {
            throw new RuntimeException('PHP Fileinfo extension is unavailable.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $photoMime = $finfo->file($file['tmp_name']);

        $allowedMimes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif'
        ];

        if (!in_array($photoMime, $allowedMimes, true)) {
            respond(422, [
                'success' => false,
                'message' => 'Only JPEG, PNG, WEBP, and GIF images are allowed.'
            ]);
        }

        $photoData = file_get_contents($file['tmp_name']);

        if ($photoData === false) {
            throw new RuntimeException('Unable to read uploaded photo.');
        }

        $photoFilename = basename((string)$file['name']);
    }

    // INSERT INCIDENT
    $sql = "
        INSERT INTO public.emergency_incidents (
            emergency_type,
            latitude,
            longitude,
            gps_accuracy,
            geom,
            description,
            persons_affected,
            status,
            reported_at,
            updated_at,
            photo_data,
            photo_mime,
            photo_filename
        )
        VALUES (
            :emergency_type,
            :latitude,
            :longitude,
            :gps_accuracy,
            ST_SetSRID(
                ST_MakePoint(:geom_longitude, :geom_latitude),
                4326
            ),
            :description,
            :persons_affected,
            'reported',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP,
            :photo_data,
            :photo_mime,
            :photo_filename
        )
        RETURNING incident_id, reported_at
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(':emergency_type', $emergencyType);
    $stmt->bindValue(':latitude', $latitude);
    $stmt->bindValue(':longitude', $longitude);
    $stmt->bindValue(':gps_accuracy', $accuracy, $accuracy === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':geom_longitude', $longitude);
    $stmt->bindValue(':geom_latitude', $latitude);
    $stmt->bindValue(':description', $description);
    $stmt->bindValue(':persons_affected', $personsAffected, PDO::PARAM_INT);

    if ($photoData === null) {
        $stmt->bindValue(':photo_data', null, PDO::PARAM_NULL);
        $stmt->bindValue(':photo_mime', null, PDO::PARAM_NULL);
        $stmt->bindValue(':photo_filename', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':photo_data', $photoData, PDO::PARAM_LOB);
        $stmt->bindValue(':photo_mime', $photoMime);
        $stmt->bindValue(':photo_filename', $photoFilename);
    }

    $stmt->execute();

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        throw new RuntimeException('Incident was not returned by database.');
    }

    $scheme = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    ) ? 'https://' : 'http://';

    $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? '');

    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'data' => [
            'incident_id' => (int)$incident['incident_id'],
            'reported_at' => $incident['reported_at'],
            'status' => 'reported',
            'photo_url' => $photoData !== null
                ? $baseUrl . '/api/incidents/photo.php?id=' . (int)$incident['incident_id']
                : null
        ]
    ]);

} catch (Throwable $e) {

    error_log(
        'MDRRMO Create Incident API Error: ' .
        get_class($e) . ': ' . $e->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to save emergency report.'
    ]);
}
