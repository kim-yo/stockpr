<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";
include "./plan_lib.php";

if (!function_exists('normalize_trade_strategy')) {
    function normalize_trade_strategy($strategy) {
        $strategy = trim(strip_tags(strval($strategy)));
        if ($strategy === '') return '기타';
        if ($strategy === '기타') return '기타';
        if (preg_match('/^v\s*([0-9]+)$/i', $strategy, $m)) {
            $n = intval($m[1]);
            return $n > 0 ? 'v' . $n : '기타';
        }
        if (function_exists('mb_substr')) return mb_substr($strategy, 0, 30, 'UTF-8');
        return substr($strategy, 0, 30);
    }
    function trade_strategy_number($strategy) {
        if (preg_match('/^v([0-9]+)$/', normalize_trade_strategy($strategy), $m)) return intval($m[1]);
        return 0;
    }
    function latest_trade_strategy($conn, $market) {
        ensure_default_trade_strategy($conn, $market);
        $market_sql = $conn->real_escape_string($market);
        $max = 0;
        $res = $conn->query("SELECT trade_strategy FROM stock_trade_plan WHERE market = '".$market_sql."' AND trade_strategy REGEXP '^v[0-9]+$'");
        if ($res) {
            while ($r = $res->fetch_assoc()) $max = max($max, trade_strategy_number($r['trade_strategy']));
        }
        $res2 = $conn->query("SELECT strategy FROM stock_trade_strategy WHERE market = '".$market_sql."' AND strategy REGEXP '^v[0-9]+$'");
        if ($res2) {
            while ($r = $res2->fetch_assoc()) $max = max($max, trade_strategy_number($r['strategy']));
        }
        return 'v' . max(1, $max);
    }
    function next_trade_strategy($conn, $market) {
        return 'v' . (trade_strategy_number(latest_trade_strategy($conn, $market)) + 1);
    }
    function ensure_trade_strategy_table($conn) {
        $sql = "
            CREATE TABLE IF NOT EXISTS stock_trade_strategy (
                id INT NOT NULL AUTO_INCREMENT,
                market VARCHAR(10) NOT NULL DEFAULT 'US',
                strategy VARCHAR(30) NOT NULL,
                created_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_strategy_market (market, strategy)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8
        ";
        return $conn->query($sql);
    }
    function ensure_default_trade_strategy($conn, $market) {
        ensure_trade_strategy_table($conn);
        $market_sql = $conn->real_escape_string($market);
        @$conn->query("INSERT IGNORE INTO stock_trade_strategy (market, strategy, created_at) VALUES ('".$market_sql."', 'v1', NOW())");
    }
    function add_next_trade_strategy($conn, $market) {
        ensure_default_trade_strategy($conn, $market);
        $strategy = next_trade_strategy($conn, $market);
        return add_trade_strategy($conn, $market, $strategy);
    }
    function add_trade_strategy($conn, $market, $strategy) {
        ensure_default_trade_strategy($conn, $market);
        $strategy = normalize_trade_strategy($strategy);
        if ($strategy === '기타') return $strategy;
        $market_sql = $conn->real_escape_string($market);
        $strategy_sql = $conn->real_escape_string($strategy);
        @$conn->query("INSERT IGNORE INTO stock_trade_strategy (market, strategy, created_at) VALUES ('".$market_sql."', '".$strategy_sql."', NOW())");
        return $strategy;
    }
    function trade_strategy_options($conn, $market) {
        ensure_default_trade_strategy($conn, $market);
        $market_sql = $conn->real_escape_string($market);
        $nums = array();
        $custom = array();
        $res0 = $conn->query("SELECT strategy FROM stock_trade_strategy WHERE market = '".$market_sql."'");
        if ($res0) {
            while ($r = $res0->fetch_assoc()) {
                $st = normalize_trade_strategy($r['strategy']);
                $n = trade_strategy_number($st);
                if ($n > 0) $nums[$n] = true;
                elseif ($st !== '기타') $custom[$st] = true;
            }
        }
        $res = $conn->query("SELECT DISTINCT trade_strategy FROM stock_trade_plan WHERE market = '".$market_sql."'");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $st = normalize_trade_strategy($r['trade_strategy']);
                $n = trade_strategy_number($st);
                if ($n > 0) $nums[$n] = true;
                elseif ($st !== '기타') $custom[$st] = true;
            }
        }
        if (count($nums) == 0) $nums[1] = true;
        ksort($nums);
        $out = array();
        foreach (array_keys($nums) as $n) $out[] = 'v' . $n;
        $custom_names = array_keys($custom);
        sort($custom_names);
        foreach ($custom_names as $name) $out[] = $name;
        $out[] = '기타';
        return $out;
    }
}

$PLAN_LIST_VERSION = "매수계획서목록 v2026.07.02-strategy";

ensure_trade_plan_table($conn);
$chk_strategy = $conn->query("SHOW COLUMNS FROM stock_trade_plan LIKE 'trade_strategy'");
if (!$chk_strategy || $chk_strategy->num_rows == 0) {
    @$conn->query("ALTER TABLE stock_trade_plan ADD trade_strategy VARCHAR(30) NOT NULL DEFAULT 'v1' AFTER plan_status");
}
if (function_exists('ensure_trade_strategy_table')) {
    ensure_trade_strategy_table($conn);
}

