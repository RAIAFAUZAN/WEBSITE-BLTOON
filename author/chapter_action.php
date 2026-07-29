<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_common.php';

$currentUser = author_require_user($mysqli);
author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_chapter_pages_table($mysqli);

$uid = (int)$currentUser['id'];
$action = trim((string)($_POST['action'] ?? ''));
$mangaId = (int)($_POST['manga_id'] ?? 0);
$chapterPagesOrder = author_decode_chapter_pages_order((string)($_POST['chapter_pages_order'] ?? ''));
$wantsJson = (string)($_POST['ajax'] ?? '') === '1'
    || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

function chapter_action_reply(int $mangaId, string $message, string $type = 'success', array $payload = []): void
{
    global $wantsJson;

    if ($wantsJson) {
        if ($type === 'danger') {
            http_response_code(400);
        } elseif ($type === 'warning') {
            http_response_code(422);
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'ok' => in_array($type, ['success', 'info'], true),
            'type' => $type,
            'message' => $message,
            'redirect' => 'chapters.php?manga_id=' . (int)$mangaId . '&msg=' . rawurlencode($message) . '&msg_type=' . rawurlencode($type),
        ], $payload));
        exit;
    }

    author_redirect_to_chapters($mangaId, $message, $type);
}

if ($mangaId <= 0) {
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'type' => 'danger',
            'message' => 'Manga tidak valid',
            'redirect' => 'index.php?msg=' . rawurlencode('Manga tidak valid') . '&msg_type=danger',
        ]);
        exit;
    }
    header('Location: index.php?msg=' . rawurlencode('Manga tidak valid') . '&msg_type=danger');
    exit;
}

$stmtManga = $mysqli->prepare('SELECT id, title FROM mangas WHERE id=? AND author_id=? LIMIT 1');
$stmtManga->bind_param('ii', $mangaId, $uid);
$stmtManga->execute();
$manga = $stmtManga->get_result()->fetch_assoc();
if (!$manga) {
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(404);
        echo json_encode([
            'ok' => false,
            'type' => 'danger',
            'message' => 'Manga tidak ditemukan',
            'redirect' => 'index.php?msg=' . rawurlencode('Manga tidak ditemukan') . '&msg_type=danger',
        ]);
        exit;
    }
    header('Location: index.php?msg=' . rawurlencode('Manga tidak ditemukan') . '&msg_type=danger');
    exit;
}

