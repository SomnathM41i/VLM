<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Razorpay Keys (same keys as website membership_choose.php / payment_success.php)
define('RZP_KEY_ID',     'rzp_live_SjeGNwfy1DxQuC');  // ← Your Razorpay Key ID
define('RZP_KEY_SECRET', 'WrbEZmhz7NlXIHiH58Qb9ux1');  // ← Your Razorpay Key Secret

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
$matriId = normalizeInput($db, 'MatriID');   // Logged-in member
$planId  = normalizeInput($db, 'PlanID');    // Selected membership plan

// Validation
$errors = [];
if (empty($matriId)) $errors[] = "MatriID is required";
if (empty($planId))  $errors[] = "PlanID is required";

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

try {
    /**
     * STEP 1: Fetch member details
     */
    $memberStmt = $con->prepare("SELECT MatriID, Name, Mobile, Mobile2, ConfirmEmail FROM register WHERE MatriID = ? LIMIT 1");
    $memberStmt->bind_param("s", $matriId);
    $memberStmt->execute();
    $memberData = $memberStmt->get_result()->fetch_assoc();

    if (!$memberData) {
        echo json_encode(["status" => "error", "message" => "Member profile not found"]);
        exit;
    }

    /**
     * STEP 2: Fetch plan details
     */
    $planStmt = $con->prepare("SELECT * FROM membershipplan WHERE planid = ? AND plan_status = 'Active' LIMIT 1");
    $planStmt->bind_param("s", $planId);
    $planStmt->execute();
    $planData = $planStmt->get_result()->fetch_assoc();

    if (!$planData) {
        echo json_encode(["status" => "error", "message" => "Membership plan not found"]);
        exit;
    }

    /**
     * STEP 3: Check payment gateway status
     */
    $data_config = $db->get_siteconfig();
    //$pay_on_off  = $data_config->is_pay_gateway_set;
    $pay_on_off = 1;

    if ((int)$pay_on_off === 0) {
        $cmsStmt = $con->prepare("SELECT content FROM cms WHERE cms_id = '22'");
        $cmsStmt->execute();
        $cmsData = $cmsStmt->get_result()->fetch_assoc();

        echo json_encode([
            "status"  => "error",
            "message" => "Online Payment gateway is under maintenance, please choose manual payment",
            "data"    => [
                "ManualPaymentInfo" => $cmsData['content'] ?? ''
            ]
        ]);
        exit;
    }

    $amount        = floatval($planData['planamount']);
    $amountInPaise = (int) round($amount * 100);

    if ($amount <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid plan amount"]);
        exit;
    }

    /**
     * STEP 4: Create Razorpay Order via API (server-side)
     */
    $strinv     = "MAT";
    $strorderid = $strinv . strtoupper(uniqid());

    $payload = json_encode([
        'amount'          => $amountInPaise,
        'currency'        => 'INR',
        'receipt'         => $strorderid,
        'payment_capture' => 1,
        'notes'           => [
            'MatriID' => $matriId,
            'planid'  => $planId,
            'orderid' => $strorderid,
        ],
    ]);

    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_USERPWD        => RZP_KEY_ID . ':' . RZP_KEY_SECRET,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        error_log('Razorpay order creation failed: ' . $response);
        echo json_encode(["status" => "error", "message" => "Could not connect to payment gateway. Please try again."]);
        exit;
    }

    $rzpOrder   = json_decode($response, true);
    $rzpOrderId = $rzpOrder['id'] ?? '';

    if (empty($rzpOrderId)) {
        error_log('Razorpay order id missing in response: ' . $response);
        echo json_encode(["status" => "error", "message" => "Could not connect to payment gateway. Please try again."]);
        exit;
    }

    /**
     * STEP 5: Insert pending transaction into DB
     */
    $planDisplay = $planData['plandisplayname'];
    $now         = date('Y-m-d H:i:s');
    $txnStatus   = 'Pending';

    $txnStmt = $con->prepare("INSERT INTO transactions
                                (order_id, matri_id, plan_id, plan_name, amount, rzp_order_id, status, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $txnStmt->bind_param("ssssssss", $strorderid, $matriId, $planId, $planDisplay, $amount, $rzpOrderId, $txnStatus, $now);

    if (!$txnStmt->execute()) {
        error_log('transactions insert failed: ' . $txnStmt->error);
        echo json_encode(["status" => "error", "message" => "Unable to create payment order. Please try again."]);
        exit;
    }

    /**
     * STEP 6: Response (everything React needs to open Razorpay Checkout)
     */
    $memberName = !empty($memberData['Name']) ? $memberData['Name'] : $memberData['MatriID'];

    $responseData = [
        "key"            => RZP_KEY_ID,
        "rzp_order_id"   => $rzpOrderId,
        "local_order_id" => $strorderid,
        "amount"         => $amount,
        "amount_in_paise"=> $amountInPaise,
        "currency"       => "INR",
        "name"           => "Vivaah Journey",
        "description"    => $planDisplay . " Plan",
        "image"          => ($_ENV['APP_URL'] ?? 'https://vj.digitalji.in/app') . "/icons/pwa-512.png",
        "theme_color"    => "#c0392b",
        "prefill"        => [
            "name"    => $memberName,
            "email"   => $memberData['ConfirmEmail'] ?? '',
            "contact" => $memberData['Mobile'] ?? ''
        ],
        "notes"          => [
            "MatriID"  => $matriId,
            "order_id" => $strorderid,
            "plan_id"  => $planId
        ],
        "member"         => [
            "MatriID" => $memberData['MatriID'],
            "Name"    => $memberName,
            "Contact" => $memberData['Mobile'] ?? '',
            "Mobile"  => $memberData['Mobile2'] ?? ''
        ],
        "plan"           => [
            "PlanID"          => $planData['planid'],
            "PlanDisplayName" => $planDisplay,
            "PlanDuration"    => (int)$planData['planduration'],
            "PlanAmount"      => $amount
        ]
    ];

    echo json_encode([
        "status"  => "success",
        "message" => "Payment order created successfully",
        "data"    => $responseData
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
