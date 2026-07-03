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

function normalize_title($title) {
    $t = trim($title);
    $t = preg_replace('/^[0-9]+[\.\)]\s*/u', '', $t);
    $t = preg_replace('/^#+\s*/u', '', $t);
    $t = trim($t, " []【】\t\r\n");
    return $t;
}

function section_key_from_title($title) {
    $t = normalize_title($title);
    $plain = preg_replace('/\s+/u', '', $t);

    if (preg_match('/5년|5개년|연도별|년도별/u', $plain) && preg_match('/EPS|eps|이익/u', $plain)) return 'EPS5년';
    if (preg_match('/영업외|비경상|일회성|본업내실/u', $plain)) return '비경상이익';
    if (preg_match('/애널리스트|추정치|컨센서스|예상치/u', $plain)) return '애널리스트추정';
    if (preg_match('/실적|3분기|3개분기|매출증감|QoQ|YoY|EPS|eps/u', $plain)) return '실적요약';
    if (preg_match('/상승재료|잠재|기관|촉매|수주|기술|규제/u', $plain)) return '잠재상승재료';
    if (preg_match('/주도주|2등주|후순위|테마내|업종내|업종테마|내위치|주도성|대표주|경쟁기업/u', $plain)) return '주도주판단';
    if (preg_match('/6개|6가지|분류|턴어라운드|경기민감|선호기업|경쟁기업|부진/u', $plain)) return '6개분류';
    if (preg_match('/사업부|비즈니스모델|회사전반|전반|사업|개요|회사내용|전반판단/u', $plain)) return '회사전반';
    if (preg_match('/자료|구분|업종|종목구분/u', $plain)) return '자료/구분';
    if (preg_match('/최근|뉴스|이슈|내용/u', $plain)) return '최근내용';
    if (preg_match('/리스크|주의|부정|위험/u', $plain)) return '리스크/주의';

    return $t != '' ? $t : '기타';
}

function is_heading_line($line) {
    $l = trim($line);
    if ($l == '') return false;
    if (preg_match('/^\[[^\]]+\]\s*$/u', $l)) return true;
    if (preg_match('/^#{1,4}\s+.+$/u', $l)) return true;
    if (preg_match('/^[0-9]+[\.\)]\s*(실적|최근\s*(3|5)|5년|자료|구분|영업외|비경상|애널리스트|추정치|상승|잠재|기관|촉매|주도|업종|테마|위치|6개|6가지|분류|최근|회사|전반|비즈니스|판단|리스크)/u', $l)) return true;
    return false;
}

function heading_title($line) {
    $l = trim($line);
    if (preg_match('/^\[([^\]]+)\]\s*$/u', $l, $m)) return $m[1];
    if (preg_match('/^#{1,4}\s+(.+)$/u', $l, $m)) return $m[1];
    if (preg_match('/^[0-9]+[\.\)]\s*(.+)$/u', $l, $m)) return $m[1];
    return $l;
}

function split_sections($content) {
    $content = str_replace("\r\n", "\n", $content);
    $content = str_replace("\r", "\n", $content);
    $lines = explode("\n", $content);

    // 여러 종목 저장 시 제목 줄(FSTR - 회사명)이 content에 들어와도
    // 상세보기에서 기타/원문으로 따로 보이지 않게 제거합니다.
    if (count($lines) > 0) {
        $first_line = trim($lines[0]);
        if (preg_match('/^(?:(\d+)\.\s*)?([A-Z0-9]{1,10})\s*(?:—|-|–|:)\s*(.+)$/u', $first_line, $m) && preg_match('/[A-Z]/', strtoupper($m[2]))) {
            array_shift($lines);
        } elseif (preg_match('/^(?:(\d+)\.\s*)?([0-9]{6})\s*(?:—|-|–|:|\s+)\s*(.+)$/u', $first_line)) {
            array_shift($lines);
        }
    }

    $sections = array();
    $current = '원문';

    foreach ($lines as $line) {
        if (is_heading_line($line)) {
            $current = section_key_from_title(heading_title($line));
            if (!isset($sections[$current])) $sections[$current] = array();
            continue;
        }

        if ($current == '원문' && trim($line) != '') {
            $tmp = preg_replace('/\s+/u', '', $line);
            if (preg_match('/분기.*매출.*순이익|매출.*순이익.*EPS|q[1-4].*[0-9]{4}/iu', $tmp)) {
                $current = '실적요약';
                if (!isset($sections[$current])) $sections[$current] = array();
            }
        }

        if (!isset($sections[$current])) $sections[$current] = array();
        $sections[$current][] = $line;
    }

    return $sections;
}

