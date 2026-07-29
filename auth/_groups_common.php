<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

function bltoon_groups_restore_user_from_cookie(mysqli $mysqli): void
{
    if (!empty($_SESSION['user']) || empty($_COOKIE['remember_token'])) {
        return;
    }

    $hashed = hash('sha256', (string)$_COOKIE['remember_token']);
    $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE remember_token=? LIMIT 1');
    if (!$stmt) {
        return;
    }

    $stmt->bind_param('s', $hashed);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user && (int)($user['is_active'] ?? 0) === 1) {
        $_SESSION['user'] = [
            'id' => (int)($user['id'] ?? 0),
            'user_name' => (string)($user['user_name'] ?? ''),
            'email' => (string)($user['email'] ?? ''),
            'role' => (string)($user['role'] ?? 'user'),
        ];
    }
}

function bltoon_groups_user_columns(mysqli $mysqli): array
{
    $columns = [];
    $res = $mysqli->query('SHOW COLUMNS FROM users');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $field = strtolower(trim((string)($row['Field'] ?? '')));
            if ($field !== '') {
                $columns[$field] = true;
            }
        }
    }

    return $columns;
}

function bltoon_groups_ensure_user_media_columns(mysqli $mysqli): void
{
    $columns = bltoon_groups_user_columns($mysqli);

    if (empty($columns['avatar_url'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN avatar_url VARCHAR(500) NULL AFTER email');
    }
    if (empty($columns['banner_url'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN banner_url VARCHAR(500) NULL AFTER avatar_url');
    }
}

function bltoon_groups_media_columns_ready(mysqli $mysqli): bool
{
    $columns = bltoon_groups_user_columns($mysqli);
    return !empty($columns['avatar_url']) && !empty($columns['banner_url']);
}

function bltoon_groups_media_src(?string $path, string $prefix = '../'): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }

    if (
        preg_match('#^(https?:)?//#i', $path) ||
        strpos($path, 'data:') === 0 ||
        strpos($path, '/') === 0
    ) {
        return $path;
    }

    return rtrim($prefix, '/') . '/' . ltrim($path, '/');
}

function bltoon_groups_user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    if (is_array($parts)) {
        foreach ($parts as $part) {
            $part = trim((string)$part);
            if ($part === '') {
                continue;
            }
            $initials .= strtoupper(substr($part, 0, 1));
            if (strlen($initials) >= 2) {
                break;
            }
        }
    }

    return $initials !== '' ? $initials : 'U';
}

function bltoon_groups_dashboard_link(string $role): array
{
    if ($role === 'admin') {
        return ['href' => '../admin/', 'label' => 'Dashboard Admin'];
    }
    if ($role === 'author') {
        return ['href' => '../author/', 'label' => 'Dashboard Author'];
    }

    return ['href' => '', 'label' => ''];
}

function bltoon_groups_current_user(mysqli $mysqli): array
{
    bltoon_groups_restore_user_from_cookie($mysqli);
    if (empty($_SESSION['user']['id'])) {
        header('Location: login.php');
        exit;
    }

    bltoon_groups_ensure_user_media_columns($mysqli);
    $mediaReady = bltoon_groups_media_columns_ready($mysqli);

    $userId = (int)$_SESSION['user']['id'];
    $sql = $mediaReady
        ? 'SELECT id,user_name,email,role,is_active,avatar_url,banner_url FROM users WHERE id=? LIMIT 1'
        : "SELECT id,user_name,email,role,is_active,'' AS avatar_url,'' AS banner_url FROM users WHERE id=? LIMIT 1";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || (int)($user['is_active'] ?? 0) !== 1) {
        unset($_SESSION['user']);
        header('Location: login.php');
        exit;
    }

    return $user;
}

