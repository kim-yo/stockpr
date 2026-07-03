<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$market = isset($_POST['market']) ? trim($_POST['market']) : "US";
$search = isset($_POST['search']) ? trim($_POST['search']) : "";
$sort = isset($_POST['sort']) ? trim($_POST['sort']) : "date_desc";

if ($market != "KR" && $market != "US") {
    $market = "US";
}

if ($id <= 0) {
    die("삭제할 자료가 없습니다.");
}

// 안전하게 현재 시장과 id가 맞는 것만 삭제
$sql = "
    DELETE FROM stock_fundamental_note
    WHERE id = ".$id."
      AND market = '".$conn->real_escape_string($market)."'
    LIMIT 1
";

if ($conn->query($sql)) {
    echo "<script>alert('삭제되었습니다.'); location.href='index.php?market=" . urlencode($market) . "&search=" . urlencode($search) . "&sort=" . urlencode($sort) . "';</script>";
} else {
    echo "삭제 실패: " . htmlspecialchars($conn->error);
}
?>