function split_table_line($line) {
    $line = trim($line);
    if ($line == '') return array();
    if (strpos($line, "\t") !== false) return preg_split('/\t+/', $line);
    if (strpos($line, '|') !== false) {
        $line = trim($line, '|');
        return preg_split('/\s*\|\s*/', $line);
    }
    return array($line);
}

function render_table_if_possible($text, $extra_header = '', $extra_value = '') {
    $lines = explode("\n", trim($text));
    $rows = array();
    $max_cols = 0;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line == '') continue;
        if (preg_match('/^[-\s\|]+$/', $line)) continue;
        $cols = split_table_line($line);
        if (count($cols) > 1) {
            for ($i = 0; $i < count($cols); $i++) $cols[$i] = trim($cols[$i]);
            $rows[] = $cols;
            if (count($cols) > $max_cols) $max_cols = count($cols);
        }
    }

    if (count($rows) < 2 || $max_cols < 2) return '';

    $has_extra = false;
    if ($extra_header != '' && $extra_value != '' && isset($rows[0])) {
        foreach ($rows[0] as $hcol) {
            if (preg_match('/6개|분류/u', $hcol)) {
                $has_extra = true;
                break;
            }
        }
        if (!$has_extra) {
            for ($ridx = 0; $ridx < count($rows); $ridx++) {
                if ($ridx == 0) {
                    $rows[$ridx][] = $extra_header;
                } else {
                    $rows[$ridx][] = $extra_value;
                }
            }
            $max_cols++;
        }
    }

    $html = "<table class='fund-table'>";
    $first = true;
    foreach ($rows as $r) {
        while (count($r) < $max_cols) $r[] = '';
        $html .= "<tr>";
        for ($i = 0; $i < count($r); $i++) {
            $tag = $first ? 'th' : 'td';
            $cls = '';
            if (!$first && $extra_header != '' && $extra_value != '' && !$has_extra && $i == $max_cols - 1) $cls = " class='six-type-cell'";
            $html .= "<".$tag.$cls.">" . h($r[$i]) . "</".$tag.">";
        }
        $html .= "</tr>";
        $first = false;
    }
    $html .= "</table>";
    return $html;
}

function render_text_block($text) {
    $text = trim($text);
    if ($text == '') return "<div class='empty'>내용 없음</div>";

    $lines = explode("\n", $text);
    $html = "";
    $in_ul = false;

    foreach ($lines as $line) {
        $l = trim($line);
        if ($l == '') {
            if ($in_ul) { $html .= "</ul>"; $in_ul = false; }
            continue;
        }

        if (preg_match('/^[-•]\s*(.+)$/u', $l, $m)) {
            if (!$in_ul) { $html .= "<ul>"; $in_ul = true; }
            $html .= "<li>" . h($m[1]) . "</li>";
        } else {
            if ($in_ul) { $html .= "</ul>"; $in_ul = false; }
            if (strpos($l, "\t") !== false || strpos($l, '|') !== false) {
                $parts = split_table_line($l);
                if (count($parts) == 2) {
                    $html .= "<div class='kv-row'><b>" . h($parts[0]) . "</b><span>" . h($parts[1]) . "</span></div>";
                } else {
                    $html .= "<p>" . h($l) . "</p>";
                }
            } else {
                $html .= "<p>" . h($l) . "</p>";
            }
        }
    }

    if ($in_ul) $html .= "</ul>";
    return $html;
}


