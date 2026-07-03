<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";
include "./plan_lib.php";

if (!function_exists('normalize_trade_strategy')) {
    function normalize_trade_strategy($strategy) {
        $strategy = trim(strval($strategy));
        if ($strategy === '') return '기타';
        if ($strategy === '기타') return '기타';
        if (preg_match('/^v\s*([0-9]+)$/i', $strategy, $m)) {
            $n = intval($m[1]);
            return $n > 0 ? 'v' . $n : '기타';
        }
        return '기타';
    }
    function trade_strategy_number($strategy) {
        if (preg_match('/^v([0-9]+)$/', normalize_trade_strategy($strategy), $m)) return intval($m[1]);
        return 0;
    }
    function latest_trade_strategy($conn, $market) {
        $market_sql = $conn->real_escape_string($market);
        $max = 0;
        $res = $conn->query("SELECT trade_strategy FROM stock_trade_plan WHERE market = '".$market_sql."' AND trade_strategy REGEXP '^v[0-9]+$'");
        if ($res) {
            while ($r = $res->fetch_assoc()) $max = max($max, trade_strategy_number($r['trade_strategy']));
        }
        return 'v' . max(1, $max);
    }
    function trade_strategy_options($conn, $market) {
        $market_sql = $conn->real_escape_string($market);
        $nums = array();
        $res = $conn->query("SELECT DISTINCT trade_strategy FROM stock_trade_plan WHERE market = '".$market_sql."'");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $n = trade_strategy_number($r['trade_strategy']);
                if ($n > 0) $nums[$n] = true;
            }
        }
        if (count($nums) == 0) $nums[1] = true;
        ksort($nums);
        $out = array();
        foreach (array_keys($nums) as $n) $out[] = 'v' . $n;
        $out[] = '기타';
        return $out;
    }
}

