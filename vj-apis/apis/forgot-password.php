<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../test.php'); // contains sendSMTPMail()
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Reset token settings (must be the same in verify-reset-token.php and reset-password.php)
define('RESET_TOKEN_SECRET', $_ENV['RESET_TOKEN_SECRET'] ?? 'CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_STRING');
define('RESET_TOKEN_EXPIRY', 3600); // 1 hour
define('RESET_PAGE_URL', ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . '/reset-password'); // ← React reset-password page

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
$email = normalizeInput($db, 'Email');   // Registered email ID

// Validation
$errors = [];
if (empty($email)) {
    $errors[] = "Email is required";
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "$email is not a valid email address";
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Fetch member account by email
     */
    $memberStmt = $con->prepare("SELECT MatriID, Name, ConfirmEmail, ConfirmPassword, Status FROM register WHERE ConfirmEmail = ? LIMIT 1");
    $memberStmt->bind_param("s", $email);
    $memberStmt->execute();
    $memberData = $memberStmt->get_result()->fetch_assoc();

    if (!$memberData) {
        echo json_encode(["status" => "error", "message" => "Oops.! We Can't Found Your Record."]);
        exit;
    }

    /**
     * STEP 2: Check whether account is banned
     */
    if (($memberData['Status'] ?? '') === 'Banned') {
        echo json_encode(["status" => "error", "message" => "Your account has been Blocked."]);
        exit;
    }

    /**
     * STEP 3: Generate reset token (expires in 1 hour, becomes invalid once password changes)
     */
    $matriId   = $memberData['MatriID'];
    $expiresAt = time() + RESET_TOKEN_EXPIRY;
    $token     = generateResetToken($matriId, $expiresAt, $memberData['ConfirmPassword']);
    $resetLink = RESET_PAGE_URL . '?token=' . urlencode($token);

    /**
     * STEP 4: Build email (same template as website forgot_password_submit)
     */
    $dates   = date('d-m-Y');
    $subject = "Reset Password Request";
    $message = "<!doctype html>
        <html>
        <head>
            <meta charset='utf-8'>
            <title>Forgot Password</title>
        </head>
        <body>
            <table width='467' border='0' style=\"font-family: Arial, sans-serif;\" cellpadding='0' cellspacing='0'>
                <tr>
                    <td width='222'>
                        <img src='" . ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . "/email-logo.png' width='168' height='103' alt='Vivaah Journey'>
                    </td>
                    <td colspan='2' align='center' valign='middle'>Date: $dates</td>
                </tr>
                <tr>
                    <td height='20' colspan='3'>
                        <p>
                            Dear " . htmlspecialchars($memberData['Name']) . ",<br><br>
                            We have received your forgot password request.<br><br>
                            Your Matrimony ID:
                            <strong style='font-size:26px'>" . htmlspecialchars($matriId) . "</strong>
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan='2' valign='top'>
                        Use the link below to recover your password:<br><br>
                        <a href='" . htmlspecialchars($resetLink) . "'>Click Here</a><br><br>
                        This link is valid for 1 hour.
                    </td>
                    <td width='24'>&nbsp;</td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
                <tr>
                    <td>Warm Regards,</td>
                    <td width='221'>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
                <tr>
                    <td colspan='2'>Team: <a href='" . ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . "'>Vivaah Journey</a></td>
                    <td>&nbsp;</td>
                </tr>
            </table>
        </body>
        </html>";

    /**
     * STEP 5: Send email using sendSMTPMail()
     */
    $result = sendSMTPMail($memberData['ConfirmEmail'], $subject, $message);

    if (!$result['success']) {
        error_log('Forgot password SMTP error for ' . $matriId . ': ' . $result['error']);
        echo json_encode(["status" => "error", "message" => "Unable to send the reset email right now. Please try again later."]);
        exit;
    }

    /**
     * STEP 6: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Reset instructions have been mailed to: " . $memberData['ConfirmEmail'] . ". Be sure to check your Junk folder if you do not see an email from us in your Inbox within a few minutes.",
        "data"    => [
            "Email"  => $memberData['ConfirmEmail'],
            "SentOn" => date('d-m-Y')
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}

/**
 * Generate signed reset token: base64url(MatriID|expiry|signature)
 * Signature includes the current password, so the token stops working once the password is changed.
 */
function generateResetToken($matriId, $expiresAt, $currentPassword)
{
    $payload   = $matriId . '|' . $expiresAt;
    $signature = hash_hmac('sha256', $payload . '|' . $currentPassword, RESET_TOKEN_SECRET);
    return rtrim(strtr(base64_encode($payload . '|' . $signature), '+/', '-_'), '=');
}
?>
