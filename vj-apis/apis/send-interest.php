<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../webpush/notify_member.php'); // notifyMember(): app notification list + Web Push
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
$matriId   = normalizeInput($db, 'MatriID');   // Current user (sender)
$receiverId = normalizeInput($db, 'ReceiverID'); // Profile to send interest to

// Validation
$errors = [];
if (empty($matriId))   $errors[] = "MatriID is required";
if (empty($receiverId)) $errors[] = "ReceiverID is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

// Gate: receiver profile must be admin-approved
$receiverApproveStmt = $con->prepare("SELECT auto_approve FROM register WHERE MatriID = ? LIMIT 1");
$receiverApproveStmt->bind_param("s", $receiverId);
$receiverApproveStmt->execute();
$receiverApprove = $receiverApproveStmt->get_result()->fetch_assoc();
if (!$receiverApprove || ($receiverApprove['auto_approve'] ?? '0') != '1') {
    echo json_encode(["status" => "error", "message" => "This profile is not available."]);
    exit;
}

try {
    /**
     * STEP 1: Check if interest already sent
     */
    $checkStmt = $con->prepare("SELECT * FROM expressinterest WHERE eisender = ? AND eireceiver = ?");
    $checkStmt->bind_param("ss", $matriId, $receiverId);
    $checkStmt->execute();
    $checkRes = $checkStmt->get_result();

    if ($checkRes->num_rows > 0) {
        echo json_encode([
            "status"  => "success",
            "message" => "Interest already sent to this profile",
            "data"    => [
                "MatriID"    => $matriId,
                "ReceiverID" => $receiverId
            ]
        ]);
        exit;
    }

    /**
     * STEP 2: Insert new express interest
     */
    $eisentdt = date('d-m-Y');
    $status = 'Pending';
    $insertStmt = $con->prepare("INSERT INTO expressinterest (eisender, eireceiver, name, eisentdt, status) 
                                 VALUES (?, ?, ?, ?, ?)");
    $insertStmt->bind_param("sssss", $matriId, $receiverId, $receiverId, $eisentdt, $status);
    $insertSuccess = $insertStmt->execute();

    if (!$insertSuccess) {
        echo json_encode(["status" => "error", "message" => "Failed to send express interest: " . $insertStmt->error]);
        exit;
    }

    /**
     * STEP 3: Insert notification
     */
    $notiStmt = $con->prepare("INSERT INTO notification 
                               (noti_sender, noti_receiver, notification_type, notification_desc, seen, date_time) 
                               VALUES (?, ?, 'Connected', 'Connected Members', 'unseen', NOW())");
    $notiStmt->bind_param("ss", $matriId, $receiverId);
    $notiStmt->execute();

    /**
     * STEP 4: Fetch sender and receiver details for email
     */
    $senderStmt = $con->prepare("SELECT Name, Photo1, Age, Height, Religion, mother_tounge, Education, Occupation, 
                                        ConfirmEmail, City 
                                 FROM register WHERE MatriID = ?");
    $senderStmt->bind_param("s", $matriId);
    $senderStmt->execute();
    $senderData = $senderStmt->get_result()->fetch_assoc();

    $receiverStmt = $con->prepare("SELECT Name, ConfirmEmail FROM register WHERE MatriID = ?");
    $receiverStmt->bind_param("s", $receiverId);
    $receiverStmt->execute();
    $receiverData = $receiverStmt->get_result()->fetch_assoc();

    if (!$senderData || !$receiverData) {
        echo json_encode(["status" => "error", "message" => "Sender or receiver profile not found"]);
        exit;
    }
    
    /**
     * STEP 4.5: Notify the receiver (app notification list + Web Push)
     */
    $senderName = notifyFirstName($senderData['Name']);
    notifyMember(
        $con,
        $receiverId,
        'New Interest Received 💖',
        "You have received an express interest from $senderName.",
        '/interests',
        'INTEREST_NOTIFICATION',
        $matriId
    );

    /**
     * STEP 5: Check SMTP and email verification
     */
    $data_config = $db->get_siteconfig();
    $on_off = $data_config->is_smtp_set;

    $emailStmt = $con->prepare("SELECT verification FROM emailverify WHERE MatriID = ?");
    $emailStmt->bind_param("s", $receiverId);
    $emailStmt->execute();
    $emailData = $emailStmt->get_result()->fetch_assoc();
    $emailVerified = $emailData['verification'] ?? 'No';

    $responseData = [
        "MatriID"    => $matriId,
        "ReceiverID" => $receiverId,
        "SentOn"     => $eisentdt
    ];

    /**
     * STEP 6: Send email using mail() if SMTP is enabled and email is verified
     */
    if ((int)$on_off === 1 && $emailVerified === 'Yes') {
        $height = get_height($senderData['Height']);
        $senderName = explode(" ", $senderData['Name'])[0];
        $siteStmt = $con->prepare("SELECT Weblogopath, Webname, WebFriendlyname FROM siteconfig WHERE ID = '1'");
        $siteStmt->execute();
        $siteData = $siteStmt->get_result()->fetch_assoc();
        $logo = $siteData['Weblogopath'] ?? '';
        $site_name = $siteData['Webname'] ?? '';
        $webname = $siteData['WebFriendlyname'] ?? '';

        $subject = "Interest Received by Someone";
        $message = "<!doctype html>
            <html>
            <head>
                <meta charset='utf-8'>
                <title>Interest Received by Someone</title>
            </head>
            <body>
                <table width='467' border='0' style='font-family:\"Lucida Grande\", \"Lucida Sans Unicode\", \"Lucida Sans\", \"DejaVu Sans\", Verdana, sans-serif' cellpadding='0' cellspacing='0'>
                    <tr>
                        <td width='222'><img src='" . ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . "/email-logo.png' width='168' height='103' alt='Vivaah Journey'/></td>
                        <td colspan='2' align='center' valign='middle'>Date: {$eisentdt}</td>
                    </tr>
                    <tr>
                        <td colspan='3'>
                            Dear {$receiverData['Name']},<br>
                            Interest Received by Someone: {$senderName}
                        </td>
                    </tr>
                    <tr>
                        <td><img src='" . $_ENV['BASE_URL'] . "/gallary/{$senderData['Photo1']}' width='209' height='232' alt=''/></td>
                        <td width='221' valign='top'>
                            <p>Name: {$senderName}</p>
                            <p>Age: {$senderData['Age']} Years</p>
                            <p>Height: {$height}</p>
                            <p>City: {$senderData['City']}</p>
                            <p>Occupation: {$senderData['Occupation']}</p>
                            <p>Education: {$senderData['Education']}</p>
                        </td>
                        <td width='24'>&nbsp;</td>
                    </tr>
                    <tr>
                        <td>ID: <a href='" . ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . "/profiles/" . urlencode($matriId) . "'>{$matriId} View Profile</a></td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                    </tr>
                </table>
            </body>
            </html>";

        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: Dishavadhuvar <no-reply@dishavadhuvar.com>\r\n";
        $headers .= "Reply-To: no-reply@dishavadhuvar.com\r\n";

        if (mail($receiverData['ConfirmEmail'], $subject, $message, $headers)) {
            $responseData["email_status"] = "Email sent successfully";
        } else {
            $responseData["email_status"] = "Failed to send email";
        }
    }

    /**
     * STEP 7: Response
     */
    echo json_encode([
        "status"  => "success",
        "message" => "Express interest sent successfully",
        "data"    => $responseData
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}

/**
 * Convert height code to readable format
 */
function get_height($strheight)
{
    $heights = [
        "1" => "4ft", "2" => "4Ft 1 inch", "3" => "4Ft 2 inch", "4" => "4Ft 3 inch", "5" => "4Ft 4 inch",
        "6" => "4Ft 5 inch", "7" => "4Ft 6 inch", "8" => "4Ft 7 inch", "9" => "4Ft 8 inch", "10" => "4Ft 9 inch",
        "11" => "4Ft 10 inch", "12" => "4Ft 11 inch", "13" => "5Ft", "14" => "5Ft 1 inch", "15" => "5Ft 2 inch",
        "16" => "5Ft 3 inch", "17" => "5Ft 4 inch", "18" => "5Ft 5 inch", "19" => "5Ft 6 inch", "20" => "5Ft 7 inch",
        "21" => "5Ft 8 inch", "22" => "5Ft 9 inch", "23" => "5Ft 10 inch", "24" => "5Ft 11 inch", "25" => "6Ft",
        "26" => "6Ft 1 inch", "27" => "6Ft 2 inch", "28" => "6Ft 3 inch", "29" => "6Ft 4 inch", "30" => "6Ft 5 inch",
        "31" => "6Ft 6 inch", "32" => "6Ft 7 inch", "33" => "6Ft 8 inch", "34" => "6Ft 9 inch", "35" => "6Ft 10 inch",
        "36" => "6Ft 11 inch", "37" => "7Ft"
    ];
    return $heights[$strheight] ?? "Null";
}
?>