function section_text_value($sections, $key) {
    if (!isset($sections[$key])) return '';
    return trim(implode("\n", $sections[$key]));
}

function strip_label_text($text) {
    $text = trim($text);
    $text = preg_replace('/^[-•]\s*/u', '', $text);
    $text = preg_replace('/^[^:\t\|]{2,25}[:：]\s*/u', '', $text);
    return trim($text);
}

function parse_key_values($text) {
    $rows = array();
    $lines = explode("\n", trim($text));
    foreach ($lines as $line) {
        $l = trim($line);
        if ($l == '') continue;
        $parts = split_table_line($l);
        if (count($parts) >= 2) {
            $key = trim($parts[0]);
            $val = trim(implode(' ', array_slice($parts, 1)));
            if ($key != '' && $val != '') $rows[$key] = $val;
        } elseif (preg_match('/^([^:：]{2,25})[:：]\s*(.+)$/u', $l, $m)) {
            $rows[trim($m[1])] = trim($m[2]);
        }
    }
    return $rows;
}

function find_kv_value($kv, $patterns) {
    foreach ($kv as $k => $v) {
        foreach ($patterns as $pat) {
            if (preg_match($pat, $k)) return $v;
        }
    }
    return '';
}

function clean_summary_value($text) {
    $text = trim($text);
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = preg_replace('/^(선택|분류|판단|위치|종목구분|주도주구분)\s*[:：]\s*/u', '', $text);
    $text = preg_replace('/(입니다|입니다\.|로 보겠습니다|로 판단됩니다|로 봅니다)\s*$/u', '', $text);
    return trim($text, " \t\r\n.。,");
}

function extract_six_type_from_text($text) {
    $text = trim($text);
    if ($text == '') return '';
    if (preg_match('/실적\s*반등|턴어라운드/u', $text)) return '실적 반등 기업(턴어라운드)';
    if (preg_match('/기관\s*선호/u', $text)) return '기관 선호 기업';
    if (preg_match('/최고\s*경쟁|경쟁\s*기업/u', $text)) return '최고 경쟁 기업';
    if (preg_match('/경기\s*민감/u', $text)) return '경기 민감 기업';
    if (preg_match('/과거\s*선도|부진\s*기업/u', $text)) return '과거 선도 기업 및 부진 기업';
    if (preg_match('/주도주/u', $text) && !preg_match('/주도주가\s*아니|주도주는\s*아니|주도주\s*아님/u', $text)) return '주도주';

    $lines = first_meaningful_lines($text, 1);
    return count($lines) > 0 ? clean_summary_value($lines[0]) : '';
}

function extract_leader_type_from_text($text) {
    $text = trim($text);
    if ($text == '') return '';
    if (preg_match('/([0-9]+\s*[~\-]\s*[0-9]+\s*위권\s*)?후순위\s*추격주/u', $text, $m)) return clean_summary_value($m[0]);
    if (preg_match('/후순위/u', $text)) return '후순위 종목';
    if (preg_match('/2\s*등주|이등주/u', $text)) return '2등주';
    if (preg_match('/주도주가\s*아니|주도주는\s*아니|주도주\s*아님/u', $text)) return '주도주 아님';
    if (preg_match('/주도주/u', $text)) return '주도주';
    return '';
}

function extract_stock_type_from_text($text) {
    $text = trim($text);
    if ($text == '') return '';
    if (preg_match('/([가-힣A-Za-z0-9·\/\-\s]+?)\s*(소형\s*턴어라운드주|턴어라운드주|소형\s*산업재|경기\s*민감주|후순위\s*추격주)/u', $text, $m)) {
        return clean_summary_value($m[0]);
    }
    if (preg_match('/철도[^\.\n]{0,40}(부품|서비스|인프라)[^\.\n]{0,30}/u', $text, $m)) {
        return clean_summary_value($m[0]);
    }
    return '';
}

