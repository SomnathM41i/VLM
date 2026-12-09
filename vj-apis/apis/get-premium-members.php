<?php
require_once('../sys_dbconnection.php');
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

function get_height($h) {
    if (!is_numeric($h) || $h < 1) return "Not Set";
    $ft = 4 + floor(($h - 1) / 12);
    $inch = ($h - 1) % 12;
    return $ft . "Ft" . ($inch > 0 ? " $inch inch" : "");
}

try {
    $login = isset($_POST['MatriID']) ? mysqli_real_escape_string($con, trim($_POST['MatriID'])) : '';
    if (empty($login)) throw new Exception("MatriID is required");

    $res = mysqli_query($con, "SELECT * FROM register WHERE MatriID='$login'");
    if (mysqli_num_rows($res) == 0) throw new Exception("Invalid logged-in user");
    $me = mysqli_fetch_assoc($res);

    $match_sex = ($me['Gender'] === 'Male') ? 'Female' : 'Male';
    $religion = mysqli_real_escape_string($con, trim($me['Religion']));
    $caste    = mysqli_real_escape_string($con, trim($me['Caste']));

    // Blocked members (both directions)
    $blocked = [];
    $r = mysqli_query($con, "SELECT matriid FROM block_member WHERE profile_id='$login'");
    while ($row = mysqli_fetch_assoc($r)) $blocked[] = $row['matriid'];

    $blockedBy = [];
    $r2 = mysqli_query($con, "SELECT profile_id FROM block_member WHERE matriid='$login'");
    while ($row = mysqli_fetch_assoc($r2)) $blockedBy[] = $row['profile_id'];

    // Pagination
    $page  = max(1, intval($_POST['page'] ?? 1));
    $limit = max(1, min(100, intval($_POST['limit'] ?? 8)));
    $offset = ($page - 1) * $limit;

    $where = [
        "visibility NOT LIKE 'hidden'",
        "auto_approve = '1'",
        "Status = 'Paid'",
        "MatriID != '$login'",
        "Gender = '$match_sex'"
    ];

    if ($religion !== '') $where[] = "Religion = '$religion'";
    if ($caste !== '')    $where[] = "Caste = '$caste'";

    if (!empty($blocked)) {
        $ids = implode("','", array_map(fn($v) => mysqli_real_escape_string($con, $v), $blocked));
        $where[] = "MatriID NOT IN ('$ids')";
    }
    if (!empty($blockedBy)) {
        $ids = implode("','", array_map(fn($v) => mysqli_real_escape_string($con, $v), $blockedBy));
        $where[] = "MatriID NOT IN ('$ids')";
    }

    $whereClause = implode(' AND ', $where);

    // Total count
    $countRes = mysqli_query($con, "SELECT COUNT(*) as total FROM register WHERE $whereClause");
    $totalCount = intval(mysqli_fetch_assoc($countRes)['total']);
    $totalPages = max(1, ceil($totalCount / $limit));

    $sql = "SELECT * FROM register WHERE $whereClause ORDER BY Regdate DESC LIMIT $offset, $limit";
    $result = mysqli_query($con, $sql);
    if (!$result) throw new Exception("Database query failed: " . mysqli_error($con));

    $results = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $photoUrl = $_ENV['BASE_URL'] . '/gallary/nophoto.jpg';
        $isBlurred = true;

        if ($row['Photo1'] != 'nophoto.jpg' && $row['Photo1Approve'] == 'Yes') {
            if ($row['photo_visibility'] === 'paidphoto' && $me['Status'] === 'Paid') {
                $photoUrl    = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$row['Photo1']}&square=500";
                $isBlurred   = false;
            } elseif ($row['photo_visibility'] === 'allphoto') {
                $photoUrl    = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$row['Photo1']}&square=500";
                $isBlurred   = false;
            }
        }

        $results[] = [
            'MatriID'        => $row['MatriID'],
            'Name'           => $row['Name'] ?? '',
            'Age'            => $row['Age'] ?? '',
            'Height'         => get_height($row['Height']),
            'Education'      => $row['Education'] ?? '',
            'Occupation'     => $row['Occupation'] ?? '',
            'Religion'       => $row['Religion'] ?? '',
            'Caste'          => $row['Caste'] ?? '',
            'Maritalstatus'  => $row['Maritalstatus'] ?? '',
            'Status'         => $row['Status'],
            'photo_url'      => $photoUrl,
            'is_blurred'     => $isBlurred,
            'profile_link'   => "full_profile?id=" . urlencode(base64_encode($row['MatriID']))
        ];
    }

    echo json_encode([
        "status"     => $results ? "success" : "error",
        "message"    => $results ? "Premium matches found" : "No premium matches found",
        "pagination" => [
            'current_page'  => $page,
            'total_pages'   => $totalPages,
            'total_results' => $totalCount,
            'per_page'      => $limit,
            'has_next'      => $page < $totalPages,
            'has_previous'  => $page > 1
        ],
        "results" => $results
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_PRETTY_PRINT);
}
?>