if ($action === 'create') {
    $chapterNumber = trim((string)($_POST['chapter_number'] ?? ''));
    $chapterTitle = trim((string)($_POST['chapter_title'] ?? ''));
    $publishedAtInput = trim((string)($_POST['published_at'] ?? ''));

    if ($chapterNumber === '') {
        chapter_action_reply($mangaId, 'Nomor chapter wajib diisi.', 'danger');
    }
    if ($chapterTitle === '') {
        chapter_action_reply($mangaId, 'Judul chapter wajib diisi.', 'danger');
    }

    $publishedAt = date('Y-m-d H:i:s');
    if ($publishedAtInput !== '') {
        $ts = strtotime($publishedAtInput);
        if ($ts === false) {
            chapter_action_reply($mangaId, 'Tanggal rilis chapter tidak valid.', 'danger');
        }
        $publishedAt = date('Y-m-d H:i:s', $ts);
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare('INSERT INTO manga_chapters (manga_id, author_id, chapter_number, chapter_title, published_at, views_count, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?)');
    $stmt->bind_param('iisssss', $mangaId, $uid, $chapterNumber, $chapterTitle, $publishedAt, $now, $now);
    if (!$stmt->execute()) {
        chapter_action_reply($mangaId, 'Gagal menambah chapter. Nomor chapter mungkin sudah dipakai.', 'danger');
    }

    $chapterId = (int)$mysqli->insert_id;
    $upload = author_store_chapter_pages_upload($mysqli, $mangaId, $chapterId, $uid, [
        $_FILES['chapter_pages'] ?? null,
        $_FILES['chapter_pages_folder'] ?? null,
    ], $chapterPagesOrder);
    if (empty($upload['ok'])) {
        author_delete_chapter_pages($mysqli, $chapterId, $uid);
        $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapters WHERE id=? AND manga_id=? AND author_id=?');
        $stmtRollback->bind_param('iii', $chapterId, $mangaId, $uid);
        $stmtRollback->execute();
        chapter_action_reply($mangaId, (string)($upload['error'] ?? 'Upload chapter gagal.'), 'danger');
    }

    $stmtUpdate = $mysqli->prepare('UPDATE mangas SET updated_at=? WHERE id=? AND author_id=?');
    $stmtUpdate->bind_param('sii', $now, $mangaId, $uid);
    $stmtUpdate->execute();

    $pageCount = (int)($upload['count'] ?? 0);
    $message = $pageCount > 0
        ? 'Chapter berhasil dirilis dengan ' . $pageCount . ' halaman.'
        : 'Chapter berhasil ditambahkan. Kamu bisa upload halaman tambahan dari daftar chapter.';
    chapter_action_reply($mangaId, $message, 'success', [
        'chapter_id' => $chapterId,
        'count' => $pageCount,
    ]);
}

if ($action === 'append_pages') {
    $chapterId = (int)($_POST['chapter_id'] ?? 0);
    if ($chapterId <= 0) {
        chapter_action_reply($mangaId, 'Chapter tidak valid.', 'danger');
    }

    $stmtChapter = $mysqli->prepare('SELECT id FROM manga_chapters WHERE id=? AND manga_id=? AND author_id=? LIMIT 1');
    $stmtChapter->bind_param('iii', $chapterId, $mangaId, $uid);
    $stmtChapter->execute();
    $chapter = $stmtChapter->get_result()->fetch_assoc();
    if (!$chapter) {
        chapter_action_reply($mangaId, 'Chapter tidak ditemukan.', 'danger');
    }

    $upload = author_store_chapter_pages_upload($mysqli, $mangaId, $chapterId, $uid, [
        $_FILES['chapter_pages'] ?? null,
        $_FILES['chapter_pages_folder'] ?? null,
    ], $chapterPagesOrder);
    if (empty($upload['ok'])) {
        chapter_action_reply($mangaId, (string)($upload['error'] ?? 'Upload halaman chapter gagal.'), 'danger');
    }

    $pageCount = (int)($upload['count'] ?? 0);
    if ($pageCount <= 0) {
        chapter_action_reply($mangaId, 'Pilih minimal satu gambar halaman untuk diupload.', 'warning');
    }

    $now = date('Y-m-d H:i:s');
    $stmtUpdateChapter = $mysqli->prepare('UPDATE manga_chapters SET updated_at=? WHERE id=? AND manga_id=? AND author_id=?');
    $stmtUpdateChapter->bind_param('siii', $now, $chapterId, $mangaId, $uid);
    $stmtUpdateChapter->execute();

    $stmtUpdateManga = $mysqli->prepare('UPDATE mangas SET updated_at=? WHERE id=? AND author_id=?');
    $stmtUpdateManga->bind_param('sii', $now, $mangaId, $uid);
    $stmtUpdateManga->execute();

    chapter_action_reply($mangaId, $pageCount . ' halaman baru berhasil ditambahkan ke chapter.', 'success', [
        'chapter_id' => $chapterId,
        'count' => $pageCount,
    ]);
}

if ($action === 'delete') {
    $chapterId = (int)($_POST['chapter_id'] ?? 0);
    if ($chapterId <= 0) {
        chapter_action_reply($mangaId, 'Chapter tidak valid.', 'danger');
    }

    author_delete_chapter_pages($mysqli, $chapterId, $uid);

    $stmt = $mysqli->prepare('DELETE FROM manga_chapters WHERE id=? AND manga_id=? AND author_id=?');
    $stmt->bind_param('iii', $chapterId, $mangaId, $uid);
    $stmt->execute();

    $now = date('Y-m-d H:i:s');
    $stmtUpdate = $mysqli->prepare('UPDATE mangas SET updated_at=? WHERE id=? AND author_id=?');
    $stmtUpdate->bind_param('sii', $now, $mangaId, $uid);
    $stmtUpdate->execute();

    chapter_action_reply($mangaId, 'Chapter berhasil dihapus.', 'success');
}

chapter_action_reply($mangaId, 'Aksi tidak dikenal.', 'danger');