function extract_summary_info($sections) {
    $data_text = section_text_value($sections, '자료/구분');
    $leader_text = section_text_value($sections, '주도주판단');
    $material_text = section_text_value($sections, '잠재상승재료');
    $class_text = section_text_value($sections, '6개분류');

    $data_kv = parse_key_values($data_text);
    $leader_kv = parse_key_values($leader_text);
    $class_kv = parse_key_values($class_text);

    $stock_type = find_kv_value($data_kv, array('/종목/u', '/업종/u'));
    if ($stock_type == '') $stock_type = extract_stock_type_from_text($leader_text);
    if ($stock_type == '') $stock_type = extract_stock_type_from_text($class_text);

    $leader_type = find_kv_value($data_kv, array('/주도/u'));
    if ($leader_type == '') $leader_type = find_kv_value($leader_kv, array('/위치/u', '/주도/u', '/판단/u'));
    if ($leader_type == '') $leader_type = extract_leader_type_from_text($leader_text);

    $six_type = find_kv_value($class_kv, array('/선택/u', '/분류/u', '/6개/u'));
    if ($six_type == '') $six_type = extract_six_type_from_text($class_text);

    $material_short = summarize_material_text($material_text);

    return array(
        'stock_type' => clean_summary_value($stock_type),
        'leader_type' => clean_summary_value($leader_type),
        'six_type' => clean_summary_value($six_type),
        'material_short' => clean_summary_value($material_short)
    );
}

function first_meaningful_lines($text, $limit) {
    $out = array();
    $lines = explode("\n", trim($text));
    foreach ($lines as $line) {
        $l = strip_label_text($line);
        if ($l == '') continue;
        if (is_heading_line($l)) continue;
        $out[] = $l;
        if (count($out) >= $limit) break;
    }
    return $out;
}

function summarize_material_text($text) {
    $rows = array();
    $lines = explode("\n", trim($text));
    foreach ($lines as $line) {
        $l = trim($line);
        if ($l == '') continue;
        $parts = split_table_line($l);
        if (count($parts) >= 2) {
            $key = trim($parts[0]);
            $val = trim(implode(' ', array_slice($parts, 1)));
            if ($key == '' || preg_match('/회사|촉매|내용|항목/u', $key)) continue;
            $rows[] = $key . ($val != '' ? ': ' . $val : '');
        } else {
            $rows[] = strip_label_text($l);
        }
        if (count($rows) >= 2) break;
    }
    return count($rows) > 0 ? implode(' / ', $rows) : '';
}

function render_simple_rows($text) {
    $kv = parse_key_values($text);
    if (count($kv) == 0) return render_text_block($text);
    $html = "<div class='simple-grid'>";
    foreach ($kv as $k => $v) {
        $html .= "<div class='simple-row'><b>" . h($k) . "</b><span>" . h($v) . "</span></div>";
    }
    $html .= "</div>";
    return $html;
}

function render_simple_materials($text) {
    $kv = parse_key_values($text);
    $items = array();
    if (count($kv) > 0) {
        foreach ($kv as $k => $v) {
            $items[] = array($k, $v);
            if (count($items) >= 4) break;
        }
    } else {
        $lines = first_meaningful_lines($text, 4);
        foreach ($lines as $l) $items[] = array('재료', $l);
    }

    if (count($items) == 0) return render_text_block($text);

    $html = "<div class='material-list'>";
    foreach ($items as $it) {
        $html .= "<div class='material-item'><em>" . h($it[0]) . "</em><span>" . h($it[1]) . "</span></div>";
    }
    $html .= "</div>";
    return $html;
}

