<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$market = isset($_POST['market']) ? trim($_POST['market']) : "US";
$search = isset($_POST['search']) ? trim($_POST['search']) : "";
$status = isset($_POST['status']) ? trim($_POST['status']) : "전체";
$holding = isset($_POST['holding']) ? trim($_POST['holding']) : "전체";
$sort = isset($_POST['sort']) ? trim($_POST['sort']) : "watch_desc";

if ($market != "KR" && $market != "US") {
    $market = "US";
}
if ($holding != "전체" && $holding != "매수중") {
    $holding = "전체";
}

if ($id <= 0) {
    die("삭제할 관심종목이 없습니다.");
}

$sql = "
    DELETE FROM stock_watchlist
    WHERE id = ".$id."
      AND market = '".$conn->real_escape_string($market)."'
    LIMIT 1
";

if ($conn->query($sql)) {
    echo "<script>alert('관심종목에서 삭제되었습니다.'); location.href='watchlist.php?market=" . urlencode($market) . "&search=" . urlencode($search) . "&status=" . urlencode($status) . "&holding=" . urlencode($holding) . "&sort=" . urlencode($sort) . "';</script>";
} else {
    echo "관심종목 삭제 실패: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8');
}
?>