$post_action = $_SERVER['REQUEST_METHOD'] === 'POST' ? get_post('action', '') : '';
if ($post_action === 'add_strategy') {
    $post_market = get_post('market', 'US');
    if ($post_market != 'KR' && $post_market != 'US') $post_market = 'US';
    $strategy_name = get_post('strategy_name', '');
    $new_strategy = trim($strategy_name) === '' ? add_next_trade_strategy($conn, $post_market) : add_trade_strategy($conn, $post_market, $strategy_name);
    $return_url = list_link2($post_market, get_post('search', ''), get_post('status', '전체'), get_post('sort', 'date_desc'), $new_strategy);
    header("Location: ".$return_url);
    exit;
}
if ($post_action === 'delete_strategy') {
    $post_market = get_post('market', 'US');
    if ($post_market != 'KR' && $post_market != 'US') $post_market = 'US';
    $delete_strategy = normalize_trade_strategy(get_post('strategy_name', ''));
    if ($delete_strategy != 'v1' && $delete_strategy != '기타') {
        $market_sql = $conn->real_escape_string($post_market);
        $strategy_sql = $conn->real_escape_string($delete_strategy);
        @$conn->query("DELETE FROM stock_trade_strategy WHERE market = '".$market_sql."' AND strategy = '".$strategy_sql."' LIMIT 1");
        @$conn->query("UPDATE stock_trade_plan SET trade_strategy = '기타', updated_at = NOW() WHERE market = '".$market_sql."' AND trade_strategy = '".$strategy_sql."'");
    }
    $return_url = list_link2($post_market, get_post('search', ''), get_post('status', '전체'), get_post('sort', 'date_desc'), '전체');
    header("Location: ".$return_url);
    exit;
}


// 목록에서 바로 수정: 입력칸을 벗어나면 Ajax로 자동 저장합니다.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && get_post('action', '') === 'update_inline') {
    header('Content-Type: application/json; charset=utf-8');

    $id = intval(get_post('id', '0'));
    $field = get_post('field', '');
    $value = get_post('value', '');

    $allowed = array(
        'plan_date' => 'plan_date',
        'ticker' => 'ticker',
        'company_name' => 'company_name',
        'sell_date' => 'sell_date',
        'plan_status' => 'plan_status',
        'trade_strategy' => 'trade_strategy',
        'theme' => 'theme',
        'current_price' => 'current_price',
        'buy_price' => 'buy_price',
        'buy_quantity' => 'buy_quantity',
        'pivot_price' => 'pivot_price',
        'add_buy_price' => 'add_buy_price',
        'add_buy_condition' => 'add_buy_condition',
        'memo' => 'memo'
    );

    if ($id <= 0 || !isset($allowed[$field])) {
        echo json_encode(array('ok' => false, 'message' => '저장할 항목이 올바르지 않습니다.'));
        exit;
    }

    if ($field == 'ticker') $value = strtoupper($value);
    if ($field == 'plan_status') $value = normalize_plan_status($value);
    if ($field == 'trade_strategy') $value = normalize_trade_strategy($value);

    $sets = array($allowed[$field]." = ".sqlv($conn, $value));
    if ($field == 'plan_status' && $value == '매도완료') {
        $sets[] = "sell_date = IF(sell_date IS NULL OR sell_date = '0000-00-00', CURDATE(), sell_date)";
    }
    if ($field == 'buy_price') {
        $stop_price = calc_stop_price_8pct($value);
        $stop_loss_pct = $stop_price != '' ? '-8.00%' : '';
        $sets[] = "stop_price = ".sqlv($conn, $stop_price);
        $sets[] = "stop_loss_pct = ".sqlv($conn, $stop_loss_pct);
    }
    if ($field == 'add_buy_price') {
        $sets[] = "chase_limit_price = ".sqlv($conn, $value);
    }
    if ($field == 'add_buy_condition') {
        $sets[] = "buy_condition = ".sqlv($conn, $value);
    }
    $sets[] = "updated_at = NOW()";

    $sql_up = "UPDATE stock_trade_plan SET ".implode(', ', $sets)." WHERE id = ".$id." LIMIT 1";
    if ($conn->query($sql_up)) {
        echo json_encode(array('ok' => true, 'value' => $value));
    } else {
        echo json_encode(array('ok' => false, 'message' => $conn->error));
    }
    exit;
}
$market = get_get('market', 'US');
if ($market != 'KR' && $market != 'US') $market = 'US';
$search = get_get('search', '');
$status = get_get('status', '전체');
$sort = get_get('sort', 'date_desc');
$strategy = get_get('strategy', '전체');

$status_list = array_merge(array('전체'), plan_status_options());
if (!in_array($status, $status_list)) $status = '전체';
$is_sold_view = ($status == '매도완료');
$strategy_options = trade_strategy_options($conn, $market);
if ($strategy != '전체' && !in_array($strategy, $strategy_options)) $strategy = '전체';
$latest_strategy = latest_trade_strategy($conn, $market);
$next_strategy = next_trade_strategy($conn, $market);

$sort_list = array(
    'date_desc' => 'p.plan_date DESC, p.updated_at DESC, p.id DESC',
    'date_asc' => 'p.plan_date ASC, p.updated_at ASC, p.id ASC',
    'ticker_asc' => 'p.ticker ASC, p.plan_date DESC, p.id DESC',
    'ticker_desc' => 'p.ticker DESC, p.plan_date DESC, p.id DESC',
    'status' => 'p.plan_status ASC, p.plan_date DESC, p.id DESC',
    'buy' => 'p.buy_price ASC, p.plan_date DESC, p.id DESC',
    'profit_amount_desc' => "((CAST(REPLACE(p.current_price, ',', '') AS DECIMAL(18,4)) - CAST(REPLACE(p.buy_price, ',', '') AS DECIMAL(18,4))) * CAST(REPLACE(p.buy_quantity, ',', '') AS DECIMAL(18,4))) DESC, p.sell_date DESC, p.id DESC",
    'profit_rate_desc' => "((CAST(REPLACE(p.current_price, ',', '') AS DECIMAL(18,4)) - CAST(REPLACE(p.buy_price, ',', '') AS DECIMAL(18,4))) / NULLIF(CAST(REPLACE(p.buy_price, ',', '') AS DECIMAL(18,4)), 0)) DESC, p.sell_date DESC, p.id DESC"
);
if (!isset($sort_list[$sort])) $sort = 'date_desc';
$order_by = $sort_list[$sort];

