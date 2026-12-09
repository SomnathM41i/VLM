<?php
require_once('../sys_dbconnection.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $email = $db->setfilter($_GET['email'] ?? '');
} else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $db->setfilter($_POST['email'] ?? '');
} else {
    echo json_encode(["status" => "error", "message" => "Invalid request method"]);
    exit;
}

if (empty($email)) {
    echo json_encode(["status" => "error", "message" => "Email is required"]);
    exit;
}

$query = $con->prepare("SELECT ConfirmEmail FROM register WHERE ConfirmEmail = ? LIMIT 1");
$query->bind_param("s", $email);
$query->execute();
$result = $query->get_result();

if ($result->num_rows > 0) {
    echo json_encode(["status" => "success", "available" => false, "message" => "Email already registered"]);
} else {
    echo json_encode(["status" => "success", "available" => true, "message" => "Email is available"]);
}
?>