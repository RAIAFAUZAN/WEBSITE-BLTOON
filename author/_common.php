<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function author_restore_from_cookie(mysqli $mysqli): void
{
    if (!empty($_SESSION['user']) || empty($_COOKIE['remember_token'])) {
        return;
    }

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

function author_require_user(mysqli $mysqli): array
{
    author_restore_from_cookie($mysqli);

    if (empty($_SESSION['user'])) {
        header('Location: ../auth/login.php');
        exit;
    }

    if (($_SESSION['user']['role'] ?? '') !== 'author') {
        header('Location: ../home.html');
        exit;
    }

    return $_SESSION['user'];
}

function author_ensure_manga_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS mangas (
      id INT AUTO_INCREMENT PRIMARY KEY,
      author_id INT NOT NULL,
      title VARCHAR(255) NOT NULL,
      alternative_title VARCHAR(255) NOT NULL DEFAULT '',
      author_names VARCHAR(255) NOT NULL DEFAULT '',
      artist_names VARCHAR(255) NOT NULL DEFAULT '',
      genre VARCHAR(255) NOT NULL,
      cover_url VARCHAR(500) DEFAULT NULL,
      synopsis TEXT DEFAULT NULL,
      status ENUM('draft','released') NOT NULL DEFAULT 'draft',
      release_day VARCHAR(3) DEFAULT NULL,
      views_count INT NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      INDEX idx_mangas_author_id (author_id),
      INDEX idx_mangas_status (status),
      INDEX idx_mangas_release_day (release_day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);

    $columns = [];
    $res = $mysqli->query('SHOW COLUMNS FROM mangas');
    if ($res) {
        while ($col = $res->fetch_assoc()) {
            $columns[strtolower((string)$col['Field'])] = true;
        }
    }

    if (empty($columns['alternative_title'])) {
        $mysqli->query("ALTER TABLE mangas ADD COLUMN alternative_title VARCHAR(255) NOT NULL DEFAULT '' AFTER title");
    }
    if (empty($columns['author_names'])) {
        $mysqli->query("ALTER TABLE mangas ADD COLUMN author_names VARCHAR(255) NOT NULL DEFAULT '' AFTER alternative_title");
    }
    if (empty($columns['artist_names'])) {
        $mysqli->query("ALTER TABLE mangas ADD COLUMN artist_names VARCHAR(255) NOT NULL DEFAULT '' AFTER author_names");
    }
    if (empty($columns['views_count'])) {
        $mysqli->query('ALTER TABLE mangas ADD COLUMN views_count INT NOT NULL DEFAULT 0 AFTER status');
    }
    if (empty($columns['release_day'])) {
        $mysqli->query("ALTER TABLE mangas ADD COLUMN release_day VARCHAR(3) DEFAULT NULL AFTER status");
        $mysqli->query("ALTER TABLE mangas ADD INDEX idx_mangas_release_day (release_day)");
    }
}

function author_ensure_chapter_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS manga_chapters (
      id INT AUTO_INCREMENT PRIMARY KEY,
      manga_id INT NOT NULL,
      author_id INT NOT NULL,
      chapter_number VARCHAR(50) NOT NULL,
      chapter_title VARCHAR(255) NOT NULL,
      published_at DATETIME NOT NULL,
      views_count INT NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      UNIQUE KEY uniq_manga_chapter (manga_id, chapter_number),
      INDEX idx_chapter_manga (manga_id),
      INDEX idx_chapter_author (author_id),
      INDEX idx_chapter_published (published_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);
}

function author_ensure_chapter_pages_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS manga_chapter_pages (
      id INT AUTO_INCREMENT PRIMARY KEY,
      chapter_id INT NOT NULL,
      manga_id INT NOT NULL,
      author_id INT NOT NULL,
      page_number INT NOT NULL,
      image_path VARCHAR(500) NOT NULL,
      created_at DATETIME NOT NULL,
      UNIQUE KEY uniq_chapter_page_number (chapter_id, page_number),
      INDEX idx_chapter_pages_chapter (chapter_id),
      INDEX idx_chapter_pages_manga (manga_id),
      INDEX idx_chapter_pages_author (author_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);
}

function author_upload_error_message(int $errorCode): string
{
    switch ($errorCode) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Ukuran file terlalu besar untuk diupload.';
        case UPLOAD_ERR_PARTIAL:
            return 'Upload file terputus. Coba ulangi lagi.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Folder temporary upload di server tidak tersedia.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Server gagal menulis file upload.';
        case UPLOAD_ERR_EXTENSION:
            return 'Upload dibatalkan oleh ekstensi PHP server.';
        case UPLOAD_ERR_NO_FILE:
            return 'Belum ada file yang dipilih.';
        default:
            return 'Upload file gagal. Coba ulangi lagi.';
    }
}

