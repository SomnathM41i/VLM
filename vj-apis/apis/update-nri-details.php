<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Allow only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

// Collect Inputs
$matriId = $db->setfilter($_POST['MatriID'] ?? '');

$nri_type               = $db->setfilter($_POST['nri_type'] ?? '');
$nri_citizenship        = $db->setfilter($_POST['nri_citizenship'] ?? '');
$nri_current_country    = $db->setfilter($_POST['nri_current_country'] ?? '');
$nri_current_state      = $db->setfilter($_POST['nri_current_state'] ?? '');
$nri_current_city       = $db->setfilter($_POST['nri_current_city'] ?? '');
$nri_residency_status   = $db->setfilter($_POST['nri_residency_status'] ?? '');
$nri_visa_type          = $db->setfilter($_POST['nri_visa_type'] ?? '');
$nri_visa_expiry        = $db->setfilter($_POST['nri_visa_expiry'] ?? '');
$nri_years_abroad       = $db->setfilter($_POST['nri_years_abroad'] ?? '');
$nri_overseas_mobile    = $db->setfilter($_POST['nri_overseas_mobile'] ?? '');
$nri_income_currency    = $db->setfilter($_POST['nri_income_currency'] ?? '');
$nri_willing_to_relocate = $db->setfilter($_POST['nri_willing_to_relocate'] ?? '');
$nri_settlement_preference = $db->setfilter($_POST['nri_settlement_preference'] ?? '');
$nri_native_place       = $db->setfilter($_POST['nri_native_place'] ?? '');
$nri_preferred_country  = $db->setfilter($_POST['nri_preferred_country'] ?? '');

// Allowed values (matches web nri_registration.php)
$nriTypes = ['NRI', 'OCI', 'PIO', 'Foreign Citizen'];
$visaTypes = ['Work Visa', 'Student Visa', 'Dependent Visa', 'Business Visa', 'Other', 'Not Applicable'];
$relocationOptions = ['Yes', 'No', 'Depends'];
$settlementOptions = ['India', 'Abroad', 'Undecided'];

// Validation
$errors = [];
if (empty($matriId)) $errors[] = "MatriID is required";

$required = [
    'nri_type' => 'NRI type',
    'nri_citizenship' => 'citizenship',
    'nri_current_country' => 'current country',
    'nri_current_state' => 'current state or province',
    'nri_current_city' => 'current city',
    'nri_residency_status' => 'residency status',
    'nri_visa_type' => 'visa type',
    'nri_years_abroad' => 'years living abroad',
    'nri_overseas_mobile' => 'overseas mobile number',
    'nri_income_currency' => 'income currency',
    'nri_willing_to_relocate' => 'relocation preference',
    'nri_settlement_preference' => 'settlement preference',
    'nri_native_place' => 'native place in India',
    'nri_preferred_country' => 'preferred country after marriage'
];
foreach ($required as $field => $label) {
    if (${$field} === '') $errors[] = "Please select or enter $label.";
}

if ($nri_type !== '' && !in_array($nri_type, $nriTypes, true)) {
    $errors[] = "Please select a valid NRI type.";
}
if ($nri_visa_type !== '' && !in_array($nri_visa_type, $visaTypes, true)) {
    $errors[] = "Please select a valid visa type.";
}
if ($nri_visa_type !== '' && $nri_visa_type !== 'Not Applicable') {
    $expiry = DateTime::createFromFormat('Y-m-d', $nri_visa_expiry);
    if (!$expiry || $expiry->format('Y-m-d') !== $nri_visa_expiry) {
        $errors[] = "Please enter a valid visa expiry date.";
    }
} else {
    $nri_visa_expiry = '';
}
if ($nri_years_abroad !== '' && (!ctype_digit($nri_years_abroad) || (int)$nri_years_abroad > 80)) {
    $errors[] = "Years living abroad must be between 0 and 80.";
}
if ($nri_overseas_mobile !== '' && !preg_match('/^\+?[0-9][0-9\s-]{6,23}$/', $nri_overseas_mobile)) {
    $errors[] = "Please enter a valid overseas mobile number with country code.";
}
if ($nri_willing_to_relocate !== '' && !in_array($nri_willing_to_relocate, $relocationOptions, true)) {
    $errors[] = "Please select a valid relocation preference.";
}
if ($nri_settlement_preference !== '' && !in_array($nri_settlement_preference, $settlementOptions, true)) {
    $errors[] = "Please select a valid settlement preference.";
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

// Update query (same columns as step2.php save_registration_location_details)
$query = $con->prepare("
    UPDATE register SET
        profile_location_type = 'NRI',
        nri_type = ?,
        nri_citizenship = ?,
        nri_current_country = ?,
        nri_current_state = ?,
        nri_current_city = ?,
        nri_residency_status = ?,
        nri_visa_type = ?,
        nri_visa_expiry = ?,
        nri_years_abroad = ?,
        nri_overseas_mobile = ?,
        nri_income_currency = ?,
        nri_willing_to_relocate = ?,
        nri_settlement_preference = ?,
        nri_native_place = ?,
        nri_preferred_country = ?
    WHERE MatriID = ?
");

$yearsAbroad = ($nri_years_abroad !== '') ? (string)(int)$nri_years_abroad : null;

$query->bind_param(
    "ssssssssssssssss",   // 15 nri fields + matriId
    $nri_type, $nri_citizenship, $nri_current_country, $nri_current_state, $nri_current_city,
    $nri_residency_status, $nri_visa_type, $nri_visa_expiry,
    $yearsAbroad, $nri_overseas_mobile, $nri_income_currency,
    $nri_willing_to_relocate, $nri_settlement_preference,
    $nri_native_place, $nri_preferred_country, $matriId
);

if ($query->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "NRI details updated successfully",
        "data" => [
            "MatriID"          => $matriId,
            "NriType"          => $nri_type,
            "CurrentCountry"   => $nri_current_country,
            "CurrentCity"      => $nri_current_city,
            "ResidencyStatus"  => $nri_residency_status,
            "PreferredCountry" => $nri_preferred_country
        ]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Database update failed"]);
}
?>