function list_link2($market, $search, $status, $sort, $strategy = '전체') {
    return 'plan_list.php?market=' . urlencode($market) . '&search=' . urlencode($search) . '&status=' . urlencode($status) . '&sort=' . urlencode($sort) . '&strategy=' . urlencode($strategy);
}
function btn_class2($a, $b) { return $a == $b ? 'sort-btn active' : 'sort-btn'; }
function short_text2($s, $len) {
    $s = trim(strval($s));
    if ($s === '') return '';
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($s, 'UTF-8') > $len ? mb_substr($s, 0, $len, 'UTF-8') . '…' : $s;
    }
    return strlen($s) > $len ? substr($s, 0, $len) . '…' : $s;
}
function status_class2($st) {
    if ($st == '매수') return 'status-buy';
    if ($st == '수익보존') return 'status-protect';
    if ($st == '수익구간') return 'status-profit';
    if ($st == '매도완료') return 'status-done';
    return '';
}
function show_empty2($v) {
    $v = trim(strval($v));
    return $v === '' ? '-' : $v;
}
function short_date2($v) {
    $v = trim(strval($v));
    if ($v === '') return '-';
    if (preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $v, $m)) return $m[2].'-'.$m[3];
    return $v;
}
function num_from_text2($v) {
    $s = trim(strval($v));
    if ($s === '') return null;
    $s = str_replace(',', '', $s);
    $s = preg_replace('/[^0-9\.\-]/', '', $s);
    if ($s === '' || $s === '-' || $s === '.' || $s === '-.') return null;
    return floatval($s);
}
function money2($n) {
    if ($n === null) return '-';
    if (abs($n - round($n)) < 0.005) return number_format($n, 0);
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}
function pct2($n) {
    if ($n === null) return '-';
    $sign = $n > 0 ? '+' : '';
    return $sign . number_format($n, 1) . '%';
}
function calc_rate2($current_price, $buy_price) {
    $cur = num_from_text2($current_price);
    $buy = num_from_text2($buy_price);
    if ($cur === null || $buy === null || $buy == 0) return null;
    return (($cur - $buy) / $buy) * 100.0;
}
function calc_stop2($buy_price) {
    $buy = num_from_text2($buy_price);
    if ($buy === null || $buy <= 0) return null;
    return $buy * 0.92;
}
function calc_protect_price2($current_price, $buy_price) {
    $buy = num_from_text2($buy_price);
    if ($buy === null || $buy <= 0) return null;
    $rate = calc_rate2($current_price, $buy_price);
    if ($rate !== null && $rate >= 10) return $buy;       // 10% 이상: 손절가를 매수가로 변경
    return $buy * 1.10;                                  // 10% 도달 기준가격
}
function calc_zone_price2($current_price, $buy_price) {
    $buy = num_from_text2($buy_price);
    if ($buy === null || $buy <= 0) return null;
    $rate = calc_rate2($current_price, $buy_price);
    $cur = num_from_text2($current_price);
    if ($rate !== null && $rate >= 20 && $cur !== null) return $cur * 0.95; // 20% 이상: 5% 트레일링
    return $buy * 1.20;                                                    // 20% 도달 기준가격
}
function class_rate2($rate) {
    if ($rate === null) return '';
    return $rate >= 0 ? 'profit-plus' : 'profit-minus';
}
function cell_title2($v) {
    return h(trim(strval($v)));
}

$where = " WHERE p.market = '".$conn->real_escape_string($market)."' ";
if ($status != '전체') {
    $where .= " AND p.plan_status = '".$conn->real_escape_string($status)."' ";
} else {
    $where .= " AND p.plan_status <> '매도완료' ";
}
if ($strategy != '전체') {
    if ($strategy == '기타') {
        $where .= " AND (p.trade_strategy IS NULL OR p.trade_strategy = '' OR p.trade_strategy = '기타' OR p.trade_strategy NOT REGEXP '^v[0-9]+$') ";
    } else {
        $where .= " AND p.trade_strategy = '".$conn->real_escape_string($strategy)."' ";
    }
}
function calc_profit_amount2($current_price, $buy_price, $buy_quantity) {
    $cur = num_from_text2($current_price);
    $buy = num_from_text2($buy_price);
    $qty = num_from_text2($buy_quantity);
    if ($cur === null || $buy === null || $qty === null) return null;
    return ($cur - $buy) * $qty;
}
function win_flag2($profit_amount) {
    return ($profit_amount !== null && $profit_amount > 0) ? 1 : 0;
}
if ($search != '') {
    $like = '%' . $search . '%';
    $like_sql = $conn->real_escape_string($like);
    $where .= " AND (p.ticker LIKE '".$like_sql."' OR p.company_name LIKE '".$like_sql."' OR p.theme LIKE '".$like_sql."' OR p.memo LIKE '".$like_sql."') ";
}

$rows = array();
$list_error = '';
$sold_profit_total = 0;
$sold_profit_count = 0;
$sold_win_total = 0;
$sold_loss_total = 0;
$sold_gross_profit = 0;
$sold_gross_loss = 0;
$sql = "
    SELECT
        p.*,
        (SELECT f.id FROM stock_fundamental_note f WHERE f.market = p.market AND f.ticker = p.ticker ORDER BY f.check_date DESC, f.updated_at DESC, f.id DESC LIMIT 1) AS fundamental_id,
        (SELECT f.check_date FROM stock_fundamental_note f WHERE f.market = p.market AND f.ticker = p.ticker ORDER BY f.check_date DESC, f.updated_at DESC, f.id DESC LIMIT 1) AS latest_check_date
    FROM stock_trade_plan p
    ".$where."
    ORDER BY ".$order_by."
    LIMIT 300