function author_normalize_upload_entries(?array $files): array
{
    if (empty($files) || !isset($files['error'])) {
        return [];
    }

    if (!is_array($files['error'])) {
        return [[
            'name' => (string)($files['name'] ?? ''),
            'type' => (string)($files['type'] ?? ''),
            'tmp_name' => (string)($files['tmp_name'] ?? ''),
            'error' => (int)($files['error'] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'] ?? 0),
            'full_path' => (string)($files['full_path'] ?? ($files['name'] ?? '')),
        ]];
    }

    $entries = [];
    $total = count((array)$files['error']);
    for ($i = 0; $i < $total; $i++) {
        $entries[] = [
            'name' => (string)($files['name'][$i] ?? ''),
            'type' => (string)($files['type'][$i] ?? ''),
            'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
            'error' => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'][$i] ?? 0),
            'full_path' => (string)($files['full_path'][$i] ?? ($files['name'][$i] ?? '')),
        ];
    }

    return $entries;
}

function author_upload_entry_source_path(array $entry): string
{
    $fullPath = trim((string)($entry['full_path'] ?? ''));
    if ($fullPath !== '') {
        return str_replace('\\', '/', $fullPath);
    }

    $name = trim((string)($entry['name'] ?? ''));
    if ($name !== '') {
        return str_replace('\\', '/', $name);
    }

    return '';
}

function author_upload_entry_sort_key(array $entry): string
{
    $sourcePath = author_upload_entry_source_path($entry);
    if ($sourcePath === '') {
        return '';
    }

    $parts = array_values(array_filter(explode('/', $sourcePath), static function ($part): bool {
        return trim((string)$part) !== '';
    }));

    return implode('/', $parts);
}

function author_normalize_upload_order_key(string $path): string
{
    $path = trim(str_replace('\\', '/', $path));
    $parts = array_values(array_filter(explode('/', $path), static function ($part): bool {
        return trim((string)$part) !== '';
    }));

    return strtolower(implode('/', $parts));
}

function author_decode_chapter_pages_order(?string $raw): array
{
    $raw = trim((string)$raw);
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $order = [];
    foreach ($decoded as $item) {
        $path = author_normalize_upload_order_key((string)$item);
        if ($path !== '') {
            $order[] = $path;
        }
    }

    return array_values(array_unique($order));
}

function author_sort_chapter_upload_entries(array $entries, array $preferredOrder = []): array
{
    $rankByPath = [];
    $rankByName = [];
    $basenameCounts = [];

    foreach ($preferredOrder as $index => $path) {
        $rankByPath[$path] = $index;
        $basename = basename($path);
        $basenameCounts[$basename] = ($basenameCounts[$basename] ?? 0) + 1;
    }

    foreach ($preferredOrder as $index => $path) {
        $basename = basename($path);
        if (($basenameCounts[$basename] ?? 0) === 1) {
            $rankByName[$basename] = $index;
        }
    }

    usort($entries, static function (array $left, array $right) use ($rankByPath, $rankByName): int {
        $leftPath = author_normalize_upload_order_key(author_upload_entry_sort_key($left));
        $rightPath = author_normalize_upload_order_key(author_upload_entry_sort_key($right));
        $leftName = strtolower(basename(str_replace('\\', '/', (string)($left['name'] ?? ''))));
        $rightName = strtolower(basename(str_replace('\\', '/', (string)($right['name'] ?? ''))));

        $leftRank = $rankByPath[$leftPath] ?? ($rankByName[$leftName] ?? null);
        $rightRank = $rankByPath[$rightPath] ?? ($rankByName[$rightName] ?? null);

        if ($leftRank !== null || $rightRank !== null) {
            if ($leftRank === null) {
                return 1;
            }
            if ($rightRank === null) {
                return -1;
            }
            if ($leftRank !== $rightRank) {
                return $leftRank <=> $rightRank;
            }
        }

        $pathCompare = strnatcasecmp($leftPath, $rightPath);
        if ($pathCompare !== 0) {
            return $pathCompare;
        }

        return strnatcasecmp($leftName, $rightName);
    });

    return $entries;
}

function author_collect_upload_entries($files): array
{
    if (empty($files) || !is_array($files)) {
        return [];
    }

    if (isset($files['error'])) {
        return author_normalize_upload_entries($files);
    }

    $entries = [];
    foreach ($files as $bag) {
        if (!is_array($bag)) {
            continue;
        }

        if (isset($bag['error'])) {
            $entries = array_merge($entries, author_normalize_upload_entries($bag));
            continue;
        }

        if (
            isset($bag['name']) &&
            isset($bag['type']) &&
            isset($bag['tmp_name']) &&
            isset($bag['size']) &&
            isset($bag['error'])
        ) {
            $entries[] = [
                'name' => (string)$bag['name'],
                'type' => (string)$bag['type'],
                'tmp_name' => (string)$bag['tmp_name'],
                'error' => (int)$bag['error'],
                'size' => (int)$bag['size'],
                'full_path' => (string)($bag['full_path'] ?? $bag['name']),
            ];
        }
    }

    return $entries;
}

function author_is_local_chapter_page_path(string $path): bool
{
    return (bool)preg_match('#^uploads/chapters/[A-Za-z0-9_./-]+$#', $path);
}

function author_delete_local_chapter_page(string $imagePath): void
{
    $imagePath = trim($imagePath);
    if ($imagePath === '' || !author_is_local_chapter_page_path($imagePath)) {
        return;
    }

    $safeRelative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $imagePath);
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $safeRelative;

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }

    $uploadsRoot = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'chapters';
    $dir = dirname($fullPath);
    while (strpos($dir, $uploadsRoot) === 0 && is_dir($dir)) {
        $items = scandir($dir);
        if (!is_array($items) || count($items) > 2) {
            break;
        }
        @rmdir($dir);
        if ($dir === $uploadsRoot) {
            break;
        }
        $dir = dirname($dir);
    }
}

