<?php
$configFile = __DIR__ . "/db_config.php";

if (!file_exists($configFile)) {
    die("DB 설정 파일이 없습니다. db_config.example.php를 db_config.php로 복사한 뒤 접속 정보를 입력하세요.");
}

$config = require $configFile;

$host = isset($config["host"]) ? $config["host"] : "localhost";
$user = isset($config["user"]) ? $config["user"] : "";
$pass = isset($config["pass"]) ? $config["pass"] : "";
$dbname = isset($config["dbname"]) ? $config["dbname"] : "";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("DB 연결 실패: " . $conn->connect_error);
}

$conn->set_charset("utf8");
?>
