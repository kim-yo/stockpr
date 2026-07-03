<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

function safe_return_url($url, $default_url) {
    $url = trim($url);
    if ($url == "") {
        return $default_url;
    }
    // 외부 사이트로 튀는 것을 방지합니다. 이 프로그램 안의 상대경로만 허용합니다.
    if (preg_match('/^(index|view|watchlist|watch_edit)\.php(\?.*)?$/', $url)) {
        return $url;
    }
    return $default_url;
}

function ensure_watchlist_holding_column($conn) {
    $has_col = false;
    $chk = $conn->query("SHOW COLUMNS FROM stock_watchlist LIKE 'is_holding'");
    if ($chk && $chk->num_rows > 0) {
        $has_col = true;
    }
    if (!$has_col) {
        @$conn->query("ALTER TABLE stock_watchlist ADD is_holding TINYINT(1) NOT NULL DEFAULT 0 AFTER priority");
        $chk2 = $conn->query("SHOW COLUMNS FROM stock_watchlist LIKE 'is_holding'");
        if ($chk2 && $chk2->num_rows > 0) {
            $has_col = true;
        }
    }
    return $has_col;
}

$has_holding_col = ensure_watchlist_holding_column($conn);

$save_type = isset($_POST['save_type']) ? trim($_POST['save_type']) : "direct";
$market = isset($_POST['market']) ? trim($_POST['market']) : "US";
if ($market != "KR" && $market != "US") {
    $market = "US";
}

$ticker = isset($_POST['ticker']) ? strtoupper(trim($_POST['ticker'])) : "";
$company_name = isset($_POST['company_name']) ? trim($_POST['company_name']) : "";
$theme = isset($_POST['theme']) ? trim($_POST['theme']) : "";
$watch_date = isset($_POST['watch_date']) ? trim($_POST['watch_date']) : date("Y-m-d");
$status = isset($_POST['status']) ? trim($_POST['status']) : "관찰";
$priority = isset($_POST['priority']) ? trim($_POST['priority']) : "보통";
$is_holding = isset($_POST['is_holding']) ? 1 : 0;
$memo = isset($_POST['memo']) ? trim($_POST['memo']) : "";
$source_note_id = isset($_POST['source_note_id']) ? intval($_POST['source_note_id']) : 0;
$watch_id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$append_memo = isset($_POST['append_memo']) ? trim($_POST['append_memo']) : "";

if ($append_memo != "") {
    $today_for_memo = date("Y-m-d");
    if ($memo != "") {
        $memo .= "\n\n";
    }
    $memo .= "[" . $today_for_memo . "] " . $append_memo;
}

if ($ticker == "") {
    die("종목코드/티커는 필수입니다.");
}

$allow_status = array("관찰", "매수대기", "보류", "제외");
if (!in_array($status, $allow_status)) {
    $status = "관찰";
}

$allow_priority = array("높음", "보통", "낮음");
if (!in_array($priority, $allow_priority)) {
    $priority = "보통";
}

if ($watch_date == "") {
    $watch_date = date("Y-m-d");
}

$default_return = "watchlist.php?market=" . urlencode($market) . "&search=" . urlencode($ticker);
$return_url = isset($_POST['return_url']) ? safe_return_url($_POST['return_url'], $default_return) : $default_return;

$market_sql = $conn->real_escape_string($market);
$ticker_sql = $conn->real_escape_string($ticker);
$company_sql = $conn->real_escape_string($company_name);
$theme_sql = $conn->real_escape_string($theme);
$watch_date_sql = $conn->real_escape_string($watch_date);
$status_sql = $conn->real_escape_string($status);
$priority_sql = $conn->real_escape_string($priority);
$memo_sql = $conn->real_escape_string($memo);
$is_holding_sql = intval($is_holding);