function author_delete_chapter_pages(mysqli $mysqli, int $chapterId, int $authorId = 0): void
{
    $imagePaths = [];
    if ($authorId > 0) {
        $stmt = $mysqli->prepare('SELECT image_path FROM manga_chapter_pages WHERE chapter_id=? AND author_id=?');
        $stmt->bind_param('ii', $chapterId, $authorId);
    } else {
        $stmt = $mysqli->prepare('SELECT image_path FROM manga_chapter_pages WHERE chapter_id=?');
        $stmt->bind_param('i', $chapterId);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $imagePaths[] = (string)($row['image_path'] ?? '');
    }

    if ($authorId > 0) {
        $stmtDelete = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND author_id=?');
        $stmtDelete->bind_param('ii', $chapterId, $authorId);
    } else {
        $stmtDelete = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=?');
        $stmtDelete->bind_param('i', $chapterId);
    }
    $stmtDelete->execute();

    foreach ($imagePaths as $imagePath) {
        author_delete_local_chapter_page($imagePath);
    }
}

function author_delete_manga_chapter_pages(mysqli $mysqli, int $mangaId, int $authorId = 0): void
{
    $imagePaths = [];
    if ($authorId > 0) {
        $stmt = $mysqli->prepare('SELECT image_path FROM manga_chapter_pages WHERE manga_id=? AND author_id=?');
        $stmt->bind_param('ii', $mangaId, $authorId);
    } else {
        $stmt = $mysqli->prepare('SELECT image_path FROM manga_chapter_pages WHERE manga_id=?');
        $stmt->bind_param('i', $mangaId);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $imagePaths[] = (string)($row['image_path'] ?? '');
    }

    if ($authorId > 0) {
        $stmtDelete = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE manga_id=? AND author_id=?');
        $stmtDelete->bind_param('ii', $mangaId, $authorId);
    } else {
        $stmtDelete = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE manga_id=?');
        $stmtDelete->bind_param('i', $mangaId);
    }
    $stmtDelete->execute();

    foreach ($imagePaths as $imagePath) {
        author_delete_local_chapter_page($imagePath);
    }
}