function bltoon_groups_ensure_tables(mysqli $mysqli): void
{
    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_groups (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_user_id INT NOT NULL,
            group_name VARCHAR(120) NOT NULL,
            slug VARCHAR(160) NOT NULL,
            description TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_community_groups_slug (slug),
            KEY idx_community_groups_owner (owner_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_group_contacts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_id INT UNSIGNED NOT NULL,
            contact_type VARCHAR(40) NOT NULL,
            contact_label VARCHAR(80) NULL,
            contact_value VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_group_contacts_group (group_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_group_members (
            group_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            member_role VARCHAR(24) NOT NULL DEFAULT "member",
            created_at DATETIME NOT NULL,
            PRIMARY KEY (group_id, user_id),
            KEY idx_group_members_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_group_follows (
            group_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (group_id, user_id),
            KEY idx_group_follows_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function bltoon_group_slugify(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug);
    $slug = trim((string)$slug, '-');
    if ($slug === '') {
        $slug = 'group';
    }

    return substr($slug, 0, 140);
}

function bltoon_group_slug_exists(mysqli $mysqli, string $slug): bool
{
    $stmt = $mysqli->prepare('SELECT 1 FROM community_groups WHERE slug=? LIMIT 1');
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $stmt->store_result();
    return $stmt->num_rows > 0;
}

function bltoon_group_unique_slug(mysqli $mysqli, string $name): string
{
    $base = bltoon_group_slugify($name);
    if (!bltoon_group_slug_exists($mysqli, $base)) {
        return $base;
    }

    for ($i = 2; $i <= 200; $i++) {
        $candidate = substr($base, 0, 130) . '-' . $i;
        if (!bltoon_group_slug_exists($mysqli, $candidate)) {
            return $candidate;
        }
    }

    return substr($base, 0, 120) . '-' . time();
}

function bltoon_group_normalize_contacts(array $types, array $labels, array $values): array
{
    $result = [];
    $max = max(count($types), count($labels), count($values));

    for ($i = 0; $i < $max; $i++) {
        $type = trim((string)($types[$i] ?? ''));
        $label = trim((string)($labels[$i] ?? ''));
        $value = trim((string)($values[$i] ?? ''));

        if ($type === '' && $label === '' && $value === '') {
            continue;
        }

        if ($type === '') {
            $type = 'other';
        }

        $type = strtolower(preg_replace('/[^a-z0-9_-]/i', '', $type));
        if ($type === '') {
            $type = 'other';
        }

        $result[] = [
            'contact_type' => substr($type, 0, 40),
            'contact_label' => substr($label, 0, 80),
            'contact_value' => substr($value, 0, 255),
        ];
    }

    return $result;
}

function bltoon_group_insert_contacts(mysqli $mysqli, int $groupId, array $contacts, string $now): void
{
    if (empty($contacts)) {
        return;
    }

    $stmt = $mysqli->prepare(
        'INSERT INTO community_group_contacts (group_id, contact_type, contact_label, contact_value, sort_order, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    foreach ($contacts as $index => $contact) {
        $type = (string)($contact['contact_type'] ?? 'other');
        $label = (string)($contact['contact_label'] ?? '');
        $value = (string)($contact['contact_value'] ?? '');
        $sortOrder = $index + 1;
        $stmt->bind_param('isssis', $groupId, $type, $label, $value, $sortOrder, $now);
        $stmt->execute();
    }
}

function bltoon_group_fetch_contacts_map(mysqli $mysqli, array $groupIds): array
{
    $groupIds = array_values(array_filter(array_map('intval', $groupIds)));
    if (empty($groupIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $types = str_repeat('i', count($groupIds));
    $stmt = $mysqli->prepare(
        "SELECT group_id, contact_type, contact_label, contact_value
         FROM community_group_contacts
         WHERE group_id IN ($placeholders)
         ORDER BY sort_order ASC, id ASC"
    );
    $stmt->bind_param($types, ...$groupIds);
    $stmt->execute();
    $res = $stmt->get_result();

    $map = [];
    while ($row = $res->fetch_assoc()) {
        $groupId = (int)($row['group_id'] ?? 0);
        if (!isset($map[$groupId])) {
            $map[$groupId] = [];
        }
        $map[$groupId][] = $row;
    }

    return $map;
}

function bltoon_group_fetch_owned(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare(
        'SELECT g.id, g.group_name, g.slug, g.description, g.created_at, g.updated_at,
                u.user_name AS owner_name
         FROM community_groups g
         LEFT JOIN users u ON u.id = g.owner_user_id
         WHERE g.owner_user_id=?
         ORDER BY g.updated_at DESC, g.id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
}

function bltoon_group_fetch_followed(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare(
        'SELECT g.id, g.group_name, g.slug, g.description, g.created_at, g.updated_at,
                u.user_name AS owner_name
         FROM community_group_follows f
         INNER JOIN community_groups g ON g.id = f.group_id
         LEFT JOIN users u ON u.id = g.owner_user_id
         WHERE f.user_id=?
         ORDER BY f.created_at DESC, g.updated_at DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
}

function bltoon_group_delete_owned(mysqli $mysqli, int $userId, int $groupId): bool
{
    if ($userId <= 0 || $groupId <= 0) {
        return false;
    }

    $stmtCheck = $mysqli->prepare('SELECT id FROM community_groups WHERE id=? AND owner_user_id=? LIMIT 1');
    if (!$stmtCheck) {
        return false;
    }

    $stmtCheck->bind_param('ii', $groupId, $userId);
    $stmtCheck->execute();
    $stmtCheck->store_result();
    if ($stmtCheck->num_rows < 1) {
        return false;
    }

    $mysqli->begin_transaction();

    try {
        $stmtContacts = $mysqli->prepare('DELETE FROM community_group_contacts WHERE group_id=?');
        $stmtContacts->bind_param('i', $groupId);
        $stmtContacts->execute();

        $stmtMembers = $mysqli->prepare('DELETE FROM community_group_members WHERE group_id=?');
        $stmtMembers->bind_param('i', $groupId);
        $stmtMembers->execute();

        $stmtFollows = $mysqli->prepare('DELETE FROM community_group_follows WHERE group_id=?');
        $stmtFollows->bind_param('i', $groupId);
        $stmtFollows->execute();

        $stmtGroup = $mysqli->prepare('DELETE FROM community_groups WHERE id=? AND owner_user_id=?');
        $stmtGroup->bind_param('ii', $groupId, $userId);
        $stmtGroup->execute();

        $deleted = $stmtGroup->affected_rows > 0;
        $mysqli->commit();
        return $deleted;
    } catch (Throwable $e) {
        $mysqli->rollback();
        return false;
    }
}

function bltoon_group_unfollow(mysqli $mysqli, int $userId, int $groupId): bool
{
    if ($userId <= 0 || $groupId <= 0) {
        return false;
    }

    $stmt = $mysqli->prepare('DELETE FROM community_group_follows WHERE group_id=? AND user_id=?');
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ii', $groupId, $userId);
    $stmt->execute();
    return $stmt->affected_rows > 0;
}

function bltoon_group_contact_label(array $contact): string
{
    $label = trim((string)($contact['contact_label'] ?? ''));
    if ($label !== '') {
        return $label;
    }

    $type = trim((string)($contact['contact_type'] ?? 'other'));
    $pretty = str_replace(['-', '_'], ' ', strtolower($type));
    $pretty = ucwords($pretty);
    return $pretty !== '' ? $pretty : 'Kontak';
}
