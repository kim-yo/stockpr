<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

function guess_sector($text, $company_name) {
    $s = strtolower($text . " " . $company_name);

    if (strpos($s, "bank") !== false || strpos($s, "bancorp") !== false || strpos($s, "nim") !== false || strpos($s, "순이자") !== false || strpos($s, "은행") !== false || strpos($s, "금융") !== false) {
        return "은행/금융";
    }
    if (strpos($s, "therapeutics") !== false || strpos($s, "bio") !== false || strpos($s, "fda") !== false || strpos($s, "임상") !== false || strpos($s, "바이오") !== false || strpos($s, "제약") !== false) {
        return "바이오/제약";
    }
    if (strpos($s, "semiconductor") !== false || strpos($s, "ddr") !== false || strpos($s, "hbm") !== false || strpos($s, "반도체") !== false || strpos($s, "칩") !== false) {
        return "반도체";
    }
    if (strpos($s, "2차전지") !== false || strpos($s, "배터리") !== false || strpos($s, "전지") !== false) {
        return "2차전지";
    }
    if (strpos($s, "화학") !== false || strpos($s, "소재") !== false || strpos($s, "가스") !== false) {
        return "화학/소재";
    }
    if (strpos($s, "software") !== false || strpos($s, "cloud") !== false || strpos($s, "소프트웨어") !== false || strpos($s, "클라우드") !== false) {
        return "소프트웨어";
    }
    if (strpos($s, "streaming") !== false || strpos($s, "media") !== false || strpos($s, "미디어") !== false) {
        return "미디어";
    }
    if (strpos($s, "freight") !== false || strpos($s, "transport") !== false || strpos($s, "trucking") !== false || strpos($s, "운송") !== false || strpos($s, "물류") !== false) {
        return "운송/물류";
    }
    if (strpos($s, "infrastructure") !== false || strpos($s, "backlog") !== false || strpos($s, "수주") !== false || strpos($s, "백로그") !== false || strpos($s, "산업재") !== false || strpos($s, "환경") !== false) {
        return "산업재/인프라";
    }
    if (strpos($s, "consumer") !== false || strpos($s, "retail") !== false || strpos($s, "소비재") !== false || strpos($s, "소매") !== false) {
        return "소비재";
    }

    return "기타";
}

function clean_company_name($name) {
    $name = trim($name);
    $name = preg_replace('/^[\.\-\–\—\:\s]+/u', '', $name);
    $name = preg_replace('/[\.\-\–\—\:\s]+$/u', '', $name);
    $name = preg_replace('/\s+펀더멘털.*$/u', '', $name);
    $name = preg_replace('/\s+분석.*$/u', '', $name);
    return trim($name);
}

function parse_headers_by_line($text, $market) {
    $headers = array();

    $offset = 0;
    $lines = explode("\n", $text);

    foreach ($lines as $line) {
        $raw_line = $line;
        $line_len = strlen($raw_line) + 1;
        $line = trim($raw_line);

        if ($line == "") {
            $offset += $line_len;
            continue;
        }

        $ticker = "";
        $company = "";

        if ($market == "KR") {
            // 지원 형식:
            // 1. 005930 — 삼성전자
            // 005930 삼성전자
            // 1. PKC 001340
            // PKC 001340
            // 1. PKC - 001340
            // PKC(001340)
            if (preg_match('/^(?:(\d+)\.\s*)?([0-9]{6})\s*(?:—|-|–|:|\s+)\s*(.+)$/u', $line, $m)) {
                $ticker = $m[2];
                $company = $m[3];
            } elseif (preg_match('/^(?:(\d+)\.\s*)?(.+?)\s*(?:—|-|–|:|\s+)\s*([0-9]{6})$/u', $line, $m)) {
                $ticker = $m[3];
                $company = $m[2];
            } elseif (preg_match('/^(?:(\d+)\.\s*)?(.+?)\s*\(([0-9]{6})\)\s*$/u', $line, $m)) {
                $ticker = $m[3];
                $company = $m[2];
            }
        } else {
            // 미국증시 제목 줄만 종목으로 인식합니다.
            // 예: PANW - Palo Alto Networks, Inc. - Common Stock
            // 예: 7. CECO — CECO Environmental
            //
            // 중요: EPS 표의 FY2022 -$1.02 같은 줄은 종목이 아닙니다.
            // 그래서 FY2022/FY2026 Q1/2025 Q3/순수 연도 행은 먼저 제외합니다.
            if (preg_match('/^(FY)?20[0-9]{2}(\s|$)/i', $line) || preg_match('/^20[0-9]{2}\s+Q[1-4]/i', $line)) {
                $offset += $line_len;
                continue;
            }

            if (preg_match('/^(?:(\d+)\.\s*)?([A-Z][A-Z0-9\.]{0,9})\s*(?:—|–|:|\s-\s)\s*(.+)$/u', $line, $m)) {
                $ticker = strtoupper($m[2]);
                $company = $m[3];

                // FY2022, FY2026 같은 회계연도 표시는 티커로 보지 않습니다.
                if (preg_match('/^FY[0-9]{2,4}$/i', $ticker) || preg_match('/^20[0-9]{2}$/', $ticker)) {
                    $ticker = "";
                    $company = "";
                }
            }
        }

        $company = clean_company_name($company);

        if ($ticker != "" && $company != "") {
            $headers[] = array(
                "offset" => $offset,
                "line_len" => $line_len,
                "ticker" => strtoupper($ticker),
                "company_name" => $company
            );
        }

        $offset += $line_len;
    }

    return $headers;
}