";
$res = $conn->query($sql);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $r['plan_status'] = normalize_plan_status($r['plan_status']);
        $r['trade_strategy'] = normalize_trade_strategy(isset($r['trade_strategy']) ? $r['trade_strategy'] : 'v1');
        if (!isset($r['current_price'])) $r['current_price'] = '';
        if (!isset($r['add_buy_price'])) $r['add_buy_price'] = isset($r['chase_limit_price']) ? $r['chase_limit_price'] : '';
        if (!isset($r['add_buy_condition'])) $r['add_buy_condition'] = isset($r['buy_condition']) ? $r['buy_condition'] : '';
        if ($is_sold_view) {
            $profit_amount = calc_profit_amount2($r['current_price'], $r['buy_price'], $r['buy_quantity']);
            if ($profit_amount !== null) {
                $sold_profit_total += $profit_amount;
                $sold_profit_count++;
                if ($profit_amount > 0) {
                    $sold_win_total++;
                    $sold_gross_profit += $profit_amount;
                } elseif ($profit_amount < 0) {
                    $sold_loss_total++;
                    $sold_gross_loss += $profit_amount;
                }
            }
        }
        $rows[] = $r;
    }
} else {
    $list_error = $conn->error;
}
$sold_win_rate = $sold_profit_count > 0 ? ($sold_win_total / $sold_profit_count) * 100 : null;
$sold_avg_profit = $sold_win_total > 0 ? $sold_gross_profit / $sold_win_total : null;
$sold_avg_loss = $sold_loss_total > 0 ? $sold_gross_loss / $sold_loss_total : null;
$sold_profit_factor = ($sold_gross_loss < 0) ? $sold_gross_profit / abs($sold_gross_loss) : null;
$sold_avg_profit_loss_ratio = ($sold_avg_profit !== null && $sold_avg_loss !== null && $sold_avg_loss < 0) ? $sold_avg_profit / abs($sold_avg_loss) : null;
$sold_expectancy = ($sold_profit_count > 0 && $sold_avg_profit !== null) ? (($sold_win_total / $sold_profit_count) * $sold_avg_profit) - (($sold_loss_total / $sold_profit_count) * abs($sold_avg_loss === null ? 0 : $sold_avg_loss)) : null;
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title>매수매도 계획서 목록</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:13px; margin:6px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
h2 { margin:0 0 5px 0; font-size:17px; }
h3 { margin:0 0 5px 0; font-size:14px; }
.nav { margin-bottom:5px; }
.nav a { display:inline-block; padding:3px 6px; border:1px solid #bbb; background:#f6f6f6; margin-right:2px; border-radius:3px; }
.nav a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; }
.box { border:1px solid #ccc; padding:5px; margin-bottom:6px; border-radius:4px; background:#fff; }
input, select { box-sizing:border-box; padding:3px 4px; margin:1px 0 3px 0; border:1px solid #aaa; border-radius:3px; font-size:12px; }
input[type=text] { width:180px; max-width:100%; }
button { padding:3px 5px; cursor:pointer; border:1px solid #777; background:#eee; border-radius:3px; font-size:12px; }
.table-wrap { width:100%; overflow-x:auto; background:#fff; }
table { width:100%; min-width:980px; border-collapse:collapse; background:#fff; table-layout:fixed; }
th, td { border:1px solid #ccc; padding:2px 2px; vertical-align:middle; font-size:12px; line-height:1.2; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
th { background:#f3f3f3; font-weight:bold; }
.small { font-size:11px; color:#666; line-height:1.15; }
.version { font-size:12px; color:#777; margin-left:4px; font-weight:normal; }
.version-bottom { margin-top:5px; font-size:12px; color:#777; text-align:right; }
.notice { padding:6px; background:#fff8e1; border:1px solid #e0c36a; margin-bottom:6px; }
.sort-box { margin:3px 0 4px 0; }
.sort-btn { display:inline-block; padding:2px 5px; margin:0 1px 2px 0; border:1px solid #aaa; background:#f5f5f5; color:#333; border-radius:3px; font-size:12px; }
.sort-btn.active { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.setting-form { display:inline-flex; align-items:center; gap:4px; margin-left:6px; vertical-align:middle; }
.setting-form input { width:130px; padding:3px 5px; border:1px solid #aaa; border-radius:3px; font-size:12px; }
.inline-delete-form { display:inline; margin:0 3px 2px 0; }
.tiny-delete-btn { padding:2px 4px; border:1px solid #b94a48; background:#f8dddd; color:#9f2f2d; border-radius:3px; font-size:11px; cursor:pointer; }
.action-btn { display:inline-block; padding:2px 3px; margin:0 1px 1px 0; border:1px solid #1f4e79; background:#e8f0fa; color:#1f4e79; border-radius:3px; font-size:11px; cursor:pointer; }
.delete-btn { padding:1px 2px; border:1px solid #b94a48; background:#f2dede; color:#a94442; border-radius:3px; font-size:11px; cursor:pointer; }
.status-buy td { background:#fff4d6; }
.status-protect td { background:#eef8ff; }
.status-profit td { background:#efffed; }
.status-done td { background:#f2f2f2; color:#666; }
.profit-plus { color:#0b7a24; font-weight:bold; }
.profit-minus { color:#b00020; font-weight:bold; }
.sold-summary { display:flex; flex-wrap:wrap; gap:6px; margin:6px 0 8px 0; }
.sold-card { min-width:120px; padding:7px 9px; border:1px solid #c7d0d9; background:#f8fafc; border-radius:5px; }
.sold-card b { display:block; font-size:11px; color:#667; margin-bottom:3px; }
.sold-card span { font-size:15px; font-weight:bold; }
.center { text-align:center; }
.right { text-align:right; }
.col-date { width:96px; min-width:96px; }
.col-ticker { width:58px; min-width:58px; }
.col-name { width:56px; }
.col-price { width:52px; }
.col-qty { width:34px; }
.col-rate { width:54px; }
.col-profit { width:72px; }
.col-win { width:44px; }
.col-strategy { width:50px; min-width:50px; }
.col-status { width:70px; }
.col-memo { width:150px; }
.col-manage { width:70px; }

.auto-input, .auto-select, .auto-memo { width:100%; min-width:0; box-sizing:border-box; padding:2px 3px; margin:0; border:1px solid transparent; background:transparent; border-radius:3px; font-size:12px; }
.auto-input { height:22px; text-align:right; }
.auto-input.left { text-align:left; }
.auto-input.center { text-align:center; }
.auto-input:focus, .auto-select:focus, .auto-memo:focus { background:#fff; border-color:#7da7d9; outline:2px solid #dcecff; }
.auto-input:hover, .auto-select:hover, .auto-memo:hover { border-color:#c8d2dc; }
.auto-select { height:23px; padding:1px 2px; }
.auto-memo { height:32px; resize:vertical; line-height:1.25; white-space:pre-wrap; }
.date-input { min-width:90px; width:90px; text-align:center; }
.ticker-link { display:block; color:#0645ad; font-weight:bold; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.chart-mini { display:block; margin-top:2px; padding:1px 3px; border:1px solid #2b7a78; background:#e2f4f3; color:#155f5d; border-radius:3px; font-size:10px; line-height:1.2; }
.chart-mini:hover { background:#cfebe9; text-decoration:none; }
.auto-saving { background:#fff8d6 !important; }
.auto-saved { background:#eaf8ed !important; }
.auto-error { background:#fde4e4 !important; border-color:#d33 !important; }
.save-status { display:inline-block; min-width:34px; color:#667; font-size:10px; }
/* 글자 크기는 유지하고 칸 폭만 최대한 압축 */
@media (max-width: 900px) {
    body { margin:4px; }
    th, td { font-size:12px; padding:1px; letter-spacing:-0.2px; }
    .box { padding:4px; }
    .col-date { width:96px; min-width:96px; }
    .col-ticker { width:58px; min-width:58px; }
    .col-name { width:50px; }
    .col-price { width:48px; }
    .col-qty { width:30px; }
    .col-rate { width:50px; }
    .col-manage { width:68px; }
    .action-btn { padding:1px 2px; font-size:10px; }
    .delete-btn { padding:0 2px; font-size:10px; }
    .auto-input { font-size:11px; padding:1px; }
    .auto-memo { height:30px; font-size:11px; }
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
function planNum(v) {
    v = (v || '').toString().replace(/,/g, '').replace(/[^0-9\.\-]/g, '');
    if (v === '' || v === '-' || v === '.' || v === '-.') return null;
    var n = parseFloat(v);
    return isNaN(n) ? null : n;
}
function planMoney(n) {
    if (n === null || isNaN(n)) return '-';
    var s = Math.abs(n - Math.round(n)) < 0.005 ? String(Math.round(n)) : n.toFixed(2);
    return s.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
}
function planPct(n) {
    if (n === null || isNaN(n)) return '-';
    return (n > 0 ? '+' : '') + n.toFixed(1) + '%';
}
function recalcPlanRow(row) {
    var cur = planNum((row.querySelector('[data-field="current_price"]') || {}).value);
    var buy = planNum((row.querySelector('[data-field="buy_price"]') || {}).value);
    var qty = planNum((row.querySelector('[data-field="buy_quantity"]') || {}).value);
    var stop = null, protect = null, zone = null, rate = null;
    var profitAmount = null, winFlag = 0;
    if (buy !== null && buy > 0) {
        stop = buy * 0.92;
        protect = buy * 1.10;
        zone = buy * 1.20;
    }
    if (cur !== null && buy !== null && buy > 0) {
        rate = ((cur - buy) / buy) * 100;
        if (rate >= 10) protect = buy;
        if (rate >= 20) zone = cur * 0.95;
    }
    if (cur !== null && buy !== null && qty !== null) {
        profitAmount = (cur - buy) * qty;
        winFlag = profitAmount > 0 ? 1 : 0;
    }
    var stopEl = row.querySelector('[data-calc="stop"]');
    var protectEl = row.querySelector('[data-calc="protect"]');
    var zoneEl = row.querySelector('[data-calc="zone"]');
    var rateEl = row.querySelector('[data-calc="rate"]');
    var profitEl = row.querySelector('[data-calc="profit-amount"]');
    var winEl = row.querySelector('[data-calc="win-flag"]');
    if (stopEl) stopEl.innerHTML = planMoney(stop);
    if (protectEl) protectEl.innerHTML = planMoney(protect);
    if (zoneEl) zoneEl.innerHTML = planMoney(zone);
    if (rateEl) {
        rateEl.innerHTML = planPct(rate);
        rateEl.className = rate === null ? '' : (rate >= 0 ? 'profit-plus' : 'profit-minus');
    }
    if (profitEl) {
        profitEl.innerHTML = planMoney(profitAmount);
        profitEl.className = profitAmount === null ? '' : (profitAmount >= 0 ? 'profit-plus' : 'profit-minus');
    }
    if (winEl) winEl.innerHTML = String(winFlag);
    recalcSoldSummary();
}
function recalcSoldSummary() {
    var profitEls = document.querySelectorAll('[data-calc="profit-amount"]');
    var total = 0, count = 0, wins = 0, losses = 0, grossProfit = 0, grossLoss = 0;
    for (var i = 0; i < profitEls.length; i++) {
        var amount = planNum(profitEls[i].innerHTML);
        if (amount === null) continue;
        total += amount;
        count++;
        if (amount > 0) {
            wins++;
            grossProfit += amount;
        } else if (amount < 0) {
            losses++;
            grossLoss += amount;
        }
    }
    var totalEl = document.querySelector('[data-summary="sold-profit-total"]');
    var winsEl = document.querySelector('[data-summary="sold-win-total"]');
    var winRateEl = document.querySelector('[data-summary="sold-win-rate"]');
    var avgProfitEl = document.querySelector('[data-summary="sold-avg-profit"]');
    var avgLossEl = document.querySelector('[data-summary="sold-avg-loss"]');
    var grossProfitEl = document.querySelector('[data-summary="sold-gross-profit"]');
    var grossLossEl = document.querySelector('[data-summary="sold-gross-loss"]');
    var tradeRatioEl = document.querySelector('[data-summary="sold-trade-ratio"]');
    var profitFactorEl = document.querySelector('[data-summary="sold-profit-factor"]');
    var avgRatioEl = document.querySelector('[data-summary="sold-avg-ratio"]');
    var expectancyEl = document.querySelector('[data-summary="sold-expectancy"]');
    if (totalEl) {
        totalEl.innerHTML = planMoney(total);
        totalEl.className = total >= 0 ? 'profit-plus' : 'profit-minus';
    }
    if (winsEl) winsEl.innerHTML = wins + ' / ' + count;
    if (winRateEl) winRateEl.innerHTML = count > 0 ? (wins / count * 100).toFixed(1) + '%' : '-';
    if (avgProfitEl) avgProfitEl.innerHTML = wins > 0 ? planMoney(grossProfit / wins) : '-';
    if (avgLossEl) avgLossEl.innerHTML = losses > 0 ? planMoney(grossLoss / losses) : '-';
    if (grossProfitEl) grossProfitEl.innerHTML = planMoney(grossProfit);
    if (grossLossEl) grossLossEl.innerHTML = losses > 0 ? planMoney(grossLoss) : '-';
    if (tradeRatioEl) tradeRatioEl.innerHTML = wins + ' : ' + losses;
    if (profitFactorEl) profitFactorEl.innerHTML = grossLoss < 0 ? (grossProfit / Math.abs(grossLoss)).toFixed(2) : '-';
    if (avgRatioEl) avgRatioEl.innerHTML = (wins > 0 && losses > 0 && grossLoss < 0) ? ((grossProfit / wins) / Math.abs(grossLoss / losses)).toFixed(2) : '-';
    if (expectancyEl) {
        var expectancy = count > 0 ? ((wins / count) * (wins > 0 ? grossProfit / wins : 0)) - ((losses / count) * (losses > 0 ? Math.abs(grossLoss / losses) : 0)) : null;
        expectancyEl.innerHTML = expectancy === null ? '-' : planMoney(expectancy);
        expectancyEl.className = expectancy >= 0 ? 'profit-plus' : 'profit-minus';
    }
}
var soldDoneUrl = 'plan_list.php?market=<?php echo urlencode($market); ?>&status=<?php echo urlencode('매도완료'); ?>&sort=<?php echo urlencode($sort); ?>&strategy=<?php echo urlencode($strategy); ?>';
function planAutoSave(el) {
    if (!el || el.dataset.busy === '1') return;
    if (el.dataset.lastValue === el.value) return;
    var row = el.closest('tr');
    var status = row ? row.querySelector('.save-status') : null;
    var body = new URLSearchParams();
    body.append('action', 'update_inline');
    body.append('id', el.dataset.id || '0');
    body.append('field', el.dataset.field || '');
    body.append('value', el.value || '');
    el.dataset.busy = '1';
    el.classList.remove('auto-saved', 'auto-error');
    el.classList.add('auto-saving');
    if (status) status.innerHTML = '저장중';
    fetch('plan_list.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
        body: body.toString()
    }).then(function(res) { return res.json(); }).then(function(data) {
        el.dataset.busy = '0';
        el.classList.remove('auto-saving');
        if (data && data.ok) {
            if (typeof data.value !== 'undefined') el.value = data.value;
            el.dataset.lastValue = el.value;
            el.classList.add('auto-saved');
            if (status) status.innerHTML = '저장됨';
            if (row) recalcPlanRow(row);
            if (el.dataset.field === 'plan_status' && el.value === '매도완료') {
                location.href = soldDoneUrl;
                return;
            }
            setTimeout(function(){ el.classList.remove('auto-saved'); if (status && status.innerHTML === '저장됨') status.innerHTML = ''; }, 900);
        } else {
            el.classList.add('auto-error');
            if (status) status.innerHTML = '오류';
            alert((data && data.message) ? data.message : '저장 실패');
        }
    }).catch(function() {
        el.dataset.busy = '0';
        el.classList.remove('auto-saving');
        el.classList.add('auto-error');
        if (status) status.innerHTML = '오류';
        alert('자동 저장에 실패했습니다.');
    });
}
document.addEventListener('DOMContentLoaded', function() {
    var els = document.querySelectorAll('.auto-save');
    for (var i = 0; i < els.length; i++) {
        els[i].dataset.lastValue = els[i].value;
        els[i].addEventListener('blur', function(){ planAutoSave(this); });
        els[i].addEventListener('change', function(){ planAutoSave(this); });
    }
});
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
    </details></aside>
<main class="main-pane">

<h2>매수매도 계획서 <span class="version"><?php echo h($PLAN_LIST_VERSION); ?></span></h2>
<div class="box">
    <a class="action-btn" href="plan_edit.php?market=<?php echo urlencode($market); ?>">+ 직접 작성(<?php echo h($latest_strategy); ?>)</a>
    <a class="action-btn" href="watchlist.php?market=<?php echo urlencode($market); ?>">관심종목</a>
    <a class="action-btn" href="index.php?market=<?php echo urlencode($market); ?>">펀더멘털 목록</a>
    <form class="setting-form" method="post" action="plan_list.php" accept-charset="UTF-8">
        <input type="hidden" name="action" value="add_strategy">
        <input type="hidden" name="market" value="<?php echo h($market); ?>">
        <input type="hidden" name="search" value="<?php echo h($search); ?>">
        <input type="hidden" name="status" value="<?php echo h($status); ?>">
        <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
        <input type="text" name="strategy_name" value="<?php echo h($next_strategy); ?>" placeholder="예: v2 / 돌파매매">
        <button type="submit" class="action-btn">방식 추가</button>
    </form>
</div>

<div class="box">
    <form method="get" action="plan_list.php" accept-charset="UTF-8">
        <input type="hidden" name="market" value="<?php echo h($market); ?>">
        <input type="hidden" name="status" value="<?php echo h($status); ?>">
        <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
        <input type="hidden" name="strategy" value="<?php echo h($strategy); ?>">
        <input type="text" name="search" value="<?php echo h($search); ?>" placeholder="티커/종목명 검색">
        <button type="submit">검색</button>
    </form>
    <div class="sort-box">
        <b>상태:</b>
        <?php foreach ($status_list as $st): ?>
            <a class="<?php echo btn_class2($status, $st); ?>" href="<?php echo list_link2($market, $search, $st, $sort, $strategy); ?>"><?php echo h($st); ?></a>
        <?php endforeach; ?>
    </div>
    <div class="sort-box">
        <b>방식:</b>
        <a class="<?php echo btn_class2($strategy, '전체'); ?>" href="<?php echo list_link2($market, $search, $status, $sort, '전체'); ?>">전체</a>
        <?php foreach ($strategy_options as $strategy2): ?>
            <a class="<?php echo btn_class2($strategy, $strategy2); ?>" href="<?php echo list_link2($market, $search, $status, $sort, $strategy2); ?>"><?php echo h($strategy2); ?></a>
            <?php if ($strategy2 != 'v1' && $strategy2 != '기타'): ?>
                <form class="inline-delete-form" method="post" action="plan_list.php" onsubmit="return confirm('이 방식을 삭제하고, 이 방식의 계획서는 기타로 옮길까요?');">
                    <input type="hidden" name="action" value="delete_strategy">
                    <input type="hidden" name="market" value="<?php echo h($market); ?>">
                    <input type="hidden" name="search" value="<?php echo h($search); ?>">
                    <input type="hidden" name="status" value="<?php echo h($status); ?>">
                    <input type="hidden" name="sort" value="<?php echo h($sort); ?>">
                    <input type="hidden" name="strategy_name" value="<?php echo h($strategy2); ?>">
                    <button type="submit" class="tiny-delete-btn">삭제</button>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <div class="sort-box">
        <b>정렬:</b>
        <a class="<?php echo btn_class2($sort, 'date_desc'); ?>" href="<?php echo list_link2($market, $search, $status, 'date_desc', $strategy); ?>">최신</a>
        <a class="<?php echo btn_class2($sort, 'ticker_asc'); ?>" href="<?php echo list_link2($market, $search, $status, 'ticker_asc', $strategy); ?>">코드</a>
        <?php if ($is_sold_view): ?>
            <a class="<?php echo btn_class2($sort, 'profit_amount_desc'); ?>" href="<?php echo list_link2($market, $search, $status, 'profit_amount_desc', $strategy); ?>">수익금액</a>
            <a class="<?php echo btn_class2($sort, 'profit_rate_desc'); ?>" href="<?php echo list_link2($market, $search, $status, 'profit_rate_desc', $strategy); ?>">수익률</a>
        <?php else: ?>
            <a class="<?php echo btn_class2($sort, 'status'); ?>" href="<?php echo list_link2($market, $search, $status, 'status', $strategy); ?>">상태</a>
            <a class="<?php echo btn_class2($sort, 'buy'); ?>" href="<?php echo list_link2($market, $search, $status, 'buy', $strategy); ?>">매수가</a>
        <?php endif; ?>
    </div>
</div>

<div class="box">
    <h3><?php echo $market == 'US' ? '미국' : '한국'; ?> <?php echo $is_sold_view ? '매도완료' : '계획서'; ?> 목록 <span class="version"><?php echo h($PLAN_LIST_VERSION); ?></span></h3>
    <?php if ($is_sold_view): ?>
        <div class="sold-summary">
            <div class="sold-card"><b>수익금액(잔액)</b><span data-summary="sold-profit-total" class="<?php echo $sold_profit_total >= 0 ? 'profit-plus' : 'profit-minus'; ?>"><?php echo h(money2($sold_profit_total)); ?></span></div>
            <div class="sold-card"><b>승패합계</b><span data-summary="sold-win-total"><?php echo intval($sold_win_total); ?> / <?php echo intval($sold_profit_count); ?></span></div>
            <div class="sold-card"><b>승률(수익거래 %)</b><span data-summary="sold-win-rate"><?php echo $sold_win_rate === null ? '-' : h(number_format($sold_win_rate, 1)) . '%'; ?></span></div>
            <div class="sold-card"><b>평균수익</b><span data-summary="sold-avg-profit" class="profit-plus"><?php echo h(money2($sold_avg_profit)); ?></span></div>
            <div class="sold-card"><b>평균손실</b><span data-summary="sold-avg-loss" class="profit-minus"><?php echo h(money2($sold_avg_loss)); ?></span></div>
            <div class="sold-card"><b>기대값</b><span data-summary="sold-expectancy" class="<?php echo $sold_expectancy === null || $sold_expectancy >= 0 ? 'profit-plus' : 'profit-minus'; ?>"><?php echo h(money2($sold_expectancy)); ?></span></div>
            <div class="sold-card"><b>평균손익비</b><span data-summary="sold-avg-ratio"><?php echo $sold_avg_profit_loss_ratio === null ? '-' : h(number_format($sold_avg_profit_loss_ratio, 2)); ?></span></div>
            <div class="sold-card"><b>수익합계</b><span data-summary="sold-gross-profit" class="profit-plus"><?php echo h(money2($sold_gross_profit)); ?></span></div>
            <div class="sold-card"><b>손실합계</b><span data-summary="sold-gross-loss" class="profit-minus"><?php echo h(money2($sold_gross_loss)); ?></span></div>
            <div class="sold-card"><b>거래비율</b><span data-summary="sold-trade-ratio"><?php echo intval($sold_win_total); ?> : <?php echo intval($sold_loss_total); ?></span></div>
            <div class="sold-card"><b>프로핏 팩터</b><span data-summary="sold-profit-factor"><?php echo $sold_profit_factor === null ? '-' : h(number_format($sold_profit_factor, 2)); ?></span></div>
        </div>
    <?php endif; ?>
    <?php if ($list_error != ''): ?>
        <div class="notice">계획서 목록 오류: <?php echo h($list_error); ?></div>
    <?php elseif (count($rows) == 0): ?>
        <div class="notice">저장된 계획서가 없습니다.</div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <tr>
            <th class="col-date"><?php echo $is_sold_view ? '매수날짜' : '날짜'; ?></th>
            <?php if ($is_sold_view): ?><th class="col-date">매도날짜</th><?php endif; ?>
            <th class="col-ticker">티커</th>
            <?php if ($market == 'KR'): ?><th class="col-name">종목명</th><?php endif; ?>
            <th class="col-strategy">방식</th>
            <th class="col-status">상태</th>
            <th class="col-price"><?php echo $is_sold_view ? '매도' : '현재'; ?></th>
            <th class="col-price">매수</th>
            <th class="col-qty">수량</th>
            <?php if (!$is_sold_view): ?>
                <th class="col-price">피벗</th>
                <th class="col-price">추가</th>
                <th class="col-price">손절</th>
                <th class="col-price">보존</th>
                <th class="col-price">구간</th>
            <?php endif; ?>
            <th class="col-rate">수익률</th>
            <?php if ($is_sold_view): ?>
                <th class="col-profit">수익금액</th>
                <th class="col-win">승패</th>
            <?php endif; ?>
            <th class="col-memo">비고</th>
            <th class="col-manage">관리</th>
        </tr>
        <?php foreach ($rows as $r): ?>
        <?php
            $profit_rate = calc_rate2($r['current_price'], $r['buy_price']);
            $profit_amount = calc_profit_amount2($r['current_price'], $r['buy_price'], $r['buy_quantity']);
            $win_flag = win_flag2($profit_amount);
            $stop_price = calc_stop2($r['buy_price']);
            $protect_price = calc_protect_price2($r['current_price'], $r['buy_price']);
            $zone_price = calc_zone_price2($r['current_price'], $r['buy_price']);
            $row_class = status_class2($r['plan_status']);
            $return_here = list_link2($market, $search, $status, $sort, $strategy);
            $protect_title = '10% 도달 전: 매수가×1.10 / 10% 이상: 손절가를 매수가로 변경';
            $zone_title = '20% 도달 전: 매수가×1.20 / 20% 이상: 현재가×0.95 트레일링 기준';
        ?>
        <tr class="<?php echo $row_class; ?>">
            <td class="center"><input class="auto-input center date-input auto-save" type="date" data-id="<?php echo intval($r['id']); ?>" data-field="plan_date" value="<?php echo h($r['plan_date']); ?>"></td>
            <?php if ($is_sold_view): ?><td class="center"><input class="auto-input center date-input auto-save" type="date" data-id="<?php echo intval($r['id']); ?>" data-field="sell_date" value="<?php echo h(isset($r['sell_date']) ? $r['sell_date'] : ''); ?>"></td><?php endif; ?>
            <td class="center" title="<?php echo h($r['ticker']); ?>"><a class="ticker-link" href="plan_edit.php?id=<?php echo intval($r['id']); ?>"><?php echo h(show_empty2($r['ticker'])); ?></a><a class="chart-mini" target="_blank" rel="noopener" href="<?php echo h(chart_url($r['market'], $r['ticker'])); ?>">차트</a></td>
            <?php if ($market == 'KR'): ?><td><input class="auto-input left auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="company_name" value="<?php echo h($r['company_name']); ?>" title="종목명"></td><?php endif; ?>
            <td class="center">
                <select class="auto-select auto-save" data-id="<?php echo intval($r['id']); ?>" data-field="trade_strategy">
                    <?php foreach ($strategy_options as $strategy3): ?>
                        <option value="<?php echo h($strategy3); ?>" <?php echo selected($r['trade_strategy'], $strategy3); ?>><?php echo h($strategy3); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td class="center">
                <select class="auto-select auto-save" data-id="<?php echo intval($r['id']); ?>" data-field="plan_status">
                    <?php foreach (plan_status_options() as $st2): ?>
                        <option value="<?php echo h($st2); ?>" <?php echo selected($r['plan_status'], $st2); ?>><?php echo h($st2); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td class="right"><input class="auto-input auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="current_price" value="<?php echo h($r['current_price']); ?>" title="<?php echo $is_sold_view ? '매도가' : '현재가'; ?>"></td>
            <td class="right"><input class="auto-input auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="buy_price" value="<?php echo h($r['buy_price']); ?>" title="매수가"></td>
            <td class="right"><input class="auto-input auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="buy_quantity" value="<?php echo h($r['buy_quantity']); ?>" title="수량"></td>
            <?php if (!$is_sold_view): ?>
                <td class="right"><input class="auto-input auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="pivot_price" value="<?php echo h($r['pivot_price']); ?>" title="피벗"></td>
                <td class="right"><input class="auto-input auto-save" type="text" data-id="<?php echo intval($r['id']); ?>" data-field="add_buy_price" value="<?php echo h($r['add_buy_price']); ?>" title="추가매수가"></td>
                <td class="right" title="매수가 × 0.92"><span data-calc="stop"><?php echo h(money2($stop_price)); ?></span></td>
                <td class="right" title="<?php echo h($protect_title); ?>"><span data-calc="protect"><?php echo h(money2($protect_price)); ?></span></td>
                <td class="right" title="<?php echo h($zone_title); ?>"><span data-calc="zone"><?php echo h(money2($zone_price)); ?></span></td>
            <?php endif; ?>
            <td class="right" title="<?php echo h(pct2($profit_rate)); ?>"><span data-calc="rate" class="<?php echo class_rate2($profit_rate); ?>"><?php echo h(pct2($profit_rate)); ?></span></td>
            <?php if ($is_sold_view): ?>
                <td class="right"><span data-calc="profit-amount" class="<?php echo $profit_amount === null ? '' : ($profit_amount >= 0 ? 'profit-plus' : 'profit-minus'); ?>"><?php echo h(money2($profit_amount)); ?></span></td>
                <td class="center"><span data-calc="win-flag"><?php echo intval($win_flag); ?></span></td>
            <?php endif; ?>
            <td><textarea class="auto-memo auto-save" data-id="<?php echo intval($r['id']); ?>" data-field="memo" title="비고"><?php echo h($r['memo']); ?></textarea></td>
            <td class="center">
                <span class="save-status"></span>
                <?php if (intval($r['fundamental_id']) > 0): ?>
                    <a class="action-btn" href="view.php?id=<?php echo intval($r['fundamental_id']); ?>&market=<?php echo urlencode($r['market']); ?>">펀더</a>
                <?php endif; ?>
                <form method="post" action="plan_delete.php" onsubmit="return confirm('이 계획서를 삭제할까요?');" style="display:inline;">
                    <input type="hidden" name="id" value="<?php echo intval($r['id']); ?>">
                    <input type="hidden" name="market" value="<?php echo h($market); ?>">
                    <input type="hidden" name="return_url" value="<?php echo h($return_here); ?>">
                    <button type="submit" class="delete-btn">삭제</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php endif; ?>
    <div class="version-bottom">버전: <?php echo h($PLAN_LIST_VERSION); ?></div>
</div>

</main>
</div>

</body>
</html>
