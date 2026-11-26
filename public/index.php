<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Security.php';
require dirname(__DIR__) . '/src/Markdown.php';
require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Auth.php';

$config = require dirname(__DIR__) . '/config/config.php';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $config['session_secure'],
    'samesite' => 'Lax',
]);
session_start();

try {
    $db = (new Database($config['database']))->pdo();
} catch (Throwable $exception) {
    http_response_code(503);
    exit('Database is not configured. See README.MD.');
}

$auth = new Auth($db);
$user = $auth->user();
$action = $_GET['action'] ?? 'home';
$errors = [];
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf'] ?? null);
    if ($action === 'register') {
        $errors = $auth->register(trim($_POST['username'] ?? ''), trim($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
        if (!$errors) {
            $message = 'Account created. You can now log in.';
            $action = 'login';
        }
    } elseif ($action === 'login') {
        if ($auth->login((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''))) {
            redirect('./');
        }
        $errors[] = 'Email or password was incorrect.';
    } elseif ($action === 'logout') {
        $auth->logout();
        redirect('./');
    } elseif ($action === 'new-topic' && $user) {
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        $category = (int) ($_POST['category_id'] ?? 0);
        if ($title === '' || strlen($title) > 180 || $body === '' || $category < 1) {
            $errors[] = 'Choose a category and provide a title and body.';
        } else {
            $stmt = $db->prepare('INSERT INTO topics (category_id, user_id, title, body) VALUES (?, ?, ?, ?)');
            $stmt->execute([$category, $user['id'], $title, $body]);
            redirect('?action=topic&id=' . $db->lastInsertId());
        }
    } elseif ($action === 'reply' && $user) {
        $body = trim((string) ($_POST['body'] ?? ''));
        $topicId = (int) ($_POST['topic_id'] ?? 0);
        if ($body === '' || $topicId < 1) {
            $errors[] = 'Reply text cannot be empty.';
        } else {
            $stmt = $db->prepare('INSERT INTO replies (topic_id, user_id, body) VALUES (?, ?, ?)');
            $stmt->execute([$topicId, $user['id'], $body]);
            redirect('?action=topic&id=' . $topicId);
        }
    } elseif ($action === 'report' && $user) {
        $topicId = (int) ($_POST['topic_id'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($topicId > 0 && $reason !== '') {
            $stmt = $db->prepare('INSERT INTO reports (reporter_id, topic_id, reason) VALUES (?, ?, ?)');
            $stmt->execute([$user['id'], $topicId, $reason]);
            $message = 'Report submitted to the moderators.';
            $action = 'topic';
            $_GET['id'] = (string) $topicId;
        }
    } elseif ($action === 'moderate' && $user && in_array($user['role'], ['moderator', 'admin'], true)) {
        $type = $_POST['type'] ?? '';
        $id = (int) ($_POST['id'] ?? 0);
        if ($type === 'report' && $id > 0) {
            $stmt = $db->prepare("UPDATE reports SET status='resolved', resolved_by=?, resolved_at=NOW() WHERE id=?");
            $stmt->execute([$user['id'], $id]);
            $message = 'Report resolved.';
        } elseif (in_array($type, ['topic', 'reply'], true) && $id > 0) {
            $table = $type === 'topic' ? 'topics' : 'replies';
            $stmt = $db->prepare("UPDATE {$table} SET status = IF(status = 'visible', 'hidden', 'visible') WHERE id = ?");
            $stmt->execute([$id]);
            $log = $db->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id) VALUES (?, ?, ?, ?)');
            $log->execute([$user['id'], 'toggle_visibility', $type, $id]);
            $message = 'Visibility updated.';
        }
    }
}

function page_start(string $title, ?array $user): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="style.css"><title>' . e($title) . ' - Foorumi</title></head><body><header class="site-header"><div class="header-inner"><a class="brand" href="?"><span class="brand-mark">/</span> Foorumi <span class="tagline">Learn. Build. Discuss.</span></a><nav class="primary-nav"><a href="?">Home</a><a href="?action=search">Search</a>';
    if ($user) {
        echo '<a href="?action=new-topic">New topic</a><span>Signed in as ' . e($user['username']) . '</span><form method="post" action="?action=logout" style="display:inline">' . csrf_field() . '<button>Log out</button></form>';
        if (in_array($user['role'], ['moderator', 'admin'], true)) echo '<a href="?action=moderation">Moderation</a>';
    } else {
        echo '<a href="?action=login">Log in</a><a href="?action=register">Register</a>';
    }
    echo '</nav></div></header><main><div class="eyebrow">Developer community</div><h1>' . e($title) . '</h1>';
}

function page_end(): void { echo '</main><footer class="site-footer">Foorumi · A welcoming place to learn programming together.</footer></body></html>'; }
function form(string $action, string $body): void { echo '<form class="panel form-card" method="post" action="?action=' . e($action) . '">' . csrf_field() . $body . '<button type="submit">Submit</button></form>'; }

page_start(match ($action) { 'topic' => 'Topic', 'search' => 'Search', default => 'Foorumi' }, $user);
if ($message) echo '<p class="success">' . e($message) . '</p>';
foreach ($errors as $error) echo '<p class="error">' . e($error) . '</p>';

if ($action === 'register') {
    form('register', '<label>Username<br><input name="username" required></label><br><label>Email<br><input type="email" name="email" required></label><br><label>Password<br><input type="password" name="password" minlength="10" required></label><br>');
} elseif ($action === 'login') {
    form('login', '<label>Email<br><input type="email" name="email" required></label><br><label>Password<br><input type="password" name="password" required></label><br>');
} elseif ($action === 'new-topic') {
    if (!$user) echo '<p>You must be signed in.</p>';
    else {
        $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
        $options = '';
        foreach ($categories as $category) $options .= '<option value="' . e($category['id']) . '">' . e($category['name']) . '</option>';
        form('new-topic', '<label>Category<br><select name="category_id">' . $options . '</select></label><br><label>Title<br><input name="title" maxlength="180" required></label><br><label>Body (supports **bold**, `code`, links, and fenced code blocks)<br><textarea name="body" required></textarea></label><br>');
    }
} elseif ($action === 'topic') {
    $id = (int) ($_GET['id'] ?? 0);
    $topicQuery = 'SELECT t.*, c.name category, u.username FROM topics t JOIN categories c ON c.id=t.category_id JOIN users u ON u.id=t.user_id WHERE t.id=?';
    if (!$user || !in_array($user['role'], ['moderator', 'admin'], true)) {
        $topicQuery .= " AND t.status='visible'";
    }
    $stmt = $db->prepare($topicQuery);
    $stmt->execute([$id]);
    $topic = $stmt->fetch();
    if (!$topic) echo '<p>Topic not found.</p>';
    else {
        echo '<article><h2>' . e($topic['title']) . '</h2><p class="topic-meta">in ' . e($topic['category']) . ' · by ' . e($topic['username']) . '</p><div class="topic-body">' . render_markdown($topic['body']) . '</div></article>';
        $replyQuery = 'SELECT r.*, u.username FROM replies r JOIN users u ON u.id=r.user_id WHERE topic_id=?';
        if (!$user || !in_array($user['role'], ['moderator', 'admin'], true)) {
            $replyQuery .= " AND r.status='visible'";
        }
        $replyQuery .= ' ORDER BY r.created_at';
        $stmt = $db->prepare($replyQuery);
        $stmt->execute([$id]);
        foreach ($stmt as $reply) echo '<article><p class="topic-meta">' . e($reply['username']) . '</p><div class="topic-body">' . render_markdown($reply['body']) . '</div></article>';
        if ($user) {
            form('reply', '<input type="hidden" name="topic_id" value="' . e($id) . '"><label>Reply<br><textarea name="body" required></textarea></label><br>');
            form('report', '<input type="hidden" name="topic_id" value="' . e($id) . '"><label>Report reason<br><input name="reason" maxlength="1000" required></label><br>');
        }
    }
} elseif ($action === 'search') {
    $query = trim((string) ($_GET['q'] ?? ''));
    echo '<form class="search-bar" method="get"><label>Search topics and posts<input name="q" value="' . e($query) . '" placeholder="Try “PHP sessions”"><input type="hidden" name="action" value="search"></label><button>Search</button></form>';
    if ($query !== '') {
        $stmt = $db->prepare("SELECT id, title, body, 'topic' type FROM topics WHERE MATCH(title, body) AGAINST (? IN BOOLEAN MODE) UNION ALL SELECT id, LEFT(body, 180), body, 'reply' FROM replies WHERE MATCH(body) AGAINST (? IN BOOLEAN MODE) LIMIT 50");
        $stmt->execute([$query, $query]);
        foreach ($stmt as $result) echo '<article><a href="?action=' . ($result['type'] === 'topic' ? 'topic&id=' . e($result['id']) : 'search') . '">' . e($result['title']) . '</a><p>' . e($result['body']) . '</p></article>';
    }
} elseif ($action === 'moderation' && $user && in_array($user['role'], ['moderator', 'admin'], true)) {
    echo '<h2>Open reports</h2>';
    foreach ($db->query("SELECT r.*, u.username FROM reports r JOIN users u ON u.id=r.reporter_id WHERE r.status='open' ORDER BY r.created_at") as $report) {
        echo '<article><p class="topic-meta">Topic #' . e($report['topic_id']) . ' · reported by ' . e($report['username']) . '</p><p>' . e($report['reason']) . '</p><div class="inline-actions"><form method="post" action="?action=moderate">' . csrf_field() . '<input type="hidden" name="type" value="topic"><input type="hidden" name="id" value="' . e($report['topic_id']) . '"><button>Toggle topic visibility</button></form><form method="post" action="?action=moderate">' . csrf_field() . '<input type="hidden" name="type" value="report"><input type="hidden" name="id" value="' . e($report['id']) . '"><button class="secondary-button">Resolve report</button></form></div></article>';
    }
} else {
    echo '<div class="category-grid">';
    foreach ($db->query('SELECT c.*, COUNT(t.id) topics FROM categories c LEFT JOIN topics t ON t.category_id=c.id AND t.status="visible" GROUP BY c.id ORDER BY c.name') as $category) {
        echo '<article class="category-card"><h2>' . e($category['name']) . '</h2><p>' . e($category['description']) . '</p><p class="topic-meta">' . e($category['topics']) . ' topics</p></article>';
    }
    echo '</div><h2>Recent topics</h2><ul class="topic-list">';
    foreach ($db->query("SELECT t.id, t.title, u.username FROM topics t JOIN users u ON u.id=t.user_id WHERE t.status='visible' ORDER BY t.created_at DESC LIMIT 20") as $topic) echo '<li><a class="topic-title" href="?action=topic&id=' . e($topic['id']) . '">' . e($topic['title']) . '</a><br><span class="topic-meta">Started by ' . e($topic['username']) . '</span></li>';
    echo '</ul>';
}
page_end();
