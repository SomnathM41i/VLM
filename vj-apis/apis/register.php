<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once('../sys_dbconnection.php');
require_once('../agent_commission_lib.php');
include('../auto_approve.php');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

// Collect inputs
$fname    = $db->setfilter($_POST['fname'] ?? '');
$lname    = $db->setfilter($_POST['lname'] ?? '');
$email    = $db->setfilter($_POST['email'] ?? '');
$pass     = $db->setfilter($_POST['pass'] ?? '');
$gender   = $db->setfilter($_POST['gender'] ?? '');
$dobDay   = $db->setfilter($_POST['dob'] ?? '');
$dobMonth = $db->setfilter($_POST['dobMonth'] ?? '');
$dobYear  = $db->setfilter($_POST['dobYear'] ?? '');

// New params
$Profilecreatedby     = $db->setfilter($_POST['Profilecreatedby'] ?? '');
$maritalstatus  = $db->setfilter($_POST['maritalstatus'] ?? '');
$noofchildren   = $db->setfilter($_POST['noofchildren'] ?? '');
$childrenstatus = $db->setfilter($_POST['childrenstatus'] ?? '');
$childAcceptance = $db->setfilter($_POST['child_acceptance'] ?? '');
$religion       = $db->setfilter($_POST['religion'] ?? '');
$caste          = $db->setfilter($_POST['caste'] ?? '');
$subcaste       = $db->setfilter($_POST['subcaste'] ?? '');
$countrycode    = $db->setfilter($_POST['countrycode'] ?? '');
// $district    = $db->setfilter($_POST['district'] ?? '');
$mobile         = $db->setfilter($_POST['mobile'] ?? '');
$aboutus        = $db->setfilter($_POST['aboutus'] ?? '');

// New params
$middle_name          = $db->setfilter($_POST['middle_name'] ?? '');
$profile_location_type = $db->setfilter($_POST['profile_location_type'] ?? '');
$terms_accepted       = $db->setfilter($_POST['terms_accepted'] ?? '');
$regno                = $db->setfilter($_POST['regno'] ?? '');
$signdate             = $db->setfilter($_POST['signdate'] ?? '');
$Relation_id          = $db->setfilter($_POST['Relation_id'] ?? '0');
$franchise_id         = $db->setfilter($_POST['franchise_id'] ?? $_GET['token'] ?? '');

// setfilter() returns null for empty input. Every optional column below is
// NOT NULL (MariaDB runs non-strict here), and an explicit NULL is rejected
// even in non-strict mode, so collapse optional values to '' before binding.
$Profilecreatedby      = $Profilecreatedby ?? '';
$maritalstatus         = $maritalstatus ?? '';
$noofchildren          = $noofchildren ?? '';
$childrenstatus        = $childrenstatus ?? '';
$childAcceptance       = $childAcceptance ?? '';
$religion              = $religion ?? '';
$caste                 = $caste ?? '';
$subcaste              = $subcaste ?? '';
$countrycode           = $countrycode ?? '';
$aboutus               = $aboutus ?? '';
$profile_location_type = $profile_location_type ?? '';
$regno                 = $regno ?? '';
$signdate              = $signdate ?? '';
$franchise_id          = $franchise_id ?? '';
$Relation_id           = ($Relation_id === null || $Relation_id === '') ? 0 : $Relation_id;

// Normalize signdate (d-m-Y -> Y-m-d)
if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $signdate)) {
    $sigParts  = explode('-', $signdate);
    $signdate  = $sigParts[2] . '-' . $sigParts[1] . '-' . $sigParts[0];
}

// Build DOB
$dob = "$dobYear-$dobMonth-$dobDay";

