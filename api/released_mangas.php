<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../author/_common.php';
author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);

$items = [];

$tbl = $mysqli->query("SHOW TABLES LIKE 'mangas'");
if (!$tbl || $tbl->num_rows === 0) {
    echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}

$hasChapters = false;
$tblChapter = $mysqli->query("SHOW TABLES LIKE 'manga_chapters'");
if ($tblChapter && $tblChapter->num_rows > 0) {
    $hasChapters = true;
}

$chapterJoin = '';
$chapterSelect = '0 AS chapter_count';
if ($hasChapters) {
    $chapterJoin = 'LEFT JOIN (SELECT manga_id, COUNT(*) AS total_chapters FROM manga_chapters GROUP BY manga_id) c ON c.manga_id = m.id';
    $chapterSelect = 'COALESCE(c.total_chapters, 0) AS chapter_count';
}

$sql = "SELECT m.id, m.title, m.alternative_title, m.author_names, m.artist_names, m.genre, m.cover_url, m.synopsis, m.status, m.release_day, m.views_count, m.updated_at,
               u.user_name AS author_name,
               {$chapterSelect}
        FROM mangas m
        LEFT JOIN users u ON u.id = m.author_id
        {$chapterJoin}
        WHERE m.status = 'released'
        ORDER BY m.updated_at DESC, m.id DESC
        LIMIT 48";

$res = $mysqli->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $id = (int)$row['id'];
        $items[] = [
            'id' => $id,
            'title' => (string)($row['title'] ?? ''),
            'alternativeTitle' => (string)($row['alternative_title'] ?? ''),
            'genre' => (string)($row['genre'] ?? ''),
            'coverUrl' => (string)($row['cover_url'] ?? ''),
            'synopsis' => (string)($row['synopsis'] ?? ''),
            'status' => (string)($row['status'] ?? ''),
            'viewsCount' => (int)($row['views_count'] ?? 0),
            'chapterCount' => (int)($row['chapter_count'] ?? 0),
            'releaseDay' => (string)($row['release_day'] ?? ''),
            'updatedAt' => (string)($row['updated_at'] ?? ''),
            'authorName' => (string)($row['author_name'] ?? ''),
            'authorNames' => (string)($row['author_names'] ?? ''),
            'artistNames' => (string)($row['artist_names'] ?? ''),
            'detailUrl' => 'manga.php?id=' . $id
        ];
    }
}

echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);


