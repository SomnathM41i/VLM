<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../webpush/webpush_functions.php'); // contains webpushIsAllowedEndpoint() and webpushIsKey()
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Devices kept per member; the oldest beyond this are dropped
define('MAX_DEVICES_PER_MEMBER', 10);

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

// Utility: normalize input
function normalizeInput($db, $key) {
    if (!isset($_POST[$key])) return '';
    $val = $_POST[$key];
    return $db->setfilter(trim($val)); // Sanitize input using sys_dbconnection filter
}

// Utility: raw input for URL and key fields. These are checked strictly below instead of
// going through setfilter, which could change characters and break the subscription.
function rawInput($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

// Collect Inputs
$matriId   = normalizeInput($db, 'MatriID');     // Member turning notifications on
$endpoint  = rawInput('Endpoint');               // PushSubscription.endpoint
$p256dh    = rawInput('P256dh');                 // PushSubscription keys.p256dh (base64url)
$auth      = rawInput('Auth');                   // PushSubscription keys.auth (base64url)
$userAgent = substr(normalizeInput($db, 'UserAgent'), 0, 255); // Optional, shown to admins only

// Validation
$errors = [];
if (empty($matriId))  $errors[] = "MatriID is required";
if (empty($endpoint)) $errors[] = "Endpoint is required";
if (empty($p256dh))   $errors[] = "P256dh is required";
if (empty($auth))     $errors[] = "Auth is required";

if (empty($errors)) {
    if (!webpushIsAllowedEndpoint($endpoint)) $errors[] = "Endpoint is not a supported push service";
    if (!webpushIsKey($p256dh, 65))           $errors[] = "P256dh is not a valid key";
    if (!webpushIsKey($auth, 16))             $errors[] = "Auth is not a valid key";
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Member must exist and not be banned
     */
    $memberStmt = $con->prepare("SELECT MatriID, Status FROM register WHERE MatriID = ? LIMIT 1");
    $memberStmt->bind_param("s", $matriId);
    $memberStmt->execute();
    $memberData = $memberStmt->get_result()->fetch_assoc();

    if (!$memberData) {
        echo json_encode(["status" => "error", "message" => "Member profile not found"]);
        exit;
    }
    if (($memberData['Status'] ?? '') === 'Banned') {
        echo json_encode(["status" => "error", "message" => "Your account has been Blocked."]);
        exit;
    }

    /**
     * STEP 2: Save the device. The same browser always has the same endpoint, so a
     * repeat call refreshes it, and a different member signing in on it takes it over.
     */
    $endpointHash = hash('sha256', $endpoint);
    $now = date('Y-m-d H:i:s');

    $saveStmt = $con->prepare("
        INSERT INTO push_subscriptions (MatriID, endpoint, endpoint_hash, p256dh, auth, user_agent, created_at, last_seen_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            MatriID = VALUES(MatriID), endpoint = VALUES(endpoint), p256dh = VALUES(p256dh),
            auth = VALUES(auth), user_agent = VALUES(user_agent), last_seen_at = VALUES(last_seen_at)
    ");
    $saveStmt->bind_param("ssssssss", $matriId, $endpoint, $endpointHash, $p256dh, $auth, $userAgent, $now, $now);

    if (!$saveStmt->execute()) {
        echo json_encode(["status" => "error", "message" => "Could not save the subscription"]);
        exit;
    }

    /**
     * STEP 3: Keep only the most recent devices for this member
     */
    $trimStmt = $con->prepare("
        DELETE FROM push_subscriptions
        WHERE MatriID = ? AND id NOT IN (
            SELECT id FROM (
                SELECT id FROM push_subscriptions WHERE MatriID = ? ORDER BY last_seen_at DESC, id DESC LIMIT " . MAX_DEVICES_PER_MEMBER . "
            ) AS keep_rows
        )
    ");
    $trimStmt->bind_param("ss", $matriId, $matriId);
    $trimStmt->execute();

    /**
     * STEP 4: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Notifications turned on for this device",
        "data"    => [
            "MatriID" => $matriId,
            "SavedOn" => date('d-m-Y')
        ]
    ]);

} catch (Exception $e) {
    error_log('save-push-subscription: ' . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "Could not save the subscription"]);
}
?>
