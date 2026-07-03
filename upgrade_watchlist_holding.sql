-- 기존 관심종목 테이블에 '지금 매수중' 체크 컬럼을 추가할 때 1번만 실행하세요.
-- 이미 새 schema.sql로 설치했거나 프로그램에서 자동 추가된 경우에는 실행하지 않아도 됩니다.

ALTER TABLE stock_watchlist
    ADD is_holding TINYINT(1) NOT NULL DEFAULT 0 AFTER priority;

ALTER TABLE stock_watchlist
    ADD KEY idx_watch_holding (is_holding);
