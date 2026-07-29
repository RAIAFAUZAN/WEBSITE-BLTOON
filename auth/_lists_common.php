<?php
require_once __DIR__ . '/_groups_common.php';
require_once __DIR__ . '/../author/_common.php';

function bltoon_lists_ensure_tables(mysqli $mysqli): void
{
    author_ensure_manga_table($mysqli);

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_lists (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            owner_user_id INT NOT NULL,
            list_name VARCHAR(120) NOT NULL,
            slug VARCHAR(160) NOT NULL,
            visibility ENUM("public","private") NOT NULL DEFAULT "private",
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_community_lists_slug (slug),
            KEY idx_community_lists_owner (owner_user_id),
            KEY idx_community_lists_visibility (visibility)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_list_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            list_id INT UNSIGNED NOT NULL,
            manga_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_list_manga (list_id, manga_id),
            KEY idx_list_items_list (list_id),
            KEY idx_list_items_manga (manga_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS community_list_follows (
            list_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (list_id, user_id),
            KEY idx_list_follows_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function bltoon_list_slugify(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug);
    $slug = trim((string)$slug, '-');
    if ($slug === '') {
        $slug = 'list';
    }

    return substr($slug, 0, 140);
}

function bltoon_list_slug_exists(mysqli $mysqli, string $slug): bool
{
    $stmt = $mysqli->prepare('SELECT 1 FROM community_lists WHERE slug=? LIMIT 1');
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $stmt->store_result();
    return $stmt->num_rows > 0;
}

function bltoon_list_unique_slug(mysqli $mysqli, string $name): string
{
    $base = bltoon_list_slugify($name);
    if (!bltoon_list_slug_exists($mysqli, $base)) {
        return $base;
    }

    for ($i = 2; $i <= 200; $i++) {
        $candidate = substr($base, 0, 130) . '-' . $i;
        if (!bltoon_list_slug_exists($mysqli, $candidate)) {
            return $candidate;
        }
    }

    return substr($base, 0, 120) . '-' . time();
}

function bltoon_list_normalize_manga_ids(array $rawIds): array
{
    $ids = [];
    foreach ($rawIds as $rawId) {
        $id = (int)$rawId;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function bltoon_list_fetch_available_titles(mysqli $mysqli): array
{
    $res = $mysqli->query(
        "SELECT id, title, alternative_title, genre, cover_url, synopsis, status, updated_at
         FROM mangas
         WHERE status='released'
         ORDER BY updated_at DESC, id DESC
         LIMIT 240"
    );

    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id' => (int)($row['id'] ?? 0),
                'title' => (string)($row['title'] ?? ''),
                'alternative_title' => (string)($row['alternative_title'] ?? ''),
                'genre' => (string)($row['genre'] ?? ''),
                'cover_src' => author_cover_src($row['cover_url'] ?? ''),
                'synopsis' => (string)($row['synopsis'] ?? ''),
                'status' => (string)($row['status'] ?? ''),
                'updated_at' => (string)($row['updated_at'] ?? ''),
            ];
        }
    }

    return $items;
}

function bltoon_list_existing_manga_ids(mysqli $mysqli, array $ids): array
{
    $ids = bltoon_list_normalize_manga_ids($ids);
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $stmt = $mysqli->prepare("SELECT id FROM mangas WHERE id IN ($placeholders) AND status='released'");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();

    $valid = [];
    while ($row = $res->fetch_assoc()) {
        $id = (int)($row['id'] ?? 0);
        if ($id > 0) {
            $valid[$id] = $id;
        }
    }

    return array_values($valid);
}

function bltoon_list_insert_items(mysqli $mysqli, int $listId, array $mangaIds, string $now): void
{
    $mangaIds = bltoon_list_normalize_manga_ids($mangaIds);
    if (empty($mangaIds)) {
        return;
    }

    $stmt = $mysqli->prepare(
        'INSERT INTO community_list_items (list_id, manga_id, sort_order, created_at)
         VALUES (?, ?, ?, ?)'
    );

    foreach ($mangaIds as $index => $mangaId) {
        $sortOrder = $index + 1;
        $stmt->bind_param('iiis', $listId, $mangaId, $sortOrder, $now);
        $stmt->execute();
    }
}

function bltoon_list_fetch_owned(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare(
        'SELECT l.id, l.list_name, l.slug, l.visibility, l.created_at, l.updated_at,
                u.user_name AS owner_name,
                COUNT(li.id) AS item_count
         FROM community_lists l
         LEFT JOIN users u ON u.id = l.owner_user_id
         LEFT JOIN community_list_items li ON li.list_id = l.id
         WHERE l.owner_user_id=?
         GROUP BY l.id, l.list_name, l.slug, l.visibility, l.created_at, l.updated_at, u.user_name
         ORDER BY l.updated_at DESC, l.id DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
}

function bltoon_list_fetch_followed(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare(
        'SELECT l.id, l.list_name, l.slug, l.visibility, l.created_at, l.updated_at,
                u.user_name AS owner_name,
                COUNT(li.id) AS item_count
         FROM community_list_follows f
         INNER JOIN community_lists l ON l.id = f.list_id
         LEFT JOIN users u ON u.id = l.owner_user_id
         LEFT JOIN community_list_items li ON li.list_id = l.id
         WHERE f.user_id=? AND (l.visibility="public" OR l.owner_user_id=?)
         GROUP BY l.id, l.list_name, l.slug, l.visibility, l.created_at, l.updated_at, u.user_name
         ORDER BY f.created_at DESC, l.updated_at DESC'
    );
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
}

function bltoon_list_delete_owned(mysqli $mysqli, int $userId, int $listId): bool
{
    if ($userId <= 0 || $listId <= 0) {
        return false;
    }

    $stmtCheck = $mysqli->prepare('SELECT id FROM community_lists WHERE id=? AND owner_user_id=? LIMIT 1');
    if (!$stmtCheck) {
        return false;
    }

    $stmtCheck->bind_param('ii', $listId, $userId);
    $stmtCheck->execute();
    $stmtCheck->store_result();
    if ($stmtCheck->num_rows < 1) {
        return false;
    }

    $mysqli->begin_transaction();

    try {
        $stmtItems = $mysqli->prepare('DELETE FROM community_list_items WHERE list_id=?');
        $stmtItems->bind_param('i', $listId);
        $stmtItems->execute();

        $stmtFollows = $mysqli->prepare('DELETE FROM community_list_follows WHERE list_id=?');
        $stmtFollows->bind_param('i', $listId);
        $stmtFollows->execute();

        $stmtList = $mysqli->prepare('DELETE FROM community_lists WHERE id=? AND owner_user_id=?');
        $stmtList->bind_param('ii', $listId, $userId);
        $stmtList->execute();

        $deleted = $stmtList->affected_rows > 0;
        $mysqli->commit();
        return $deleted;
    } catch (Throwable $e) {
        $mysqli->rollback();
        return false;
    }
}

function bltoon_list_unfollow(mysqli $mysqli, int $userId, int $listId): bool
{
    if ($userId <= 0 || $listId <= 0) {
        return false;
    }

    $stmt = $mysqli->prepare('DELETE FROM community_list_follows WHERE list_id=? AND user_id=?');
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ii', $listId, $userId);
    $stmt->execute();
    return $stmt->affected_rows > 0;
}

function bltoon_list_fetch_preview_map(mysqli $mysqli, array $listIds): array
{
    $listIds = array_values(array_filter(array_map('intval', $listIds)));
    if (empty($listIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($listIds), '?'));
    $types = str_repeat('i', count($listIds));
    $stmt = $mysqli->prepare(
        "SELECT li.list_id, li.manga_id, li.sort_order, m.title, m.cover_url
         FROM community_list_items li
         INNER JOIN mangas m ON m.id = li.manga_id
         WHERE li.list_id IN ($placeholders)
         ORDER BY li.list_id ASC, li.sort_order ASC, li.id ASC"
    );
    $stmt->bind_param($types, ...$listIds);
    $stmt->execute();
    $res = $stmt->get_result();

    $map = [];
    while ($row = $res->fetch_assoc()) {
        $listId = (int)($row['list_id'] ?? 0);
        if (!isset($map[$listId])) {
            $map[$listId] = [];
        }
        if (count($map[$listId]) >= 4) {
            continue;
        }
        $map[$listId][] = [
            'manga_id' => (int)($row['manga_id'] ?? 0),
            'title' => (string)($row['title'] ?? ''),
            'cover_src' => author_cover_src($row['cover_url'] ?? ''),
        ];
    }

    return $map;
}

function bltoon_list_visibility_label(string $visibility): string
{
    return strtolower(trim($visibility)) === 'public' ? 'Public' : 'Private';
}
