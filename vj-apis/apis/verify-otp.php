<?php
require_once('../sys_dbconnection.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Allow only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

$mobile = $db->setfilter($_POST['mobile'] ?? '');
$otp    = $db->setfilter($_POST['otp'] ?? '');

if (empty($mobile) || empty($otp)) {
    echo json_encode(["status" => "error", "message" => "Mobile number and OTP are required"]);
    exit;
}
if (!preg_match('/^\d{6}$/', $otp)) {
    echo json_encode(["status" => "error", "message" => "OTP must be 6 digits"]);
    exit;
}

// Match against the OTP stored at send time
if (isset($_SESSION['otp']) && $_SESSION['otp'] == $otp && $_SESSION['mobile'] == $mobile) {
    unset($_SESSION['otp']);
    echo json_encode([
        "status"  => "success",
        "message" => "OTP verified successfully",
        "data"    => ["verified" => true, "mobile" => $mobile]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Invalid OTP. Please try again"]);
}
?>