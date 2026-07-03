# Stock DB Program GitHub Setup

이 저장소는 주식 DB 프로그램 파일만 보관합니다.

## 공유 방식

- 프로그램 파일은 이 컴퓨터와 GitHub에 함께 저장합니다.
- 실제 데이터베이스는 Cafe24/MySQL 서버를 계속 사용합니다.
- `db_config.php`에는 Cafe24 DB 접속 정보가 들어가므로 GitHub에 올리지 않습니다.
- GitHub에는 `db_config.example.php`만 올립니다.

## 다른 컴퓨터에서 처음 사용할 때

1. GitHub 저장소를 내려받습니다.
2. `db_config.example.php`를 `db_config.php`로 복사합니다.
3. `db_config.php`에 Cafe24/MySQL 접속 정보를 입력합니다.
4. PHP 서버에서 실행합니다.

## 작업할 때

- 작업 시작 전에는 GitHub의 최신 파일을 가져옵니다.
- 작업이 끝나면 변경 내용을 GitHub에 올립니다.
- 회사 컴퓨터와 집 컴퓨터에서 동시에 같은 파일을 고치면 충돌이 날 수 있으니, 한쪽 작업을 끝내고 올린 뒤 다른 쪽에서 이어가는 방식이 좋습니다.
