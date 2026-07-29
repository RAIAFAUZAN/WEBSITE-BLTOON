<?php
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya untuk CLI.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../author/_common.php';

author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_chapter_pages_table($mysqli);

function import_arg(string $name): ?string
{
    global $argv;
    foreach ((array)$argv as $arg) {
        if (strpos((string)$arg, '--' . $name . '=') === 0) {
            return substr((string)$arg, strlen('--' . $name . '='));
        }
    }
    return null;
}

function import_usage(): void
{
    $usage = <<<TXT
Usage:
  php scripts/import_chapter_folder.php --manga=4 --chapter=5 --folder="C:\\path\\to\\folder"

TXT;
    fwrite(STDERR, $usage);
}

function import_is_image_file(string $path): bool
{
    return (bool)preg_match('/\.(jpe?g|png|webp|gif)$/i', $path);
}

function import_natural_page_sort(string $left, string $right): int
{
    $leftBase = basename(str_replace('\\', '/', $left));
    $rightBase = basename(str_replace('\\', '/', $right));

    if (preg_match('/(\d+)/', $leftBase, $leftMatch) && preg_match('/(\d+)/', $rightBase, $rightMatch)) {
        $leftNum = (int)$leftMatch[1];
        $rightNum = (int)$rightMatch[1];
        if ($leftNum !== $rightNum) {
            return $leftNum <=> $rightNum;
        }
    }

    return strnatcasecmp($leftBase, $rightBase);
}

$mangaId = (int)(import_arg('manga') ?? 0);
$chapterId = (int)(import_arg('chapter') ?? 0);
$folder = trim((string)(import_arg('folder') ?? ''));

if ($mangaId <= 0 || $chapterId <= 0 || $folder === '') {
    import_usage();
    exit(1);
}

$folder = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $folder);
if (!is_dir($folder)) {
    fwrite(STDERR, "Folder tidak ditemukan: {$folder}\n");
    exit(1);
}

$stmtChapter = $mysqli->prepare('SELECT id, manga_id, author_id, chapter_number, chapter_title FROM manga_chapters WHERE id=? AND manga_id=? LIMIT 1');
$stmtChapter->bind_param('ii', $chapterId, $mangaId);
$stmtChapter->execute();
$chapter = $stmtChapter->get_result()->fetch_assoc();
if (!$chapter) {
    fwrite(STDERR, "Chapter tidak ditemukan.\n");
    exit(1);
}

$authorId = (int)($chapter['author_id'] ?? 0);
if ($authorId <= 0) {
    fwrite(STDERR, "Author chapter tidak valid.\n");
    exit(1);
}

$files = [];
$items = scandir($folder);
if (!is_array($items)) {
    fwrite(STDERR, "Gagal membaca isi folder.\n");
    exit(1);
}

foreach ($items as $item) {
    if ($item === '.' || $item === '..') {
        continue;
    }
    $fullPath = $folder . DIRECTORY_SEPARATOR . $item;
    if (!is_file($fullPath) || !import_is_image_file($fullPath)) {
        continue;
    }
    $files[] = $fullPath;
}

if (!$files) {
    fwrite(STDERR, "Tidak ada file gambar di folder.\n");
    exit(1);
}

usort($files, 'import_natural_page_sort');

author_delete_chapter_pages($mysqli, $chapterId, $authorId);

$uploadDir = realpath(__DIR__ . '/..');
if ($uploadDir === false) {
    fwrite(STDERR, "Root project tidak ditemukan.\n");
    exit(1);
}
$uploadDir .= DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'chapters' . DIRECTORY_SEPARATOR . 'manga_' . $mangaId . DIRECTORY_SEPARATOR . 'chapter_' . $chapterId;
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
    fwrite(STDERR, "Folder upload chapter tidak bisa dibuat.\n");
    exit(1);
}

$insert = $mysqli->prepare('INSERT INTO manga_chapter_pages (chapter_id, manga_id, author_id, page_number, image_path, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$now = date('Y-m-d H:i:s');
$pageNumber = 1;
$copied = 0;

foreach ($files as $sourcePath) {
    $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }

    $filename = sprintf('page_%04d.%s', $pageNumber, $ext);
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;
    if (!copy($sourcePath, $targetPath)) {
        fwrite(STDERR, "Gagal menyalin file: {$sourcePath}\n");
        exit(1);
    }

    $relativePath = 'uploads/chapters/manga_' . $mangaId . '/chapter_' . $chapterId . '/' . $filename;
    $insert->bind_param('iiiiss', $chapterId, $mangaId, $authorId, $pageNumber, $relativePath, $now);
    if (!$insert->execute()) {
        fwrite(STDERR, "Gagal insert page {$pageNumber}: {$relativePath}\n");
        exit(1);
    }

    $pageNumber++;
    $copied++;
}

$stmtUpdateChapter = $mysqli->prepare('UPDATE manga_chapters SET updated_at=? WHERE id=?');
$stmtUpdateChapter->bind_param('si', $now, $chapterId);
$stmtUpdateChapter->execute();

$stmtUpdateManga = $mysqli->prepare('UPDATE mangas SET updated_at=? WHERE id=?');
$stmtUpdateManga->bind_param('si', $now, $mangaId);
$stmtUpdateManga->execute();

echo "Imported {$copied} halaman ke manga {$mangaId}, chapter {$chapterId}.\n";