function render_quick_summary($sections, $info = null) {
    if ($info === null) $info = extract_summary_info($sections);

    $stock_type = isset($info['stock_type']) ? $info['stock_type'] : '';
    $leader_type = isset($info['leader_type']) ? $info['leader_type'] : '';
    $six_type = isset($info['six_type']) ? $info['six_type'] : '';
    $material_short = isset($info['material_short']) ? $info['material_short'] : '';

    if ($stock_type == '' && $leader_type == '' && $six_type == '' && $material_short == '') return '';

    $html = "<div class='quick-summary'><h3>핵심만 보기</h3><div class='quick-grid'>";
    $html .= "<div class='quick-cell'><b>재료</b><span>" . h($material_short != '' ? $material_short : '내용 없음') . "</span></div>";
    $html .= "<div class='quick-cell'><b>종목구분</b><span>" . h($stock_type != '' ? $stock_type : '내용 없음') . "</span></div>";
    $html .= "<div class='quick-cell'><b>주도주 구분</b><span>" . h($leader_type != '' ? $leader_type : '내용 없음') . "</span></div>";
    $html .= "<div class='quick-cell'><b>6개 분류</b><span>" . h($six_type != '' ? $six_type : '내용 없음') . "</span></div>";
    $html .= "</div></div>";
    return $html;
}

function section_display_title($title) {
    $map = array(
        '실적요약' => '최근 3개 분기 실적 증감률',
        'EPS5년' => '최근 5년 EPS 증감률',
        '비경상이익' => '영업외/비경상 이익 여부와 본업 내실',
        '애널리스트추정' => '애널리스트 추정치 대비 실제 이익 경향',
        '잠재상승재료' => '기관이 주목할 만한 회사 고유 촉매',
        '주도주판단' => '업종/테마 내 주도성',
        '6개분류' => '6가지 유형 분류',
        '최근내용' => '회사의 최근 이슈',
        '회사전반' => '회사 전반 / 비즈니스 모델',
        '리스크/주의' => '리스크 / 주의점'
    );
    return isset($map[$title]) ? $map[$title] : $title;
}

function render_section($title, $text, $info = array()) {
    $class = 'section-card';
    if ($title == '실적요약' || $title == 'EPS5년') $class .= ' highlight';
    if ($title == '잠재상승재료') $class .= ' catalyst';
    if ($title == '리스크/주의') $class .= ' risk';

    $html = "<div class='".$class."'>";
    $html .= "<h3>" . h(section_display_title($title)) . "</h3>";

    if ($title == '실적요약') {
        $six_type = isset($info['six_type']) ? $info['six_type'] : '';
        $table = render_table_if_possible($text, '6개 분류', $six_type);
        $html .= $table != '' ? $table : render_text_block($text);
    } elseif ($title == 'EPS5년' || $title == '비경상이익' || $title == '애널리스트추정') {
        $table = render_table_if_possible($text);
        $html .= $table != '' ? $table : render_simple_rows($text);
    } elseif ($title == '자료/구분' || $title == '주도주판단' || $title == '6개분류' || $title == '최근내용' || $title == '회사전반') {
        $table = render_table_if_possible($text);
        $html .= $table != '' ? $table : render_simple_rows($text);
    } elseif ($title == '잠재상승재료') {
        $table = render_table_if_possible($text);
        $html .= $table != '' ? $table : render_simple_materials($text);
    } else {
        $table = render_table_if_possible($text);
        if ($table != '' && $title == '기타/원문') {
            $html .= $table;
        } else {
            $html .= render_text_block($text);
        }
    }

    $html .= "</div>";
    return $html;
}

