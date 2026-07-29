<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_common.php';

$currentUser = author_require_user($mysqli);
author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_chapter_pages_table($mysqli);
author_ensure_comment_table($mysqli);
author_ensure_comment_vote_table($mysqli);

$uid = (int)$currentUser['id'];
$action = $_POST['action'] ?? '';
$defaultAuthorNames = trim((string)($currentUser['user_name'] ?? ''));

$validReleaseDays = ['SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB', 'MIN'];
$dayCodes = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
$todayReleaseDay = $dayCodes[(int)date('w')] ?? 'SEL';

$normalizeReleaseDay = static function ($value) use ($validReleaseDays): ?string {
    $day = strtoupper(trim((string)$value));
    if (in_array($day, $validReleaseDays, true)) {
        return $day;
    }

    return null;
};

if ($action === 'create') {
    $title = trim($_POST['title'] ?? '');
    $alternativeTitle = trim($_POST['alternative_title'] ?? '');
    $authorNames = trim($_POST['author_names'] ?? '');
    $artistNames = trim($_POST['artist_names'] ?? '');
    $genre = trim($_POST['genre'] ?? '');
    $coverUrl = trim($_POST['cover_url'] ?? '');
    $synopsis = trim($_POST['synopsis'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $releaseDay = $normalizeReleaseDay($_POST['release_day'] ?? '');

    if ($title === '' || strlen($title) < 2) {
        author_redirect('Judul manga minimal 2 karakter');
    }
    if ($genre === '') {
        author_redirect('Genre manga wajib diisi');
    }
    if (!in_array($status, ['draft', 'released'], true)) {
        $status = 'draft';
    }
    if ($authorNames === '') {
        $authorNames = $defaultAuthorNames;
    }
    if ($status === 'released' && $releaseDay === null) {
        $releaseDay = $todayReleaseDay;
    }

    $upload = author_store_cover_upload($_FILES['cover_file'] ?? null);
    if (!$upload['ok']) {
        author_redirect($upload['error']);
    }
    if (!empty($upload['path'])) {
        $coverUrl = (string)$upload['path'];
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('INSERT INTO mangas (author_id, title, alternative_title, author_names, artist_names, genre, cover_url, synopsis, status, release_day, views_count, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)');
    $stmt->bind_param('isssssssssss', $uid, $title, $alternativeTitle, $authorNames, $artistNames, $genre, $coverUrl, $synopsis, $status, $releaseDay, $now, $now);
    $stmt->execute();

    author_redirect('Manga berhasil ditambahkan');
}

if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $alternativeTitle = trim($_POST['alternative_title'] ?? '');
    $authorNames = trim($_POST['author_names'] ?? '');
    $artistNames = trim($_POST['artist_names'] ?? '');
    $genre = trim($_POST['genre'] ?? '');
    $coverUrl = trim($_POST['cover_url'] ?? '');
    $synopsis = trim($_POST['synopsis'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $releaseDay = $normalizeReleaseDay($_POST['release_day'] ?? '');
    $removeCover = (($_POST['remove_cover'] ?? '') === '1');

    if ($id <= 0) {
        author_redirect('Manga tidak ditemukan');
    }
    if ($title === '' || strlen($title) < 2) {
        author_redirect('Judul manga minimal 2 karakter');
    }
    if ($genre === '') {
        author_redirect('Genre manga wajib diisi');
    }
    if (!in_array($status, ['draft', 'released'], true)) {
        $status = 'draft';
    }
    if ($authorNames === '') {
        $authorNames = $defaultAuthorNames;
    }
    if ($status === 'released' && $releaseDay === null) {
        $releaseDay = $todayReleaseDay;
    }

    $stmtCheck = $mysqli->prepare('SELECT cover_url FROM mangas WHERE id=? AND author_id=? LIMIT 1');
    $stmtCheck->bind_param('ii', $id, $uid);
    $stmtCheck->execute();
    $current = $stmtCheck->get_result()->fetch_assoc();
    if (!$current) {
        author_redirect('Manga tidak ditemukan');
    }

    $oldCover = trim((string)($current['cover_url'] ?? ''));

    $upload = author_store_cover_upload($_FILES['cover_file'] ?? null);
    if (!$upload['ok']) {
        author_redirect($upload['error']);
    }

    if (!empty($upload['path'])) {
        if ($oldCover !== '' && $oldCover !== $upload['path']) {
            author_delete_local_cover($oldCover);
        }
        $coverUrl = (string)$upload['path'];
    } else {
        if ($removeCover) {
            author_delete_local_cover($oldCover);
            $coverUrl = '';
        } elseif ($coverUrl === '') {
            $coverUrl = $oldCover;
        } elseif ($coverUrl !== $oldCover) {
            author_delete_local_cover($oldCover);
        }
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('UPDATE mangas SET title=?, alternative_title=?, author_names=?, artist_names=?, genre=?, cover_url=?, synopsis=?, status=?, release_day=?, updated_at=? WHERE id=? AND author_id=?');
    $stmt->bind_param('ssssssssssii', $title, $alternativeTitle, $authorNames, $artistNames, $genre, $coverUrl, $synopsis, $status, $releaseDay, $now, $id, $uid);
    $stmt->execute();

    author_redirect('Manga berhasil diperbarui');
}

if ($action === 'release') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        author_redirect('Manga tidak ditemukan');
    }

    $stmtCheckDay = $mysqli->prepare('SELECT release_day FROM mangas WHERE id=? AND author_id=? LIMIT 1');
    $stmtCheckDay->bind_param('ii', $id, $uid);
    $stmtCheckDay->execute();
    $current = $stmtCheckDay->get_result()->fetch_assoc();
    if (!$current) {
        author_redirect('Manga tidak ditemukan');
    }

    $releaseDay = $normalizeReleaseDay($current['release_day'] ?? '') ?? $todayReleaseDay;

    $now = date('Y-m-d H:i:s');
    $status = 'released';
    $stmt = $mysqli->prepare('UPDATE mangas SET status=?, release_day=?, updated_at=? WHERE id=? AND author_id=?');
    $stmt->bind_param('sssii', $status, $releaseDay, $now, $id, $uid);
    $stmt->execute();

    author_redirect('Manga berhasil dirilis');
}

if ($action === 'unrelease') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        author_redirect('Manga tidak ditemukan');
    }

    $now = date('Y-m-d H:i:s');
    $status = 'draft';
    $stmt = $mysqli->prepare('UPDATE mangas SET status=?, updated_at=? WHERE id=? AND author_id=?');
    $stmt->bind_param('ssii', $status, $now, $id, $uid);
    $stmt->execute();

    author_redirect('Manga dikembalikan ke draft');
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        author_redirect('Manga tidak ditemukan');
    }

    $stmtCheck = $mysqli->prepare('SELECT cover_url FROM mangas WHERE id=? AND author_id=? LIMIT 1');
    $stmtCheck->bind_param('ii', $id, $uid);
    $stmtCheck->execute();
    $current = $stmtCheck->get_result()->fetch_assoc();
    if (!$current) {
        author_redirect('Manga tidak ditemukan');
    }

    author_delete_local_cover($current['cover_url'] ?? '');
    author_delete_manga_chapter_pages($mysqli, $id, $uid);

    $stmtChapter = $mysqli->prepare('DELETE FROM manga_chapters WHERE manga_id=? AND author_id=?');
    $stmtChapter->bind_param('ii', $id, $uid);
    $stmtChapter->execute();

    $stmtCommentVote = $mysqli->prepare('DELETE v FROM manga_comment_votes v INNER JOIN manga_comments c ON c.id = v.comment_id WHERE c.manga_id=?');
    $stmtCommentVote->bind_param('i', $id);
    $stmtCommentVote->execute();

    $stmtComment = $mysqli->prepare('DELETE FROM manga_comments WHERE manga_id=?');
    $stmtComment->bind_param('i', $id);
    $stmtComment->execute();

    $stmt = $mysqli->prepare('DELETE FROM mangas WHERE id=? AND author_id=?');
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();

    author_redirect('Manga berhasil dihapus');
}

author_redirect('Aksi tidak dikenal');
