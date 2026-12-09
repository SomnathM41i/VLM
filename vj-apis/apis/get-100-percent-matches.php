<?php
require_once('../sys_dbconnection.php');
require_once('../includes/partner_match.php');

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Only POST requests allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Only POST requests are allowed"]);
    exit;
}

// Utility: Convert height number to readable string
function get_height($h)
{
    if (!is_numeric($h) || $h < 1) return "Not Set";
    $ft = 4 + floor(($h - 1) / 12);
    $inch = ($h - 1) % 12;
    return $ft . "Ft" . ($inch > 0 ? " $inch inch" : "");
}

try {
    // Get logged-in user
    $login = isset($_POST['MatriID']) ? mysqli_real_escape_string($con, trim($_POST['MatriID'])) : '';
    if (empty($login)) throw new Exception("MatriID is required");

    $res = mysqli_query($con, "SELECT * FROM register WHERE MatriID='$login' LIMIT 1");
    if (!$res || mysqli_num_rows($res) == 0) throw new Exception("Invalid logged-in user");
    $me = mysqli_fetch_assoc($res);

    // Determine match gender
    $match_sex = ($me['Gender'] === 'Male') ? 'Female' : 'Male';

    // Same base query as the web 100% Partner Matches page
    $sql = "SELECT r.* FROM register r
            WHERE r.MatriID <> '$login'
              AND r.Gender = '$match_sex'
              AND r.visibility <> 'hidden'
              AND r.auto_approve = '1'
              AND r.Status NOT IN ('Banned', 'InActive')
              AND NOT EXISTS (
                  SELECT 1 FROM block_member b
                  WHERE (b.matriid = '$login' AND b.profile_id = r.MatriID)
                     OR (b.profile_id = '$login' AND b.matriid = r.MatriID)
              )
            ORDER BY r.Regdate DESC";

    $result = mysqli_query($con, $sql);
    if (!$result) throw new Exception("Database query failed: " . mysqli_error($con));

    // Keep only candidates that are a 100% preference match AND child accepted
    $matches = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $score = partner_match_score($me, $row);
        if ($score['is_100'] && partner_match_is_child_accepted($me, $row)) {
            $matches[] = ['profile' => $row, 'score' => $score];
        }
    }

    // Pagination
    $page = max(1, intval($_POST['page'] ?? 1));
    $limit = max(1, min(100, intval($_POST['limit'] ?? 12)));
    $totalMatches = count($matches);
    $totalPages = max(1, (int)ceil($totalMatches / $limit));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $limit;
    $pageData = array_slice($matches, $offset, $limit);

    $results = [];
    foreach ($pageData as $item) {
        $row = $item['profile'];

        $photoUrl = $_ENV['BASE_URL'] . '/gallary/nophoto.jpg';
        $isBlurred = true;

        if ($row['Photo1'] != 'nophoto.jpg' && $row['Photo1Approve'] == 'Yes') {
            if ($row['photo_visibility'] === 'paidphoto') {
                if ($me['Status'] === 'Paid') {
                    $photoUrl = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$row['Photo1']}&square=500";
                    $isBlurred = false;
                } else {
                    $photoUrl = $_ENV['BASE_URL'] . "/blur.php?image=gallary/{$row['Photo1']}";
                }
            } elseif ($row['photo_visibility'] === 'allphoto') {
                $photoUrl = $_ENV['BASE_URL'] . "/photoprocess.php?image=gallary/{$row['Photo1']}&square=500";
                $isBlurred = false;
            }
        } elseif ($row['Photo1'] != 'nophoto.jpg') {
            $photoUrl = $_ENV['BASE_URL'] . "/blur.php?image=gallary/{$row['Photo1']}";
        }

        $results[] = [
            'MatriID' => $row['MatriID'],
            'Name' => $row['Name'] ?? 'Not Set',
            'Gender' => $row['Gender'] ?? 'Not Set',
            'Age' => $row['Age'] ?? 'Not Set',
            'Height' => get_height($row['Height']),
            'Education' => $row['Education'] ?? 'Not Set',
            'Occupation' => $row['Occupation'] ?? 'Not Set',
            'Religion' => $row['Religion'] ?? 'Not Set',
            'Caste' => $row['Caste'] ?? 'Not Set',
            'Maritalstatus' => $row['Maritalstatus'] ?? 'Not Set',
            'Dist' => $row['Dist'] ?? 'Not Set',
            'Taluka' => $row['Taluka'] ?? 'Not Set',
            'City' => $row['City'] ?? 'Not Set',
            'Photo1' => $row['Photo1'],
            'photo_url' => $photoUrl,
            'is_blurred' => $isBlurred,
            'VIP_profile' => $row['VIP_profile'],
            'Status' => $row['Status'],
            'match_percentage' => (int)$item['score']['percentage'],
            'match_label' => $item['score']['label'],
            'match_points' => $item['score']['points'],
            'watermark' => $isBlurred ? null : 'dishavadhuvar.com',
            'profile_link' => "full_profile?id=" . urlencode(base64_encode($row['MatriID']))
        ];
    }

    echo json_encode([
        "status" => $results ? "success" : "error",
        "message" => $results ? "100% Partner matches found" : "No 100% partner matches found",
        "pagination" => [
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_results' => $totalMatches,
            'per_page' => $limit,
            'has_next' => $page < $totalPages,
            'has_previous' => $page > 1
        ],
        "results" => $results
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_PRETTY_PRINT);
} finally {
    mysqli_close($con);
}
