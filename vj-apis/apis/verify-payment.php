<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../agent_commission_lib.php');
require_once('../webpush/notify_member.php'); // notifyMember(): app notification list + Web Push
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

define('RZP_KEY_SECRET', 'WrbEZmhz7NlXIHiH58Qb9ux1'); // ← Same secret as create-payment-order.php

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
$matriId      = normalizeInput($db, 'MatriID');               // Logged-in member
$rzpPaymentId = normalizeInput($db, 'razorpay_payment_id');   // From Razorpay handler
$rzpOrderId   = normalizeInput($db, 'razorpay_order_id');     // From Razorpay handler
$rzpSignature = normalizeInput($db, 'razorpay_signature');    // From Razorpay handler
$localOrderId = normalizeInput($db, 'local_order_id');        // Our MAT... order id

// Validation
$errors = [];
if (empty($matriId))      $errors[] = "MatriID is required";
if (empty($rzpPaymentId)) $errors[] = "razorpay_payment_id is required";
if (empty($rzpOrderId))   $errors[] = "razorpay_order_id is required";
if (empty($rzpSignature)) $errors[] = "razorpay_signature is required";
if (empty($localOrderId)) $errors[] = "local_order_id is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Fetch the pending transaction created by create-payment-order.php
     * (plan and amount are taken from here, never from the client)
     */
    $txnStmt = $con->prepare("SELECT * FROM transactions WHERE order_id = ? AND matri_id = ? LIMIT 1");
    $txnStmt->bind_param("ss", $localOrderId, $matriId);
    $txnStmt->execute();
    $txnData = $txnStmt->get_result()->fetch_assoc();

    if (!$txnData) {
        echo json_encode(["status" => "error", "message" => "Transaction not found"]);
        exit;
    }

    if ($txnData['rzp_order_id'] !== $rzpOrderId) {
        echo json_encode(["status" => "error", "message" => "Order mismatch"]);
        exit;
    }

    // Already processed — do not activate the plan twice
    if ($txnData['status'] === 'Success') {
        echo json_encode([
            "status"  => "success",
            "message" => "Payment already verified",
            "data"    => [
                "payment_id" => $txnData['rzp_payment_id'] ?? $rzpPaymentId,
                "order_id"   => $localOrderId,
                "amount"     => (float)$txnData['amount'],
                "plan"       => $txnData['plan_name']
            ]
        ]);
        exit;
    }

    /**
     * STEP 2: Signature Verification
     */
    $generated_signature = hash_hmac(
        'sha256',
        $rzpOrderId . '|' . $rzpPaymentId,
        RZP_KEY_SECRET
    );

    if (!hash_equals($generated_signature, $rzpSignature)) {
        error_log("Razorpay signature mismatch for order: $localOrderId");
        $now = date('Y-m-d H:i:s');
        $failStmt = $con->prepare("UPDATE transactions SET status = 'Failed', updated_at = ? WHERE order_id = ?");
        $failStmt->bind_param("ss", $now, $localOrderId);
        $failStmt->execute();

        echo json_encode(["status" => "error", "message" => "Signature verification failed"]);
        exit;
    }

    /**
     * STEP 3: Signature OK — fetch member details
     */
    $memberStmt = $con->prepare("SELECT * FROM register WHERE MatriID = ? LIMIT 1");
    $memberStmt->bind_param("s", $matriId);
    $memberStmt->execute();
    $rowrenew = $memberStmt->get_result()->fetch_array();

    if (!$rowrenew) {
        echo json_encode(["status" => "error", "message" => "Member not found"]);
        exit;
    }

    $nm     = $rowrenew['Name'];
    $mobile = $rowrenew['Mobile'];
    $email  = $rowrenew['ConfirmEmail'];

    /**
     * STEP 4: Fetch plan details
     */
    $planId   = $txnData['plan_id'];
    $amount   = floatval($txnData['amount']);

    $planStmt = $con->prepare("SELECT * FROM membershipplan WHERE planid = ? LIMIT 1");
    $planStmt->bind_param("s", $planId);
    $planStmt->execute();
    $plan_row = $planStmt->get_result()->fetch_array();

    if (!$plan_row) {
        echo json_encode(["status" => "error", "message" => "Plan not found"]);
        exit;
    }

    $plan          = $plan_row['planname'];          // short plan code
    $memtype       = $plan_row['planname'];          // used in paiddetails.memtype
    $memtyp1       = $plan_row['plandisplayname'];   // used in register.memtype
    $base_duration = (int) $plan_row['planduration'];
    $base_contacts = (int) ($plan_row['plannoofcontacts'] ?? $plan_row['noofcontacts'] ?? 0);

    $oldStatus  = (string)($rowrenew['Status'] ?? '');
    $oldMemtype = (string)($rowrenew['memtype'] ?? '');
    $oldExpiry  = (string)($rowrenew['MemshipExpiryDate'] ?? '');
    $commissionSource = 'Website Registration Purchase';
    if ($oldStatus === 'Paid' && $oldMemtype !== '' && $oldMemtype !== 'Free' && strtotime($oldExpiry) >= strtotime(date('Y-m-d'))) {
        $commissionSource = ($oldMemtype === $memtyp1) ? 'Package Renewal' : 'Package Upgrade';
    }

    /**
     * STEP 5: Duration & Contacts — mirror website logic
     * If Expired or Active → use plan values directly (reset)
     * Otherwise (e.g. still has days left) → add remaining days/contacts on top
     */
    if ($rowrenew['Status'] == 'Expired' || $rowrenew['Status'] == 'Active') {
        $duration = $base_duration;
        $contacts = $base_contacts;
    } else {
        $expStmt = $con->prepare("SELECT DATEDIFF(Memshipexpirydate, CURRENT_DATE) AS exp FROM register WHERE MatriID = ?");
        $expStmt->bind_param("s", $matriId);
        $expStmt->execute();
        $rowexp = $expStmt->get_result()->fetch_assoc();

        $duration = $base_duration + (int)($rowexp['exp'] ?? 0);
        $contacts = $base_contacts + (int)($rowrenew['Noofcontacts'] ?? 0);
    }

    $strexpdate      = date('Y-m-d', strtotime("+$duration days"));
    $activation_date = date('Y-m-d');

    $mode         = 'Razorpay';   // payment mode
    $address      = '';           // not collected in online flow
    $bank_details = 'Razorpay Payment ID: ' . $rzpPaymentId . ' | Order ID: ' . $rzpOrderId;
    $discountcode = '';
    $strstatus    = 'Clear';

    /**
     * STEP 6: Insert into paiddetails
     */
    $paidStmt = $con->prepare("INSERT INTO paiddetails
                                 (Poid, Pmatriid, Pname, Pemail, Paddress, Ppaymode, Pactivedate,
                                  Pplan, memtype, Pplanduration, Pnocontct, Pamount, Pbankdet, Pstatus, discountcode)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $paidStmt->bind_param(
        "sssssssssssssss",
        $localOrderId, $matriId, $nm, $email, $address,
        $mode, $activation_date, $plan, $memtype,
        $duration, $contacts, $amount, $bank_details, $strstatus, $discountcode
    );

    if (!$paidStmt->execute()) {
        error_log('paiddetails insert failed: ' . $paidStmt->error);
        echo json_encode(["status" => "error", "message" => "Database error on insert"]);
        exit;
    }

    /**
     * STEP 7: Update register table
     */
    $regStmt = $con->prepare("UPDATE register SET
                                  Status            = 'Paid',
                                  memtype           = ?,
                                  MemshipExpiryDate = ?,
                                  Noofcontacts      = ?
                              WHERE MatriID = ?");
    $regStmt->bind_param("ssss", $memtyp1, $strexpdate, $contacts, $matriId);

    if (!$regStmt->execute()) {
        error_log('register update failed: ' . $regStmt->error);
        echo json_encode(["status" => "error", "message" => "Database error on update"]);
        exit;
    }

    /**
     * STEP 8: Update transactions table status
     */
    $now = date('Y-m-d H:i:s');
    $txnUpdStmt = $con->prepare("UPDATE transactions SET
                                     rzp_payment_id = ?,
                                     rzp_signature  = ?,
                                     status         = 'Success',
                                     updated_at     = ?
                                 WHERE order_id = ?");
    $txnUpdStmt->bind_param("ssss", $rzpPaymentId, $rzpSignature, $now, $localOrderId);
    $txnUpdStmt->execute();

    /**
     * STEP 9: Agent commission (same as website)
     */
    $rzp_pay_safe       = mysqli_real_escape_string($con, $rzpPaymentId);
    $agentSaleReference = 'WEB-' . $rzp_pay_safe;
    agent_create_commission_for_registered_payment(
        $con,
        $rowrenew,
        $plan_row,
        $amount,
        $agentSaleReference,
        $rzp_pay_safe,
        $commissionSource,
        $activation_date
    );

    /**
     * STEP 9.5: Tell the member the plan is active (app notification list + Web Push)
     */
    notifyMember(
        $con,
        $matriId,
        'Membership activated 🎉',
        "Your $memtyp1 membership is active until " . date('d-m-Y', strtotime($strexpdate)) . '.',
        '/profile/membership',
        'MEMBERSHIP_ACTIVATED'
    );

    /**
     * STEP 10: Notify followers (paid member notification)
     */
    $followStmt = $con->prepare("SELECT profile_id FROM followers WHERE follower_id = ?");
    $followStmt->bind_param("s", $matriId);
    $followStmt->execute();
    $followers = $followStmt->get_result();

    if ($followers && $followers->num_rows > 0) {
        $notiStmt = $con->prepare("INSERT INTO notification (noti_sender, noti_receiver, notification_type, notification_desc)
                                   VALUES (?, ?, 'paid member', 'is a Paid Member')");
        while ($follow_row = $followers->fetch_assoc()) {
            $profileId = $follow_row['profile_id'];
            $notiStmt->bind_param("ss", $matriId, $profileId);
            $notiStmt->execute();
        }
    }

    /**
     * STEP 11: Response (same data the website stores for payment_thankyou.php)
     */
    $responseData = [
        "payment_id"   => $rzpPaymentId,
        "order_id"     => $localOrderId,
        "amount"       => $amount,
        "plan"         => $memtyp1,
        "duration"     => $duration,
        "contacts"     => $contacts,
        "activated_on" => date('d-m-Y'),
        "expiry_date"  => date('d-m-Y', strtotime($strexpdate))
    ];

    echo json_encode([
        "status"  => "success",
        "message" => "Payment verified and membership activated successfully",
        "data"    => $responseData
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
