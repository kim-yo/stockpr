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
}

ensure_trade_plan_table($conn);
$chk_strategy = $conn->query("SHOW COLUMNS FROM stock_trade_plan LIKE 'trade_strategy'");
if (!$chk_strategy || $chk_strategy->num_rows == 0) {
    @$conn->query("ALTER TABLE stock_trade_plan ADD trade_strategy VARCHAR(30) NOT NULL DEFAULT 'v1' AFTER plan_status");
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$market = get_post('market', 'US');
if ($market != 'KR' && $market != 'US') $market = 'US';

$ticker = strtoupper(get_post('ticker', ''));
$company_name = get_post('company_name', '');
$plan_date = get_post('plan_date', date('Y-m-d'));
$plan_status = normalize_plan_status(get_post('plan_status', '매수전'));
$trade_strategy = normalize_trade_strategy(get_post('trade_strategy', latest_trade_strategy($conn, $market)));
$sell_date_sql = $plan_status == '매도완료' ? ", sell_date = IF(sell_date IS NULL OR sell_date = '0000-00-00', CURDATE(), sell_date)" : "";
$insert_sell_col = $plan_status == '매도완료' ? ", sell_date" : "";
$insert_sell_val = $plan_status == '매도완료' ? ", CURDATE()" : "";
$source_note_id = isset($_POST['source_note_id']) ? intval($_POST['source_note_id']) : 0;
$watch_id = isset($_POST['watch_id']) ? intval($_POST['watch_id']) : 0;

$theme = get_post('theme', '');
$current_price = get_post('current_price', '');
$buy_price = get_post('buy_price', '');
$buy_quantity = get_post('buy_quantity', '');
$pivot_price = get_post('pivot_price', '');
$add_buy_price = get_post('add_buy_price', '');
$add_buy_condition = get_post('add_buy_condition', '');
$memo = get_post('memo', '');

$stop_price = calc_stop_price_8pct($buy_price);
$stop_loss_pct = $stop_price != '' ? '-8.00%' : '';

// 과거 복잡한 계획서 필드와 호환되도록 일부 값은 기존 컬럼에도 같이 저장합니다.
$tt_score = '';
$rs_rating = '';
$fundamental_summary = '';
$material_summary = '';
$chart_status = '';
$recent_contraction = '';
$volume_dryup = '';
$time_compression = '';
$chase_limit_price = $add_buy_price;
$buy_condition = $add_buy_condition;
$risk_amount = '';
$sell_fail = '';
$sell_plus10 = '수익률 10% 이상: 손절가를 매수가로 변경';
$sell_plus20 = '수익률 20% 이상: 5% 트레일링스톱 적용';
$sell_ma_break = '';
$sell_heavy_weakness = '';
$no_buy_far = 0;
$no_buy_no_volume = 0;
$no_buy_market_weak = 0;
$no_buy_before_earnings = 0;
$no_buy_time_compression = 0;
$no_buy_etc = '';

if ($plan_date == '') $plan_date = date('Y-m-d');
if ($ticker == '') die('티커/종목코드는 필수입니다.');

$default_return = 'plan_list.php?market=' . urlencode($market);
$return_url = isset($_POST['return_url']) ? safe_return_url($_POST['return_url'], $default_return) : $default_return;

if ($id > 0) {
    $sql = "
        UPDATE stock_trade_plan SET
            market = ".sqlv($conn, $market).",
            ticker = ".sqlv($conn, $ticker).",
            company_name = ".sqlv($conn, $company_name).",
            plan_date = ".sqlv($conn, $plan_date).",
            plan_status = ".sqlv($conn, $plan_status).",
            trade_strategy = ".sqlv($conn, $trade_strategy).",
            ".ltrim($sell_date_sql, ',').($sell_date_sql != "" ? "," : "")."
            source_note_id = ".$source_note_id.",
            watch_id = ".$watch_id.",
            tt_score = ".sqlv($conn, $tt_score).",
            rs_rating = ".sqlv($conn, $rs_rating).",
            theme = ".sqlv($conn, $theme).",
            fundamental_summary = ".sqlv($conn, $fundamental_summary).",
            material_summary = ".sqlv($conn, $material_summary).",
            chart_status = ".sqlv($conn, $chart_status).",
            pivot_price = ".sqlv($conn, $pivot_price).",
            recent_contraction = ".sqlv($conn, $recent_contraction).",
            volume_dryup = ".sqlv($conn, $volume_dryup).",
            time_compression = ".sqlv($conn, $time_compression).",
            current_price = ".sqlv($conn, $current_price).",
            buy_price = ".sqlv($conn, $buy_price).",
            chase_limit_price = ".sqlv($conn, $chase_limit_price).",
            add_buy_price = ".sqlv($conn, $add_buy_price).",
            buy_condition = ".sqlv($conn, $buy_condition).",
            add_buy_condition = ".sqlv($conn, $add_buy_condition).",
            stop_price = ".sqlv($conn, $stop_price).",
            stop_loss_pct = ".sqlv($conn, $stop_loss_pct).",
            risk_amount = ".sqlv($conn, $risk_amount).",
            buy_quantity = ".sqlv($conn, $buy_quantity).",
            sell_fail = ".sqlv($conn, $sell_fail).",
            sell_plus10 = ".sqlv($conn, $sell_plus10).",
            sell_plus20 = ".sqlv($conn, $sell_plus20).",
            sell_ma_break = ".sqlv($conn, $sell_ma_break).",
            sell_heavy_weakness = ".sqlv($conn, $sell_heavy_weakness).",
            no_buy_far = ".$no_buy_far.",
            no_buy_no_volume = ".$no_buy_no_volume.",
            no_buy_market_weak = ".$no_buy_market_weak.",
            no_buy_before_earnings = ".$no_buy_before_earnings.",
            no_buy_time_compression = ".$no_buy_time_compression.",
            no_buy_etc = ".sqlv($conn, $no_buy_etc).",
            memo = ".sqlv($conn, $memo).",
            updated_at = NOW()
        WHERE id = ".$id."
        LIMIT 1
    ";
} else {
    $sql = "
        INSERT INTO stock_trade_plan
            (market, ticker, company_name, plan_date".$insert_sell_col.", plan_status, trade_strategy, source_note_id, watch_id,
             tt_score, rs_rating, theme, fundamental_summary, material_summary,
             chart_status, pivot_price, recent_contraction, volume_dryup, time_compression,
             current_price, buy_price, chase_limit_price, add_buy_price, buy_condition, add_buy_condition,
             stop_price, stop_loss_pct, risk_amount, buy_quantity,
             sell_fail, sell_plus10, sell_plus20, sell_ma_break, sell_heavy_weakness,
             no_buy_far, no_buy_no_volume, no_buy_market_weak, no_buy_before_earnings, no_buy_time_compression, no_buy_etc,
             memo, created_at, updated_at)
        VALUES
            (".sqlv($conn, $market).", ".sqlv($conn, $ticker).", ".sqlv($conn, $company_name).", ".sqlv($conn, $plan_date).$insert_sell_val.", ".sqlv($conn, $plan_status).", ".sqlv($conn, $trade_strategy).", ".$source_note_id.", ".$watch_id.",
             ".sqlv($conn, $tt_score).", ".sqlv($conn, $rs_rating).", ".sqlv($conn, $theme).", ".sqlv($conn, $fundamental_summary).", ".sqlv($conn, $material_summary).",
             ".sqlv($conn, $chart_status).", ".sqlv($conn, $pivot_price).", ".sqlv($conn, $recent_contraction).", ".sqlv($conn, $volume_dryup).", ".sqlv($conn, $time_compression).",
             ".sqlv($conn, $current_price).", ".sqlv($conn, $buy_price).", ".sqlv($conn, $chase_limit_price).", ".sqlv($conn, $add_buy_price).", ".sqlv($conn, $buy_condition).", ".sqlv($conn, $add_buy_condition).",
             ".sqlv($conn, $stop_price).", ".sqlv($conn, $stop_loss_pct).", ".sqlv($conn, $risk_amount).", ".sqlv($conn, $buy_quantity).",
             ".sqlv($conn, $sell_fail).", ".sqlv($conn, $sell_plus10).", ".sqlv($conn, $sell_plus20).", ".sqlv($conn, $sell_ma_break).", ".sqlv($conn, $sell_heavy_weakness).",
             ".$no_buy_far.", ".$no_buy_no_volume.", ".$no_buy_market_weak.", ".$no_buy_before_earnings.", ".$no_buy_time_compression.", ".sqlv($conn, $no_buy_etc).",
             ".sqlv($conn, $memo).", NOW(), NOW())
    ";
}

if ($conn->query($sql)) {
    $js_return_url = str_replace(array('\\', "'", "\r", "\n"), array('\\\\', "\\'", '', ''), $return_url);
    echo "<script>alert('매수매도 계획서가 저장되었습니다.'); location.href='".$js_return_url."';</script>";
} else {
    echo "매수매도 계획서 저장 실패: " . h($conn->error) . "<br>upgrade_trade_plan_simple.sql을 한 번 실행하거나, plan_lib.php 파일이 함께 올라갔는지 확인해주세요.";
}
?>
