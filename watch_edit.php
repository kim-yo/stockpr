<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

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
$holding_select = $has_holding_col ? "w.is_holding" : "0 AS is_holding";

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    die("관심종목 ID가 없습니다.");
}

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
    WHERE w.id = ".$id."
    LIMIT 1
";
$res = $conn->query($sql);
if (!$res || $res->num_rows == 0) {
    die("관심종목 자료가 없습니다.");
}
$row = $res->fetch_assoc();
$market = $row['market'];
$return_url = "watch_edit.php?id=" . intval($row['id']);
$list_url = "watchlist.php?market=" . urlencode($market) . "&search=" . urlencode($row['ticker']);
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title><?php echo h($row['ticker']); ?> 관심종목 수정</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:14px; margin:20px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
.nav { margin-bottom:15px; }
.nav a { display:inline-block; padding:9px 16px; border:1px solid #bbb; background:#f6f6f6; margin-right:5px; border-radius:4px; }
.nav a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; }
.box { border:1px solid #ccc; padding:15px; margin-bottom:18px; border-radius:5px; background:#fff; }
.grid { display:table; width:100%; table-layout:fixed; }
.left, .right { display:table-cell; vertical-align:top; }
.left { width:58%; padding-right:12px; }
.right { padding-left:12px; }
input, textarea, select { width:100%; box-sizing:border-box; padding:8px; margin:5px 0 12px 0; border:1px solid #aaa; border-radius:3px; }
textarea { height:220px; white-space:pre-wrap; line-height:1.5; }
.memo-add { height:90px; }
button { padding:9px 16px; cursor:pointer; border:1px solid #777; background:#eee; border-radius:3px; }
.save-btn { border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; font-weight:bold; }
.delete-btn { border:1px solid #b94a48; background:#f2dede; color:#a94442; }
.chart-btn { display:inline-block; padding:7px 12px; border:1px solid #2b7a78; background:#e2f4f3; color:#155f5d; border-radius:3px; font-size:13px; margin:0 0 10px 0; }
.chart-btn:hover { background:#cfebe9; text-decoration:none; }
.small { font-size:12px; color:#666; line-height:1.6; }
.meta { background:#f7f7f7; padding:10px; line-height:1.7; }
.notice { padding:10px; background:#fff8e1; border:1px solid #e0c36a; margin-bottom:15px; }
.row2 { display:table; width:100%; table-layout:fixed; }
.col { display:table-cell; padding-right:10px; }
.col:last-child { padding-right:0; }
.holding-box { padding:10px; background:#fff4d6; border:1px solid #d49a35; margin:8px 0 12px 0; }
.check-label { display:inline-block; width:auto; margin:5px 0; font-weight:bold; }
.check-label input { width:auto; margin:0 6px 0 0; vertical-align:middle; }
.holding-badge { display:inline-block; background:#ffe4b5; border:1px solid #d49a35; color:#7a4a00; padding:2px 7px; border-radius:10px; font-size:12px; font-weight:bold; }
@media screen and (max-width:900px) {
    .left, .right, .col { display:block; width:auto; padding:0; }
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
    </details></aside><main class="main-pane">

<h2>관심종목 수정</h2>
<?php if (!$has_holding_col): ?>
    <div class="notice">매수중 체크 컬럼이 아직 DB에 없습니다. <b>upgrade_watchlist_holding.sql</b>을 1번 실행하면 체크값이 저장됩니다.</div>
<?php endif; ?>

<div class="grid">
    <div class="left">
        <div class="box">
            <h3><?php echo h($row['ticker']); ?> / <?php echo h($row['company_name']); ?></h3>
            <a class="chart-btn" target="_blank" rel="noopener" href="<?php echo h(chart_url($row['market'], $row['ticker'])); ?>">차트</a>

            <form method="post" action="watch_save.php" accept-charset="UTF-8">
                <input type="hidden" name="save_type" value="update_by_id">
                <input type="hidden" name="id" value="<?php echo intval($row['id']); ?>">
                <input type="hidden" name="return_url" value="<?php echo h($return_url); ?>">
                <input type="hidden" name="source_note_id" value="<?php echo intval($row['source_note_id']); ?>">

                <div class="row2">
                    <div class="col">
                        <label>시장</label>
                        <select name="market">
                            <option value="US" <?php echo $row['market']=='US'?'selected':''; ?>>미국증시</option>
                            <option value="KR" <?php echo $row['market']=='KR'?'selected':''; ?>>한국증시</option>
                        </select>
                    </div>
                    <div class="col">
                        <label>종목코드/티커</label>
                        <input type="text" name="ticker" value="<?php echo h($row['ticker']); ?>" required>
                    </div>
                </div>

                <label>회사명</label>
                <input type="text" name="company_name" value="<?php echo h($row['company_name']); ?>">

                <label>분류/테마</label>
                <input type="text" name="theme" value="<?php echo h($row['theme']); ?>" placeholder="예: 담배, 반도체, 은행, 전력설비">

                <div class="holding-box">
                    <label class="check-label"><input type="checkbox" name="is_holding" value="1" <?php echo intval($row['is_holding']) == 1 ? 'checked' : ''; ?>> 지금 매수중</label>
                    <div class="small">체크하면 관심종목 목록에서 연한 노란색으로 표시됩니다.</div>
                </div>

                <div class="row2">
                    <div class="col">
                        <label>등록일</label>
                        <input type="date" name="watch_date" value="<?php echo h($row['watch_date']); ?>">
                    </div>
                    <div class="col">
                        <label>상태</label>
                        <select name="status">
                            <option value="관찰" <?php echo $row['status']=='관찰'?'selected':''; ?>>관찰</option>
                            <option value="매수대기" <?php echo $row['status']=='매수대기'?'selected':''; ?>>매수대기</option>
                            <option value="보류" <?php echo $row['status']=='보류'?'selected':''; ?>>보류</option>
                            <option value="제외" <?php echo $row['status']=='제외'?'selected':''; ?>>제외</option>
                        </select>
                    </div>
                    <div class="col">
                        <label>우선순위</label>
                        <select name="priority">
                            <option value="높음" <?php echo $row['priority']=='높음'?'selected':''; ?>>높음</option>
                            <option value="보통" <?php echo $row['priority']=='보통'?'selected':''; ?>>보통</option>
                            <option value="낮음" <?php echo $row['priority']=='낮음'?'selected':''; ?>>낮음</option>
                        </select>
                    </div>
                </div>

                <label>메모 전체 수정</label>
                <textarea name="memo"><?php echo h($row['memo']); ?></textarea>

                <label>오늘 메모 추가</label>
                <textarea class="memo-add" name="append_memo" placeholder="여기에 적으면 기존 메모 아래에 [오늘날짜] 형식으로 추가됩니다."></textarea>

                <button type="submit" class="save-btn">수정 저장</button>
                <a href="<?php echo h($list_url); ?>" style="margin-left:8px;">목록으로 돌아가기</a>
            </form>
        </div>
    </div>

    <div class="right">
        <div class="box">
            <h3>펀더멘털 연결</h3>
            <?php if (intval($row['fundamental_id']) > 0): ?>
                <p><a href="view.php?id=<?php echo intval($row['fundamental_id']); ?>&market=<?php echo urlencode($row['market']); ?>">최근 펀더멘털 확인</a></p>
                <div class="small">최근 확인일: <?php echo h($row['latest_check_date']); ?><br>저장된 펀더멘털: <?php echo intval($row['fundamental_count']); ?>건</div>
            <?php else: ?>
                <p><a href="index.php?market=<?php echo urlencode($row['market']); ?>&search=<?php echo urlencode($row['ticker']); ?>">펀더멘털 검색</a></p>
                <div class="small">아직 저장된 펀더멘털 자료가 없습니다.</div>
            <?php endif; ?>
        </div>

        <div class="box">
            <h3>매수매도 계획서</h3>
            <p><a href="plan_edit.php?watch_id=<?php echo intval($row['id']); ?>&return_url=<?php echo urlencode($return_url); ?>">매수매도 계획서 작성</a></p>
            <p><a href="plan_list.php?market=<?php echo urlencode($row['market']); ?>&search=<?php echo urlencode($row['ticker']); ?>">이 종목 계획서 보기</a></p>
            <div class="small">관심종목의 메모와 펀더멘털 연결 정보를 바탕으로 계획서를 작성할 수 있습니다.</div>
        </div>

        <div class="box">
            <h3>등록 정보</h3>
            <div class="meta">
                <b>등록일:</b> <?php echo h($row['created_at']); ?><br>
                <b>마지막 수정:</b> <?php echo h($row['updated_at']); ?><br>
                <b>현재 상태:</b> <?php echo h($row['status']); ?><br>
                <b>우선순위:</b> <?php echo h($row['priority']); ?><br>
                <b>매수중:</b> <?php echo intval($row['is_holding']) == 1 ? '<span class="holding-badge">매수중</span>' : '아님'; ?>
            </div>
        </div>

        <div class="box">
            <h3>삭제</h3>
            <form method="post" action="watch_delete.php" onsubmit="return confirm('관심종목에서 삭제할까요? 펀더멘털 본문은 삭제되지 않습니다.');">
                <input type="hidden" name="id" value="<?php echo intval($row['id']); ?>">
                <input type="hidden" name="market" value="<?php echo h($row['market']); ?>">
                <input type="hidden" name="search" value="">
                <input type="hidden" name="status" value="전체">
                <input type="hidden" name="sort" value="watch_desc">
                <button type="submit" class="delete-btn">관심종목 삭제</button>
            </form>
            <div class="small">삭제해도 기존 펀더멘털 저장 내용은 삭제되지 않습니다.</div>
        </div>
    </div>
</div>

</main>
</div>

</body>
</html>
