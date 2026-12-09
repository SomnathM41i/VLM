<?php
require_once('../sys_dbconnection.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mobile = $db->setfilter($_GET['mobile'] ?? '');
} else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mobile = $db->setfilter($_POST['mobile'] ?? '');
} else {
    echo json_encode(["status" => "error", "message" => "Invalid request method"]);
    exit;
}

if (empty($mobile)) {
    echo json_encode(["status" => "error", "message" => "Mobile number is required"]);
    exit;
}

if (strlen($mobile) != 10 || !ctype_digit($mobile)) {
    echo json_encode(["status" => "error", "message" => "Please enter a valid 10 digit mobile number"]);
    exit;
}

$query = $con->prepare("SELECT Mobile FROM register WHERE Mobile = ? LIMIT 1");
$query->bind_param("s", $mobile);
$query->execute();
$result = $query->get_result();

if ($result->num_rows > 0) {
    echo json_encode(["status" => "success", "available" => false, "message" => "Mobile number already registered"]);
} else {
    echo json_encode(["status" => "success", "available" => true, "message" => "Mobile number is available"]);
}
?>