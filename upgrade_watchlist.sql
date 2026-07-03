-- 기존 펀더멘털 프로그램에 관심종목 기능만 추가할 때 실행하세요.
-- 이미 stock_fundamental_note 테이블이 있는 경우, 이 파일만 실행하면 됩니다.

CREATE TABLE IF NOT EXISTS stock_watchlist (
    id INT NOT NULL AUTO_INCREMENT,
    market VARCHAR(10) NOT NULL DEFAULT 'US',
    ticker VARCHAR(30) NOT NULL,
    company_name VARCHAR(200) DEFAULT '',
    theme VARCHAR(100) DEFAULT '',
    watch_date DATE NOT NULL,
    status VARCHAR(30) DEFAULT '관찰',
    priority VARCHAR(20) DEFAULT '보통',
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
