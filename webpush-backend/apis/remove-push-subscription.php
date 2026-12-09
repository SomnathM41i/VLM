<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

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

// Collect Inputs
$matriId  = normalizeInput($db, 'MatriID');   // Member turning notifications off
$endpoint = isset($_POST['Endpoint']) && is_string($_POST['Endpoint']) ? trim($_POST['Endpoint']) : ''; // Only hashed, never stored

// Validation
$errors = [];
if (empty($matriId))  $errors[] = "MatriID is required";
if (empty($endpoint)) $errors[] = "Endpoint is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Delete this device for this member. Removing a device that is already
     * gone still succeeds, so logout never gets stuck on it.
     */
    $endpointHash = hash('sha256', $endpoint);

    $deleteStmt = $con->prepare("DELETE FROM push_subscriptions WHERE MatriID = ? AND endpoint_hash = ?");
    $deleteStmt->bind_param("ss", $matriId, $endpointHash);

    if (!$deleteStmt->execute()) {
        echo json_encode(["status" => "error", "message" => "Could not remove the subscription"]);
        exit;
    }

    /**
     * STEP 2: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Notifications turned off for this device",
        "data"    => [
            "MatriID" => $matriId,
            "Removed" => $deleteStmt->affected_rows
        ]
    ]);

} catch (Exception $e) {
    error_log('remove-push-subscription: ' . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "Could not remove the subscription"]);
}
?>
