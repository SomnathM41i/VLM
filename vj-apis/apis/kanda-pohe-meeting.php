<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

// Collect Inputs
$matriId             = $db->setfilter($_POST['MatriID'] ?? '');
$profile_id          = $db->setfilter($_POST['profile_id'] ?? '');
$preferred_date      = $db->setfilter($_POST['preferred_date'] ?? '');
$preferred_time      = $db->setfilter($_POST['preferred_time'] ?? '');
$preferred_location  = $db->setfilter($_POST['preferred_location'] ?? '');
$notes               = $db->setfilter($_POST['notes'] ?? '');
$created_at          = date('Y-m-d H:i:s');

$errors = [];
if (empty($matriId)) $errors[] = "MatriID is required";
if (empty($profile_id)) $errors[] = "ProfileID is required";
if (empty($preferred_date)) $errors[] = "Preferred date is required";
if (empty($preferred_time)) $errors[] = "Preferred time is required";
if (empty($preferred_location)) $errors[] = "Preferred location is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

// Helpers
function convertTo24Hour($time_am_pm) {
    return empty($time_am_pm) ? null : date("H:i:s", strtotime($time_am_pm));
}
function formatTimeAMPM($time) {
    return empty($time) ? "" : date("h:i A", strtotime($time));
}

// Convert time for DB
$preferred_time_db = convertTo24Hour($preferred_time);

// Check if a pending request exists
$check = $con->prepare("SELECT id FROM kanda_pohe_meeting_requests WHERE user_id=? AND status IN ('Pending','Approved')");
$check->bind_param("s",$matriId);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {
    // Update existing request
    $update = $con->prepare("
        UPDATE kanda_pohe_meeting_requests 
        SET profile_id=?, preferred_date=?, preferred_time=?, preferred_location=?, notes=?, updated_at=NOW()
        WHERE user_id=? AND status IN ('Pending','Approved')
    ");
    $update->bind_param("ssssss",$profile_id,$preferred_date,$preferred_time_db,$preferred_location,$notes,$matriId);
    $update->execute();
    $message = "Meeting request updated successfully";
} else {
    // Insert new request
    $insert = $con->prepare("
        INSERT INTO kanda_pohe_meeting_requests 
        (profile_id,user_id,preferred_date,preferred_time,preferred_location,notes,status,created_at)
        VALUES (?,?,?,?,?,?,'Pending',?)
    ");
    $insert->bind_param("sssssss",$profile_id,$matriId,$preferred_date,$preferred_time_db,$preferred_location,$notes,$created_at);
    $insert->execute();
    $message = "Meeting request submitted successfully";
}

// No member notification: the centre's admin team handles meeting requests.

// Response
echo json_encode([
    "status"=>"success",
    "message"=>$message,
    "data"=>[
        "MatriID"=>$matriId,
        "ProfileID"=>$profile_id,
        "PreferredDate"=>$preferred_date,
        "PreferredTime"=>formatTimeAMPM($preferred_time_db),
        "PreferredLocation"=>$preferred_location,
        "Role"=>"user",
        "Status"=>"Pending"
    ]
]);
?>
