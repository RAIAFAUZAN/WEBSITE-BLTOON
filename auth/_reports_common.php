<?php
require_once __DIR__ . '/_groups_common.php';

function bltoon_report_category_map(): array
{
    return [
        'chapter' => 'Chapter',
        'title' => 'Title',
        'user' => 'User',
        'group' => 'Group',
        'author_artist' => 'Author/Artist',
        'post' => 'Post',
        'comment' => 'Comment',
    ];
}

function bltoon_report_reason_map(): array
{
    return [
        'chapter' => [
            'pages_out_of_order' => 'Pages out of order',
            'missing_pages' => 'Missing pages',
            'incorrect_or_duplicate_pages' => 'Incorrect or duplicate pages',
            'uploaded_on_wrong_manga' => 'Uploaded on wrong manga',
            'incorrect_or_missing_volume_number' => 'Incorrect or missing volume number',
            'incorrect_or_missing_chapter_title' => 'Incorrect or missing chapter title',
            'incorrect_chapter_number' => 'Incorrect chapter number',
            'incorrect_group' => 'Incorrect group',
            'official_release_raw' => 'Official release/Raw',
            'duplicate_upload_same_user_group' => 'Duplicate upload from same user/group',
            'group_lock_evasion' => 'Group lock evasion',
            'naming_rules_broken' => 'Naming rules broken',
            'images_not_loading' => 'Images not loading',
            'fake_spam_chapter' => 'Fake/Spam chapter',
            'other' => 'Other',
        ],
        'title' => [
            'incorrect_or_missing_volume_numbers' => 'Incorrect or missing volume numbers',
            'troll_entry' => 'Troll entry',
            'duplicate_entry' => 'Duplicate entry',
            'information_to_correct' => 'Information to correct',
            'other' => 'Other',
            'missing_cover_art' => 'Missing cover art',
            'vandalism' => 'Vandalism',
        ],
        'user' => [
            'offensive_profile' => 'Offensive username/biography/avatar',
            'spambot' => 'Spambot',
            'other' => 'Other',
        ],
        'group' => [
            'inactivity_request' => 'Inactivity request',
            'group_claim_request' => 'Group claim request',
            'troll_entry' => 'Troll entry',
            'information_to_correct' => 'Information to correct',
            'duplicate_entry' => 'Duplicate entry',
            'other' => 'Other',
        ],
        'author_artist' => [
            'troll_entry' => 'Troll entry',
            'duplicate_entry' => 'Duplicate entry',
            'information_to_correct' => 'Information to correct',
            'other' => 'Other',
        ],
        'post' => [
            'inappropriate_content' => 'Inappropriate content',
            'spam' => 'Spam',
        ],
        'comment' => [
            'inappropriate_content' => 'Inappropriate content',
            'harassment' => 'Harassment',
            'spam' => 'Spam',
        ],
    ];
}

function bltoon_report_status_map(): array
{
    return [
        'refused' => 'Refused',
        'waiting' => 'Waiting',
        'accepted' => 'Accepted',
        'autoresolved' => 'Autoresolved',
    ];
}

function bltoon_report_normalize_category(string $category): string
{
    $category = strtolower(trim($category));
    return array_key_exists($category, bltoon_report_category_map()) ? $category : '';
}

function bltoon_report_normalize_status(string $status): string
{
    $status = strtolower(trim($status));
    return array_key_exists($status, bltoon_report_status_map()) ? $status : '';
}

function bltoon_report_normalize_reason(string $category, string $reason): string
{
    $category = bltoon_report_normalize_category($category);
    if ($category === '') {
        return '';
    }

    $reason = strtolower(trim($reason));
    $map = bltoon_report_reason_map();
    return isset($map[$category][$reason]) ? $reason : '';
}

function bltoon_report_category_label(string $category): string
{
    $category = bltoon_report_normalize_category($category);
    $map = bltoon_report_category_map();
    return $category !== '' ? ($map[$category] ?? 'Unknown') : 'Any';
}

function bltoon_report_reason_label(string $category, string $reason): string
{
    $category = bltoon_report_normalize_category($category);
    if ($category === '') {
        return 'Any';
    }

    $reason = bltoon_report_normalize_reason($category, $reason);
    $map = bltoon_report_reason_map();
    return $reason !== '' ? ($map[$category][$reason] ?? 'Other') : 'Any';
}

function bltoon_report_status_label(string $status): string
{
    $status = bltoon_report_normalize_status($status);
    $map = bltoon_report_status_map();
    return $status !== '' ? ($map[$status] ?? 'Waiting') : 'Any';
}

function bltoon_reports_ensure_tables(mysqli $mysqli): void
{
    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS user_reports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            object_id VARCHAR(120) NULL,
            category VARCHAR(40) NOT NULL,
            reason VARCHAR(80) NOT NULL,
            status ENUM("waiting","accepted","refused","autoresolved") NOT NULL DEFAULT "waiting",
            details TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_user_reports_user (user_id),
            KEY idx_user_reports_category (category),
            KEY idx_user_reports_status (status),
            KEY idx_user_reports_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function bltoon_reports_fetch_total(mysqli $mysqli, int $userId, array $filters): int
{
    $sql = 'SELECT COUNT(*) AS total FROM user_reports WHERE user_id=?';
    $types = 'i';
    $params = [$userId];

    if (!empty($filters['object_id'])) {
        $sql .= ' AND object_id LIKE ?';
        $types .= 's';
        $params[] = '%' . $filters['object_id'] . '%';
    }
    if (!empty($filters['category'])) {
        $sql .= ' AND category=?';
        $types .= 's';
        $params[] = $filters['category'];
    }
    if (!empty($filters['reason'])) {
        $sql .= ' AND reason=?';
        $types .= 's';
        $params[] = $filters['reason'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND status=?';
        $types .= 's';
        $params[] = $filters['status'];
    }

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return (int)($row['total'] ?? 0);
}

function bltoon_reports_fetch_items(mysqli $mysqli, int $userId, array $filters, int $limit, int $offset): array
{
    $sql = 'SELECT id,user_id,object_id,category,reason,status,details,created_at,updated_at FROM user_reports WHERE user_id=?';
    $types = 'i';
    $params = [$userId];

    if (!empty($filters['object_id'])) {
        $sql .= ' AND object_id LIKE ?';
        $types .= 's';
        $params[] = '%' . $filters['object_id'] . '%';
    }
    if (!empty($filters['category'])) {
        $sql .= ' AND category=?';
        $types .= 's';
        $params[] = $filters['category'];
    }
    if (!empty($filters['reason'])) {
        $sql .= ' AND reason=?';
        $types .= 's';
        $params[] = $filters['reason'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND status=?';
        $types .= 's';
        $params[] = $filters['status'];
    }

    $sql .= ' ORDER BY updated_at DESC, created_at DESC, id DESC LIMIT ? OFFSET ?';
    $types .= 'ii';
    $params[] = $limit;
    $params[] = $offset;

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $items = [];
    while ($row = $res->fetch_assoc()) {
        $items[] = [
            'id' => (int)($row['id'] ?? 0),
            'object_id' => trim((string)($row['object_id'] ?? '')),
            'category' => bltoon_report_normalize_category((string)($row['category'] ?? '')),
            'reason' => strtolower(trim((string)($row['reason'] ?? ''))),
            'status' => bltoon_report_normalize_status((string)($row['status'] ?? '')),
            'details' => trim((string)($row['details'] ?? '')),
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    return $items;
}
