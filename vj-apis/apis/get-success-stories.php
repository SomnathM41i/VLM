<?php
require_once('../sys_dbconnection.php');

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Only GET requests are allowed"]);
    exit;
}

try {
    $page  = max(1, intval($_GET['page'] ?? 1));
    $limit = max(1, min(50, intval($_GET['limit'] ?? 6)));
    $offset = ($page - 1) * $limit;

    $countRes = mysqli_query($con, "SELECT COUNT(*) as total FROM successstory WHERE approve='Yes'");
    $totalCount = intval(mysqli_fetch_assoc($countRes)['total']);
    $totalPages = max(1, ceil($totalCount / $limit));

    $sql = "SELECT ID, bridalname AS bride_name, groomname AS groom_name, weddingphoto, marriagedate, approve
            FROM successstory
            WHERE approve='Yes'
            ORDER BY id DESC
            LIMIT $offset, $limit";
    $result = mysqli_query($con, $sql);
    if (!$result) throw new Exception("Database query failed: " . mysqli_error($con));

    $results = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $weddingPhoto = $_ENV['BASE_URL'] . '/success/' . $row['weddingphoto'];

        $results[] = [
            'id'           => intval($row['ID']),
            'bride_name'   => $row['bride_name'] ?? '',
            'groom_name'   => $row['groom_name'] ?? '',
            'wedding_photo'=> $weddingPhoto,
            'marriage_date'=> $row['marriagedate'] ?? ''
        ];
    }

    echo json_encode([
        "status"     => $results ? "success" : "error",
        "message"    => $results ? "Success stories found" : "No success stories available yet",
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