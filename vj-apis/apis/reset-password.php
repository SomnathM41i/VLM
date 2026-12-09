<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Reset token settings (must be the same in forgot-password.php and verify-reset-token.php)
define('RESET_TOKEN_SECRET', $_ENV['RESET_TOKEN_SECRET'] ?? 'CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_STRING');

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
$token           = normalizeInput($db, 'Token');             // Token from reset link
$newPassword     = normalizeInput($db, 'NewPassword');       // New password
$confirmPassword = normalizeInput($db, 'ConfirmPassword');   // Confirm password

// Validation
$errors = [];
if (empty($token))           $errors[] = "Token is required";
if (empty($newPassword))     $errors[] = "NewPassword is required";
if (empty($confirmPassword)) $errors[] = "ConfirmPassword is required";

if (empty($errors)) {
    if (strlen($newPassword) < 5)            $errors[] = "Password must be at least 5 characters";
    if (preg_match('/\s/', $newPassword))    $errors[] = "Password must not contain spaces";
    if ($newPassword !== $confirmPassword)   $errors[] = "Password not Match";
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Validate token
     */
    $memberData = verifyResetToken($con, $token);

    if (!$memberData) {
        echo json_encode(["status" => "error", "message" => "This reset link is invalid or has expired. Please request a new one."]);
        exit;
    }

    $matriId = $memberData['MatriID'];

    /**
     * STEP 2: Update password (same column as website new_pass.php)
     */
    $updateStmt = $con->prepare("UPDATE register SET ConfirmPassword = ? WHERE MatriID = ?");
    $updateStmt->bind_param("ss", $confirmPassword, $matriId);
    $updateSuccess = $updateStmt->execute();

    if (!$updateSuccess) {
        echo json_encode(["status" => "error", "message" => "Password update failed"]);
        exit;
    }

    /**
     * STEP 3: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Your Password Change Successfully",
        "data"    => [
            "MatriID"   => $matriId,
            "ChangedOn" => date('d-m-Y')
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}

/**
 * Verify signed reset token and return member row, or false if invalid / expired / already used
 */
function verifyResetToken($con, $token)
{
    $decoded = base64_decode(strtr($token, '-_', '+/'), true);
    if ($decoded === false) return false;

    $parts = explode('|', $decoded);
    if (count($parts) !== 3) return false;

    list($matriId, $expiresAt, $signature) = $parts;
    if ((int)$expiresAt < time()) return false;

    $stmt = $con->prepare("SELECT MatriID, Name, ConfirmPassword, Status FROM register WHERE MatriID = ? LIMIT 1");
    $stmt->bind_param("s", $matriId);
    $stmt->execute();
    $member = $stmt->get_result()->fetch_assoc();

    if (!$member || ($member['Status'] ?? '') === 'Banned') return false;

    $expected = hash_hmac('sha256', $matriId . '|' . $expiresAt . '|' . $member['ConfirmPassword'], RESET_TOKEN_SECRET);
    if (!hash_equals($expected, $signature)) return false;

    return $member;
}
?>
