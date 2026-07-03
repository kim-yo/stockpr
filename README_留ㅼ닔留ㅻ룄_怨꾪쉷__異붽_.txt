매수매도 계획서 추가 안내

1) 반드시 업로드/교체할 파일
- index.php
- view.php
- watchlist.php
- watch_edit.php
- plan_lib.php
- plan_list.php
- plan_edit.php
- plan_save.php
- plan_delete.php

2) DB 관련
- 프로그램에서 plan_list.php 또는 plan_edit.php를 열면 stock_trade_plan 테이블을 자동 생성하도록 해두었습니다.
- 자동 생성이 안 되거나 권한 문제로 오류가 나오면 upgrade_trade_plan.sql을 DB에서 한 번 실행하세요.
- 새 설치용 schema.sql에도 stock_trade_plan 테이블을 추가했습니다.

3) 사용 흐름
- 펀더멘털 상세보기(view.php)에서 [매수매도 계획서 작성]
- 관심종목 목록(watchlist.php)에서 [계획작성]
- 매수매도 계획서 메뉴(plan_list.php)에서 직접 작성

4) 기존 자료 영향
- 기존 펀더멘털 자료와 관심종목 자료는 삭제/변경하지 않습니다.
- 매수매도 계획서는 stock_trade_plan 별도 테이블에 저장됩니다.
