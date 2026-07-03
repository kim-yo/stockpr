<?php
header("Content-Type: text/html; charset=utf-8");
include "./db.php";

function h($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function ensure_board_table($conn) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS stock_board (
            id INT NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_board_name (name)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8
    ");
    @$conn->query("INSERT IGNORE INTO stock_board (id, name, created_at) VALUES (1, '게시판', NOW())");
    $sql = "
        CREATE TABLE IF NOT EXISTS stock_board_post (
            id INT NOT NULL AUTO_INCREMENT,
            board_id INT NOT NULL DEFAULT 1,
            title VARCHAR(200) NOT NULL DEFAULT '',
            content MEDIUMTEXT,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_board_updated (updated_at),
            KEY idx_board_created (created_at)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8
    ";
    $ok = $conn->query($sql);
    $chk = $conn->query("SHOW COLUMNS FROM stock_board_post LIKE 'board_id'");
    if (!$chk || $chk->num_rows == 0) {
        @$conn->query("ALTER TABLE stock_board_post ADD board_id INT NOT NULL DEFAULT 1 AFTER id");
    }
    return $ok;
}

ensure_board_table($conn);

$save_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? trim($_POST['action']) : 'save';
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $board_id = isset($_POST['board_id']) ? intval($_POST['board_id']) : 1;

    if ($action == 'add_board') {
        $board_name = isset($_POST['board_name']) ? trim($_POST['board_name']) : '';
        if ($board_name != '') {
            $conn->query("INSERT IGNORE INTO stock_board (name, created_at) VALUES ('".$conn->real_escape_string($board_name)."', NOW())");
        }
        header("Location: board.php");
        exit;
    }

    if ($action == 'delete_board' && $board_id > 1) {
        $conn->query("DELETE FROM stock_board_post WHERE board_id = ".$board_id);
        $conn->query("DELETE FROM stock_board WHERE id = ".$board_id." LIMIT 1");
        header("Location: board.php");
        exit;
    }

    if ($action == 'delete' && $id > 0) {
        $conn->query("DELETE FROM stock_board_post WHERE id = ".$id." LIMIT 1");
        header("Location: board.php?board_id=".$board_id);
        exit;
    }

    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    if ($title == '') {
        $save_error = '제목은 필수입니다.';
    } elseif ($id > 0) {
        $sql = "
            UPDATE stock_board_post SET
                board_id = ".$board_id.",
                title = '".$conn->real_escape_string($title)."',
                content = '".$conn->real_escape_string($content)."',
                updated_at = NOW()
            WHERE id = ".$id."
            LIMIT 1
        ";
        if ($conn->query($sql)) {
            header("Location: board.php?board_id=".$board_id."&id=".$id);
            exit;
        }
        $save_error = $conn->error;
    } else {
        $sql = "
            INSERT INTO stock_board_post
                (board_id, title, content, created_at, updated_at)
            VALUES
                (".$board_id.",
                 '".$conn->real_escape_string($title)."',
                 '".$conn->real_escape_string($content)."',
                 NOW(), NOW())
        ";
        if ($conn->query($sql)) {
            header("Location: board.php?board_id=".$board_id."&id=".$conn->insert_id);
            exit;
        }
        $save_error = $conn->error;
    }
}

$board_id = isset($_GET['board_id']) ? intval($_GET['board_id']) : 1;
if ($board_id <= 0) $board_id = 1;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$edit_mode = isset($_GET['edit']) ? intval($_GET['edit']) : 0;
$boards = array();
$res_boards = $conn->query("SELECT id, name FROM stock_board ORDER BY id ASC");
if ($res_boards) {
    while ($r = $res_boards->fetch_assoc()) $boards[] = $r;
}
if (count($boards) == 0) $boards[] = array('id' => 1, 'name' => '게시판');
$board_exists = false;
$current_board_name = '게시판';
foreach ($boards as $b) {
    if (intval($b['id']) == $board_id) {
        $board_exists = true;
        $current_board_name = $b['name'];
    }
}
if (!$board_exists) {
    $board_id = intval($boards[0]['id']);
    $current_board_name = $boards[0]['name'];
}
$post = null;
if ($id > 0) {
    $res_one = $conn->query("SELECT * FROM stock_board_post WHERE id = ".$id." AND board_id = ".$board_id." LIMIT 1");
    if ($res_one && $res_one->num_rows > 0) {
        $post = $res_one->fetch_assoc();
    }
}

$posts = array();
$res = $conn->query("SELECT id, title, updated_at FROM stock_board_post WHERE board_id = ".$board_id." ORDER BY updated_at DESC, id DESC LIMIT 300");
if ($res) {
    while ($r = $res->fetch_assoc()) $posts[] = $r;
}
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<title>게시판</title>
<style>
body { font-family: Arial, "맑은 고딕", sans-serif; font-size:13px; margin:6px; color:#222; background:#fafafa; }
a { color:#0645ad; text-decoration:none; }
a:hover { text-decoration:underline; }
h2 { margin:0 0 8px 0; font-size:18px; }
h3 { margin:0 0 8px 0; font-size:15px; color:#1f4e79; }
.box { border:1px solid #ccc; padding:10px; margin-bottom:10px; border-radius:5px; background:#fff; }
input, textarea { width:100%; box-sizing:border-box; padding:7px; margin:4px 0 9px 0; border:1px solid #aaa; border-radius:4px; font-size:13px; }
textarea { min-height:180px; line-height:1.5; white-space:pre-wrap; }
button { padding:6px 10px; cursor:pointer; border:1px solid #777; background:#eee; border-radius:4px; font-size:12px; }
.save-btn { border-color:#5b8a3c; background:#e7f3df; color:#2f6b1f; font-weight:bold; }
.delete-btn { border-color:#b94a48; background:#f2dede; color:#a94442; }
.board-tabs { display:flex; flex-wrap:wrap; gap:4px; margin-bottom:8px; }
.board-tabs a { display:inline-block; padding:5px 8px; border:1px solid #c7d0d9; background:#f8fafc; border-radius:4px; color:#334e68; }
.board-tabs a.active { background:#1f4e79; color:#fff; border-color:#1f4e79; font-weight:bold; }
.board-setting { display:flex; flex-wrap:wrap; gap:4px; align-items:center; margin-bottom:10px; }
.board-setting input { width:180px; margin:0; }
.notice { padding:8px; background:#fff8e1; border:1px solid #e0c36a; margin-bottom:8px; border-radius:4px; }
.board-layout { display:grid; grid-template-columns:260px 1fr; gap:10px; align-items:start; }
.post-list a { display:block; padding:7px 8px; border-bottom:1px solid #eee; color:#223; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.post-list a.active { background:#e8f0fa; color:#1f4e79; font-weight:bold; }
.post-meta { font-size:11px; color:#777; margin:4px 0 8px 0; }
.post-content { white-space:pre-wrap; line-height:1.6; padding:10px; border:1px solid #ddd; background:#fbfbfb; border-radius:4px; min-height:120px; }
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
    .app-shell, .board-layout { display:block; }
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
        <a href="index.php?market=KR">한국증시</a>
        <a href="index.php?market=US">미국증시</a>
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
        <?php foreach ($boards as $b): ?>
            <a href="board.php?board_id=<?php echo intval($b['id']); ?>" class="<?php echo intval($b['id']) == $board_id ? 'active' : ''; ?>"><?php echo h($b['name']); ?></a>
        <?php endforeach; ?>
    </details>
</aside>
<main class="main-pane">

<h2><?php echo h($current_board_name); ?></h2>

<?php if ($save_error != ''): ?>
    <div class="notice"><?php echo h($save_error); ?></div>
<?php endif; ?>

<div class="board-layout">
    <div class="box">
        <h3>게시판</h3>
        <div class="board-tabs">
            <?php foreach ($boards as $b): ?>
                <a href="board.php?board_id=<?php echo intval($b['id']); ?>" class="<?php echo intval($b['id']) == $board_id ? 'active' : ''; ?>"><?php echo h($b['name']); ?></a>
            <?php endforeach; ?>
        </div>
        <form class="board-setting" method="post" action="board.php" accept-charset="UTF-8">
            <input type="hidden" name="action" value="add_board">
            <input type="text" name="board_name" placeholder="새 게시판 이름">
            <button type="submit" class="save-btn">게시판 추가</button>
        </form>
        <?php if ($board_id > 1): ?>
            <form method="post" action="board.php" onsubmit="return confirm('이 게시판과 안의 글을 모두 삭제할까요?');" style="margin-bottom:10px;">
                <input type="hidden" name="action" value="delete_board">
                <input type="hidden" name="board_id" value="<?php echo intval($board_id); ?>">
                <button type="submit" class="delete-btn">현재 게시판 삭제</button>
            </form>
        <?php endif; ?>
        <h3>목록</h3>
        <div class="post-list">
            <a href="board.php?board_id=<?php echo intval($board_id); ?>" class="<?php echo $post === null ? 'active' : ''; ?>">+ 새 글 쓰기</a>
            <?php foreach ($posts as $r): ?>
                <a href="board.php?board_id=<?php echo intval($board_id); ?>&id=<?php echo intval($r['id']); ?>" class="<?php echo ($post && intval($post['id']) == intval($r['id'])) ? 'active' : ''; ?>" title="<?php echo h($r['title']); ?>"><?php echo h($r['title']); ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div>
        <?php if ($post && !$edit_mode): ?>
            <div class="box">
                <h3><?php echo h($post['title']); ?></h3>
                <div class="post-meta">수정: <?php echo h($post['updated_at']); ?></div>
                <div class="post-content"><?php echo h($post['content']); ?></div>
                <div style="margin-top:8px;">
                    <a class="save-btn" style="display:inline-block; padding:6px 10px; border:1px solid #5b8a3c; background:#e7f3df; color:#2f6b1f; border-radius:4px;" href="board.php?board_id=<?php echo intval($board_id); ?>&id=<?php echo intval($post['id']); ?>&edit=1">수정</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$post || $edit_mode): ?>
        <div class="box">
            <h3><?php echo $post ? '수정' : '새 글'; ?></h3>
            <form method="post" action="board.php" accept-charset="UTF-8">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="board_id" value="<?php echo intval($board_id); ?>">
                <input type="hidden" name="id" value="<?php echo $post ? intval($post['id']) : 0; ?>">
                <label>제목</label>
                <input type="text" name="title" value="<?php echo $post ? h($post['title']) : ''; ?>" required>
                <label>내용</label>
                <textarea name="content"><?php echo $post ? h($post['content']) : ''; ?></textarea>
                <button type="submit" class="save-btn">저장</button>
                <?php if ($post): ?>
                    <a href="board.php?board_id=<?php echo intval($board_id); ?>&id=<?php echo intval($post['id']); ?>" style="margin-left:8px;">취소</a>
                <?php endif; ?>
            </form>
            <?php if ($post): ?>
                <form method="post" action="board.php" onsubmit="return confirm('이 글을 삭제할까요?');" style="margin-top:8px;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="board_id" value="<?php echo intval($board_id); ?>">
                    <input type="hidden" name="id" value="<?php echo intval($post['id']); ?>">
                    <button type="submit" class="delete-btn">삭제</button>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

</main>
</div>

</body>
</html>
