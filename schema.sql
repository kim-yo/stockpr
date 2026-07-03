-- 주식 펀더멘털 DB
-- PHP 5.5 / MySQL 5.x / Cafe24 호환
-- 기존 테이블이 있으면 다시 실행하지 않아도 됩니다.

-- DROP TABLE IF EXISTS stock_fundamental_note;

CREATE TABLE IF NOT EXISTS stock_fundamental_note (
    id INT NOT NULL AUTO_INCREMENT,
    market VARCHAR(10) NOT NULL DEFAULT 'US',
    ticker VARCHAR(30) NOT NULL,
    company_name VARCHAR(200) DEFAULT '',
    check_date DATE NOT NULL,
    sector VARCHAR(100) DEFAULT '',
    content MEDIUMTEXT NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_market_ticker_date (market, ticker, check_date),
    KEY idx_market_ticker (market, ticker),
    KEY idx_check_date (check_date)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- 관심종목 / 지켜볼 종목
-- 한 시장 안에서 같은 종목은 1개만 등록됩니다.
CREATE TABLE IF NOT EXISTS stock_watchlist (
    id INT NOT NULL AUTO_INCREMENT,
    market VARCHAR(10) NOT NULL DEFAULT 'US',
    ticker VARCHAR(30) NOT NULL,
    company_name VARCHAR(200) DEFAULT '',
    theme VARCHAR(100) DEFAULT '',
    watch_date DATE NOT NULL,
    status VARCHAR(30) DEFAULT '관찰',
    priority VARCHAR(20) DEFAULT '보통',
    is_holding TINYINT(1) NOT NULL DEFAULT 0,
    memo MEDIUMTEXT,
    source_note_id INT DEFAULT 0,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_watch_market_ticker (market, ticker),
    KEY idx_watch_market (market),
    KEY idx_watch_ticker (ticker),
    KEY idx_watch_date (watch_date),
    KEY idx_watch_status (status),
    KEY idx_watch_source_note (source_note_id)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;


-- 매수매도 계획서 테이블 추가
-- 기존 펀더멘털/관심종목 자료는 건드리지 않습니다.

CREATE TABLE IF NOT EXISTS stock_trade_plan (
    id INT NOT NULL AUTO_INCREMENT,
    market VARCHAR(10) NOT NULL DEFAULT 'US',
    ticker VARCHAR(30) NOT NULL,
    company_name VARCHAR(200) DEFAULT '',
    plan_date DATE NOT NULL,
    plan_status VARCHAR(30) DEFAULT '관찰',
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
    buy_price VARCHAR(50) DEFAULT '',
    chase_limit_price VARCHAR(50) DEFAULT '',
    buy_condition MEDIUMTEXT,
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