function author_store_chapter_pages_upload(mysqli $mysqli, int $mangaId, int $chapterId, int $authorId, $files, array $preferredOrder = []): array
{
    $entries = author_collect_upload_entries($files);
    if (!$entries) {
        return ['ok' => true, 'count' => 0, 'error' => ''];
    }

    $selected = [];
    foreach ($entries as $entry) {
        if ((int)($entry['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $selected[] = $entry;
    }

    if (!$selected) {
        return ['ok' => true, 'count' => 0, 'error' => ''];
    }

    $expectedCount = count($preferredOrder);
    $receivedCount = count($selected);
    $serverFileLimit = (int)ini_get('max_file_uploads');
    if ($expectedCount > $receivedCount && $serverFileLimit > 0 && $receivedCount >= $serverFileLimit) {
        return [
            'ok' => false,
            'count' => 0,
            'error' => 'Server hanya menerima ' . $receivedCount . ' dari ' . $expectedCount . ' halaman karena batas max_file_uploads PHP. Halaman tidak dirilis supaya chapter tidak terpotong. Coba ulangi dari halaman ini; upload besar akan dicicil otomatis.'
        ];
    }

    $selected = author_sort_chapter_upload_entries($selected, $preferredOrder);

    if (count($selected) > 120) {
        return ['ok' => false, 'count' => 0, 'error' => 'Maksimal 120 halaman per upload.'];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif'
    ];
    $maxSize = 8 * 1024 * 1024;

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'chapters' . DIRECTORY_SEPARATOR . 'manga_' . $mangaId . DIRECTORY_SEPARATOR . 'chapter_' . $chapterId;
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        return ['ok' => false, 'count' => 0, 'error' => 'Folder upload chapter tidak bisa dibuat.'];
    }

    $stmtMax = $mysqli->prepare('SELECT COALESCE(MAX(page_number), 0) AS max_page FROM manga_chapter_pages WHERE chapter_id=?');
    $stmtMax->bind_param('i', $chapterId);
    $stmtMax->execute();
    $maxRow = $stmtMax->get_result()->fetch_assoc();
    $nextPageNumber = (int)($maxRow['max_page'] ?? 0) + 1;

    $insert = $mysqli->prepare('INSERT INTO manga_chapter_pages (chapter_id, manga_id, author_id, page_number, image_path, created_at) VALUES (?, ?, ?, ?, ?, ?)');
    $savedPaths = [];
    $savedPageNumbers = [];
    $countSaved = 0;
    $now = date('Y-m-d H:i:s');

    foreach ($selected as $entry) {
        $errorCode = (int)($entry['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $pageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $pageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => author_upload_error_message($errorCode)];
        }

        $size = (int)($entry['size'] ?? 0);
        if ($size <= 0 || $size > $maxSize) {
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $pageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $pageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => 'Setiap halaman maksimal 8MB.'];
        }

        $tmpName = (string)($entry['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $pageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $pageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => 'Ada file chapter yang tidak valid.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpName);
        if (!isset($allowed[$mime])) {
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $pageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $pageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => 'Format halaman chapter harus JPG, PNG, WEBP, atau GIF.'];
        }

        try {
            $token = bin2hex(random_bytes(6));
        } catch (Throwable $e) {
            $token = uniqid('page_', true);
        }

        $filename = 'page_' . str_pad((string)$nextPageNumber, 4, '0', STR_PAD_LEFT) . '_' . preg_replace('/[^A-Za-z0-9_.-]/', '', (string)$token) . '.' . $allowed[$mime];
        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        $relativePath = 'uploads/chapters/manga_' . $mangaId . '/chapter_' . $chapterId . '/' . $filename;

        if (!move_uploaded_file($tmpName, $destPath)) {
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $pageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $pageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => 'Gagal menyimpan file halaman chapter.'];
        }

        $pageNumber = $nextPageNumber;
        $insert->bind_param('iiiiss', $chapterId, $mangaId, $authorId, $pageNumber, $relativePath, $now);
        if (!$insert->execute()) {
            @unlink($destPath);
            foreach ($savedPaths as $savedPath) {
                author_delete_local_chapter_page($savedPath);
            }
            if ($savedPageNumbers) {
                $stmtRollback = $mysqli->prepare('DELETE FROM manga_chapter_pages WHERE chapter_id=? AND page_number=?');
                foreach ($savedPageNumbers as $rollbackPageNumber) {
                    $stmtRollback->bind_param('ii', $chapterId, $rollbackPageNumber);
                    $stmtRollback->execute();
                }
            }
            return ['ok' => false, 'count' => 0, 'error' => 'Gagal menyimpan data halaman chapter ke database.'];
        }

        $savedPaths[] = $relativePath;
        $savedPageNumbers[] = $pageNumber;
        $countSaved++;
        $nextPageNumber++;
    }

    return ['ok' => true, 'count' => $countSaved, 'error' => ''];
}

function author_ensure_comment_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS manga_comments (
      id INT AUTO_INCREMENT PRIMARY KEY,
      manga_id INT NOT NULL,
      user_id INT NULL,
      user_name VARCHAR(120) NOT NULL,
      comment_text TEXT NOT NULL,
      parent_id INT NULL,
      status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
      created_at DATETIME NOT NULL,
      INDEX idx_comment_manga (manga_id),
      INDEX idx_comment_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);
}

