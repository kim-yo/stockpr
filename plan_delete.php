<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";
include "./plan_lib.php";

ensure_trade_plan_table($conn);

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$market = get_post('market', 'US');
if ($market != 'KR' && $market != 'US') $market = 'US';
$return_url = isset($_POST['return_url']) ? safe_return_url($_POST['return_url'], 'plan_list.php?market='.urlencode($market)) : 'plan_list.php?market='.urlencode($market);

if ($id <= 0) die('삭제할 계획서 ID가 없습니다.');

$sql = "DELETE FROM stock_trade_plan WHERE id = ".$id." LIMIT 1";
if ($conn->query($sql)) {
    $js_return_url = str_replace(array('\\', "'", "\r", "\n"), array('\\\\', "\\'", '', ''), $return_url);
    echo "<script>alert('계획서가 삭제되었습니다.'); location.href='".$js_return_url."';</script>";
} else {
    echo "계획서 삭제 실패: " . h($conn->error);
}
?>