// Validate inputs
$errors = [];
if (empty($fname)) $errors[] = "First name is required";
if (empty($lname)) $errors[] = "Last name is required";
if (!filter_var((string) $email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
if (empty($pass) || strlen($pass) < 4) $errors[] = "Password must be at least 4 characters";
if (empty($dobYear) || empty($dobMonth) || empty($dobDay)) $errors[] = "Date of Birth is required";
if (empty($gender)) $errors[] = "Gender is required";
if (empty($mobile)) $errors[] = "Mobile number is required";
if (!empty($childAcceptance) && !in_array($childAcceptance, ['Do Not Accept Children', 'Boy Child', 'Girl Child', 'Both Boy and Girl Child'], true)) {
    $errors[] = "Invalid child acceptance value";
}
if ($terms_accepted !== '1') {
    $errors[] = "Terms & conditions must be accepted";
}
if (!in_array($profile_location_type, ['Indian Resident', 'NRI'], true)) {
    $errors[] = "Please select profile location";
}
if (!empty($middle_name) && !preg_match('/^[A-Za-z ]+$/', (string) $middle_name)) {
    $errors[] = "Middle name must contain only letters";
}
if (!empty($pass) && strlen($pass) > 35) {
    $errors[] = "Password must not exceed 35 characters";
}

// Check duplicate email
if (empty($errors)) {
    $emailCheck = $con->prepare("SELECT ConfirmEmail FROM register WHERE ConfirmEmail = ?");
    $emailCheck->bind_param("s", $email);
    $emailCheck->execute();
    if ($emailCheck->get_result()->num_rows > 0) {
        $errors[] = "Email already registered";
    }
}

if (empty($errors)) {
    $mobileCheck = $con->prepare("SELECT Mobile FROM register WHERE Mobile = ?");
    $mobileCheck->bind_param("s", $mobile);
    $mobileCheck->execute();
    if ($mobileCheck->get_result()->num_rows > 0) {
        $errors[] = "Mobile number already registered";
    }
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

// Calculate Age
try {
    $dobDate = new DateTime($dob);
    $today   = new DateTime();
    $diff    = $today->diff($dobDate);

    $age  = $diff->y . " Years " . $diff->m . " Months " . $diff->d . " Days";
    $ageYears = $diff->y;
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Invalid DOB"]);
    exit;
}

// Minimum age validation (matches web signup.php getage())
if ($gender === 'Male' && $ageYears < 21) {
    $errors[] = "Your age must be over 21 to register";
}
if ($gender === 'Female' && $ageYears < 18) {
    $errors[] = "Your age must be over 18 to register";
}

if (!empty($errors)) {
    echo json_encode(["status" => "error", "message" => implode(", ", $errors)]);
    exit;
}

// Generate MatriID
$resMax = mysqli_query($con, "SELECT MAX(id) AS max FROM register");
$rowMax = mysqli_fetch_assoc($resMax);
$RID = $rowMax['max'] + 1;

$resSite = mysqli_query($con, "SELECT prefix FROM siteconfig");
$rowSite = mysqli_fetch_assoc($resSite);
$prefix = $rowSite['prefix'];
$matriId = $prefix . $RID;

$checkQuery = mysqli_query(
    $con,
    "SELECT 1 FROM register WHERE MatriID = '" . mysqli_real_escape_string($con, $matriId) . "' LIMIT 1"
);

if (mysqli_num_rows($checkQuery) > 0) {
    // MatriID already exists → generate new one using timestamp
    $matriId = $prefix . time();
}

$name = ucfirst(trim($fname . ' ' . $middle_name)) . " " . ucfirst($lname);

// Insert record
$query = $con->prepare("
    INSERT INTO register 
    (Name, DOB, ConfirmEmail, ConfirmPassword, MatriID, Gender, Age,
     Profilecreatedby, maritalstatus, PE_HaveChildren, childrenlivingstatus, child_acceptance, religion, caste, subcaste,
     countrycode, Mobile, aboutus, profile_location_type, regno, signdate, Relation_id, franchise_id,
     Status, otp, Regdate, Termsofservice, Photo1, theme, visibility, follow,
     horoscope_visibility, memtype, auto_approve, profile_approve, franch_pay, reg_step, photo_visibility, phone_visibility) 
    VALUES (?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?,
            'Active', 'yes', NOW(), ?, 'nophoto.jpg', '9', 'Yes',
            'visible', 'paidhoro', 'Free', ?, 'No', 'NotPaid', '1', 'allphoto', 'paidphone')
");

$auto_approve = 0; // New registrations always start pending admin approval
$term = ($terms_accepted === '1') ? 'I Agree T&c' : $terms_accepted;

$query->bind_param(
    "ssssssssssssssssssssssssi",
    $name,
    $dob,
    $email,
    $pass,
    $matriId,
    $gender,
    $age,
    $Profilecreatedby,
    $maritalstatus,
    $noofchildren,
    $childrenstatus,
    $childAcceptance,
    $religion,
    $caste,
    $subcaste,
    $countrycode,
    $mobile,
    $aboutus,
    $profile_location_type,
    $regno,
    $signdate,
    $Relation_id,
    $franchise_id,
    $term,
    $auto_approve
);

if ($query->execute()) {
    agent_link_registered_customer($con, mysqli_insert_id($con), $matriId, $mobile, $email);
    echo json_encode([
        "status" => "success",
        "message" => "Registration successful",
        "data" => [
            "MatriID" => $matriId,
            "Name"    => $name,
            "Email"   => $email,
            "Gender"  => $gender,
            "Mobile"  => $mobile,
            "password"  => $pass,
            "Age"     => $age
        ]
    ]);
} else {
    // Duplicate-key (1062) is the final DB-level guard against the same mobile
    // being registered twice, even when two requests race past the SELECT check.
    if ($con->errno === 1062) {
        echo json_encode(["status" => "error", "message" => "Mobile number already registered"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Registration failed. Please try again."]);
    }
}
