<?php
require_once __DIR__ . '/_groups_common.php';
require_once __DIR__ . '/../author/_common.php';

function bltoon_library_status_map(): array
{
    return [
        'reading' => 'Reading',
        'plan_to_read' => 'Plan To Read',
        'completed' => 'Completed',
        'on_hold' => 'On Hold',
        're_reading' => 'Re-reading',
        'dropped' => 'Dropped',
    ];
}

function bltoon_library_normalize_status(string $status): string
{
    $status = strtolower(trim($status));
    $status = str_replace('-', '_', $status);
    $map = bltoon_library_status_map();
    return array_key_exists($status, $map) ? $status : 'reading';
}

function bltoon_library_status_label(string $status): string
{
    $map = bltoon_library_status_map();
    $status = bltoon_library_normalize_status($status);
    return $map[$status] ?? 'Reading';
}

function bltoon_library_ensure_tables(mysqli $mysqli): void
{
    author_ensure_manga_table($mysqli);
    author_ensure_chapter_table($mysqli);

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS user_library_entries (
            user_id INT NOT NULL,
            manga_id INT NOT NULL,
            library_status ENUM("reading","plan_to_read","completed","on_hold","re_reading","dropped") NOT NULL DEFAULT "reading",
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, manga_id),
            KEY idx_library_status (library_status),
            KEY idx_library_manga (manga_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function bltoon_library_set_status(mysqli $mysqli, int $userId, int $mangaId, string $status): bool
{
    $status = bltoon_library_normalize_status($status);
    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare(
        'INSERT INTO user_library_entries (user_id, manga_id, library_status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE library_status=VALUES(library_status), updated_at=VALUES(updated_at)'
    );
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('iisss', $userId, $mangaId, $status, $now, $now);
    return (bool)$stmt->execute();
}

function bltoon_library_remove(mysqli $mysqli, int $userId, int $mangaId): bool
{
    $stmt = $mysqli->prepare('DELETE FROM user_library_entries WHERE user_id=? AND manga_id=?');
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('ii', $userId, $mangaId);
    return (bool)$stmt->execute();
}

function bltoon_library_get_entry(mysqli $mysqli, int $userId, int $mangaId): ?array
{
    $stmt = $mysqli->prepare(
        'SELECT user_id, manga_id, library_status, created_at, updated_at
         FROM user_library_entries
         WHERE user_id=? AND manga_id=?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ii', $userId, $mangaId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function bltoon_library_fetch_counts(mysqli $mysqli, int $userId): array
{
    $counts = [];
    foreach (array_keys(bltoon_library_status_map()) as $status) {
        $counts[$status] = 0;
    }

    $stmt = $mysqli->prepare(
        'SELECT library_status, COUNT(*) AS total
         FROM user_library_entries
         WHERE user_id=?
         GROUP BY library_status'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $status = bltoon_library_normalize_status((string)($row['library_status'] ?? 'reading'));
        $counts[$status] = (int)($row['total'] ?? 0);
    }

    return $counts;
}

function bltoon_library_fetch_items(mysqli $mysqli, int $userId, string $status): array
{
    $status = bltoon_library_normalize_status($status);
    $sql = "
        SELECT
            l.library_status,
            l.created_at AS saved_at,
            l.updated_at AS library_updated_at,
            m.id,
            m.title,
            m.alternative_title,
            m.genre,
            m.cover_url,
            m.synopsis,
            m.status AS manga_status,
            m.views_count,
            m.updated_at,
            COALESCE(c.total_chapters, 0) AS chapter_count
        FROM user_library_entries l
        INNER JOIN mangas m ON m.id = l.manga_id
        LEFT JOIN (
            SELECT manga_id, COUNT(*) AS total_chapters
            FROM manga_chapters
            GROUP BY manga_id
        ) c ON c.manga_id = m.id
        WHERE l.user_id=? AND l.library_status=?
        ORDER BY l.updated_at DESC, l.created_at DESC, m.updated_at DESC
    ";

    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('is', $userId, $status);
    $stmt->execute();
    $res = $stmt->get_result();

    $items = [];
    while ($row = $res->fetch_assoc()) {
        $genres = [];
        $rawGenre = trim((string)($row['genre'] ?? ''));
        if ($rawGenre !== '') {
            $parts = preg_split('/\s*,\s*/', $rawGenre);
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    $part = trim((string)$part);
                    if ($part !== '') {
                        $genres[] = $part;
                    }
                    if (count($genres) >= 6) {
                        break;
                    }
                }
            }
        }

        $items[] = [
            'id' => (int)($row['id'] ?? 0),
            'title' => (string)($row['title'] ?? ''),
            'alternative_title' => (string)($row['alternative_title'] ?? ''),
            'genre' => $genres,
            'cover_src' => author_cover_src($row['cover_url'] ?? ''),
            'synopsis' => (string)($row['synopsis'] ?? ''),
            'manga_status' => (string)($row['manga_status'] ?? 'draft'),
            'views_count' => (int)($row['views_count'] ?? 0),
            'chapter_count' => (int)($row['chapter_count'] ?? 0),
            'updated_at' => (string)($row['updated_at'] ?? ''),
            'detail_url' => '../manga.php?id=' . (int)($row['id'] ?? 0),
            'library_status' => $status,
        ];
    }

    return $items;
}