ensure_trade_plan_table($conn);
$chk_strategy = $conn->query("SHOW COLUMNS FROM stock_trade_plan LIKE 'trade_strategy'");
if (!$chk_strategy || $chk_strategy->num_rows == 0) {
    @$conn->query("ALTER TABLE stock_trade_plan ADD trade_strategy VARCHAR(30) NOT NULL DEFAULT 'v1' AFTER plan_status");
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$note_id = isset($_GET['note_id']) ? intval($_GET['note_id']) : 0;
$watch_id = isset($_GET['watch_id']) ? intval($_GET['watch_id']) : 0;

$row = array(
    'id' => 0,
    'market' => get_get('market', 'US'),
    'ticker' => get_get('ticker', ''),
    'company_name' => get_get('company_name', ''),
    'plan_date' => date('Y-m-d'),
    'plan_status' => '매수전',
    'trade_strategy' => get_get('trade_strategy', ''),
    'source_note_id' => 0,
    'watch_id' => 0,
    'theme' => get_get('theme', ''),
    'current_price' => '',
    'buy_price' => '',
    'buy_quantity' => '',
    'pivot_price' => '',
    'add_buy_price' => '',
    'add_buy_condition' => '',
    'stop_price' => '',
    'memo' => '',
    'created_at' => '',
    'updated_at' => ''
);

if ($row['market'] != 'KR' && $row['market'] != 'US') $row['market'] = 'US';

if ($id > 0) {
    $res = $conn->query("SELECT * FROM stock_trade_plan WHERE id = ".$id." LIMIT 1");
    if (!$res || $res->num_rows == 0) die('계획서 자료가 없습니다.');
    $row = array_merge($row, $res->fetch_assoc());
    $row['plan_status'] = normalize_plan_status($row['plan_status']);
    $row['trade_strategy'] = normalize_trade_strategy(isset($row['trade_strategy']) ? $row['trade_strategy'] : 'v1');
    if (!isset($row['current_price'])) $row['current_price'] = '';
    if (!isset($row['add_buy_price'])) $row['add_buy_price'] = isset($row['chase_limit_price']) ? $row['chase_limit_price'] : '';
    if (!isset($row['add_buy_condition'])) $row['add_buy_condition'] = isset($row['buy_condition']) ? $row['buy_condition'] : '';
} elseif ($note_id > 0) {
    $res = $conn->query("SELECT id, market, ticker, company_name, check_date, sector FROM stock_fundamental_note WHERE id = ".$note_id." LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $n = $res->fetch_assoc();
        $row['source_note_id'] = intval($n['id']);
        $row['market'] = $n['market'];
        $row['ticker'] = $n['ticker'];
        $row['company_name'] = $n['company_name'];
        $row['theme'] = $n['sector'];
        $row['plan_date'] = date('Y-m-d');
    }
} elseif ($watch_id > 0) {
    $holding_select = "0 AS is_holding";
    $chk = $conn->query("SHOW COLUMNS FROM stock_watchlist LIKE 'is_holding'");
    if ($chk && $chk->num_rows > 0) $holding_select = "is_holding";
    $res = $conn->query("SELECT id, market, ticker, company_name, theme, status, priority, memo, source_note_id, ".$holding_select." FROM stock_watchlist WHERE id = ".$watch_id." LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $w = $res->fetch_assoc();
        $row['watch_id'] = intval($w['id']);
        $row['market'] = $w['market'];
        $row['ticker'] = $w['ticker'];
        $row['company_name'] = $w['company_name'];
        $row['theme'] = $w['theme'];
        $row['source_note_id'] = intval($w['source_note_id']);
        $row['plan_status'] = intval($w['is_holding']) == 1 ? '매수' : '매수전';
        $row['memo'] = $w['memo'];
    }
}

$row['trade_strategy'] = normalize_trade_strategy($row['trade_strategy'] != '' ? $row['trade_strategy'] : latest_trade_strategy($conn, $row['market']));
$market = $row['market'];
$default_return = $id > 0 ? 'plan_edit.php?id=' . intval($row['id']) : 'plan_list.php?market=' . urlencode($market);
$return_url = isset($_GET['return_url']) ? safe_return_url($_GET['return_url'], $default_return) : $default_return;
$list_url = 'plan_list.php?market=' . urlencode($market);
$strategy_options = trade_strategy_options($conn, $row['market']);
if (!in_array($row['trade_strategy'], $strategy_options)) {
    array_unshift($strategy_options, $row['trade_strategy']);
}

$profit_rate = calc_profit_rate($row['current_price'], $row['buy_price']);
$auto_stop = calc_stop_price_8pct($row['buy_price']);
if ($auto_stop != '') $row['stop_price'] = $auto_stop;
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title><?php echo h($row['ticker']); ?> 단순 매수매도 계획서</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:13px; margin:12px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
.nav { margin-bottom:10px; }
.nav a { display:inline-block; padding:6px 10px; border:1px solid #bbb; background:#f6f6f6; margin-right:4px; border-radius:4px; }
.nav a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; }
.section { border:1px solid #d6d6d6; background:#fff; border-radius:6px; padding:10px; margin-bottom:10px; }
.section h3 { margin:0 0 8px 0; padding-bottom:6px; border-bottom:1px solid #e3e3e3; font-size:15px; color:#1f4e79; }
.grid8 { display:grid; grid-template-columns:repeat(8, minmax(64px, 1fr)); gap:6px; align-items:start; }
.grid4 { display:grid; grid-template-columns:repeat(8, minmax(64px, 1fr)); gap:6px; align-items:start; }
.col { min-width:0; }
.col.w2 { grid-column:span 2; }
.col.w3 { grid-column:span 3; }
.col.w4 { grid-column:span 4; }
.col.w8 { grid-column:1 / -1; }
input, textarea, select { width:100%; box-sizing:border-box; padding:5px; margin:3px 0 6px 0; border:1px solid #aaa; border-radius:3px; font-size:12px; }
label { display:block; font-size:12px; color:#333; white-space:nowrap; }
input[readonly] { background:#f2f2f2; color:#333; }
 textarea { height:78px; white-space:pre-wrap; line-height:1.45; }
button { padding:7px 12px; cursor:pointer; border:1px solid #777; background:#eee; border-radius:3px; }
.save-btn { border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; font-weight:bold; }
.chart-btn { display:inline-block; padding:7px 12px; border:1px solid #2b7a78; background:#e2f4f3; color:#155f5d; border-radius:3px; font-size:13px; margin:0 0 8px 0; }
.chart-btn:hover { background:#cfebe9; text-decoration:none; }
.small { font-size:11px; color:#666; line-height:1.4; }
.calc-card { display:inline-block; min-width:0; padding:6px 8px; margin:0 6px 6px 0; border:1px solid #b8d6ef; background:#f7fbff; border-radius:5px; vertical-align:top; }
.calc-card.good { border-color:#8fbf8f; background:#f0fff0; }
.calc-card.warn { border-color:#e0c36a; background:#fff8e1; }
.calc-title { font-weight:bold; margin-bottom:5px; }
@media screen and (max-width:980px) { .grid8, .grid4 { grid-template-columns:repeat(4, minmax(90px, 1fr)); } }
@media screen and (max-width:620px) { .grid8, .grid4 { grid-template-columns:repeat(2, minmax(90px, 1fr)); } .col.w2, .col.w3, .col.w4 { grid-column:span 2; } .calc-card { display:block; } }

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
function numOnly(v) {
    v = (v || '').toString().replace(/,/g, '').replace(/[^0-9\.\-]/g, '');
    var n = parseFloat(v);
    return isNaN(n) ? null : n;
}
function fmt(n) {
    if (n === null || isNaN(n)) return '';
    var s = n.toFixed(2);
    s = s.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
    return s;
}
function calcSimplePlan() {
    var cur = numOnly(document.getElementById('current_price').value);
    var buy = numOnly(document.getElementById('buy_price').value);
    var stopEl = document.getElementById('stop_price');
    var profitEl = document.getElementById('profit_rate_show');
    var protectEl = document.getElementById('profit_protect_show');
    var profitZoneEl = document.getElementById('profit_zone_show');
    var statusHintEl = document.getElementById('status_hint');

    if (buy !== null && buy > 0) {
        stopEl.value = fmt(buy * 0.92);
    } else {
        stopEl.value = '';
    }

    if (cur !== null && buy !== null && buy > 0) {
        var p = ((cur - buy) / buy) * 100;
        profitEl.innerHTML = p.toFixed(2) + '%';
        if (p >= 20) {
            protectEl.innerHTML = '10% 이상: 손절가를 매수가로 변경';
            profitZoneEl.innerHTML = '20% 이상: 5% 트레일링스톱 적용 / 기준가 ' + fmt(cur * 0.95);
            statusHintEl.innerHTML = '추천 상태: 수익구간';
        } else if (p >= 10) {
            protectEl.innerHTML = '10% 이상: 손절가를 매수가로 변경';
            profitZoneEl.innerHTML = '아직 해당 없음';
            statusHintEl.innerHTML = '추천 상태: 수익보존';
        } else {
            protectEl.innerHTML = '아직 해당 없음';
            profitZoneEl.innerHTML = '아직 해당 없음';
            statusHintEl.innerHTML = '';
        }
    } else {
        profitEl.innerHTML = '현재가격/매수가 입력 필요';
        protectEl.innerHTML = '현재가격/매수가 입력 필요';
        profitZoneEl.innerHTML = '현재가격/매수가 입력 필요';
        statusHintEl.innerHTML = '';
    }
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
        <a href="watchlist.php?market=KR">한국증시</a>
        <a href="watchlist.php?market=US">미국증시</a>
    </details>
    <details class="nav-folder" open>
        <summary>매수매도계획</summary>
        <a href="plan_list.php?market=KR" class="<?php echo ($market == 'KR' && (!isset($status) || $status != '매도완료')) ? 'active' : ''; ?>">한국증시</a>
        <a href="plan_list.php?market=US" class="<?php echo ($market == 'US' && (!isset($status) || $status != '매도완료')) ? 'active' : ''; ?>">미국증시</a>
        <a href="plan_list.php?market=KR&status=<?php echo urlencode('매도완료'); ?>" class="<?php echo (isset($status) && $status == '매도완료' && $market == 'KR') ? 'active' : ''; ?>">한국 매도완료</a>
        <a href="plan_list.php?market=US&status=<?php echo urlencode('매도완료'); ?>" class="<?php echo (isset($status) && $status == '매도완료' && $market == 'US') ? 'active' : ''; ?>">미국 매도완료</a>
    </details>
    <details class="nav-folder" open>
        <summary>게시판</summary>
        <a href="board.php">게시판</a>
    </details></aside><main class="main-pane">

<h2>단순 매수매도 계획서 <?php echo $row['ticker'] != '' ? '- ' . h($row['ticker']) : ''; ?></h2>
<?php if (trim($row['ticker']) != ''): ?>
    <a class="chart-btn" target="_blank" rel="noopener" href="<?php echo h(chart_url($row['market'], $row['ticker'])); ?>">차트</a>
<?php endif; ?>
<form method="post" action="plan_save.php" accept-charset="UTF-8">
<input type="hidden" name="id" value="<?php echo intval($row['id']); ?>">
<input type="hidden" name="source_note_id" value="<?php echo intval($row['source_note_id']); ?>">
<input type="hidden" name="watch_id" value="<?php echo intval($row['watch_id']); ?>">
<input type="hidden" name="return_url" value="<?php echo h($return_url); ?>">

<div class="section">
    <h3>기본정보 · 압축 입력</h3>
    <div class="grid8">
        <div class="col">
            <label>시장</label>
            <select name="market">
                <option value="US" <?php echo selected($row['market'], 'US'); ?>>미국</option>
                <option value="KR" <?php echo selected($row['market'], 'KR'); ?>>한국</option>
            </select>
        </div>
        <div class="col"><label>티커</label><input type="text" name="ticker" value="<?php echo h($row['ticker']); ?>" required></div>
        <div class="col"><label>종목명</label><input type="text" name="company_name" value="<?php echo h($row['company_name']); ?>"></div>
        <div class="col"><label>날짜</label><input type="date" name="plan_date" value="<?php echo h($row['plan_date']); ?>"></div>
        <div class="col">
            <label>상태</label>
            <select name="plan_status">
                <?php foreach (plan_status_options() as $st): ?>
                    <option value="<?php echo h($st); ?>" <?php echo selected($row['plan_status'], $st); ?>><?php echo h($st); ?></option>
                <?php endforeach; ?>
            </select>
            <div id="status_hint" class="small"></div>
        </div>
        <div class="col">
            <label>방식</label>
            <select name="trade_strategy">
                <?php foreach ($strategy_options as $strategy2): ?>
                    <option value="<?php echo h($strategy2); ?>" <?php echo selected($row['trade_strategy'], $strategy2); ?>><?php echo h($strategy2); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col"><label>업종</label><input type="text" name="theme" value="<?php echo h($row['theme']); ?>" placeholder="사이버보안"></div>
        <div class="col"><label>피벗</label><input type="text" name="pivot_price" value="<?php echo h($row['pivot_price']); ?>" placeholder="예: 28.50"></div>
        <div class="col"><label>수량</label><input type="text" name="buy_quantity" value="<?php echo h($row['buy_quantity']); ?>" placeholder="예: 10"></div>
    </div>
</div>

<div class="section">
    <h3>가격 계획 · 압축 입력</h3>
    <div class="grid8">
        <div class="col"><label>현재가격</label><input type="text" id="current_price" name="current_price" value="<?php echo h($row['current_price']); ?>" onkeyup="calcSimplePlan();" onchange="calcSimplePlan();"></div>
        <div class="col"><label>매수가격</label><input type="text" id="buy_price" name="buy_price" value="<?php echo h($row['buy_price']); ?>" onkeyup="calcSimplePlan();" onchange="calcSimplePlan();"></div>
        <div class="col"><label>추가매수가격</label><input type="text" name="add_buy_price" value="<?php echo h($row['add_buy_price']); ?>" placeholder="예: 2차 매수가"></div>
        <div class="col"><label>추가조건</label><input type="text" name="add_buy_condition" value="<?php echo h($row['add_buy_condition']); ?>" placeholder="20일선 지지"></div>
        <div class="col"><label>손절가 ×0.92</label><input type="text" id="stop_price" name="stop_price" value="<?php echo h($row['stop_price']); ?>" readonly></div>
        <div class="col"><label>수익률</label><div class="calc-card"><div id="profit_rate_show" class="calc-title"><?php echo h(fmt_pct($profit_rate)); ?></div></div></div>
    </div>
</div>

<div class="section">
    <h3>자동 판단</h3>
    <div class="calc-card good">
        <div class="calc-title">수익보존</div>
        <div id="profit_protect_show"><?php echo h(profit_protection_text($profit_rate)); ?></div>
    </div>
    <div class="calc-card warn">
        <div class="calc-title">수익</div>
        <div id="profit_zone_show"><?php echo h(profit_zone_text($profit_rate, $row['current_price'])); ?></div>
    </div>
    <div class="small">수익률이 10% 이상이면 손절가를 매수가로 올리는 구간, 20% 이상이면 5% 트레일링스톱을 보는 구간으로 표시합니다.</div>
</div>

<div class="section">
    <h3>비고</h3>
    <textarea name="memo" placeholder="매수 이유, 주의점, 뉴스, 차트 메모 등을 간단히 적습니다."><?php echo h($row['memo']); ?></textarea>
</div>

<button type="submit" class="save-btn">계획서 저장</button>
<a href="<?php echo h($list_url); ?>" style="margin-left:8px;">목록으로</a>
</form>

<script>calcSimplePlan();</script>
</main>
</div>

</body>
</html>
