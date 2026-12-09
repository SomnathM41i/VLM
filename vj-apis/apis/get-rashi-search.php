<?php
require_once('../sys_dbconnection.php');
require_once('../includes/partner_match.php');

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

    $viewerRes = $con->prepare("SELECT * FROM register WHERE MatriID = ? LIMIT 1");
    $viewerRes->bind_param("s", $login);
    $viewerRes->execute();
    $viewer = $viewerRes->get_result()->fetch_assoc();
    $viewerRes->close();
    if (!$viewer) throw new Exception("Invalid logged-in user");

    $rashi  = $db->setfilter($_POST['rashi'] ?? '');
    $nadi   = $db->setfilter($_POST['nadi'] ?? '');
    $devak  = $db->setfilter($_POST['devak'] ?? '');
    $mangal = $db->setfilter($_POST['mangal'] ?? '');

    if ($rashi === '' && $nadi === '' && $devak === '' && $mangal === '') {
        throw new Exception("Please provide at least one filter: rashi, nadi, devak, or mangal");
    }

    $oppositeGender = ($viewer['Gender'] ?? '') === 'Male' ? 'Female' : 'Male';

    $filterClauses = ['r.MatriID <> ?', 'r.Gender = ?', "r.visibility <> 'hidden'", "r.auto_approve = '1'", "r.Status NOT IN ('Banned','InActive')"];
    $params = [$login, $oppositeGender];

    if ($rashi !== '') {
        $filterClauses[] = 'r.Moonsign = ?';
        $params[] = $rashi;
    }
    if ($nadi !== '') {
        $filterClauses[] = 'r.nadi = ?';
        $params[] = $nadi;
    }
    if ($devak !== '') {
        $filterClauses[] = 'r.devak LIKE ?';
        $params[] = '%' . $devak . '%';
    }
    if ($mangal !== '') {
        $filterClauses[] = 'r.Manglik = ?';
        $params[] = $mangal;
    }

    // Block member exclusion
    $filterClauses[] = "NOT EXISTS (SELECT 1 FROM block_member b WHERE (BINARY b.matriid = BINARY ? AND BINARY b.profile_id = BINARY r.MatriID) OR (BINARY b.profile_id = BINARY ? AND BINARY b.matriid = BINARY r.MatriID))";
    $params[] = $login;
    $params[] = $login;

    $whereClause = implode("\nAND ", $filterClauses);
    $types = str_repeat('s', count($params));

    // Pagination
    $page  = max(1, intval($_POST['page'] ?? 1));
    $limit = max(1, min(100, intval($_POST['limit'] ?? 12)));
    $offset = ($page - 1) * $limit;

    // Total count
    $countStmt = $con->prepare("SELECT COUNT(*) AS total FROM register r WHERE $whereClause");
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $totalCount = intval($countStmt->get_result()->fetch_assoc()['total']);
    $countStmt->close();
    $totalPages = max(1, ceil($totalCount / $limit));

    // Fetch profiles
    $allParams   = array_merge($params, [$limit, $offset]);
    $paramTypes  = $types . 'ii';
    $profileStmt = $con->prepare("SELECT r.* FROM register r WHERE $whereClause ORDER BY r.Regdate DESC LIMIT ? OFFSET ?");
    $profileStmt->bind_param($paramTypes, ...$allParams);
    $profileStmt->execute();
    $profileResult = $profileStmt->get_result();

    $results = [];
    while ($profile = $profileResult->fetch_assoc()) {
        $matchScore = partner_match_score($viewer, $profile);
        $photoUrl   = $_ENV['BASE_URL'] . '/gallary/nophoto.jpg';
        $isBlurred  = true;

        $hasApprovedPhoto = ($profile['Photo1Approve'] ?? '') === 'Yes'
            && !empty($profile['Photo1'])
            && $profile['Photo1'] !== 'nophoto.jpg';

        if ($hasApprovedPhoto) {
            if ($profile['photo_visibility'] === 'allphoto') {
                $photoUrl  = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$profile['Photo1']}&square=500";
                $isBlurred = false;
            } elseif ($profile['photo_visibility'] === 'paidphoto' && ($viewer['Status'] ?? '') === 'Paid') {
                $photoUrl  = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$profile['Photo1']}&square=500";
                $isBlurred = false;
            }
        }

        $results[] = [
            'MatriID'           => $profile['MatriID'],
            'Name'              => $profile['Name'] ?? '',
            'Age'               => $profile['Age'] ?? '',
            'Height'            => get_height($profile['Height']),
            'Education'         => $profile['Education'] ?? '',
            'Occupation'        => $profile['Occupation'] ?? '',
            'Religion'          => $profile['Religion'] ?? '',
            'Caste'             => $profile['Caste'] ?? '',
            'Moonsign'          => $profile['Moonsign'] ?? '',
            'nadi'              => $profile['nadi'] ?? '',
            'Manglik'           => $profile['Manglik'] ?? '',
            'devak'             => $profile['devak'] ?? '',
            'match_percentage'  => $matchScore['percentage'] ?? 0,
            'match_label'       => $matchScore['label'] ?? '',
            'match_points'      => $matchScore['points'] ?? 0,
            'photo_url'         => $photoUrl,
            'is_blurred'        => $isBlurred,
            'profile_link'      => "full_profile?id=" . urlencode(base64_encode($profile['MatriID']))
        ];
    }

    $profileStmt->close();

    echo json_encode([
        "status"     => $results ? "success" : "error",
        "message"    => $results ? "Horoscope search results found" : "No profiles match the selected horoscope filters",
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