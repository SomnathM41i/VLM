<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../webpush/webpush_functions.php'); // contains sendPushToMember()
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
$matriId  = normalizeInput($db, 'MatriID');   // Member testing their device
$endpoint = isset($_POST['Endpoint']) && is_string($_POST['Endpoint']) ? trim($_POST['Endpoint']) : ''; // The device to test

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
     * STEP 1: The device must be saved for this member. Only the device that asks is
     * notified, and its endpoint is known only to that browser, so this cannot be used
     * to send messages to other members.
     */
    $endpointHash = hash('sha256', $endpoint);

    $subStmt = $con->prepare("SELECT id FROM push_subscriptions WHERE MatriID = ? AND endpoint_hash = ? LIMIT 1");
    $subStmt->bind_param("ss", $matriId, $endpointHash);
    $subStmt->execute();
    $subData = $subStmt->get_result()->fetch_assoc();

    if (!$subData) {
        echo json_encode(["status" => "error", "message" => "Notifications are not turned on for this device"]);
        exit;
    }

    /**
     * STEP 2: Send the test notification to this device only
     */
    $result = sendPushToMember(
        $con,
        $matriId,
        'Notifications are working',
        'You will be notified about new interests and replies here.',
        '/notifications',
        'TEST',
        $endpointHash
    );

    if ($result['sent'] === 0) {
        $message = $result['removed'] > 0
            ? "This device is no longer subscribed. Turn notifications on again."
            : "Could not send the test notification. Please try again later.";
        echo json_encode(["status" => "error", "message" => $message]);
        exit;
    }

    /**
     * STEP 3: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Test notification sent",
        "data"    => [
            "MatriID" => $matriId,
            "SentOn"  => date('d-m-Y')
        ]
    ]);

} catch (Exception $e) {
    error_log('send-test-push: ' . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "Could not send the test notification. Please try again later."]);
}
?>
