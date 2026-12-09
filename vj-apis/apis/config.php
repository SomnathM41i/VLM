<?php
/**
 * Shared helpers for matrimonial profile APIs.
 * Requires the existing project connection at ../sys_dbconnection.php.
 */
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$allowedOrigin = trim((string)($_ENV['CORS_ALLOWED_ORIGIN'] ?? getenv('CORS_ALLOWED_ORIGIN') ?: ''));
$requestOrigin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($allowedOrigin !== '') {
    if ($requestOrigin === $allowedOrigin) {
        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
} else {
    // For public, non-cookie API calls. Configure CORS_ALLOWED_ORIGIN when using
    // session-cookie authentication from a separate React origin.
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../sys_dbconnection.php';

// sys_dbconnection.php initializes both $db (Database instance) and $con (mysqli).
// Keep compatibility with the project's existing connection wrapper.
if (!isset($con) && isset($db) && is_object($db) && method_exists($db, 'getConnection')) {
    $con = $db->getConnection();
}

function api_json(int $httpCode, array $payload): void
{
    http_response_code($httpCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function api_error(int $httpCode, string $message): void
{
    api_json($httpCode, [
        'status' => 'error',
        'message' => $message,
        'data' => null,
    ]);
}

function api_require_get(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET, OPTIONS');
        api_error(405, 'Only GET requests are allowed.');
    }
}

function api_int_param(string $key, int $default, int $min, int $max): int
{
    $raw = $_GET[$key] ?? null;
    if ($raw === null || $raw === '') {
        return $default;
    }
    $value = filter_var($raw, FILTER_VALIDATE_INT);
    if ($value === false || $value < $min || $value > $max) {
        api_error(400, "Invalid {$key} parameter.");
    }
    return (int)$value;
}

function api_optional_text(string $key, int $maxLength = 100): string
{
    $value = trim((string)($_GET[$key] ?? ''));
    if (strlen($value) > $maxLength) {
        api_error(400, "The {$key} parameter is too long.");
    }
    return $value;
}

function api_gender(): string
{
    $gender = (string)($_GET['gender'] ?? 'Male');
    if (!in_array($gender, ['Male', 'Female'], true)) {
        api_error(400, 'gender must be Male or Female.');
    }
    return $gender;
}

/** Bind a variable number of values to a mysqli prepared statement. */
function api_bind(mysqli_stmt $stmt, string $types, array $values): void
{
    if ($types === '') {
        return;
    }
    $args = [$types];
    foreach ($values as $key => $value) {
        $args[] = &$values[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], $args);
}

/** Return the surname-style display label used by the existing public listing. */
function api_display_name(?string $name): string
{
    $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
    return $parts ? (string)end($parts) : '';
}

function api_height_label($height): ?string
{
    static $heights = [
        1=>'4Ft', 2=>'4Ft 1 inch', 3=>'4Ft 2 inch', 4=>'4Ft 3 inch',
        5=>'4Ft 4 inch', 6=>'4Ft 5 inch', 7=>'4Ft 6 inch', 8=>'4Ft 7 inch',
        9=>'4Ft 8 inch', 10=>'4Ft 9 inch', 11=>'4Ft 10 inch', 12=>'4Ft 11 inch',
        13=>'5Ft', 14=>'5Ft 1 inch', 15=>'5Ft 2 inch', 16=>'5Ft 3 inch',
        17=>'5Ft 4 inch', 18=>'5Ft 5 inch', 19=>'5Ft 6 inch', 20=>'5Ft 7 inch',
        21=>'5Ft 8 inch', 22=>'5Ft 9 inch', 23=>'5Ft 10 inch', 24=>'5Ft 11 inch',
        25=>'6Ft', 26=>'6Ft 1 inch', 27=>'6Ft 2 inch', 28=>'6Ft 3 inch',
        29=>'6Ft 4 inch', 30=>'6Ft 5 inch', 31=>'6Ft 6 inch', 32=>'6Ft 7 inch',
        33=>'6Ft 8 inch', 34=>'6Ft 9 inch', 35=>'6Ft 10 inch', 36=>'6Ft 11 inch',
        37=>'7Ft',
    ];
    return $heights[(int)$height] ?? null;
}

function api_base_url(): string
{
    $configured = trim((string)($_ENV['BASE_URL'] ?? getenv('BASE_URL') ?: ''));
    if ($configured !== '') {
        return rtrim($configured, '/') . '/';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host . '/';
}

function api_photo_url(array $row): string
{
    $fallback = api_base_url() . 'images/nophoto.jpg';
    $photo = trim((string)($row['Photo1'] ?? ''));
    $approved = (($row['Photo1Approve'] ?? '') === 'Yes');
    $visibility = (string)($row['photo_visibility'] ?? '');
    $isPaid = (string)($_SESSION['Status'] ?? '') === 'Paid';

    if ($photo === '' || $photo === 'nophoto.jpg' || !$approved) {
        return $fallback;
    }
    if ($visibility !== 'allphoto' && !($visibility === 'paidphoto' && $isPaid)) {
        return $fallback;
    }

    // Match the existing site's photo processing route.
    return api_base_url() . 'photoprocess.php?image=' . rawurlencode('gallary/' . $photo) . '&square=500';
}

function api_public_profile(array $row): array
{
    $dob = trim((string)($row['DOB'] ?? ''));
    $birthYear = $dob !== '' ? (int)date('Y', strtotime($dob)) : null;

    return [
        'MatriID' => (string)($row['MatriID'] ?? ''),
        'display_name' => api_display_name($row['Name'] ?? ''),
        'Age' => isset($row['Age']) ? (int)$row['Age'] : null,
        'birth_year' => ($birthYear && $birthYear > 0) ? $birthYear : null,
        'Height' => api_height_label($row['Height'] ?? null),
        'Education' => (string)($row['Education'] ?? ''),
        'Occupation' => (string)($row['Occupation'] ?? ''),
        'City' => (string)($row['City'] ?? ''),
        'Taluka' => (string)($row['Taluka'] ?? ''),
        'Dist' => (string)($row['Dist'] ?? ''),
        'photo_url' => api_photo_url($row),
        'profile_location_type' => (string)($row['profile_location_type'] ?? ''),
        'Maritalstatus' => (string)($row['Maritalstatus'] ?? ''),
        'profile_url' => api_base_url() . 'public_profile?id=' . rawurlencode(base64_encode((string)($row['MatriID'] ?? ''))),
    ];
}

function api_profile_where(string $category, string $gender, string $city, string $dist, string $login): array
{
    $where = [
        'Gender = ?',
        "visibility <> 'hidden'",
        "auto_approve = '1'",
        "Status NOT IN ('Banned','InActive')",
        "MatriID <> ''",
    ];
    $types = 's';
    $values = [$gender];

    if ($category === 'nri') {
        $where[] = "profile_location_type = 'NRI'";
    } elseif ($category === 'remarriage') {
        $where[] = "Maritalstatus IN ('Divorced','Widower','Widowed','Awaiting Divorce','Seperated')";
    } else {
        $where[] = 'Maritalstatus = ?';
        $types .= 's';
        $values[] = 'Unmarried';
    }

    if ($city !== '') {
        $where[] = 'City = ?';
        $types .= 's';
        $values[] = $city;
    }
    if ($dist !== '') {
        $where[] = 'Dist = ?';
        $types .= 's';
        $values[] = $dist;
    }
    if ($login !== '') {
        $where[] = 'MatriID <> ?';
        $types .= 's';
        $values[] = $login;
    }

    return [implode(' AND ', $where), $types, $values];
}

function api_list_profiles(string $category): void
{
    api_require_get();
    global $con;

    if (!isset($con) || !($con instanceof mysqli)) {
        api_error(500, 'Database connection is unavailable.');
    }

    $gender = api_gender();
    $page = api_int_param('page', 1, 1, 1000000);
    $limit = api_int_param('limit', 12, 1, 50);
    $city = api_optional_text('city');
    $dist = api_optional_text('dist');
    $login = trim((string)($_SESSION['MatriID'] ?? ''));

    [$whereSql, $types, $values] = api_profile_where($category, $gender, $city, $dist, $login);

    $countSql = 'SELECT COUNT(*) AS total FROM register WHERE ' . $whereSql;
    $countStmt = $con->prepare($countSql);
    if (!$countStmt) {
        error_log('Profile API count prepare failed: ' . $con->error);
        api_error(500, 'Unable to fetch profiles.');
    }
    api_bind($countStmt, $types, $values);
    if (!$countStmt->execute()) {
        error_log('Profile API count execute failed: ' . $countStmt->error);
        $countStmt->close();
        api_error(500, 'Unable to fetch profiles.');
    }
    $countResult = $countStmt->get_result();
    $total = (int)(($countResult->fetch_assoc()['total'] ?? 0));
    $countStmt->close();

    $totalPages = (int)ceil($total / $limit);
    $offset = ($page - 1) * $limit;
    if ($totalPages > 0 && $page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $sql = "SELECT MatriID, Name, Age, Height, Education, Occupation, City, Taluka, Dist,
                   Photo1, Photo1Approve, photo_visibility, profile_location_type, DOB, Maritalstatus
            FROM register
            WHERE {$whereSql}
            ORDER BY ID DESC
            LIMIT ? OFFSET ?";
    $stmt = $con->prepare($sql);
    if (!$stmt) {
        error_log('Profile API query prepare failed: ' . $con->error);
        api_error(500, 'Unable to fetch profiles.');
    }
    $queryTypes = $types . 'ii';
    $queryValues = $values;
    $queryValues[] = $limit;
    $queryValues[] = $offset;
    api_bind($stmt, $queryTypes, $queryValues);

    if (!$stmt->execute()) {
        error_log('Profile API query execute failed: ' . $stmt->error);
        $stmt->close();
        api_error(500, 'Unable to fetch profiles.');
    }

    $result = $stmt->get_result();
    $profiles = [];
    while ($row = $result->fetch_assoc()) {
        $profiles[] = api_public_profile($row);
    }
    $stmt->close();

    api_json(200, [
        'status' => 'success',
        'message' => 'Profiles fetched successfully.',
        'data' => [
            'profiles' => $profiles,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_profiles' => $total,
                'total_pages' => $totalPages,
            ],
        ],
    ]);
}
