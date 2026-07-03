<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

$WATCHLIST_VERSION = "관심종목 v2026.06.29-visible-02";

function short_text($s, $len) {
    $s = trim(strval($s));
    if ($s === '') return '';
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($s, 'UTF-8') > $len ? mb_substr($s, 0, $len, 'UTF-8') . '...' : $s;
    }
    return strlen($s) > $len ? substr($s, 0, $len) . '...' : $s;
}

function show_empty($v) {
    $v = trim(strval($v));
    return $v === '' ? '-' : $v;
}

function short_date($v) {
    $v = trim(strval($v));
    if ($v === '') return '-';
    if (preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $v, $m)) return $m[2].'-'.$m[3];
    return $v;
}

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function chart_url($market, $ticker) {
    $ticker = strtoupper(trim($ticker));
    if ($market == "KR") {
        $symbol = "KRX:" . preg_replace('/[^0-9]/', '', $ticker);
    } else {
        $symbol = preg_replace('/[^A-Z0-9\.\-]/', '', $ticker);
    }
    return "https://www.tradingview.com/chart/?symbol=" . urlencode($symbol) . "&interval=D";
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

$market = isset($_GET['market']) ? trim($_GET['market']) : "US";
if ($market != "KR" && $market != "US") {
    $market = "US";
}

$search = isset($_GET['search']) ? trim($_GET['search']) : "";
$status = isset($_GET['status']) ? trim($_GET['status']) : "전체";
$holding = isset($_GET['holding']) ? trim($_GET['holding']) : "전체";
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : "watch_desc";
$show_add = isset($_GET['show_add']) ? trim($_GET['show_add']) : "0";

$status_list = array("전체", "관찰", "매수대기", "보류", "제외");
if (!in_array($status, $status_list)) {
    $status = "전체";
}
if ($holding != "전체" && $holding != "매수중") {
    $holding = "전체";
}

$sort_list = array(
    "holding"    => ($has_holding_col ? "w.is_holding DESC, FIELD(w.priority, '높음', '보통', '낮음'), w.watch_date DESC, w.id DESC" : "FIELD(w.priority, '높음', '보통', '낮음'), w.watch_date DESC, w.id DESC"),
    "watch_desc" => "w.watch_date DESC, w.updated_at DESC, w.id DESC",
    "watch_asc"  => "w.watch_date ASC, w.updated_at ASC, w.id ASC",
    "ticker_asc" => "w.ticker ASC, w.watch_date DESC, w.id DESC",
    "ticker_desc"=> "w.ticker DESC, w.watch_date DESC, w.id DESC",
    "priority"   => "FIELD(w.priority, '높음', '보통', '낮음'), w.watch_date DESC, w.id DESC",
    "status"     => "w.status ASC, w.watch_date DESC, w.id DESC"
);
if (!isset($sort_list[$sort])) {
    $sort = "watch_desc";
}
$order_by = $sort_list[$sort];

function watch_sort_link($market, $search, $status, $holding, $sort_value) {
    return "watchlist.php?market=" . urlencode($market) .
           "&search=" . urlencode($search) .
           "&status=" . urlencode($status) .
           "&holding=" . urlencode($holding) .
           "&sort=" . urlencode($sort_value);
}

function watch_sort_class($current_sort, $my_sort) {
    return $current_sort == $my_sort ? "sort-btn active" : "sort-btn";
}

function status_link($market, $search, $status_value, $holding, $sort) {
    return "watchlist.php?market=" . urlencode($market) .
           "&search=" . urlencode($search) .
           "&status=" . urlencode($status_value) .
           "&holding=" . urlencode($holding) .
           "&sort=" . urlencode($sort);
}

function status_class($current_status, $my_status) {
    return $current_status == $my_status ? "sort-btn active" : "sort-btn";
}

function holding_link($market, $search, $status, $holding_value, $sort) {
    return "watchlist.php?market=" . urlencode($market) .
           "&search=" . urlencode($search) .
           "&status=" . urlencode($status) .
           "&holding=" . urlencode($holding_value) .
           "&sort=" . urlencode($sort);
}

function holding_class($current_holding, $my_holding) {
    return $current_holding == $my_holding ? "sort-btn active" : "sort-btn";
}

function status_badge_class($status) {
    if ($status == "매수대기") return "status-badge status-wait";
    if ($status == "보류") return "status-badge status-hold";
    if ($status == "제외") return "status-badge status-out";
    return "status-badge status-watch";
}

function priority_badge_class($priority) {
    if ($priority == "높음") return "priority-badge priority-high-badge";
    if ($priority == "낮음") return "priority-badge priority-low-badge";
    return "priority-badge priority-normal-badge";
}

function watch_add_link($market, $search, $status, $holding, $sort) {
    return watch_sort_link($market, $search, $status, $holding, $sort) . "&show_add=1";
}

$market_sql = $conn->real_escape_string($market);
$where = " WHERE w.market = '".$market_sql."' ";

if ($status != "전체") {
    $where .= " AND w.status = '".$conn->real_escape_string($status)."' ";
}

if ($holding == "매수중" && $has_holding_col) {
    $where .= " AND w.is_holding = 1 ";
}

if ($search != "") {
    $like = "%" . $search . "%";
    $like_sql = $conn->real_escape_string($like);
    $where .= " AND (w.ticker LIKE '".$like_sql."' OR w.company_name LIKE '".$like_sql."' OR w.theme LIKE '".$like_sql."' OR w.memo LIKE '".$like_sql."') ";
}

$list_rows = array();
$list_error = "";
$holding_select = $has_holding_col ? "w.is_holding" : "0 AS is_holding";
$sql = "
    SELECT
        w.id, w.market, w.ticker, w.company_name, w.theme, w.watch_date,
        w.status, w.priority, ".$holding_select.", w.memo, w.source_note_id, w.created_at, w.updated_at,
        (SELECT f.id FROM stock_fundamental_note f
          WHERE f.market = w.market AND f.ticker = w.ticker
          ORDER BY f.check_date DESC, f.updated_at DESC, f.id DESC LIMIT 1) AS fundamental_id,
        (SELECT f.check_date FROM stock_fundamental_note f
          WHERE f.market = w.market AND f.ticker = w.ticker
          ORDER BY f.check_date DESC, f.updated_at DESC, f.id DESC LIMIT 1) AS latest_check_date,
        (SELECT COUNT(*) FROM stock_fundamental_note f
          WHERE f.market = w.market AND f.ticker = w.ticker) AS fundamental_count
    FROM stock_watchlist w
    ".$where."
    ORDER BY ".$order_by."
    LIMIT 300
";
$res = $conn->query($sql);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $list_rows[] = $r;
    }
} else {
    $list_error = $conn->error;
}

