<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

$market = isset($_POST['market']) ? trim($_POST['market']) : "US";
if ($market != "KR" && $market != "US") {
    $market = "US";
}

$sort = isset($_POST['sort']) ? trim($_POST['sort']) : "date_desc";

$ticker = isset($_POST['ticker']) ? strtoupper(trim($_POST['ticker'])) : "";
$company_name = isset($_POST['company_name']) ? trim($_POST['company_name']) : "";
$check_date = isset($_POST['check_date']) ? trim($_POST['check_date']) : date("Y-m-d");
$sector = isset($_POST['sector']) ? trim($_POST['sector']) : "";
$content = isset($_POST['content']) ? trim($_POST['content']) : "";

if ($ticker == "" || $content == "") {
    die("티커와 내용은 필수입니다.");
}

$sql = "
    INSERT INTO stock_fundamental_note
        (market, ticker, company_name, check_date, sector, content, created_at, updated_at)
    VALUES
        ('".$conn->real_escape_string($market)."',
         '".$conn->real_escape_string($ticker)."',
         '".$conn->real_escape_string($company_name)."',
         '".$conn->real_escape_string($check_date)."',
         '".$conn->real_escape_string($sector)."',
         '".$conn->real_escape_string($content)."',
         NOW(), NOW())
    ON DUPLICATE KEY UPDATE
        company_name = VALUES(company_name),
        sector = VALUES(sector),
        content = VALUES(content),
        updated_at = NOW()
";

if ($conn->query($sql)) {
    echo "<script>alert('저장되었습니다.'); location.href='index.php?market=" . urlencode($market) . "&search=" . urlencode($ticker) . "&sort=" . urlencode($sort) . "';</script>";
} else {
    echo "저장 실패: " . htmlspecialchars($conn->error);
}
?>