if ($save_type == "update_by_id" && $watch_id > 0) {
    // 관심종목 상세/목록 수정: id 기준으로 정확히 수정합니다.
    // source_note_id가 0이면 기존 연결값은 유지합니다.
    $source_update_sql = "";
    if ($source_note_id > 0) {
        $source_update_sql = ", source_note_id = " . $source_note_id;
    }
    $holding_update_sql = $has_holding_col ? ", is_holding = ".$is_holding_sql." " : "";

    $sql = "
        UPDATE stock_watchlist SET
            market = '".$market_sql."',
            ticker = '".$ticker_sql."',
            company_name = '".$company_sql."',
            theme = '".$theme_sql."',
            watch_date = '".$watch_date_sql."',
            status = '".$status_sql."',
            priority = '".$priority_sql."'
            ".$holding_update_sql.",
            memo = '".$memo_sql."'
            ".$source_update_sql.",
            updated_at = NOW()
        WHERE id = ".$watch_id."
        LIMIT 1
    ";
} elseif ($save_type == "from_note") {
    // 펀더멘털 화면에서 관심등록할 때는 기존 메모/상태/매수중 여부를 덮어쓰지 않습니다.
    $holding_insert_col = $has_holding_col ? ", is_holding" : "";
    $holding_insert_val = $has_holding_col ? ", 0" : "";
    $sql = "
        INSERT INTO stock_watchlist
            (market, ticker, company_name, theme, watch_date, status, priority".$holding_insert_col.", memo, source_note_id, created_at, updated_at)
        VALUES
            ('".$market_sql."',
             '".$ticker_sql."',
             '".$company_sql."',
             '".$theme_sql."',
             '".$watch_date_sql."',
             '관찰',
             '보통'
             ".$holding_insert_val.",
             '',
             ".$source_note_id.",
             NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            company_name = IF(VALUES(company_name) = '', company_name, VALUES(company_name)),
            theme = IF(VALUES(theme) = '', theme, VALUES(theme)),
            source_note_id = IF(VALUES(source_note_id) = 0, source_note_id, VALUES(source_note_id)),
            updated_at = NOW()
    ";
} else {
    // 직접 등록 또는 목록에서 메모/상태 수정할 때는 입력값을 반영합니다.
    $holding_insert_col = $has_holding_col ? ", is_holding" : "";
    $holding_insert_val = $has_holding_col ? ", ".$is_holding_sql : "";
    $holding_dup_sql = $has_holding_col ? ", is_holding = VALUES(is_holding)" : "";
    $sql = "
        INSERT INTO stock_watchlist
            (market, ticker, company_name, theme, watch_date, status, priority".$holding_insert_col.", memo, source_note_id, created_at, updated_at)
        VALUES
            ('".$market_sql."',
             '".$ticker_sql."',
             '".$company_sql."',
             '".$theme_sql."',
             '".$watch_date_sql."',
             '".$status_sql."',
             '".$priority_sql."'
             ".$holding_insert_val.",
             '".$memo_sql."',
             ".$source_note_id.",
             NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            company_name = VALUES(company_name),
            theme = VALUES(theme),
            watch_date = VALUES(watch_date),
            status = VALUES(status),
            priority = VALUES(priority)
            ".$holding_dup_sql.",
            memo = VALUES(memo),
            source_note_id = IF(VALUES(source_note_id) = 0, source_note_id, VALUES(source_note_id)),
            updated_at = NOW()
    ";
}

if ($conn->query($sql)) {
    $js_return_url = str_replace(array('\\', "'", "\r", "\n"), array('\\\\', "\\'", '', ''), $return_url);
    echo "<script>alert('관심종목이 저장/수정되었습니다.'); location.href='" . $js_return_url . "';</script>";
} else {
    echo "관심종목 저장 실패: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8') . "<br>";
    echo "stock_watchlist 테이블이 없으면 upgrade_watchlist.sql을 먼저 실행해주세요. 매수중 체크 컬럼 오류라면 upgrade_watchlist_holding.sql을 실행해주세요.";
}
?>