function author_ensure_comment_vote_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS manga_comment_votes (
      id INT AUTO_INCREMENT PRIMARY KEY,
      comment_id INT NOT NULL,
      user_id INT NOT NULL,
      vote_value TINYINT NOT NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      UNIQUE KEY uniq_comment_user_vote (comment_id, user_id),
      INDEX idx_comment_vote_comment (comment_id),
      INDEX idx_comment_vote_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);
}

function author_redirect(string $message, string $type = 'success'): void
{
    header('Location: index.php?msg=' . rawurlencode($message) . '&msg_type=' . rawurlencode($type));
    exit;
}

function author_redirect_to_chapters(int $mangaId, string $message, string $type = 'success'): void
{
    header('Location: chapters.php?manga_id=' . (int)$mangaId . '&msg=' . rawurlencode($message) . '&msg_type=' . rawurlencode($type));
    exit;
}

function author_is_local_cover_path(string $path): bool
{
    return (bool)preg_match('#^uploads/covers/[A-Za-z0-9_.-]+$#', $path);
}

function author_cover_src(?string $coverUrl): string
{
    $coverUrl = trim((string)$coverUrl);
    if ($coverUrl === '') {
        return '';
    }

    if (
        preg_match('#^(https?:)?//#i', $coverUrl) ||
        strpos($coverUrl, 'data:') === 0 ||
        strpos($coverUrl, '/') === 0
    ) {
        return $coverUrl;
    }

    return '../' . ltrim($coverUrl, '/');
}

function author_delete_local_cover(?string $coverUrl): void
{
    $coverUrl = trim((string)$coverUrl);
    if ($coverUrl === '' || !author_is_local_cover_path($coverUrl)) {
        return;
    }

    $safeRelative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $coverUrl);
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $safeRelative;

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function author_store_cover_upload(?array $file): array
{
    if (empty($file) || !isset($file['error'])) {
        return ['ok' => true, 'path' => null, 'error' => ''];
    }

    if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => ''];
    }

    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload cover gagal. Coba ulangi.'];
    }

    $maxSize = 3 * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxSize) {
        return ['ok' => false, 'path' => null, 'error' => 'Ukuran cover maksimal 3MB.'];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'path' => null, 'error' => 'File upload tidak valid.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpName);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif'
    ];

    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Format cover harus JPG, PNG, WEBP, atau GIF.'];
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'covers';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Folder upload tidak bisa dibuat.'];
    }

    try {
        $token = bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        $token = uniqid('cover_', true);
    }

    $filename = 'cover_' . date('Ymd_His') . '_' . preg_replace('/[^A-Za-z0-9_.-]/', '', $token) . '.' . $allowed[$mime];
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal menyimpan file cover.'];
    }

    return ['ok' => true, 'path' => 'uploads/covers/' . $filename, 'error' => ''];
}