function render_fundamental_content($content) {
    $sections = split_sections($content);
    $order = array('실적요약','EPS5년','비경상이익','애널리스트추정','잠재상승재료','주도주판단','6개분류','최근내용','회사전반','리스크/주의');
    $info = extract_summary_info($sections);
    $html = render_quick_summary($sections, $info);
    $used = array();

    foreach ($order as $key) {
        if (isset($sections[$key])) {
            $txt = trim(implode("\n", $sections[$key]));
            if ($txt != '') $html .= render_section($key, $txt, $info);
            $used[$key] = true;
        }
    }

    foreach ($sections as $key => $lines) {
        if (isset($used[$key])) continue;
        $txt = trim(implode("\n", $lines));
        if ($txt == '') continue;
        $html .= render_section($key == '원문' ? '기타/원문' : $key, $txt, $info);
    }

    if ($html == '') $html = render_text_block($content);
    return $html;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sql = "
    SELECT id, market, ticker, company_name, check_date, sector, content, created_at, updated_at
    FROM stock_fundamental_note
    WHERE id = ".$id."
    LIMIT 1
";
$res = $conn->query($sql);

if (!$res || $res->num_rows == 0) {
    die("자료가 없습니다.");
}

$row = $res->fetch_assoc();
$market = $row['market'];
$return_url = "view.php?id=" . intval($row['id']) . "&market=" . urlencode($row['market']);
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title><?php echo h($row['ticker']); ?> 펀더멘털</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:14px; margin:20px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
.box { border:1px solid #ccc; padding:15px; border-radius:5px; background:#fff; margin-bottom:15px; }
.meta { background:#f7f7f7; padding:10px; margin-bottom:15px; line-height:1.7; }
.delete-btn { padding:7px 12px; border:1px solid #b94a48; background:#f2dede; color:#a94442; border-radius:3px; font-size:13px; cursor:pointer; }
.delete-btn:hover { background:#e6c3c3; }
.watch-btn { padding:7px 12px; border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; border-radius:3px; font-size:13px; cursor:pointer; }
.watch-btn:hover { background:#d7ebc8; }
.plan-btn { display:inline-block; padding:7px 12px; border:1px solid #6b5b95; background:#eee9f7; color:#4b3f72; border-radius:3px; font-size:13px; cursor:pointer; margin-left:10px; }
.plan-btn:hover { background:#e0d7f2; text-decoration:none; }
.chart-btn { display:inline-block; padding:7px 12px; border:1px solid #2b7a78; background:#e2f4f3; color:#155f5d; border-radius:3px; font-size:13px; cursor:pointer; margin-left:10px; }
.chart-btn:hover { background:#cfebe9; text-decoration:none; }
.top-actions { margin:12px 0; }
.top-actions form { display:inline; margin-left:10px; }
.section-card { border:1px solid #d6d6d6; background:#fff; border-radius:6px; padding:13px; margin-bottom:13px; }
.section-card h3 { margin:0 0 10px 0; padding-bottom:7px; border-bottom:1px solid #e3e3e3; font-size:17px; color:#1f4e79; }
.section-card.highlight { border-color:#9dbfe0; background:#f8fbff; }
.section-card.catalyst { border-color:#a9cf9a; background:#fbfff8; }
.section-card.risk { border-color:#e2b2b2; background:#fffafa; }
.fund-table { width:100%; border-collapse:collapse; background:#fff; margin-top:6px; }
.fund-table th, .fund-table td { border:1px solid #c9c9c9; padding:8px; vertical-align:top; }
.fund-table th { background:#eef3f8; text-align:center; }
.section-card p { margin:6px 0; line-height:1.65; }
.section-card ul { margin:6px 0 6px 20px; padding:0; line-height:1.65; }
.kv-row { display:table; width:100%; border-bottom:1px solid #eee; padding:6px 0; }
.kv-row b { display:table-cell; width:130px; color:#333; }
.kv-row span { display:table-cell; }
.empty { color:#888; font-size:13px; }
.raw-box { white-space:pre-wrap; background:#f7f7f7; border:1px solid #ddd; padding:10px; line-height:1.6; }
details { margin-top:15px; }
summary { cursor:pointer; color:#1f4e79; font-weight:bold; }

.quick-summary { border:2px solid #1f4e79; background:#f8fbff; border-radius:7px; padding:12px; margin-bottom:14px; }
.quick-summary h3 { margin:0 0 10px 0; color:#1f4e79; font-size:17px; }
.quick-grid { display:table; width:100%; table-layout:fixed; border-collapse:separate; border-spacing:8px; }
.quick-cell { display:table-cell; border:1px solid #c9d8e8; background:#fff; border-radius:5px; padding:10px; vertical-align:top; }
.quick-cell b { display:block; color:#555; font-size:12px; margin-bottom:5px; }
.quick-cell span { font-weight:bold; line-height:1.45; }
.simple-grid { display:table; width:100%; border-collapse:collapse; }
.simple-row { display:table-row; }
.simple-row b, .simple-row span { display:table-cell; border-bottom:1px solid #eee; padding:7px 8px; vertical-align:top; }
.simple-row b { width:130px; background:#f7f7f7; color:#333; }
.material-list { display:block; }
.material-item { border:1px solid #d8e6ce; background:#fff; border-radius:5px; padding:8px 10px; margin-bottom:7px; }
.material-item em { display:inline-block; min-width:110px; color:#2f6b1f; font-style:normal; font-weight:bold; }
.material-item span { line-height:1.5; }
.six-type-cell { background:#fff8e6; font-weight:bold; color:#7a4a00; }
@media screen and (max-width:900px) {
    .quick-cell { display:block; margin-bottom:8px; }
    .simple-row b, .simple-row span { display:block; width:auto; }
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
    </details></aside><main class="main-pane">

<h2><?php echo h($row['ticker']); ?> 펀더멘털</h2>

<div class="top-actions">
    <a href="index.php?market=<?php echo urlencode($row['market']); ?>">목록으로</a>
    <a href="watchlist.php?market=<?php echo urlencode($row['market']); ?>" style="margin-left:10px;">관심목록 전체보기</a>
    <a class="plan-btn" href="plan_edit.php?note_id=<?php echo intval($row['id']); ?>&market=<?php echo urlencode($row['market']); ?>&return_url=<?php echo urlencode($return_url); ?>">매수매도 계획서 작성</a>
    <a class="chart-btn" target="_blank" rel="noopener" href="<?php echo h(chart_url($row['market'], $row['ticker'])); ?>">차트</a>
    <a href="plan_list.php?market=<?php echo urlencode($row['market']); ?>" style="margin-left:10px;">계획서 목록</a>

    <form method="post" action="watch_save.php">
        <input type="hidden" name="save_type" value="from_note">
        <input type="hidden" name="return_url" value="<?php echo h($return_url); ?>">
        <input type="hidden" name="source_note_id" value="<?php echo intval($row['id']); ?>">
        <input type="hidden" name="market" value="<?php echo h($row['market']); ?>">
        <input type="hidden" name="ticker" value="<?php echo h($row['ticker']); ?>">
        <input type="hidden" name="company_name" value="<?php echo h($row['company_name']); ?>">
        <input type="hidden" name="theme" value="<?php echo h($row['sector']); ?>">
        <input type="hidden" name="watch_date" value="<?php echo date('Y-m-d'); ?>">
        <input type="hidden" name="status" value="관찰">
        <input type="hidden" name="priority" value="보통">
        <button type="submit" class="watch-btn">관심종목 등록</button>
    </form>

    <form method="post" action="delete.php" onsubmit="return confirm('정말 삭제할까요? 삭제하면 복구할 수 없습니다.');">
        <input type="hidden" name="id" value="<?php echo intval($row['id']); ?>">
        <input type="hidden" name="market" value="<?php echo h($row['market']); ?>">
        <input type="hidden" name="search" value="">
        <input type="hidden" name="sort" value="date_desc">
        <button type="submit" class="delete-btn">삭제</button>
    </form>
</div>

<div class="box">
    <div class="meta">
        <b>시장:</b> <?php echo h($row['market']); ?><br>
        <b>티커/종목코드:</b> <?php echo h($row['ticker']); ?><br>
        <b>회사명:</b> <?php echo h($row['company_name']); ?><br>
        <b>날짜:</b> <?php echo h($row['check_date']); ?><br>
        <b>업종:</b> <?php echo h($row['sector']); ?><br>
        <b>등록일:</b> <?php echo h($row['created_at']); ?><br>
        <b>수정일:</b> <?php echo h($row['updated_at']); ?>
    </div>

    <?php echo render_fundamental_content($row['content']); ?>

    <details>
        <summary>원문 그대로 보기</summary>
        <div class="raw-box"><?php echo h($row['content']); ?></div>
    </details>
</div>

</main>
</div>

</body>
</html>
