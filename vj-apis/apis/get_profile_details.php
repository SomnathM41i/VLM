<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
api_require_get();

global $con;
if (!isset($con) || !($con instanceof mysqli)) {
    api_error(500, 'Database connection is unavailable.');
}

$matriId = trim((string)($_GET['MatriID'] ?? $_GET['matri_id'] ?? ''));
if ($matriId === '' || strlen($matriId) > 100) {
    api_error(400, 'A valid MatriID is required.');
}

$sql = "SELECT MatriID, Name, Age, Height, Education, Occupation, City, Taluka, Dist,
               Photo1, Photo1Approve, photo_visibility, profile_location_type, DOB, Maritalstatus,
               Gender
        FROM register
        WHERE MatriID = ?
          AND visibility <> 'hidden'
          AND auto_approve = '1'
          AND Status NOT IN ('Banned','InActive')
        LIMIT 1";
$stmt = $con->prepare($sql);
if (!$stmt) {
    error_log('Profile details prepare failed: ' . $con->error);
    api_error(500, 'Unable to fetch profile details.');
}
$stmt->bind_param('s', $matriId);
if (!$stmt->execute()) {
    error_log('Profile details execute failed: ' . $stmt->error);
    $stmt->close();
    api_error(500, 'Unable to fetch profile details.');
}
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    api_error(404, 'Profile not found or not available.');
}

// Only return public-card fields. Private contact details and the full name are not exposed.
$profile = api_public_profile($row);
$profile['Gender'] = (string)($row['Gender'] ?? '');

api_json(200, [
    'status' => 'success',
    'message' => 'Profile fetched successfully.',
    'data' => ['profile' => $profile],
]);
