<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../webpush/webpush_functions.php'); // contains webpushVapidKeys() and sendPushToMember()
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

try {
    /**
     * STEP 1: Read VAPID keys from .env
     */
    $vapid = webpushVapidKeys();

    if (!$vapid) {
        // Names the missing or malformed setting (never its value), so setup can be checked from outside
        echo json_encode(["status" => "error", "message" => "Notifications are not set up on the server yet: " . webpushVapidProblem()]);
        exit;
    }

    /**
     * STEP 2: Response (public key only; the private key never leaves the server)
     */
    echo json_encode([
        "status"  => "success",
        "message" => "VAPID public key",
        "data"    => [
            "PublicKey" => $vapid['public']
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