function parse_blocks($text, $market) {
    $text = str_replace("\r\n", "\n", $text);
    $text = str_replace("\r", "\n", $text);

    $headers = parse_headers_by_line($text, $market);
    $blocks = array();
    $cnt = count($headers);

    if ($cnt == 0) {
        return $blocks;
    }

    for ($i = 0; $i < $cnt; $i++) {
        // 내용에는 종목 제목 줄을 제외하고 저장합니다.
        // 제목 줄까지 저장하면 상세보기의 기타/원문에 종목명이 한 번 더 표시될 수 있습니다.
        $start = $headers[$i]["offset"] + $headers[$i]["line_len"];
        $end = ($i + 1 < $cnt) ? $headers[$i + 1]["offset"] : strlen($text);

        $content = trim(substr($text, $start, $end - $start));

        if ($headers[$i]["ticker"] != "" && $content != "") {
            $blocks[] = array(
                "ticker" => $headers[$i]["ticker"],
                "company_name" => $headers[$i]["company_name"],
                "content" => $content
            );
        }
    }

    return $blocks;
}

$market = isset($_POST['market']) ? trim($_POST['market']) : "US";
if ($market != "KR" && $market != "US") {
    $market = "US";
}

$sort = isset($_POST['sort']) ? trim($_POST['sort']) : "date_desc";
$check_date = isset($_POST['check_date']) ? trim($_POST['check_date']) : date("Y-m-d");
$bulk_content = isset($_POST['bulk_content']) ? trim($_POST['bulk_content']) : "";

if ($bulk_content == "") {
    die("붙여넣은 내용이 없습니다.");
}

$blocks = parse_blocks($bulk_content, $market);

if (count($blocks) == 0) {
    if ($market == "KR") {
        die("자동 분리할 종목을 찾지 못했습니다. 아래 형식 중 하나로 넣어주세요.<br><br>
        1. 005930 — 삼성전자<br>
        005930 삼성전자<br>
        1. PKC 001340<br>
        PKC 001340<br>
        PKC(001340)");
    } else {
        die("자동 분리할 종목을 찾지 못했습니다. 제목 줄을 예: 7. CECO — CECO Environmental 형태로 넣어주세요.");
    }
}

$saved = 0;
$messages = array();

foreach ($blocks as $b) {
    $ticker = $b['ticker'];
    $company_name = $b['company_name'];
    $content = $b['content'];
    $sector = guess_sector($content, $company_name);

    $sql = "
        INSERT INTO stock_fundamental_note
            (market, ticker, company_name, check_date, sector, content, created_at, updated_at)
        VALUES
            ('".$conn->real_escape_string($market)."',
             '".$conn->real_escape_string($ticker)."',
             '".$conn->real_escape_string($company_name)."',
             '".$conn->real_escape_string($check_date)."',
             '".$conn->real_escape_string($sector)."',
             '".$conn->real_escape_string($content)."',
             NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            company_name = VALUES(company_name),
            sector = VALUES(sector),
            content = VALUES(content),
            updated_at = NOW()
    ";

    if ($conn->query($sql)) {
        $saved++;
        $messages[] = array("ticker"=>$ticker, "company_name"=>$company_name, "sector"=>$sector, "status"=>"저장 완료");
    } else {
        $messages[] = array("ticker"=>$ticker, "company_name"=>$company_name, "sector"=>$sector, "status"=>"저장 실패: ".$conn->error);
    }
}

echo "<!doctype html><html lang='ko'><head><meta charset='utf-8'><title>저장 결과</title>";
echo "<style>body{font-family:Arial,'맑은 고딕',sans-serif;font-size:14px;margin:20px;} table{border-collapse:collapse;width:100%;} th,td{border:1px solid #ccc;padding:8px;} th{background:#f3f3f3;} a{color:#0645ad;text-decoration:none;}</style>";
echo "</head><body>";
echo "<h2>여러 종목 저장 결과</h2>";
echo "<p>총 " . count($blocks) . "개 중 " . $saved . "개 처리 완료</p>";
echo "<table>";
echo "<tr><th>티커/종목코드</th><th>회사명</th><th>자동 업종</th><th>결과</th></tr>";
foreach ($messages as $m) {
    echo "<tr>";
    echo "<td><b>" . htmlspecialchars($m['ticker']) . "</b></td>";
    echo "<td>" . htmlspecialchars($m['company_name']) . "</td>";
    echo "<td>" . htmlspecialchars($m['sector']) . "</td>";
    echo "<td>" . htmlspecialchars($m['status']) . "</td>";
    echo "</tr>";
}
echo "</table>";
echo "<p><a href='index.php?market=" . urlencode($market) . "&sort=" . urlencode($sort) . "'>돌아가기</a></p>";
if (count($messages) > 0) {
    echo "<p><a href='index.php?market=" . urlencode($market) . "&search=" . urlencode($messages[0]['ticker']) . "&sort=" . urlencode($sort) . "'>첫 번째 종목 검색으로 보기</a></p>";
}
echo "</body></html>";
?>