$display_count = count($list_rows);
$holding_count = 0;
$high_priority_count = 0;
$status_counts = array("관찰" => 0, "매수대기" => 0, "보류" => 0, "제외" => 0);
foreach ($list_rows as $r) {
    if (intval($r['is_holding']) == 1) $holding_count++;
    if ($r['priority'] == "높음") $high_priority_count++;
    if (isset($status_counts[$r['status']])) $status_counts[$r['status']]++;
}
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title>관심종목 목록</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:13px; margin:8px; color:#1f2933; background:#eef2f5; }
a { color:#0f5ea8; text-decoration:none; }
a:hover { text-decoration:underline; }
h2 { margin:0 0 8px 0; padding:10px 12px; background:#1f4e79; color:#fff; border-radius:6px; font-size:18px; }
h3 { margin:0 0 8px 0; font-size:15px; color:#17324d; }
.nav { margin-bottom:6px; }
.nav a { display:inline-block; padding:5px 9px; border:1px solid #b7c3cf; background:#fff; margin-right:3px; border-radius:4px; color:#24445f; }
.nav a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.box { border:1px solid #c7d0d9; padding:10px; margin-bottom:10px; border-radius:6px; background:#fff; box-shadow:0 1px 2px rgba(15,35,55,.06); }
input, textarea, select { width:100%; box-sizing:border-box; padding:7px; margin:4px 0 9px 0; border:1px solid #aab6c2; border-radius:4px; font-size:13px; background:#fff; }
textarea { height:85px; white-space:pre-wrap; }
button { padding:5px 9px; cursor:pointer; border:1px solid #7b8794; background:#f3f5f7; border-radius:4px; font-size:12px; }
.table-wrap { width:100%; overflow-x:auto; background:#fff; border:1px solid #c7d0d9; border-radius:6px; }
table { width:100%; border-collapse:collapse; background:#fff; table-layout:fixed; }
th, td { border-bottom:1px solid #d9e0e7; border-right:1px solid #edf1f4; padding:5px 5px; vertical-align:middle; font-size:12px; line-height:1.3; }
th:last-child, td:last-child { border-right:0; }
th { position:sticky; top:0; z-index:1; background:#e5edf5; color:#18354f; font-weight:bold; }
tr:hover td { background:#f7fbff; }
.holding-row td { background:#fff3cf; }
.holding-row:hover td { background:#ffe9a8; }
.small { font-size:11px; color:#66788a; line-height:1.35; }
.notice { padding:8px; background:#fff8e1; border:1px solid #e0c36a; margin-bottom:8px; border-radius:4px; }
.sort-box { margin:5px 0 6px 0; padding:5px 6px; background:#f7f9fb; border:1px solid #d9e0e7; border-radius:5px; }
.sort-btn { display:inline-block; padding:3px 7px; margin:0 2px 3px 0; border:1px solid #aeb8c2; background:#fff; color:#334e68; border-radius:12px; font-size:12px; }
.sort-btn.active { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.action-btn { display:inline-block; padding:5px 8px; margin:0 3px 4px 0; border:1px solid #1f4e79; background:#e8f0fa; color:#1f4e79; border-radius:4px; font-size:12px; cursor:pointer; }
.action-btn:hover { text-decoration:none; background:#dce9f8; }
.primary-action { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.delete-btn { padding:3px 6px; border:1px solid #b94a48; background:#f8dddd; color:#9f2f2d; border-radius:4px; font-size:11px; cursor:pointer; }
.save-btn { padding:4px 8px; border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; border-radius:4px; font-size:12px; cursor:pointer; }
.edit-btn { display:inline-block; padding:3px 5px; border:1px solid #8aa9c7; background:#f0f6fc; color:#1f4e79; border-radius:4px; font-size:11px; margin:2px 1px 0 0; }
.chart-btn { border-color:#2b7a78; background:#e2f4f3; color:#155f5d; }
.chart-btn:hover { background:#cfebe9; text-decoration:none; }
.badge { display:inline-block; background:#eef2f6; border:1px solid #c8d2dc; color:#334e68; padding:2px 6px; border-radius:10px; font-size:11px; max-width:100%; overflow:hidden; text-overflow:ellipsis; }
.holding-badge { display:inline-block; background:#ffcf70; border:1px solid #d49a35; color:#613b00; padding:2px 7px; border-radius:10px; font-size:11px; font-weight:bold; }
.status-badge, .priority-badge { display:inline-block; min-width:46px; padding:3px 6px; border-radius:10px; font-size:11px; font-weight:bold; text-align:center; }
.status-watch { background:#e8f0fa; color:#1f4e79; border:1px solid #b8cde2; }
.status-wait { background:#e8f7ec; color:#246b35; border:1px solid #b8dfc1; }
.status-hold { background:#fff0d9; color:#8a5200; border:1px solid #e6c184; }
.status-out { background:#eeeeee; color:#666; border:1px solid #ccc; }
.priority-high-badge { background:#fde4e4; color:#b00020; border:1px solid #e7b6b6; }
.priority-normal-badge { background:#edf2f7; color:#334e68; border:1px solid #c8d2dc; }
.priority-low-badge { background:#f3f3f3; color:#777; border:1px solid #d4d4d4; }
.memo-view { white-space:pre-line; line-height:1.35; max-height:52px; overflow:hidden; }
.edit-box { background:#fbfbfb; }
.hidden-box { display:none; }
.direct-box { margin-top:8px; background:#fbfdff; border-color:#a9c2d9; }
.inline-field { display:inline-block; width:160px; margin-right:8px; vertical-align:top; }
.inline-field.small-field { width:95px; }
.inline-field.memo-field { width:360px; }
.inline-field.check-field { width:85px; }
.inline-field textarea { height:60px; }
.check-label { display:inline-block; width:auto; margin:8px 0; }
.check-label input { width:auto; margin:0 5px 0 0; vertical-align:middle; }
.top-actions { margin-bottom:6px; }
.summary-bar { display:grid; grid-template-columns:repeat(7, minmax(72px, 1fr)); gap:6px; margin:6px 0 10px 0; }
.summary-pill { display:block; padding:8px 7px; border:1px solid #c7d0d9; background:#f8fafc; border-radius:6px; font-size:12px; font-weight:bold; text-align:center; color:#24445f; }
.summary-pill:nth-child(2) { background:#fff3cf; border-color:#e0b454; color:#6b4200; }
.summary-pill:nth-child(3) { background:#fde4e4; border-color:#e7b6b6; color:#a31621; }
.search-row { display:flex; gap:5px; align-items:center; margin-bottom:6px; }
.search-row input[type=text] { margin:0; }
.version { font-size:12px; color:#d7e8f6; margin-left:5px; font-weight:normal; }
.version-bottom { margin-top:8px; font-size:12px; color:#777; text-align:right; }
.center { text-align:center; }
table th:nth-child(1), table td:nth-child(1) { width:145px; }
table th:nth-child(2), table td:nth-child(2) { width:100px; }
table th:nth-child(3), table td:nth-child(3) { width:78px; }
table th:nth-child(4), table td:nth-child(4) { width:72px; }
table th:nth-child(5), table td:nth-child(5) { width:65px; }
table th:nth-child(6), table td:nth-child(6) { width:65px; text-align:center; }
table th:nth-child(7), table td:nth-child(7) { width:118px; }
table th:nth-child(9), table td:nth-child(9) { width:62px; text-align:center; }
@media screen and (max-width:1000px) {
    body { margin:5px; }
    .inline-field, .inline-field.small-field, .inline-field.memo-field, .inline-field.check-field { display:block; width:auto; }
    .summary-bar { grid-template-columns:repeat(2, minmax(110px, 1fr)); }
    th, td { font-size:11px; padding:4px 3px; }
    .action-btn, .sort-btn { font-size:11px; }
}

.app-shell { display:flex; align-items:flex-start; gap:12px; min-height:100vh; }
.side-nav { position:sticky; top:8px; width:180px; flex:0 0 180px; box-sizing:border-box; padding:10px; background:#fff; border:1px solid #c7d0d9; border-radius:6px; box-shadow:0 1px 2px rgba(15,35,55,.06); }
.side-title { padding:6px 7px 9px 7px; margin-bottom:6px; border-bottom:1px solid #d9e0e7; color:#17324d; font-size:15px; font-weight:bold; }
.nav-folder { margin:5px 0; }
.nav-folder summary { cursor:pointer; list-style:none; padding:7px 8px; border:1px solid #c7d0d9; border-radius:5px; background:#eef4fa; color:#18354f; font-weight:bold; }
.nav-folder summary::-webkit-details-marker { display:none; }
.nav-folder summary:before { content:'▸'; display:inline-block; width:14px; color:#1f4e79; }
.nav-folder[open] summary:before { content:'▾'; }
.nav-folder a { display:block; margin:4px 0 0 18px; padding:6px 8px; border-radius:4px; color:#334e68; }
.nav-folder a:hover { background:#f0f6fc; text-decoration:none; }
.nav-folder a.active { background:#1f4e79; color:#fff; font-weight:bold; }
.main-pane { flex:1 1 auto; min-width:0; }
@media screen and (max-width:900px) {
    .app-shell { display:block; }
    .side-nav { position:static; width:auto; margin-bottom:8px; }
    .nav-folder a { display:inline-block; margin:5px 4px 0 0; }
}
</style>
<script>
function toggleBox(id) {
    var el = document.getElementById(id);
    if (!el) return false;
    if (el.style.display === 'none' || el.style.display === '') {
        el.style.display = 'block';
    } else {
        el.style.display = 'none';
    }
    return false;
}
function toggleRow(id) {
    var el = document.getElementById(id);
    if (!el) return false;
    if (el.style.display === 'none' || el.style.display === '') {
        el.style.display = 'table-row';
    } else {
        el.style.display = 'none';
    }
    return false;
}
</script>
</head>
<body>

<div class="app-shell">
<aside class="side-nav">
    <div class="side-title">주식 DB</div>
    <details class="nav-folder" open>
        <summary>펀더멘털</summary>
        <a href="index.php?market=KR">한국증시</a>
        <a href="index.php?market=US">미국증시</a>
    </details>
    <details class="nav-folder" open>
        <summary>관심종목</summary>
        <a href="watchlist.php?market=KR" class="<?php echo $market == 'KR' ? 'active' : ''; ?>">한국증시</a>
        <a href="watchlist.php?market=US" class="<?php echo $market == 'US' ? 'active' : ''; ?>">미국증시</a>
    </details>
    <details class="nav-folder" open>
        <summary>매수매도계획</summary>
        <a href="plan_list.php?market=KR">한국증시</a>
        <a href="plan_list.php?market=US">미국증시</a>
        <a href="plan_list.php?market=KR&status=<?php echo urlencode('매도완료'); ?>">한국 매도완료</a>
        <a href="plan_list.php?market=US&status=<?php echo urlencode('매도완료'); ?>">미국 매도완료</a>
    </details>
    <details class="nav-folder" open>
        <summary>게시판</summary>
        <a href="board.php">게시판</a>
    </details></aside>
<main class="main-pane">

<h2>관심종목 / 지켜볼 종목 <span class="version"><?php echo h($WATCHLIST_VERSION); ?></span></h2>
<div class="top-actions">
    <a class="action-btn primary-action" href="<?php echo h(watch_add_link($market, $search, $status, $holding, $sort)); ?>">+ 직접 등록</a>
    <a class="action-btn" href="plan_list.php?market=<?php echo urlencode($market); ?>">계획서 목록</a>
    <a class="action-btn" href="plan_edit.php?market=<?php echo urlencode($market); ?>">+ 계획서 직접 작성</a>
    <a class="action-btn" href="<?php echo holding_link($market, $search, $status, '매수중', 'holding'); ?>">매수중만 보기</a>
    <a class="action-btn" href="<?php echo holding_link($market, $search, $status, '전체', $sort); ?>">전체 보기</a>
</div>

<div id="directRegBox" class="box direct-box" style="display:<?php echo $show_add == '1' ? 'block' : 'none'; ?>; max-width:720px;">
    <h3>직접 등록</h3>
    <form method="post" action="watch_save.php" accept-charset="UTF-8">
        <input type="hidden" name="save_type" value="direct">
        <input type="hidden" name="return_url" value="<?php echo h(watch_sort_link($market, $search, $status, $holding, $sort)); ?>">
        <input type="hidden" name="market" value="<?php echo h($market); ?>">

        <label>종목코드/티커</label>
        <input type="text" name="ticker" placeholder="예: 033780 / NVDA" required>

        <label>회사명</label>
        <input type="text" name="company_name" placeholder="예: KT&G / NVIDIA">

        <label>분류/테마</label>
        <input type="text" name="theme" placeholder="예: 담배, 반도체, 은행, 전력설비">

        <label>등록일</label>
        <input type="date" name="watch_date" value="<?php echo date('Y-m-d'); ?>">

        <label>상태</label>
        <select name="status">
            <option value="관찰">관찰</option>
            <option value="매수대기">매수대기</option>
            <option value="보류">보류</option>
            <option value="제외">제외</option>
        </select>

        <label>우선순위</label>
        <select name="priority">
            <option value="보통">보통</option>
            <option value="높음">높음</option>
            <option value="낮음">낮음</option>
        </select>

        <label class="check-label"><input type="checkbox" name="is_holding" value="1"> 지금 매수중</label>

        <label>메모</label>
        <textarea name="memo" placeholder="예: 지금 매수는 부담, 실적 확인 후 재검토"></textarea>

        <button type="submit">관심종목 등록</button>
    </form>
    <div class="small">펀더멘털 저장 목록이나 상세보기 화면에서도 바로 관심종목으로 등록할 수 있습니다.</div>
</div>

<div class="box">
    <h3><?php echo $market == "US" ? "미국" : "한국"; ?> 관심종목 목록</h3>

    <div class="summary-bar">
        <span class="summary-pill">표시 <?php echo intval($display_count); ?>건</span>
        <span class="summary-pill">매수중 <?php echo intval($holding_count); ?>건</span>
        <span class="summary-pill">높음 <?php echo intval($high_priority_count); ?>건</span>
        <span class="summary-pill">관찰 <?php echo intval($status_counts["관찰"]); ?></span>
        <span class="summary-pill">매수대기 <?php echo intval($status_counts["매수대기"]); ?></span>
        <span class="summary-pill">보류 <?php echo intval($status_counts["보류"]); ?></span>
        <span class="summary-pill">제외 <?php echo intval($status_counts["제외"]); ?></span>
    </div>

    <form method="get" action="watchlist.php" accept-charset="UTF-8">
        <input type="hidden" name="market" value="<?php echo h($market); ?>">
        <input type="hidden" name="status" value="<?php echo h($status); ?>">
        <input type="hidden" name="holding" value="<?php echo h($holding); ?>">
        <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
        <div class="search-row">
            <input type="text" name="search" value="<?php echo h($search); ?>" placeholder="종목코드/회사명/분류/메모 검색">
            <button type="submit">검색</button>
            <?php if ($search != ""): ?>
                <a class="action-btn" href="<?php echo watch_sort_link($market, "", $status, $holding, $sort); ?>">검색해제</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="sort-box">
        <b>상태:</b>
        <?php foreach ($status_list as $st): ?>
            <a class="<?php echo status_class($status, $st); ?>" href="<?php echo status_link($market, $search, $st, $holding, $sort); ?>"><?php echo h($st); ?></a>
        <?php endforeach; ?>
    </div>

    <div class="sort-box">
        <b>보유:</b>
        <a class="<?php echo holding_class($holding, '전체'); ?>" href="<?php echo holding_link($market, $search, $status, '전체', $sort); ?>">전체</a>
        <a class="<?php echo holding_class($holding, '매수중'); ?>" href="<?php echo holding_link($market, $search, $status, '매수중', 'holding'); ?>">매수중</a>
    </div>

    <div class="sort-box">
        <b>정렬:</b>
        <a class="<?php echo watch_sort_class($sort, 'holding'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'holding'); ?>">매수중/우선순위</a>
        <a class="<?php echo watch_sort_class($sort, 'watch_desc'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'watch_desc'); ?>">등록 최신순</a>
        <a class="<?php echo watch_sort_class($sort, 'watch_asc'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'watch_asc'); ?>">등록 오래된순</a>
        <a class="<?php echo watch_sort_class($sort, 'ticker_asc'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'ticker_asc'); ?>">티커 A→Z</a>
        <a class="<?php echo watch_sort_class($sort, 'ticker_desc'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'ticker_desc'); ?>">티커 Z→A</a>
        <a class="<?php echo watch_sort_class($sort, 'priority'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'priority'); ?>">우선순위</a>
        <a class="<?php echo watch_sort_class($sort, 'status'); ?>" href="<?php echo watch_sort_link($market, $search, $status, $holding, 'status'); ?>">상태</a>
    </div>

    <?php if (!$has_holding_col): ?>
        <div class="notice">
            매수중 체크 컬럼이 아직 DB에 없습니다. <b>upgrade_watchlist_holding.sql</b>을 1번 실행하면 체크값이 저장됩니다.
        </div>
    <?php endif; ?>

    <?php if ($list_error != ""): ?>
        <div class="notice">
            관심종목 테이블을 찾지 못했습니다.<br>
            먼저 <b>upgrade_watchlist.sql</b> 또는 새 <b>schema.sql</b> 안의 <b>stock_watchlist</b> 생성 SQL을 DB에서 실행해주세요.<br>
            오류: <?php echo h($list_error); ?>
        </div>
    <?php elseif (count($list_rows) == 0): ?>
        <div class="notice">관심종목이 없습니다.</div>
    <?php else: ?>
        <div class="small" style="margin-bottom:8px;">종목코드나 <b>상세수정</b>을 누르면 크게 수정할 수 있습니다. <b>목록수정</b>은 버튼을 누를 때만 열립니다. 매수중 체크 종목은 연한 노란색으로 표시됩니다.</div>
        <div class="table-wrap">
        <table>
            <tr>
                <th>종목</th>
                <th>분류</th>
                <th>등록일</th>
                <th>상태</th>
                <th>우선순위</th>
                <th>매수중</th>
                <th>펀더멘털확인</th>
                <th>메모</th>
                <th>관리</th>
            </tr>
            <?php foreach ($list_rows as $r): ?>
            <tr class="<?php echo intval($r['is_holding']) == 1 ? 'holding-row' : ''; ?>">
                <td>
                    <a href="watch_edit.php?id=<?php echo intval($r['id']); ?>"><b><?php echo h($r['ticker']); ?></b></a><br>
                    <span title="<?php echo h($r['company_name']); ?>"><?php echo h(show_empty(short_text($r['company_name'], 14))); ?></span><br>
                    <a class="edit-btn chart-btn" target="_blank" rel="noopener" href="<?php echo h(chart_url($r['market'], $r['ticker'])); ?>">차트</a>
                    <a class="edit-btn" href="watch_edit.php?id=<?php echo intval($r['id']); ?>">상세수정</a>
                    <button type="button" class="edit-btn" onclick="return toggleRow('edit-row-<?php echo intval($r['id']); ?>');">목록수정</button>
                    <a class="edit-btn" href="plan_edit.php?watch_id=<?php echo intval($r['id']); ?>&return_url=<?php echo urlencode(watch_sort_link($market, $search, $status, $holding, $sort)); ?>">계획작성</a>
                </td>
                <td title="<?php echo h($r['theme']); ?>"><span class="badge"><?php echo h(show_empty(short_text($r['theme'], 14))); ?></span></td>
                <td class="center" title="<?php echo h($r['watch_date']); ?>"><?php echo h(short_date($r['watch_date'])); ?><br><span class="small">수정 <?php echo h(short_date(substr(strval($r['updated_at']), 0, 10))); ?></span></td>
                <td class="center"><span class="<?php echo status_badge_class($r['status']); ?>"><?php echo h($r['status']); ?></span></td>
                <td class="center"><span class="<?php echo priority_badge_class($r['priority']); ?>"><?php echo h($r['priority']); ?></span></td>
                <td class="center">
                    <?php if (intval($r['is_holding']) == 1): ?>
                        <span class="holding-badge">매수중</span>
                    <?php else: ?>
                        <span class="small">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (intval($r['fundamental_id']) > 0): ?>
                        <a href="view.php?id=<?php echo intval($r['fundamental_id']); ?>&market=<?php echo urlencode($r['market']); ?>">펀더 확인</a><br>
                        <span class="small">최근: <?php echo h($r['latest_check_date']); ?> / <?php echo intval($r['fundamental_count']); ?>건</span>
                    <?php else: ?>
                        <a href="index.php?market=<?php echo urlencode($r['market']); ?>&search=<?php echo urlencode($r['ticker']); ?>">펀더 검색</a><br>
                        <span class="small">저장된 펀더멘털 없음</span>
                    <?php endif; ?>
                </td>
                <td title="<?php echo h($r['memo']); ?>"><div class="memo-view"><?php echo h($r['memo']); ?></div></td>
                <td>
                    <form method="post" action="watch_delete.php" onsubmit="return confirm('관심종목에서 삭제할까요? 펀더멘털 본문은 삭제되지 않습니다.');">
                        <input type="hidden" name="id" value="<?php echo intval($r['id']); ?>">
                        <input type="hidden" name="market" value="<?php echo h($market); ?>">
                        <input type="hidden" name="search" value="<?php echo h($search); ?>">
                        <input type="hidden" name="status" value="<?php echo h($status); ?>">
                        <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                        <button type="submit" class="delete-btn">관심삭제</button>
                    </form>
                </td>
            </tr>
            <tr id="edit-row-<?php echo intval($r['id']); ?>" style="display:none;">
                <td colspan="9" class="edit-box">
                    <form method="post" action="watch_save.php" accept-charset="UTF-8">
                        <input type="hidden" name="save_type" value="update_by_id">
                        <input type="hidden" name="id" value="<?php echo intval($r['id']); ?>">
                        <input type="hidden" name="return_url" value="<?php echo h(watch_sort_link($market, $search, $status, $holding, $sort)); ?>">
                        <input type="hidden" name="market" value="<?php echo h($r['market']); ?>">
                        <input type="hidden" name="ticker" value="<?php echo h($r['ticker']); ?>">
                        <input type="hidden" name="watch_date" value="<?php echo h($r['watch_date']); ?>">

                        <div class="inline-field">
                            <label>회사명</label>
                            <input type="text" name="company_name" value="<?php echo h($r['company_name']); ?>">
                        </div>
                        <div class="inline-field">
                            <label>분류/테마</label>
                            <input type="text" name="theme" value="<?php echo h($r['theme']); ?>">
                        </div>
                        <div class="inline-field small-field">
                            <label>상태</label>
                            <select name="status">
                                <option value="관찰" <?php echo $r['status']=='관찰'?'selected':''; ?>>관찰</option>
                                <option value="매수대기" <?php echo $r['status']=='매수대기'?'selected':''; ?>>매수대기</option>
                                <option value="보류" <?php echo $r['status']=='보류'?'selected':''; ?>>보류</option>
                                <option value="제외" <?php echo $r['status']=='제외'?'selected':''; ?>>제외</option>
                            </select>
                        </div>
                        <div class="inline-field small-field">
                            <label>우선순위</label>
                            <select name="priority">
                                <option value="높음" <?php echo $r['priority']=='높음'?'selected':''; ?>>높음</option>
                                <option value="보통" <?php echo $r['priority']=='보통'?'selected':''; ?>>보통</option>
                                <option value="낮음" <?php echo $r['priority']=='낮음'?'selected':''; ?>>낮음</option>
                            </select>
                        </div>
                        <div class="inline-field check-field">
                            <label>매수중</label>
                            <label class="check-label"><input type="checkbox" name="is_holding" value="1" <?php echo intval($r['is_holding']) == 1 ? 'checked' : ''; ?>> 체크</label>
                        </div>
                        <div class="inline-field memo-field">
                            <label>메모</label>
                            <textarea name="memo"><?php echo h($r['memo']); ?></textarea>
                        </div>
                        <button type="submit" class="save-btn">메모/상태 저장</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
    <?php endif; ?>
    <div class="version-bottom">버전: <?php echo h($WATCHLIST_VERSION); ?></div>
</div>

</main>
</div>

</body>
</html>
