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
$matriId      = normalizeInput($db, 'MatriID');          // Logged-in member
$localOrderId = normalizeInput($db, 'local_order_id');   // Our MAT... order id
$errorDesc    = normalizeInput($db, 'error');            // Razorpay error description (optional)

// Validation
$errors = [];
if (empty($matriId))      $errors[] = "MatriID is required";
if (empty($localOrderId)) $errors[] = "local_order_id is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Mark pending transaction as Failed
     */
    $now = date('Y-m-d H:i:s');
    $failStmt = $con->prepare("UPDATE transactions SET status = 'Failed', updated_at = ?
                               WHERE order_id = ? AND matri_id = ? AND status = 'Pending'");
    $failStmt->bind_param("sss", $now, $localOrderId, $matriId);
    $failSuccess = $failStmt->execute();

    if (!$failSuccess || $failStmt->affected_rows === 0) {
        echo json_encode(["status" => "error", "message" => "No pending transaction found or update failed"]);
        exit;
    }

    error_log("Razorpay payment failed for order: $localOrderId — $errorDesc");

    /**
     * STEP 2: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Payment failure recorded successfully",
        "data"    => [
            "MatriID"        => $matriId,
            "local_order_id" => $localOrderId,
            "error"          => $errorDesc,
            "FailedOn"       => date('d-m-Y')
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
