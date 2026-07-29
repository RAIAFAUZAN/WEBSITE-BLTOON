<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user']) && !empty($_COOKIE['remember_token'])) {
    $hashed = hash('sha256', $_COOKIE['remember_token']);
    $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE remember_token=? LIMIT 1');
    $stmt->bind_param('s', $hashed);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    if ($u && (int)($u['is_active'] ?? 0) === 1) {
        $_SESSION['user'] = [
            'id' => (int)$u['id'],
            'user_name' => $u['user_name'],
            'email' => $u['email'],
            'role' => $u['role']
        ];
    }
}

if (empty($_SESSION['user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header('Location: ../home.html');
    exit;
}

$currentAdminId = (int)($_SESSION['user']['id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($action === 'approve') {
    $id = (int)($_POST['id'] ?? 0);
    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('UPDATE users SET is_active=1, updated_at=? WHERE id=?');
    $stmt->bind_param('si', $now, $id);
    $stmt->execute();
    header('Location: index.php?msg=Pengguna+disetujui');
    exit;
}

if ($action === 'deactivate') {
    $id = (int)($_POST['id'] ?? 0);
    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('UPDATE users SET is_active=0, updated_at=? WHERE id=?');
    $stmt->bind_param('si', $now, $id);
    $stmt->execute();
    header('Location: index.php?msg=Pengguna+dinonaktifkan');
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id === $currentAdminId) {
        header('Location: index.php?msg=Admin+tidak+bisa+menghapus+akun+sendiri');
        exit;
    }
    $stmt = $mysqli->prepare('DELETE FROM users WHERE id=?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    header('Location: index.php?msg=Pengguna+dihapus');
    exit;
}

if ($action === 'role') {
    $id = (int)($_POST['id'] ?? 0);
    $allowed = ['user', 'author', 'admin'];
    $role = $_POST['role'] ?? 'user';
    if (!in_array($role, $allowed, true)) {
        $role = 'user';
    }

    if ($id === $currentAdminId && $role !== 'admin') {
        header('Location: index.php?msg=Admin+tidak+bisa+menurunkan+role+akun+sendiri');
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('UPDATE users SET role=?, updated_at=? WHERE id=?');
    $stmt->bind_param('ssi', $role, $now, $id);
    $stmt->execute();
    header('Location: index.php?msg=Peran+diubah');
    exit;
}

if ($action === 'create') {
    $user_name = trim($_POST['user_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($user_name) < 3 || strlen($password) < 6) {
        header('Location: index.php?msg=Data+tidak+valid');
        exit;
    }

    $allowed = ['user', 'author', 'admin'];
    if (!in_array($role, $allowed, true)) {
        $role = 'user';
    }

    $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE email=? OR user_name=? LIMIT 1');
    $stmt->bind_param('ss', $email, $user_name);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        header('Location: index.php?msg=Email%2Fusername+sudah+ada');
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $now = date('Y-m-d H:i:s');
    $created_by = $currentAdminId;
    $updated_by = $created_by;
    $stmt2 = $mysqli->prepare('INSERT INTO users (created_at, updated_at, deleted_at, created_by, updated_by, user_name, email, password, remember_token, role, is_active) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, NULL, ?, ?)');
    $stmt2->bind_param('ssiissssi', $now, $now, $created_by, $updated_by, $user_name, $email, $hash, $role, $is_active);
    $stmt2->execute();
    header('Location: index.php?msg=Pengguna+dibuat');
    exit;
}

header('Location: index.php');
exit;


