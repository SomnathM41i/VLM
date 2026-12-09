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

$mobile     = $db->setfilter($_POST['mobile'] ?? '');
$countrycode = $db->setfilter($_POST['countrycode'] ?? '');
$email      = $db->setfilter($_POST['email'] ?? '');
$name       = $db->setfilter($_POST['name'] ?? '');

if (empty($mobile) || strlen($mobile) != 10 || !ctype_digit($mobile)) {
    echo json_encode(["status" => "error", "message" => "Please enter a valid 10 digit mobile number"]);
    exit;
}
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["status" => "error", "message" => "Please enter a valid email address"]);
    exit;
}

// OTP ON/OFF setting from siteconfig (same as web asysendotp.php)
$settings = $db->get_siteconfig();
$smsOnOff = $settings ? $settings->otp_on_off : 1;

// Generate OTP
$otp = rand(111111, 999999);

// Store in session (same approach as web asysendotp.php + mail.php)
$_SESSION['otp']         = $otp;
$_SESSION['mobile']      = $mobile;
$_SESSION['countrycode'] = $countrycode !== '' ? $countrycode : '91';
$_SESSION['emailtemp']   = $email;
$_SESSION['Name']        = $name !== '' ? $name : 'User';

$sent = false;
if ($smsOnOff == 1) {
    // Best effort SMS delivery; configured gateway creds overridable via .env
    $smsUrl = $_ENV['SMS_URL'] ?? '';
    if ($smsUrl !== '') {
        $url = str_replace(
            ['{mobile}', '{message}'],
            [$_SESSION['countrycode'] . $mobile, rawurlencode("Welcome To SVR Your OTP: $otp. Thank You Team SVR")],
            $smsUrl
        );
        $response = @file_get_contents($url);
        if ($response !== false) {
            $sent = true;
        }
    }
    // Fallback: email the OTP (same as web mail.php)
    $subject = "OTP Verification";
    $message1 = "<html><body>"
        . "<p>Dear " . $_SESSION['Name'] . "</p>"
        . "<p>Your OTP is <b>$otp</b></p>"
        . "<p>Thank you for registering with us.</p>"
        . "</body></html>";
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8\r\n";
    $headers .= "From: support@svr.com\r\n";
    $mailOk = @mail($email, $subject, $message1, $headers);
    $sent = $sent || $mailOk;
}

$data = [
    "mobile"      => $mobile,
    "sms_enabled" => $smsOnOff == 1,
    "delivered"   => $sent
];

// Test/dev mode: when OTP SMS is switched off the web would skip OTP entirely.
// Mirror that by exposing the OTP so integration testing is possible.
if ($smsOnOff != 1) {
    $data["test_otp"] = $otp;
}

echo json_encode([
    "status"  => "success",
    "message" => "OTP sent successfully",
    "data"    => $data
]);
?>