<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

function has_avatar_column(mysqli $mysqli): bool
{
    $res = $mysqli->query("SHOW COLUMNS FROM users LIKE 'avatar_url'");
    return $res && $res->num_rows > 0;
}

function build_user_payload(array $row, bool $hasAvatar): array
{
    return [
        'id' => (int)$row['id'],
        'user_name' => (string)$row['user_name'],
        'email' => (string)$row['email'],
        'role' => (string)$row['role'],
        'avatar_url' => $hasAvatar ? (string)($row['avatar_url'] ?? '') : ''
    ];
}

$hasAvatar = has_avatar_column($mysqli);
$user = null;

if (!empty($_SESSION['user']['id'])) {
    $uid = (int)$_SESSION['user']['id'];
    if ($hasAvatar) {
        $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active,avatar_url FROM users WHERE id=? LIMIT 1');
    } else {
        $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE id=? LIMIT 1');
    }
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row && (int)($row['is_active'] ?? 0) === 1) {
        $user = build_user_payload($row, $hasAvatar);
        $_SESSION['user'] = $user;
    } else {
        unset($_SESSION['user']);
    }
}

if (!$user && !empty($_COOKIE['remember_token'])) {
    $hashed = hash('sha256', $_COOKIE['remember_token']);

    if ($hasAvatar) {
        $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active,avatar_url FROM users WHERE remember_token=? LIMIT 1');
    } else {
        $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE remember_token=? LIMIT 1');
    }

    $stmt->bind_param('s', $hashed);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row && (int)($row['is_active'] ?? 0) === 1) {
        $user = build_user_payload($row, $hasAvatar);
        $_SESSION['user'] = $user;
    }
}

if ($user) {
    echo json_encode(['loggedIn' => true, 'user' => $user], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['loggedIn' => false], JSON_UNESCAPED_UNICODE);
}
