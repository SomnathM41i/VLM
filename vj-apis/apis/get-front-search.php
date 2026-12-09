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
    $gender       = $db->setfilter($_POST['gender'] ?? '');
    $from_age     = isset($_POST['from_age']) ? intval($_POST['from_age']) : 0;
    $to_age       = isset($_POST['to_age']) ? intval($_POST['to_age']) : 0;
    $religion     = $db->setfilter($_POST['religion'] ?? '');
    $marital_status = $db->setfilter($_POST['marital_status'] ?? '');

    if (empty($gender) || !in_array($gender, ['Male', 'Female'])) {
        throw new Exception("Gender is required (Male or Female)");
    }
    if ($from_age < 18 || $to_age < $from_age || $to_age > 80) {
        throw new Exception("Please enter a valid age range (18-80)");
    }

    // Pagination
    $page  = max(1, intval($_POST['page'] ?? 1));
    $limit = max(1, min(100, intval($_POST['limit'] ?? 8)));
    $offset = ($page - 1) * $limit;

    $where = [
        "Gender = '" . mysqli_real_escape_string($con, $gender) . "'",
        "Age BETWEEN $from_age AND $to_age",
        "visibility NOT LIKE 'hidden'",
        "auto_approve = '1'",
        "Status NOT IN ('Banned','InActive')",
        "Photo1 != ''"
    ];

    if ($religion !== '' && strtolower($religion) !== 'any') {
        $where[] = "Religion = '" . mysqli_real_escape_string($con, $religion) . "'";
    }
    if ($marital_status !== '' && strtolower($marital_status) !== 'any') {
        $where[] = "Maritalstatus = '" . mysqli_real_escape_string($con, $marital_status) . "'";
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
            if ($row['photo_visibility'] === 'allphoto') {
                $photoUrl  = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$row['Photo1']}&square=200";
                $isBlurred = false;
            }
        }

        $results[] = [
            'MatriID'         => $row['MatriID'],
            'Name'            => $row['Name'] ?? '',
            'Age'             => $row['Age'] ?? '',
            'Height'          => get_height($row['Height']),
            'Gender'          => $row['Gender'] ?? '',
            'Maritalstatus'   => $row['Maritalstatus'] ?? '',
            'Religion'        => $row['Religion'] ?? '',
            'Education'       => $row['Education'] ?? '',
            'Occupation'      => $row['Occupation'] ?? '',
            'Status'          => $row['Status'] ?? '',
            'photo_url'       => $photoUrl,
            'is_blurred'      => $isBlurred,
            'profile_link'    => "full_profile?id=" . urlencode(base64_encode($row['MatriID']))
        ];
    }

    echo json_encode([
        "status"     => $results ? "success" : "error",
        "message"    => $results ? "Search results found" : "No results found for the given criteria",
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