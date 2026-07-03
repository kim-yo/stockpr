<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

$market = isset($_GET['market']) ? trim($_GET['market']) : "US";
if ($market != "KR" && $market != "US") {
    $market = "US";
}

$search = isset($_GET['search']) ? trim($_GET['search']) : "";
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : "date_desc";

$sort_list = array(
    "ticker_asc"  => "ticker ASC, check_date DESC, id DESC",
    "ticker_desc" => "ticker DESC, check_date DESC, id DESC",
    "date_desc"   => "check_date DESC, updated_at DESC, id DESC",
    "date_asc"    => "check_date ASC, updated_at ASC, id ASC"
);

if (!isset($sort_list[$sort])) {
    $sort = "date_desc";
}

$order_by = $sort_list[$sort];

function sort_link($market, $search, $sort_value) {
    return "index.php?market=" . urlencode($market) .
           "&search=" . urlencode($search) .
           "&sort=" . urlencode($sort_value);
}

function sort_button_class($current_sort, $my_sort) {
    return $current_sort == $my_sort ? "sort-btn active" : "sort-btn";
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

function delete_form($id, $market, $search, $sort) {
    $html = "";
    $html .= "<form method='post' action='delete.php' style='display:inline;' onsubmit=\"return confirm('정말 삭제할까요? 삭제하면 복구할 수 없습니다.');\">";
    $html .= "<input type='hidden' name='id' value='".intval($id)."'>";
    $html .= "<input type='hidden' name='market' value='".htmlspecialchars($market, ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='search' value='".htmlspecialchars($search, ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='sort' value='".htmlspecialchars($sort, ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<button type='submit' class='delete-btn'>삭제</button>";
    $html .= "</form>";
    return $html;
}

function watch_form_from_note($row, $market, $search, $sort, $button_text) {
    $return_url = "index.php?market=" . urlencode($market) . "&search=" . urlencode($search) . "&sort=" . urlencode($sort);
    $row_market = isset($row['market']) ? $row['market'] : $market;
    $html = "";
    $html .= "<form method='post' action='watch_save.php' style='display:inline;'>";
    $html .= "<input type='hidden' name='save_type' value='from_note'>";
    $html .= "<input type='hidden' name='return_url' value='".htmlspecialchars($return_url, ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='source_note_id' value='".intval($row['id'])."'>";
    $html .= "<input type='hidden' name='market' value='".htmlspecialchars($row_market, ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='ticker' value='".htmlspecialchars($row['ticker'], ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='company_name' value='".htmlspecialchars($row['company_name'], ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='theme' value='".htmlspecialchars($row['sector'], ENT_QUOTES, 'UTF-8')."'>";
    $html .= "<input type='hidden' name='watch_date' value='".date('Y-m-d')."'>";
    $html .= "<input type='hidden' name='status' value='관찰'>";
    $html .= "<input type='hidden' name='priority' value='보통'>";
    $html .= "<button type='submit' class='watch-btn'>".htmlspecialchars($button_text, ENT_QUOTES, 'UTF-8')."</button>";
    $html .= "</form>";
    return $html;
}

function plan_link_from_note($row, $market, $search, $sort, $button_text) {
    $return_url = "index.php?market=" . urlencode($market) . "&search=" . urlencode($search) . "&sort=" . urlencode($sort);
    $row_market = isset($row['market']) ? $row['market'] : $market;
    $url = "plan_edit.php?note_id=" . intval($row['id']) .
           "&market=" . urlencode($row_market) .
           "&return_url=" . urlencode($return_url);
    return "<a class='plan-btn' href='".$url."'>".htmlspecialchars($button_text, ENT_QUOTES, 'UTF-8')."</a>";
}

$market_sql = $conn->real_escape_string($market);

// 우측 저장 목록
$list_rows = array();
$list_sql = "
    SELECT id, market, ticker, company_name, check_date, sector, updated_at
    FROM stock_fundamental_note
    WHERE market = '".$market_sql."'
    ORDER BY ".$order_by."
    LIMIT 100
";
$list_res = $conn->query($list_sql);
if ($list_res) {
    while ($r = $list_res->fetch_assoc()) {
        $list_rows[] = $r;
    }
}

// 검색 결과
$search_rows = array();
if ($search != "") {
    $like = "%" . $search . "%";
    $like_sql = $conn->real_escape_string($like);

    $sql = "
        SELECT id, market, ticker, company_name, check_date, sector, updated_at
        FROM stock_fundamental_note
        WHERE market = '".$market_sql."'
          AND (
                ticker LIKE '".$like_sql."'
             OR company_name LIKE '".$like_sql."'
             OR sector LIKE '".$like_sql."'
             OR content LIKE '".$like_sql."'
          )
        ORDER BY ".$order_by."
        LIMIT 300
    ";

    $res = $conn->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $search_rows[] = $r;
        }
    } else {
        $search_error = $conn->error;
    }
}
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title>주식 펀더멘털 DB</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:14px; margin:20px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
.nav { margin-bottom:15px; }
.nav a { display:inline-block; padding:9px 16px; border:1px solid #bbb; background:#f6f6f6; margin-right:5px; border-radius:4px; }
.nav a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; }
.box { border:1px solid #ccc; padding:15px; margin-bottom:18px; border-radius:5px; background:#fff; }
input, textarea, select { width:100%; box-sizing:border-box; padding:8px; margin:5px 0 10px 0; border:1px solid #aaa; border-radius:3px; }
textarea { height:300px; white-space:pre-wrap; }
button { padding:9px 20px; cursor:pointer; border:1px solid #777; background:#eee; border-radius:3px; }
table { width:100%; border-collapse:collapse; background:#fff; }
th, td { border:1px solid #ccc; padding:8px; vertical-align:top; }
th { background:#f3f3f3; }
.small { font-size:12px; color:#666; line-height:1.5; }
.market-title { font-weight:bold; font-size:18px; margin-bottom:10px; }
.grid { display:table; width:100%; table-layout:fixed; }
.left, .right { display:table-cell; vertical-align:top; }
.left { padding-right:12px; }
.right { width:38%; padding-left:12px; }
.list-item { border-bottom:1px solid #e0e0e0; padding:8px 0; line-height:1.5; }
.list-ticker { font-weight:bold; color:#1f4e79; }
.badge { display:inline-block; background:#eee; border:1px solid #ccc; padding:2px 6px; border-radius:3px; font-size:12px; }
.notice { padding:10px; background:#fff8e1; border:1px solid #e0c36a; margin-bottom:15px; }
.sort-box { margin:8px 0 12px 0; }
.sort-btn { display:inline-block; padding:6px 9px; margin:0 3px 5px 0; border:1px solid #aaa; background:#f5f5f5; color:#333; border-radius:3px; font-size:12px; }
.sort-btn.active { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.delete-btn { padding:4px 8px; border:1px solid #b94a48; background:#f2dede; color:#a94442; border-radius:3px; font-size:12px; cursor:pointer; }
.delete-btn:hover { background:#e6c3c3; }
.watch-btn { padding:4px 8px; border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; border-radius:3px; font-size:12px; cursor:pointer; }
.watch-btn:hover { background:#d7ebc8; }
.plan-btn { display:inline-block; padding:5px 9px; border:1px solid #6b5b95; background:#eee9f7; color:#4b3f72; border-radius:3px; font-size:12px; cursor:pointer; margin-left:4px; }
.plan-btn:hover { background:#e0d7f2; text-decoration:none; }
.chart-btn { display:inline-block; padding:5px 9px; border:1px solid #2b7a78; background:#e2f4f3; color:#155f5d; border-radius:3px; font-size:12px; cursor:pointer; margin-left:4px; }
.chart-btn:hover { background:#cfebe9; text-decoration:none; }
.sample { background:#f7f7f7; border:1px solid #ddd; padding:8px; margin:6px 0 10px 0; line-height:1.5; }
.list-top { display:flex; justify-content:space-between; align-items:center; gap:8px; }
.action-row { white-space:nowrap; }

.guide-btn { display:inline-block; padding:7px 11px; margin:4px 4px 8px 0; border:1px solid #1f4e79; background:#e8f0fa; color:#1f4e79; border-radius:3px; font-size:12px; cursor:pointer; }
.guide-btn:hover { background:#dce9f8; }
.format-guide { display:none; background:#f7fbff; border:1px solid #b8d6ef; padding:12px; margin:10px 0 18px 0; border-radius:5px; line-height:1.6; }
.format-guide pre { white-space:pre-wrap; background:#fff; border:1px solid #ddd; padding:10px; margin:8px 0; font-family:Consolas, monospace; font-size:12px; overflow:auto; }
.template-note { font-size:12px; color:#555; margin:4px 0 10px 0; line-height:1.5; }
@media screen and (max-width:900px) {
    .left, .right { display:block; width:auto; padding:0; }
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
    el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
    return false;
}
function insertFundamentalTemplate(targetId) {
    var target = document.getElementById(targetId);
    var tpl = document.getElementById('fundamentalTemplateText');
    if (!target || !tpl) return false;
    if (target.value.replace(/\s/g, '') !== '') {
        if (!confirm('기존 입력 내용을 지우고 기본 양식을 넣을까요?')) return false;
    }
    target.value = tpl.value;
    target.focus();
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
        <a href="index.php?market=KR" class="<?php echo $market == 'KR' ? 'active' : ''; ?>">한국증시</a>
        <a href="index.php?market=US" class="<?php echo $market == 'US' ? 'active' : ''; ?>">미국증시</a>
    </details>
    <details class="nav-folder" open>
        <summary>관심종목</summary>
        <a href="watchlist.php?market=KR">한국증시</a>
        <a href="watchlist.php?market=US">미국증시</a>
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


<textarea id="fundamentalTemplateText" style="display:none;">[최근 3개 분기 실적 증감률]
분기	매출 QoQ / YoY	순이익 QoQ / YoY	EPS QoQ / YoY	일회성 이익 영향	특이상황	애널리스트 추정
2025 Q3						
2025 Q4						
2026 Q1						

[최근 5년 EPS 증감률]
연도	Diluted EPS	전년 대비 증감률	해석
2021		기준	
2022			
2023			
2024			
2025			

[영업외/비경상 이익 여부와 본업 내실]
항목	내용
비경상 요인	있음/없음
핵심 왜곡 요인	
본업 내실	
확인 지표	Adjusted EBITDA / 영업이익 / 매출 성장 / 부채 감소 / 부문 성장

[애널리스트 추정치 대비 실제 이익 경향]
분기	추정치 대비 결과	해석
2025 Q2		
2025 Q3		
2025 Q4		
2026 Q1		

[잠재상승재료]
회사 고유 촉매	내용
Rail 회복	
Global Friction Management 성장	
Precast Concrete 성장	
구조조정/비용절감	
부채 감소	
가이던스/현금흐름	

[주도주판단]
항목	판단
테마	
주도성	주도주 / 2등주 / 후순위
위치	
실제 주도주	
같이 볼 종목	
정리	

[6개분류]
유형	해당 여부	이유
주도주		
최고 경쟁 기업		
기관 선호 기업		
실적 반등 기업		
경기 민감 기업		
과거 선도 기업 및 부진 기업		
최종 분류		

[최근내용]
최근 핵심 이슈	내용
이슈 1	
이슈 2	
이슈 3	

[회사전반]
사업부	내용
	
	

[리스크/주의]
항목	내용
	
</textarea>

<h2>주식 펀더멘털 DB</h2>
<div class="box">
    <button type="button" class="guide-btn" onclick="return toggleBox('fundamentalGuideBox');">펀더멘털 입력 양식 보기/닫기</button>
    <div id="fundamentalGuideBox" class="format-guide">
        <b>권장 저장 형식</b><br>
        아래 형식으로 저장하면 상세보기에서 분기 실적표, 5년 EPS, 재료, 주도주 구분, 6개 분류가 표로 정리됩니다.
        <pre>[최근 3개 분기 실적 증감률]
분기	매출 QoQ / YoY	순이익 QoQ / YoY	EPS QoQ / YoY	일회성 이익 영향	특이상황	애널리스트 추정
2025 Q3	-3.7% / -2.2%	+50.5% / -88.0%	+50.0% / -87.5%	전년 세금환입 영향	매출 소폭 감소	miss
2025 Q4	+16.0% / +25.1%	-44.8% / 흑자전환	-47.6% / 흑자전환	없음	Rail/Infrastructure 성장	매출 beat, EPS miss
2026 Q1	-24.5% / +23.9%	-37.5% / 흑자전환	-36.4% / 흑자전환	없음	Rail +38.4%	큰 beat

[최근 5년 EPS 증감률]
연도	Diluted EPS	전년 대비 증감률	해석
2021	$0.34	기준	낮은 흑자
2022	-$4.25	적자전환	구조조정/비용 부담
2023	$0.13	흑자전환	회복 초기
2024	$3.89	+2,892%	일회성 세금효과
2025	$0.69	-82.3%	정상화

[잠재상승재료]
회사 고유 촉매	내용
Rail 회복	Q1 Rail 매출 +38.4%
부채 감소	레버리지 개선

[주도주판단]
항목	판단
주도성	후순위
위치	소형 턴어라운드주
실제 주도주	WAB - Wabtec

[6개분류]
유형	해당 여부	이유
실적 반등 기업	해당	Q4와 Q1 실적 반등
최종 분류	실적 반등 기업(턴어라운드)	보조적으로 경기 민감 산업재</pre>
        <div class="small">탭으로 구분된 표 형태라서, 엑셀에서 복사한 내용을 그대로 붙여넣어도 보기 좋게 정리됩니다.</div>
    </div>
</div>

<div class="box">
    <div class="market-title"><?php echo $market == "US" ? "미국증시" : "한국증시"; ?> 검색</div>
    <form method="get" action="index.php" accept-charset="UTF-8">
        <input type="hidden" name="market" value="<?php echo htmlspecialchars($market); ?>">
        <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="티커/종목명/업종/내용 검색 예: CECO, 005930, 은행, 반도체">
        <button type="submit">검색</button>
    </form>

    <div class="sort-box">
        <b>정렬:</b>
        <a class="<?php echo sort_button_class($sort, 'ticker_asc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_asc'); ?>">티커 A→Z</a>
        <a class="<?php echo sort_button_class($sort, 'ticker_desc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_desc'); ?>">티커 Z→A</a>
        <a class="<?php echo sort_button_class($sort, 'date_desc'); ?>" href="<?php echo sort_link($market, $search, 'date_desc'); ?>">날짜 최신순</a>
        <a class="<?php echo sort_button_class($sort, 'date_asc'); ?>" href="<?php echo sort_link($market, $search, 'date_asc'); ?>">날짜 오래된순</a>
    </div>
</div>

<?php if ($search != ""): ?>
<div class="box">
    <h3>검색 결과: <?php echo htmlspecialchars($search); ?></h3>

    <div class="sort-box">
        <b>검색 결과 정렬:</b>
        <a class="<?php echo sort_button_class($sort, 'ticker_asc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_asc'); ?>">티커 A→Z</a>
        <a class="<?php echo sort_button_class($sort, 'ticker_desc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_desc'); ?>">티커 Z→A</a>
        <a class="<?php echo sort_button_class($sort, 'date_desc'); ?>" href="<?php echo sort_link($market, $search, 'date_desc'); ?>">날짜 최신순</a>
        <a class="<?php echo sort_button_class($sort, 'date_asc'); ?>" href="<?php echo sort_link($market, $search, 'date_asc'); ?>">날짜 오래된순</a>
    </div>

    <?php if (isset($search_error)): ?>
        <div class="notice">검색 오류: <?php echo htmlspecialchars($search_error); ?></div>
    <?php endif; ?>

    <?php if (count($search_rows) == 0): ?>
        <div class="notice">검색 결과가 없습니다.</div>
    <?php else: ?>
    <table>
        <tr>
            <th>시장</th>
            <th>티커</th>
            <th>회사명</th>
            <th>날짜</th>
            <th>업종</th>
            <th>수정일</th>
            <th>보기</th>
            <th>관심</th>
            <th>계획</th>
            <th>차트</th>
            <th>삭제</th>
        </tr>
        <?php foreach ($search_rows as $row): ?>
        <tr>
            <td><?php echo htmlspecialchars($row['market']); ?></td>
            <td><b><?php echo htmlspecialchars($row['ticker']); ?></b></td>
            <td><?php echo htmlspecialchars($row['company_name']); ?></td>
            <td><?php echo htmlspecialchars($row['check_date']); ?></td>
            <td><?php echo htmlspecialchars($row['sector']); ?></td>
            <td><?php echo htmlspecialchars($row['updated_at']); ?></td>
            <td><a href="view.php?id=<?php echo intval($row['id']); ?>&market=<?php echo urlencode($market); ?>">상세보기</a></td>
            <td class="action-row"><?php echo watch_form_from_note($row, $market, $search, $sort, '관심등록'); ?></td>
            <td class="action-row"><?php echo plan_link_from_note($row, $market, $search, $sort, '계획작성'); ?></td>
            <td><a class="chart-btn" target="_blank" rel="noopener" href="<?php echo htmlspecialchars(chart_url($row['market'], $row['ticker']), ENT_QUOTES, 'UTF-8'); ?>">차트</a></td>
            <td><?php echo delete_form($row['id'], $market, $search, $sort); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid">
    <div class="left">

        <div class="box">
            <form method="post" action="bulk_save.php" accept-charset="UTF-8">
                <input type="hidden" name="market" value="<?php echo htmlspecialchars($market); ?>">
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">

                <label>날짜</label>
                <input type="date" name="check_date" value="<?php echo date('Y-m-d'); ?>">

                <label>전체 내용 붙여넣기</label>
                <div class="template-note">여러 종목 저장은 각 종목 제목 줄 아래에 같은 양식을 붙이면 됩니다. 예: FSTR - L.B. Foster Company 다음 줄부터 [최근 3개 분기 실적 증감률]</div>
                <button type="button" class="guide-btn" onclick="return insertFundamentalTemplate('bulk_content');">기본 양식 넣기</button>
                <textarea id="bulk_content" name="bulk_content" placeholder="여러 종목 펀더멘털 내용을 한 번에 붙여넣기" required></textarea>

                <button type="submit">여러 종목 자동 저장</button>
            </form>
        </div>

        <div class="box">
            <h3>한 종목 저장</h3>
            <form method="post" action="save.php" accept-charset="UTF-8">
                <input type="hidden" name="market" value="<?php echo htmlspecialchars($market); ?>">
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">

                <label>티커/종목코드</label>
                <input type="text" name="ticker" placeholder="예: CECO / 005930" required>

                <label>회사명</label>
                <input type="text" name="company_name" placeholder="예: CECO Environmental / 삼성전자">

                <label>날짜</label>
                <input type="date" name="check_date" value="<?php echo date('Y-m-d'); ?>">

                <label>업종</label>
                <input type="text" name="sector" placeholder="예: 은행, 반도체, 바이오">

                <label>내용</label>
                <button type="button" class="guide-btn" onclick="return insertFundamentalTemplate('single_content');">기본 양식 넣기</button>
                <textarea id="single_content" name="content" placeholder="펀더멘털 내용을 붙여넣기" required></textarea>

                <button type="submit">저장</button>
            </form>
        </div>

    </div>

    <div class="right">
        <div class="box">
            <h3>저장 목록</h3>

            <div class="sort-box">
                <a class="<?php echo sort_button_class($sort, 'ticker_asc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_asc'); ?>">티커 A→Z</a>
                <a class="<?php echo sort_button_class($sort, 'ticker_desc'); ?>" href="<?php echo sort_link($market, $search, 'ticker_desc'); ?>">티커 Z→A</a>
                <a class="<?php echo sort_button_class($sort, 'date_desc'); ?>" href="<?php echo sort_link($market, $search, 'date_desc'); ?>">날짜 최신순</a>
                <a class="<?php echo sort_button_class($sort, 'date_asc'); ?>" href="<?php echo sort_link($market, $search, 'date_asc'); ?>">날짜 오래된순</a>
            </div>

            <?php if (count($list_rows) == 0): ?>
                <div class="small">아직 저장된 종목이 없습니다.</div>
            <?php else: ?>
                <?php foreach ($list_rows as $r): ?>
                    <div class="list-item">
                        <div class="list-top">
                            <div>
                                <a class="list-ticker" href="view.php?id=<?php echo intval($r['id']); ?>&market=<?php echo urlencode($market); ?>">
                                    <?php echo htmlspecialchars($r['ticker']); ?>
                                </a>
                                <span class="badge"><?php echo htmlspecialchars($r['sector']); ?></span>
                            </div>
                            <div class="action-row">
                                <?php echo watch_form_from_note($r, $market, $search, $sort, '관심등록'); ?>
                                <a class="chart-btn" target="_blank" rel="noopener" href="<?php echo htmlspecialchars(chart_url($r['market'], $r['ticker']), ENT_QUOTES, 'UTF-8'); ?>">차트</a>
                                <?php echo delete_form($r['id'], $market, $search, $sort); ?>
                            </div>
                        </div>
                        <?php echo htmlspecialchars($r['company_name']); ?><br>
                        <span class="small"><?php echo htmlspecialchars($r['check_date']); ?> / 수정: <?php echo htmlspecialchars($r['updated_at']); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

</main>
</div>

</body>
</html>
