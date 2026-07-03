<?php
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

function ensure_trade_plan_column($conn, $column, $definition) {
    $col = $conn->real_escape_string($column);
    $chk = $conn->query("SHOW COLUMNS FROM stock_trade_plan LIKE '".$col."'");
    if ($chk && $chk->num_rows > 0) return true;
    return $conn->query("ALTER TABLE stock_trade_plan ADD COLUMN ".$column." ".$definition);
}

function ensure_trade_plan_table($conn) {
    $sql = "
        CREATE TABLE IF NOT EXISTS stock_trade_plan (
            id INT NOT NULL AUTO_INCREMENT,
            market VARCHAR(10) NOT NULL DEFAULT 'US',
            ticker VARCHAR(30) NOT NULL,
            company_name VARCHAR(200) DEFAULT '',
            plan_date DATE NOT NULL,
            sell_date DATE NULL,
            plan_status VARCHAR(30) DEFAULT '매수전',
            trade_strategy VARCHAR(30) NOT NULL DEFAULT 'v1',
            source_note_id INT DEFAULT 0,
            watch_id INT DEFAULT 0,
            tt_score VARCHAR(30) DEFAULT '',
            rs_rating VARCHAR(30) DEFAULT '',
            theme VARCHAR(100) DEFAULT '',
            fundamental_summary MEDIUMTEXT,
            material_summary MEDIUMTEXT,
            chart_status VARCHAR(30) DEFAULT '',
            pivot_price VARCHAR(50) DEFAULT '',
            recent_contraction VARCHAR(100) DEFAULT '',
            volume_dryup VARCHAR(100) DEFAULT '',
            time_compression VARCHAR(100) DEFAULT '',
            current_price VARCHAR(50) DEFAULT '',
            buy_price VARCHAR(50) DEFAULT '',
            chase_limit_price VARCHAR(50) DEFAULT '',
            add_buy_price VARCHAR(50) DEFAULT '',
            buy_condition MEDIUMTEXT,
            add_buy_condition MEDIUMTEXT,
            stop_price VARCHAR(50) DEFAULT '',
            stop_loss_pct VARCHAR(50) DEFAULT '',
            risk_amount VARCHAR(50) DEFAULT '',
            buy_quantity VARCHAR(50) DEFAULT '',
            sell_fail MEDIUMTEXT,
            sell_plus10 MEDIUMTEXT,
            sell_plus20 MEDIUMTEXT,
            sell_ma_break MEDIUMTEXT,
            sell_heavy_weakness MEDIUMTEXT,
            no_buy_far TINYINT(1) NOT NULL DEFAULT 0,
            no_buy_no_volume TINYINT(1) NOT NULL DEFAULT 0,
            no_buy_market_weak TINYINT(1) NOT NULL DEFAULT 0,
            no_buy_before_earnings TINYINT(1) NOT NULL DEFAULT 0,
            no_buy_time_compression TINYINT(1) NOT NULL DEFAULT 0,
            no_buy_etc MEDIUMTEXT,
            memo MEDIUMTEXT,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_trade_market_ticker (market, ticker),
            KEY idx_trade_plan_date (plan_date),
            KEY idx_trade_status (plan_status),
            KEY idx_trade_source_note (source_note_id),
            KEY idx_trade_watch (watch_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8
    ";
    $ok = $conn->query($sql);
    if (!$ok) return false;

    // 기존에 복잡한 계획서 테이블을 이미 만든 경우, 단순 계획서에 필요한 컬럼만 자동 추가합니다.
    ensure_trade_plan_column($conn, 'current_price', "VARCHAR(50) DEFAULT '' AFTER time_compression");
    ensure_trade_plan_column($conn, 'add_buy_price', "VARCHAR(50) DEFAULT '' AFTER chase_limit_price");
    ensure_trade_plan_column($conn, 'add_buy_condition', "MEDIUMTEXT AFTER buy_condition");
    ensure_trade_plan_column($conn, 'sell_date', "DATE NULL AFTER plan_date");
    ensure_trade_plan_column($conn, 'trade_strategy', "VARCHAR(30) NOT NULL DEFAULT 'v1' AFTER plan_status");
    ensure_trade_strategy_table($conn);
    return true;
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

function safe_return_url($url, $default_url) {
    $url = trim($url);
    if ($url == '') return $default_url;
    if (preg_match('/^(index|view|watchlist|watch_edit|plan_list|plan_edit)\.php(\?.*)?$/', $url)) {
        return $url;
    }
    return $default_url;
}

function get_post($name, $default) {
    return isset($_POST[$name]) ? trim($_POST[$name]) : $default;
}

function get_get($name, $default) {
    return isset($_GET[$name]) ? trim($_GET[$name]) : $default;
}

function selected($a, $b) {
    return $a == $b ? 'selected' : '';
}

function plan_status_options() {
    return array('매수전', '매수', '수익보존', '수익구간', '매도완료');
}

function normalize_plan_status($status) {
    $status = trim($status);
    if ($status == '관찰' || $status == '매수대기') return '매수전';
    if ($status == '매수중') return '매수';
    if (!in_array($status, plan_status_options())) return '매수전';
    return $status;
}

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
        while ($r = $res->fetch_assoc()) {
            $max = max($max, trade_strategy_number($r['trade_strategy']));
        }
    }
    $res2 = $conn->query("SELECT strategy FROM stock_trade_strategy WHERE market = '".$market_sql."' AND strategy REGEXP '^v[0-9]+$'");
    if ($res2) {
        while ($r = $res2->fetch_assoc()) {
            $max = max($max, trade_strategy_number($r['strategy']));
        }
    }
    return 'v' . max(1, $max);
}

function next_trade_strategy($conn, $market) {
    return 'v' . (trade_strategy_number(latest_trade_strategy($conn, $market)) + 1);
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

function sqlv($conn, $v) {
    return "'" . $conn->real_escape_string($v) . "'";
}

function plan_list_url($market) {
    return 'plan_list.php?market=' . urlencode($market);
}

function clean_num($v) {
    $v = trim($v);
    $v = str_replace(',', '', $v);
    $v = preg_replace('/[^0-9\.\-]/', '', $v);
    if ($v === '' || $v === '-' || $v === '.') return null;
    return floatval($v);
}

function fmt_price($n) {
    if ($n === null) return '';
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

function calc_stop_price_8pct($buy_price) {
    $buy = clean_num($buy_price);
    if ($buy === null || $buy <= 0) return '';
    return fmt_price($buy * 0.92);
}

function calc_profit_rate($current_price, $buy_price) {
    $cur = clean_num($current_price);
    $buy = clean_num($buy_price);
    if ($cur === null || $buy === null || $buy <= 0) return null;
    return (($cur - $buy) / $buy) * 100;
}

function fmt_pct($n) {
    if ($n === null) return '';
    return number_format($n, 2) . '%';
}

function profit_protection_text($profit_rate) {
    if ($profit_rate === null) return '현재가격/매수가 입력 필요';
    if ($profit_rate >= 10) return '수익률 10% 이상: 손절가를 매수가로 변경';
    return '아직 해당 없음';
}

function profit_zone_text($profit_rate, $current_price) {
    if ($profit_rate === null) return '현재가격/매수가 입력 필요';
    if ($profit_rate >= 20) {
        $cur = clean_num($current_price);
        $trail = $cur !== null ? ' / 트레일링 기준가: ' . fmt_price($cur * 0.95) : '';
        return '수익률 20% 이상: 5% 트레일링스톱 적용' . $trail;
    }
    return '아직 해당 없음';
}
?>
