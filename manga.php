<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/author/_common.php';
require_once __DIR__ . '/auth/_library_common.php';

author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_comment_table($mysqli);
author_ensure_comment_vote_table($mysqli);
bltoon_library_ensure_tables($mysqli);

function manga_cover_src(?string $coverUrl): string
{
    $coverUrl = trim((string)$coverUrl);
    if ($coverUrl === '') {
        return 'https://placehold.co/420x580/jpg?text=No+Cover';
    }

    if (
        preg_match('#^(https?:)?//#i', $coverUrl) ||
        strpos($coverUrl, 'data:') === 0 ||
        strpos($coverUrl, '/') === 0
    ) {
        return $coverUrl;
    }

    return ltrim($coverUrl, '/');
}

function manga_fmt_datetime(?string $raw): string
{
    $text = trim((string)$raw);
    if ($text === '') {
        return '-';
    }

    $ts = strtotime($text);
    if ($ts === false) {
        return $text;
    }

    return date('d M Y, H:i', $ts);
}

function manga_split_names(?string $raw): array
{
    $text = trim((string)$raw);
    if ($text === '') {
        return [];
    }

    $parts = preg_split('/\s*,\s*/', $text);
    if (!is_array($parts)) {
        return [];
    }

    $items = [];
    foreach ($parts as $part) {
        $name = trim((string)$part);
        if ($name === '') {
            continue;
        }
        $items[] = $name;
    }

    return array_values(array_unique($items));
}

function manga_user_columns(mysqli $mysqli): array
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

function manga_media_src(?string $path): string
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

    return ltrim($path, '/');
}

function manga_comment_redirect(int $mangaId, string $flash = '', string $anchor = 'comments'): void
{
    $location = 'manga.php?id=' . $mangaId;
    if ($flash !== '') {
        $location .= '&cm=' . rawurlencode($flash);
    }
    if ($anchor !== '') {
        $location .= '#' . rawurlencode($anchor);
    }

    header('Location: ' . $location);
    exit;
}

function manga_library_redirect(int $mangaId, string $flash = '', string $anchor = 'library-panel'): void
{
    $location = 'manga.php?id=' . $mangaId;
    if ($flash !== '') {
        $location .= '&lb=' . rawurlencode($flash);
    }
    if ($anchor !== '') {
        $location .= '#' . rawurlencode($anchor);
    }

    header('Location: ' . $location);
    exit;
}

function manga_comment_initial(string $userName): string
{
    $name = trim($userName);
    if ($name === '') {
        return 'U';
    }

    $initial = strtoupper(substr($name, 0, 1));
    return $initial !== '' ? $initial : 'U';
}

function manga_comment_handle(string $userName): string
{
    $name = preg_replace('/\s+/', '', trim($userName));
    return '@' . ($name !== '' ? $name : 'User');
}

function manga_comment_text_is_valid(string $text): bool
{
    return trim($text) !== '';
}

function manga_can_manage_comment(array $comment, int $viewerId, string $viewerRole, int $mangaAuthorId, bool $isLoggedIn): bool
{
    if (!$isLoggedIn) {
        return false;
    }

    $commentOwnerId = (int)($comment['user_id'] ?? 0);

    return
        $viewerRole === 'admin' ||
        ($viewerId > 0 && $viewerId === $commentOwnerId) ||
        ($viewerId > 0 && $viewerId === $mangaAuthorId);
}

function manga_render_comment_items(array $groupedComments, int $parentId, array $context): void
{
    if (empty($groupedComments[$parentId])) {
        return;
    }

    $lookup = $context['lookup'] ?? [];
    $viewerId = (int)($context['viewerId'] ?? 0);
    $viewerRole = (string)($context['viewerRole'] ?? 'guest');
    $mangaAuthorId = (int)($context['mangaAuthorId'] ?? 0);
    $isLoggedIn = !empty($context['isLoggedIn']);
    $replyDepth = (int)($context['depth'] ?? 0);

    foreach ($groupedComments[$parentId] as $cm) {
        $commentId = (int)($cm['id'] ?? 0);
        $commentUserName = trim((string)($cm['user_name'] ?? 'User'));
        $commentHandle = manga_comment_handle($commentUserName);
        $commentInitial = manga_comment_initial($commentUserName);
        $commentAvatarSrc = manga_media_src((string)($cm['avatar_url'] ?? ''));
        $canManageComment = manga_can_manage_comment($cm, $viewerId, $viewerRole, $mangaAuthorId, $isLoggedIn);
        $viewerVote = (int)($cm['viewer_vote'] ?? 0);
        $likesCount = (int)($cm['likes_count'] ?? 0);
        $dislikesCount = (int)($cm['dislikes_count'] ?? 0);
        $children = $groupedComments[$commentId] ?? [];
        $replyCount = count($children);
        $replyingToName = '';
        if ($parentId > 0 && isset($lookup[$parentId])) {
            $replyingToName = manga_comment_handle((string)($lookup[$parentId]['user_name'] ?? 'User'));
        }
        ?>
        <article
          class="comment-item<?php echo $parentId > 0 ? ' is-reply' : ''; ?>"
          id="comment-<?php echo $commentId; ?>"
          data-comment-item="<?php echo $commentId; ?>"
          data-comment-depth="<?php echo $replyDepth; ?>"
        >
          <div class="comment-head">
            <span class="comment-avatar">
              <?php if ($commentAvatarSrc !== ''): ?>
                <img src="<?php echo htmlspecialchars($commentAvatarSrc); ?>" alt="<?php echo htmlspecialchars($commentUserName); ?>" />
              <?php else: ?>
                <?php echo htmlspecialchars($commentInitial); ?>
              <?php endif; ?>
            </span>
            <div class="comment-body">
              <div class="comment-head-main">
                <div class="comment-userline">
                  <span class="comment-name"><?php echo htmlspecialchars($commentHandle); ?></span>
                  <span class="comment-time"><?php echo htmlspecialchars(manga_fmt_datetime((string)($cm['created_at'] ?? ''))); ?></span>
                </div>
                <?php if ($canManageComment): ?>
                  <div class="comment-actions">
                    <button
                      type="button"
                      class="comment-menu-toggle"
                      data-comment-menu-toggle="<?php echo $commentId; ?>"
                      aria-expanded="false"
                      aria-label="Menu komentar"
                    >
                      &#8942;
                    </button>
                    <div class="comment-menu d-none" data-comment-menu="<?php echo $commentId; ?>">
                      <button
                        type="button"
                        class="comment-menu-item"
                        data-comment-edit-toggle="<?php echo $commentId; ?>"
                      >
                        Edit
                      </button>
                      <form method="post" onsubmit="return confirm('Hapus komentar ini?');">
                        <input type="hidden" name="action" value="comment_delete" />
                        <input type="hidden" name="comment_id" value="<?php echo $commentId; ?>" />
                        <button class="comment-menu-item danger" type="submit">Hapus</button>
                      </form>
                    </div>
                  </div>
                <?php endif; ?>
              </div>

              <?php if ($replyingToName !== ''): ?>
                <div class="comment-replying-to">Membalas <?php echo htmlspecialchars($replyingToName); ?></div>
              <?php endif; ?>

              <div class="comment-text" data-comment-text="<?php echo $commentId; ?>"><?php echo htmlspecialchars((string)($cm['comment_text'] ?? '')); ?></div>

              <div class="comment-social" aria-label="Comment actions">
                <?php if ($isLoggedIn): ?>
                  <form method="post" class="comment-vote-form">
                    <input type="hidden" name="action" value="comment_vote" />
                    <input type="hidden" name="comment_id" value="<?php echo $commentId; ?>" />
                    <input type="hidden" name="vote_type" value="like" />
                    <button
                      type="submit"
                      class="comment-social-btn<?php echo $viewerVote === 1 ? ' is-active' : ''; ?>"
                    >
                      Suka
                    </button>
                  </form>
                <?php else: ?>
                  <span class="comment-social-btn is-static">Suka</span>
                <?php endif; ?>
                <span class="comment-social-count"><?php echo $likesCount; ?></span>

                <?php if ($isLoggedIn): ?>
                  <form method="post" class="comment-vote-form">
                    <input type="hidden" name="action" value="comment_vote" />
                    <input type="hidden" name="comment_id" value="<?php echo $commentId; ?>" />
                    <input type="hidden" name="vote_type" value="dislike" />
                    <button
                      type="submit"
                      class="comment-social-btn<?php echo $viewerVote === -1 ? ' is-active dislike' : ''; ?>"
                    >
                      Tidak suka
                    </button>
                  </form>
                <?php else: ?>
                  <span class="comment-social-btn is-static">Tidak suka</span>
                <?php endif; ?>
                <span class="comment-social-count"><?php echo $dislikesCount; ?></span>

                <?php if ($isLoggedIn): ?>
                  <button type="button" class="comment-reply-btn" data-comment-reply-toggle="<?php echo $commentId; ?>">
                    Balas
                  </button>
                <?php else: ?>
                  <a class="comment-reply-btn is-link" href="auth/login.php">Balas</a>
                <?php endif; ?>

                <?php if ($replyCount > 0): ?>
                  <span class="comment-reply-count"><?php echo $replyCount; ?> balasan</span>
                <?php endif; ?>
              </div>

              <?php if ($isLoggedIn): ?>
                <form method="post" class="comment-reply-form d-none" data-comment-reply-form="<?php echo $commentId; ?>">
                  <input type="hidden" name="action" value="comment_reply" />
                  <input type="hidden" name="parent_id" value="<?php echo $commentId; ?>" />
                  <textarea name="comment_reply_text" class="form-control" placeholder="Tulis balasanmu..." required></textarea>
                  <div class="comment-edit-actions">
                    <button class="comment-mini-btn save" type="submit">Kirim Balasan</button>
                    <button
                      type="button"
                      class="comment-mini-btn cancel"
                      data-comment-reply-cancel="<?php echo $commentId; ?>"
                    >
                      Batal
                    </button>
                  </div>
                </form>
              <?php endif; ?>

              <?php if ($canManageComment): ?>
                <form method="post" class="comment-edit-form d-none" data-comment-edit-form="<?php echo $commentId; ?>">
                  <input type="hidden" name="action" value="comment_edit" />
                  <input type="hidden" name="comment_id" value="<?php echo $commentId; ?>" />
                  <textarea name="comment_text_edit" class="form-control" required><?php echo htmlspecialchars((string)($cm['comment_text'] ?? '')); ?></textarea>
                  <div class="comment-edit-actions">
                    <button class="comment-mini-btn save" type="submit">Simpan</button>
                    <button
                      type="button"
                      class="comment-mini-btn cancel"
                      data-comment-edit-cancel="<?php echo $commentId; ?>"
                    >
                      Batal
                    </button>
                  </div>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </article>
        <?php if ($replyCount > 0): ?>
          <div class="comment-replies" data-comment-replies="<?php echo $commentId; ?>">
            <?php
              $childContext = $context;
              $childContext['depth'] = $replyDepth + 1;
              manga_render_comment_items($groupedComments, $commentId, $childContext);
            ?>
          </div>
        <?php endif; ?>
        <?php
    }
}

function manga_collect_comment_thread_ids(mysqli $mysqli, int $mangaId, int $rootCommentId): array
{
    if ($rootCommentId <= 0) {
        return [];
    }

    $allIds = [$rootCommentId => true];
    $pending = [$rootCommentId];

    while (!empty($pending)) {
        $safePending = array_map('intval', $pending);
        $inClause = implode(',', $safePending);
        $result = $mysqli->query(
            'SELECT id FROM manga_comments WHERE manga_id=' . (int)$mangaId . ' AND parent_id IN (' . $inClause . ')'
        );
        if (!$result) {
            break;
        }

        $nextPending = [];
        while ($row = $result->fetch_assoc()) {
            $childId = (int)($row['id'] ?? 0);
            if ($childId > 0 && !isset($allIds[$childId])) {
                $allIds[$childId] = true;
                $nextPending[] = $childId;
            }
        }

        $pending = $nextPending;
    }

    return array_map('intval', array_keys($allIds));
}
$mangaId = (int)($_GET['id'] ?? 0);
if ($mangaId <= 0) {
    http_response_code(404);
    echo 'Manga tidak ditemukan';
    exit;
}

$currentUser = $_SESSION['user'] ?? null;
$isLoggedIn = !empty($currentUser);
$viewerId = (int)($currentUser['id'] ?? 0);
$viewerRole = (string)($currentUser['role'] ?? 'guest');
$viewerName = trim((string)($currentUser['user_name'] ?? 'Guest'));
$userColumns = manga_user_columns($mysqli);
$hasAvatarColumn = !empty($userColumns['avatar_url']);
$viewerAvatarSrc = '';

if ($isLoggedIn && $hasAvatarColumn) {
    $stmtViewerAvatar = $mysqli->prepare('SELECT avatar_url FROM users WHERE id=? LIMIT 1');
    if ($stmtViewerAvatar) {
        $stmtViewerAvatar->bind_param('i', $viewerId);
        $stmtViewerAvatar->execute();
        $viewerAvatarRow = $stmtViewerAvatar->get_result()->fetch_assoc();
        $viewerAvatarSrc = manga_media_src((string)($viewerAvatarRow['avatar_url'] ?? ''));
    }
}

$commentErr = '';
$commentMsg = '';
$commentFlash = (string)($_GET['cm'] ?? '');
$libraryErr = '';
$libraryMsg = '';
$libraryFlash = (string)($_GET['lb'] ?? '');
if ($commentFlash === 'posted') {
    $commentMsg = 'Komentar berhasil dikirim.';
} elseif ($commentFlash === 'replied') {
    $commentMsg = 'Balasan berhasil dikirim.';
} elseif ($commentFlash === 'updated') {
    $commentMsg = 'Komentar berhasil diperbarui.';
} elseif ($commentFlash === 'deleted') {
    $commentMsg = 'Komentar berhasil dihapus.';
} elseif ($commentFlash === 'reacted') {
    $commentMsg = 'Reaksi komentar berhasil diperbarui.';
}

if ($libraryFlash === 'saved') {
    $libraryMsg = 'Status library berhasil disimpan.';
} elseif ($libraryFlash === 'removed') {
    $libraryMsg = 'Manga berhasil dihapus dari library.';
} elseif ($libraryFlash === 'updated') {
    $libraryMsg = 'Status library berhasil diperbarui.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');

    if ($postAction === 'library_save') {
        if (!$isLoggedIn) {
            $libraryErr = 'Silakan login untuk menyimpan manga ke library.';
        } else {
            $libraryStatus = bltoon_library_normalize_status((string)($_POST['library_status'] ?? 'reading'));
            $stmtCheckLibraryManga = $mysqli->prepare('SELECT id FROM mangas WHERE id=? LIMIT 1');
            if (!$stmtCheckLibraryManga) {
                $libraryErr = 'Library belum bisa dipakai saat ini.';
            } else {
                $stmtCheckLibraryManga->bind_param('i', $mangaId);
                $stmtCheckLibraryManga->execute();
                $libraryManga = $stmtCheckLibraryManga->get_result()->fetch_assoc();

                if (!$libraryManga) {
                    $libraryErr = 'Manga tidak ditemukan untuk disimpan ke library.';
                } else {
                    $existingLibraryEntry = bltoon_library_get_entry($mysqli, $viewerId, $mangaId);
                    if (bltoon_library_set_status($mysqli, $viewerId, $mangaId, $libraryStatus)) {
                        manga_library_redirect($mangaId, $existingLibraryEntry ? 'updated' : 'saved', 'library-panel');
                    }
                    $libraryErr = 'Status library gagal disimpan.';
                }
            }
        }
    } elseif ($postAction === 'library_remove') {
        if (!$isLoggedIn) {
            $libraryErr = 'Silakan login untuk menghapus manga dari library.';
        } else {
            if (bltoon_library_remove($mysqli, $viewerId, $mangaId)) {
                manga_library_redirect($mangaId, 'removed', 'library-panel');
            }
            $libraryErr = 'Manga gagal dihapus dari library.';
        }
    } elseif ($postAction === 'comment') {
        if (!$isLoggedIn) {
            $commentErr = 'Silakan login untuk menulis komentar.';
        } else {
            $commentText = trim((string)($_POST['comment_text'] ?? ''));
            if (!manga_comment_text_is_valid($commentText)) {
                $commentErr = 'Komentar tidak boleh kosong.';
            } else {
                $now = date('Y-m-d H:i:s');
                $stmtAddComment = $mysqli->prepare('INSERT INTO manga_comments (manga_id, user_id, user_name, comment_text, parent_id, status, created_at) VALUES (?, ?, ?, ?, NULL, "visible", ?)');
                $stmtAddComment->bind_param('iisss', $mangaId, $viewerId, $viewerName, $commentText, $now);
                $stmtAddComment->execute();

                manga_comment_redirect($mangaId, 'posted', 'comments');
            }
        }
    } elseif ($postAction === 'comment_reply') {
        if (!$isLoggedIn) {
            $commentErr = 'Silakan login untuk membalas komentar.';
        } else {
            $parentId = (int)($_POST['parent_id'] ?? 0);
            $replyText = trim((string)($_POST['comment_reply_text'] ?? ''));

            if ($parentId <= 0) {
                $commentErr = 'Komentar yang ingin dibalas tidak valid.';
            } elseif (!manga_comment_text_is_valid($replyText)) {
                $commentErr = 'Balasan tidak boleh kosong.';
            } else {
                $stmtCheckParent = $mysqli->prepare('SELECT id FROM manga_comments WHERE id=? AND manga_id=? AND status="visible" LIMIT 1');
                $stmtCheckParent->bind_param('ii', $parentId, $mangaId);
                $stmtCheckParent->execute();
                $parent = $stmtCheckParent->get_result()->fetch_assoc();

                if (!$parent) {
                    $commentErr = 'Komentar yang ingin dibalas tidak ditemukan.';
                } else {
                    $now = date('Y-m-d H:i:s');
                    $stmtAddReply = $mysqli->prepare('INSERT INTO manga_comments (manga_id, user_id, user_name, comment_text, parent_id, status, created_at) VALUES (?, ?, ?, ?, ?, "visible", ?)');
                    $stmtAddReply->bind_param('iissis', $mangaId, $viewerId, $viewerName, $replyText, $parentId, $now);
                    $stmtAddReply->execute();

                    manga_comment_redirect($mangaId, 'replied', 'comment-' . $parentId);
                }
            }
        }
    } elseif ($postAction === 'comment_vote') {
        if (!$isLoggedIn) {
            $commentErr = 'Silakan login untuk memberi reaksi pada komentar.';
        } else {
            $commentId = (int)($_POST['comment_id'] ?? 0);
            $voteType = (string)($_POST['vote_type'] ?? '');
            $voteValue = 0;
            if ($voteType === 'like') {
                $voteValue = 1;
            } elseif ($voteType === 'dislike') {
                $voteValue = -1;
            }

            if ($commentId <= 0 || $voteValue === 0) {
                $commentErr = 'Reaksi komentar tidak valid.';
            } else {
                $stmtCheckComment = $mysqli->prepare('SELECT id FROM manga_comments WHERE id=? AND manga_id=? AND status="visible" LIMIT 1');
                $stmtCheckComment->bind_param('ii', $commentId, $mangaId);
                $stmtCheckComment->execute();
                $existingComment = $stmtCheckComment->get_result()->fetch_assoc();

                if (!$existingComment) {
                    $commentErr = 'Komentar tidak ditemukan.';
                } else {
                    $stmtVote = $mysqli->prepare('SELECT id,vote_value FROM manga_comment_votes WHERE comment_id=? AND user_id=? LIMIT 1');
                    $stmtVote->bind_param('ii', $commentId, $viewerId);
                    $stmtVote->execute();
                    $existingVote = $stmtVote->get_result()->fetch_assoc();

                    if ($existingVote && (int)($existingVote['vote_value'] ?? 0) === $voteValue) {
                        $stmtDeleteVote = $mysqli->prepare('DELETE FROM manga_comment_votes WHERE id=? LIMIT 1');
                        $voteId = (int)$existingVote['id'];
                        $stmtDeleteVote->bind_param('i', $voteId);
                        $stmtDeleteVote->execute();
                    } elseif ($existingVote) {
                        $now = date('Y-m-d H:i:s');
                        $stmtUpdateVote = $mysqli->prepare('UPDATE manga_comment_votes SET vote_value=?, updated_at=? WHERE id=? LIMIT 1');
                        $voteId = (int)$existingVote['id'];
                        $stmtUpdateVote->bind_param('isi', $voteValue, $now, $voteId);
                        $stmtUpdateVote->execute();
                    } else {
                        $now = date('Y-m-d H:i:s');
                        $stmtInsertVote = $mysqli->prepare('INSERT INTO manga_comment_votes (comment_id, user_id, vote_value, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
                        $stmtInsertVote->bind_param('iiiss', $commentId, $viewerId, $voteValue, $now, $now);
                        $stmtInsertVote->execute();
                    }

                    manga_comment_redirect($mangaId, 'reacted', 'comment-' . $commentId);
                }
            }
        }
    } elseif ($postAction === 'comment_edit' || $postAction === 'comment_delete') {
        if (!$isLoggedIn) {
            $commentErr = 'Silakan login untuk mengelola komentar.';
        } else {
            $commentId = (int)($_POST['comment_id'] ?? 0);
            if ($commentId <= 0) {
                $commentErr = 'Komentar tidak valid.';
            } else {
                $stmtCheckComment = $mysqli->prepare('SELECT c.id,c.user_id,c.status,m.author_id FROM manga_comments c INNER JOIN mangas m ON m.id=c.manga_id WHERE c.id=? AND c.manga_id=? LIMIT 1');
                $stmtCheckComment->bind_param('ii', $commentId, $mangaId);
                $stmtCheckComment->execute();
                $rowComment = $stmtCheckComment->get_result()->fetch_assoc();

                if (!$rowComment || (string)($rowComment['status'] ?? '') !== 'visible') {
                    $commentErr = 'Komentar tidak ditemukan.';
                } else {
                    $commentOwnerId = (int)($rowComment['user_id'] ?? 0);
                    $mangaAuthorId = (int)($rowComment['author_id'] ?? 0);
                    $canManageComment =
                        $viewerRole === 'admin' ||
                        ($viewerId > 0 && $viewerId === $commentOwnerId) ||
                        ($viewerId > 0 && $viewerId === $mangaAuthorId);

                    if (!$canManageComment) {
                        $commentErr = 'Kamu tidak punya izin untuk mengubah komentar ini.';
                    } elseif ($postAction === 'comment_edit') {
                        $commentTextEdit = trim((string)($_POST['comment_text_edit'] ?? ''));
                        if (!manga_comment_text_is_valid($commentTextEdit)) {
                            $commentErr = 'Komentar tidak boleh kosong.';
                        } else {
                            $stmtUpdateComment = $mysqli->prepare('UPDATE manga_comments SET comment_text=? WHERE id=? AND manga_id=?');
                            $stmtUpdateComment->bind_param('sii', $commentTextEdit, $commentId, $mangaId);
                            $stmtUpdateComment->execute();

                            manga_comment_redirect($mangaId, 'updated', 'comment-' . $commentId);
                        }
                    } else {
                        $threadIds = manga_collect_comment_thread_ids($mysqli, $mangaId, $commentId);
                        if (!$threadIds) {
                            $threadIds = [$commentId];
                        }
                        $idList = implode(',', array_map('intval', $threadIds));
                        $mysqli->query(
                            'UPDATE manga_comments SET status="hidden" WHERE manga_id=' . (int)$mangaId . ' AND id IN (' . $idList . ')'
                        );

                        manga_comment_redirect($mangaId, 'deleted', 'comments');
                    }
                }
            }
        }
    }
}
if ($viewerRole === 'admin') {
    $stmtManga = $mysqli->prepare('SELECT m.id,m.author_id,m.title,m.alternative_title,m.author_names,m.artist_names,m.genre,m.cover_url,m.synopsis,m.status,m.views_count,m.created_at,m.updated_at,u.user_name AS author_name FROM mangas m LEFT JOIN users u ON u.id=m.author_id WHERE m.id=? LIMIT 1');
    $stmtManga->bind_param('i', $mangaId);
} elseif ($viewerRole === 'author') {
    $stmtManga = $mysqli->prepare('SELECT m.id,m.author_id,m.title,m.alternative_title,m.author_names,m.artist_names,m.genre,m.cover_url,m.synopsis,m.status,m.views_count,m.created_at,m.updated_at,u.user_name AS author_name FROM mangas m LEFT JOIN users u ON u.id=m.author_id WHERE m.id=? AND (m.status="released" OR m.author_id=?) LIMIT 1');
    $stmtManga->bind_param('ii', $mangaId, $viewerId);
} else {
    $stmtManga = $mysqli->prepare('SELECT m.id,m.author_id,m.title,m.alternative_title,m.author_names,m.artist_names,m.genre,m.cover_url,m.synopsis,m.status,m.views_count,m.created_at,m.updated_at,u.user_name AS author_name FROM mangas m LEFT JOIN users u ON u.id=m.author_id WHERE m.id=? AND m.status="released" LIMIT 1');
    $stmtManga->bind_param('i', $mangaId);
}

$stmtManga->execute();
$manga = $stmtManga->get_result()->fetch_assoc();

if (!$manga) {
    http_response_code(404);
    echo 'Manga tidak ditemukan atau belum dirilis.';
    exit;
}

$shouldIncreaseView = ($_SERVER['REQUEST_METHOD'] !== 'POST') && ($commentFlash === '') && ($libraryFlash === '');
if ($shouldIncreaseView) {
    $stmtView = $mysqli->prepare('UPDATE mangas SET views_count = views_count + 1, updated_at = updated_at WHERE id=?');
    $stmtView->bind_param('i', $mangaId);
    $stmtView->execute();
    $manga['views_count'] = (int)($manga['views_count'] ?? 0) + 1;
}

$chapters = [];
$stmtCh = $mysqli->prepare('SELECT id, chapter_number, chapter_title, published_at, views_count FROM manga_chapters WHERE manga_id=? ORDER BY published_at DESC, id DESC');
$stmtCh->bind_param('i', $mangaId);
$stmtCh->execute();
$resCh = $stmtCh->get_result();
while ($row = $resCh->fetch_assoc()) {
    $chapters[] = $row;
}

$comments = [];
$commentAvatarSelect = $hasAvatarColumn
    ? ', MAX(COALESCE(u.avatar_url, "")) AS avatar_url'
    : ', "" AS avatar_url';
$commentAvatarJoin = $hasAvatarColumn
    ? 'LEFT JOIN users u ON u.id = c.user_id'
    : '';
$stmtComment = $mysqli->prepare('
    SELECT
      c.id,
      c.user_id,
      c.user_name,
      c.comment_text,
      c.parent_id,
      c.created_at,
      ' . trim($commentAvatarSelect, ', ') . ',
      COALESCE(SUM(CASE WHEN v.vote_value = 1 THEN 1 ELSE 0 END), 0) AS likes_count,
      COALESCE(SUM(CASE WHEN v.vote_value = -1 THEN 1 ELSE 0 END), 0) AS dislikes_count,
      COALESCE(MAX(CASE WHEN v.user_id = ? THEN v.vote_value ELSE 0 END), 0) AS viewer_vote
    FROM manga_comments c
    ' . $commentAvatarJoin . '
    LEFT JOIN manga_comment_votes v ON v.comment_id = c.id
    WHERE c.manga_id = ? AND c.status = "visible"
    GROUP BY c.id, c.user_id, c.user_name, c.comment_text, c.parent_id, c.created_at
    ORDER BY c.created_at ASC, c.id ASC
');
$stmtComment->bind_param('ii', $viewerId, $mangaId);
$stmtComment->execute();
$resComment = $stmtComment->get_result();
while ($row = $resComment->fetch_assoc()) {
    $comments[] = $row;
}

$commentLookup = [];
$groupedComments = [0 => []];
foreach ($comments as $row) {
    $row['id'] = (int)($row['id'] ?? 0);
    $row['user_id'] = (int)($row['user_id'] ?? 0);
    $row['parent_id'] = (int)($row['parent_id'] ?? 0);
    $row['likes_count'] = (int)($row['likes_count'] ?? 0);
    $row['dislikes_count'] = (int)($row['dislikes_count'] ?? 0);
    $row['viewer_vote'] = (int)($row['viewer_vote'] ?? 0);
    $commentLookup[$row['id']] = $row;
}
foreach ($commentLookup as $row) {
    $parentId = (int)($row['parent_id'] ?? 0);
    if ($parentId <= 0 || !isset($commentLookup[$parentId])) {
        $parentId = 0;
    }
    if (!isset($groupedComments[$parentId])) {
        $groupedComments[$parentId] = [];
    }
    $groupedComments[$parentId][] = $row;
}

$libraryStatusMap = bltoon_library_status_map();
$libraryEntry = $isLoggedIn ? bltoon_library_get_entry($mysqli, $viewerId, $mangaId) : null;
$currentLibraryStatus = $libraryEntry
    ? bltoon_library_normalize_status((string)($libraryEntry['library_status'] ?? 'reading'))
    : 'reading';
$currentLibraryLabel = $libraryEntry
    ? bltoon_library_status_label($currentLibraryStatus)
    : 'Belum masuk library';

$genres = array_values(array_filter(array_map('trim', explode(',', (string)($manga['genre'] ?? '')))));
$authorList = manga_split_names((string)($manga['author_names'] ?? ''));
if (!$authorList) {
    $fallbackAuthor = trim((string)($manga['author_name'] ?? ''));
    $authorList = $fallbackAuthor !== '' ? [$fallbackAuthor] : ['Unknown'];
}
$artistList = manga_split_names((string)($manga['artist_names'] ?? ''));
if (!$artistList) {
    $artistList = $authorList;
}
$authorInline = implode(', ', $authorList);
$summary = trim((string)($manga['synopsis'] ?? ''));
if ($summary === '') {
    $summary = 'Sinopsis belum diisi oleh author.';
}
$coverSrc = manga_cover_src((string)($manga['cover_url'] ?? ''));

$chapterCount = count($chapters);
$latestChapter = $chapterCount > 0 ? $chapters[0] : null;
$statusRaw = strtolower((string)($manga['status'] ?? ''));
$statusLabel = $statusRaw === '' ? 'Unknown' : ucfirst($statusRaw);
$statusClass = 'is-unknown';
if ($statusRaw === 'released') {
    $statusClass = 'is-released';
} elseif ($statusRaw === 'draft') {
    $statusClass = 'is-draft';
} elseif ($statusRaw === 'ongoing') {
    $statusClass = 'is-ongoing';
}

$initials = 'U';
if ($isLoggedIn) {
    $parts = preg_split('/\s+/', $viewerName);
    $buf = '';
    if (is_array($parts)) {
        foreach ($parts as $part) {
            if ($part !== '' && strlen($buf) < 2) {
                $buf .= strtoupper(substr($part, 0, 1));
            }
        }
    }
    if ($buf !== '') {
        $initials = $buf;
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title><?php echo htmlspecialchars((string)$manga['title']); ?> - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="style.css?v=20260311-manga-detail-4" />
    <style>
      .k-app.manga-page {
        min-height: 100vh;
        background:
          radial-gradient(1400px 520px at -15% -22%, #dcffee 0%, transparent 58%),
          radial-gradient(1200px 500px at 118% -18%, #ebf4ff 0%, transparent 56%),
          #f5f7fb;
      }
      .k-app.manga-page .site-header {
        background: rgba(255, 255, 255, 0.86);
        backdrop-filter: blur(8px);
      }

      .manga-detail-wrap {
        max-width: 1280px;
        margin: 0 auto;
        padding: 24px 16px 46px;
      }
      .manga-detail-main {
        display: grid;
        grid-template-columns: 286px minmax(0, 1fr) 280px;
        gap: 18px;
        align-items: start;
      }

      .manga-cover-box,
      .manga-info-card,
      .manga-side-card,
      .manga-section-card,
      .detail-footer {
        border: 1px solid #dde4ee;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 10px 24px rgba(17, 24, 39, 0.05);
      }

      .manga-cover-box {
        position: sticky;
        top: 88px;
        overflow: hidden;
      }
      .cover-art-wrap {
        position: relative;
        border-bottom: 1px solid #e7edf4;
      }
      .cover-art-wrap::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 40%;
        background: linear-gradient(180deg, rgba(3, 7, 18, 0), rgba(3, 7, 18, 0.22));
        pointer-events: none;
      }
      .cover-art-wrap img {
        width: 100%;
        aspect-ratio: 3 / 4;
        object-fit: cover;
        display: block;
      }
      .manga-cover-actions {
        padding: 12px;
        display: grid;
        gap: 9px;
      }
      .action-btn {
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        border-radius: 12px;
        border: 1px solid transparent;
        padding: 10px 12px;
        font-weight: 800;
        font-size: 14px;
        letter-spacing: 0.02em;
        transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
      }
      .action-btn:hover {
        transform: translateY(-1px);
        filter: brightness(0.98);
      }
      .action-btn-solid {
        background: #0f172a;
        border-color: #0f172a;
        color: #fff;
      }
      .action-btn-accent {
        background: #00d883;
        border-color: #00d883;
        color: #082014;
      }
      .action-btn-ghost {
        background: #f8fafc;
        border-color: #dfe6ef;
        color: #122033;
      }
      .action-btn-muted {
        background: #eef3f7;
        border-color: #e0e7ef;
        color: #6b7280;
        cursor: not-allowed;
      }

      .manga-info-card {
        padding: 18px 20px;
      }
      .manga-title-row {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
      }
      .manga-title {
        margin: 0;
        font-size: clamp(34px, 4.1vw, 56px);
        line-height: 1.02;
        letter-spacing: -0.025em;
        font-weight: 900;
      }
      .status-pill {
        flex: none;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 800;
        padding: 7px 12px;
        border: 1px solid transparent;
        text-transform: uppercase;
        letter-spacing: 0.05em;
      }
      .status-pill.is-released {
        background: #dcfce7;
        color: #166534;
        border-color: #86efac;
      }
      .status-pill.is-draft {
        background: #fef3c7;
        color: #92400e;
        border-color: #fcd34d;
      }
      .status-pill.is-ongoing {
        background: #dbeafe;
        color: #1e3a8a;
        border-color: #93c5fd;
      }
      .status-pill.is-unknown {
        background: #f1f5f9;
        color: #334155;
        border-color: #cbd5e1;
      }
      .manga-alt {
        margin: 8px 0 14px;
        color: #586274;
        font-size: 18px;
      }
      .stat-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 14px;
      }
      .stat-chip {
        border-radius: 999px;
        border: 1px solid #d9e3ef;
        background: #f8fbff;
        color: #243247;
        font-size: 13px;
        font-weight: 700;
        padding: 6px 10px;
      }
      .stat-chip strong {
        margin-right: 6px;
        color: #4b5563;
        font-weight: 800;
      }
      .manga-library-panel {
        margin: 0 0 16px;
        padding: 14px;
        border-radius: 18px;
        background:
          radial-gradient(260px 120px at 100% 0%, rgba(14, 165, 233, 0.12), transparent 60%),
          #f8fbff;
        border: 1px solid #dbe7f3;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.88);
      }
      .manga-library-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
        margin-bottom: 10px;
      }
      .manga-library-head h3 {
        margin: 0 0 4px;
        font-size: 19px;
        font-weight: 900;
        color: #0f172a;
      }
      .manga-library-head p {
        margin: 0;
        color: #64748b;
        line-height: 1.6;
      }
      .library-current-pill {
        display: inline-flex;
        align-items: center;
        min-height: 34px;
        padding: 0 12px;
        border-radius: 999px;
        background: #111827;
        color: #ffffff;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        white-space: nowrap;
      }
      .manga-library-panel .alert {
        margin-bottom: 12px;
        border-radius: 14px;
      }
      .library-panel-form {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
      }
      .library-panel-form .form-select {
        flex: 1 1 250px;
        min-height: 48px;
        border-radius: 14px;
        border-color: #cfdae8;
        background: #ffffff;
        color: #0f172a;
      }
      .library-panel-form .form-select:focus {
        border-color: #7dd3fc;
        box-shadow: 0 0 0 0.2rem rgba(56, 189, 248, 0.16);
      }
      .library-panel-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
      }
      .library-remove-form-inline {
        margin-top: 10px;
      }
      .library-panel-btn {
        min-height: 46px;
        padding: 0 16px;
        border-radius: 14px;
        border: 0;
        font-weight: 800;
      }
      .library-panel-btn.save {
        background: #111827;
        color: #ffffff;
      }
      .library-panel-btn.remove {
        background: #e2e8f0;
        color: #334155;
      }
      .library-panel-link {
        display: inline-flex;
        align-items: center;
        min-height: 46px;
        padding: 0 14px;
        border-radius: 14px;
        border: 1px solid #d4deea;
        color: #0f172a;
        text-decoration: none;
        font-weight: 800;
        background: #ffffff;
      }
      .library-panel-link:hover {
        color: #0f172a;
        background: #f8fafc;
      }
      .library-login-hint {
        margin: 0;
        color: #475569;
        line-height: 1.6;
      }
      .library-login-hint a {
        color: #0f172a;
        font-weight: 800;
      }

      .manga-meta-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 18px;
        margin: 0 0 14px;
      }
      .meta-item {
        border-bottom: 1px dashed #e6edf5;
        padding-bottom: 8px;
      }
      .meta-item dt {
        font-size: 13px;
        color: #6b7280;
        font-weight: 700;
        margin-bottom: 2px;
      }
      .meta-item dd {
        margin: 0;
        color: #101827;
        font-size: 18px;
        font-weight: 700;
        line-height: 1.3;
      }
      .creator-grid {
        display: grid;
        gap: 12px;
        margin: 2px 0 14px;
      }
      .creator-group {
        border: 1px solid #dce5f1;
        border-radius: 12px;
        background: #f8fbff;
        padding: 10px;
      }
      .creator-label {
        margin: 0 0 7px;
        font-size: 14px;
        font-weight: 900;
        letter-spacing: 0.02em;
        color: #111827;
      }
      .creator-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
      }
      .creator-chip {
        display: inline-flex;
        align-items: center;
        border-radius: 8px;
        background: #1f2937;
        border: 1px solid #2b3748;
        color: #f8fafc;
        padding: 4px 10px;
        font-size: 13px;
        font-weight: 700;
      }

      .manga-side-card {
        padding: 14px;
      }
      .side-title {
        margin: 0 0 10px;
        font-weight: 900;
        letter-spacing: 0.03em;
      }
      .side-list {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
      }
      .side-list .genre-pill {
        border-radius: 999px;
        border: 1px solid #dae3ee;
        background: #f8fafc;
        color: #182230;
        font-size: 13px;
        font-weight: 700;
        padding: 6px 10px;
        line-height: 1.2;
      }

      .manga-section-card {
        margin-top: 18px;
        padding: 16px;
      }
      .section-title {
        margin: 0 0 10px;
        font-size: 30px;
        line-height: 1.08;
        font-weight: 900;
      }

      .summary-text {
        color: #263245;
        line-height: 1.8;
      }
      .summary-text.is-collapsed {
        max-height: 164px;
        overflow: hidden;
        position: relative;
      }
      .summary-text.is-collapsed::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 62px;
        background: linear-gradient(180deg, rgba(255, 255, 255, 0), #fff);
      }
      .summary-toggle {
        margin-top: 10px;
        border: 0;
        background: transparent;
        color: #ff5a1f;
        font-weight: 900;
        letter-spacing: 0.03em;
      }

      .chapter-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        overflow: hidden;
        border: 1px solid #dfe7f0;
        border-radius: 14px;
      }
      .chapter-table th,
      .chapter-table td {
        padding: 12px 14px;
        border-bottom: 1px solid #e8eef5;
      }
      .chapter-table tbody tr:last-child td {
        border-bottom: 0;
      }
      .chapter-table th {
        color: #334155;
        font-size: 13px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        background: #f8fafc;
      }
      .chapter-table tbody tr:hover {
        background: #f9fbff;
      }
      .chapter-row-link {
        color: #0f172a;
        text-decoration: none;
        font-weight: 700;
      }
      .chapter-row-link:hover {
        color: #0ea66f;
      }

      .comment-form textarea {
        min-height: 96px;
        border-radius: 16px;
        border: 1px solid #d7e2f0;
        background: #fbfdff;
      }
      .comment-form textarea:focus {
        border-color: #9fc5ff;
        box-shadow: 0 0 0 0.2rem rgba(62, 125, 255, 0.12);
      }
      .comment-submit {
        border-radius: 999px;
        border: 0;
        padding: 9px 16px;
        background: #0f172a;
        color: #fff;
        font-weight: 800;
      }

      .comment-item {
        padding: 14px 0;
      }
      .comment-item + .comment-item {
        border-top: 1px solid #e7edf5;
      }
      .comment-item.is-reply {
        padding-top: 12px;
        padding-bottom: 0;
      }
      .comment-head {
        display: flex;
        align-items: flex-start;
        gap: 12px;
      }
      .comment-body {
        width: 100%;
        min-width: 0;
      }
      .comment-head-main {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
      }
      .comment-userline {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
      }
      .comment-avatar {
        width: 40px;
        height: 40px;
        border-radius: 999px;
        background: linear-gradient(160deg, #111827, #374151);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        font-size: 13px;
        flex: none;
        overflow: hidden;
      }
      .comment-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
      }
      .comment-name {
        font-weight: 800;
        color: #0f172a;
        font-size: 14px;
      }
      .comment-time {
        color: #64748b;
        font-size: 12px;
        margin-left: 0;
      }
      .comment-replying-to {
        margin-top: 4px;
        color: #0ea66f;
        font-size: 12px;
        font-weight: 700;
      }
      .comment-text {
        color: #1f2937;
        margin-top: 2px;
        margin-left: 0;
        white-space: pre-line;
        line-height: 1.55;
      }

      .comment-social {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
      }
      .comment-vote-form {
        margin: 0;
        display: inline-flex;
      }
      .comment-social-btn,
      .comment-reply-btn {
        border: 0;
        background: transparent;
        color: #64748b;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        padding: 5px 8px;
        line-height: 1;
      }
      .comment-social-btn:hover,
      .comment-reply-btn:hover {
        background: #eef2f7;
        color: #0f172a;
      }
      .comment-social-btn.is-active {
        background: #dcfce7;
        color: #166534;
      }
      .comment-social-btn.is-active.dislike {
        background: #fee2e2;
        color: #991b1b;
      }
      .comment-social-btn.is-static {
        opacity: 0.92;
      }
      .comment-social-count {
        min-width: 20px;
        text-align: center;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
      }
      .comment-reply-count {
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
        margin-left: 2px;
      }
      .comment-reply-btn.is-link {
        text-decoration: none;
        display: inline-flex;
        align-items: center;
      }

      .comment-actions {
        position: relative;
        margin-left: auto;
      }
      .comment-actions form {
        margin: 0;
      }
      .comment-menu-toggle {
        width: 28px;
        height: 28px;
        border: 0;
        background: transparent;
        color: #475569;
        border-radius: 999px;
        font-size: 18px;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
      }
      .comment-menu-toggle:hover {
        background: #eef2f7;
        color: #0f172a;
      }
      .comment-menu {
        position: absolute;
        right: 0;
        top: 32px;
        min-width: 132px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.14);
        padding: 6px;
        z-index: 8;
      }
      .comment-menu-item {
        width: 100%;
        border: 0;
        background: transparent;
        color: #1f2937;
        border-radius: 8px;
        padding: 8px 10px;
        font-size: 13px;
        font-weight: 700;
        text-align: left;
        line-height: 1.2;
      }
      .comment-menu-item:hover {
        background: #f1f5f9;
      }
      .comment-menu-item.danger {
        color: #991b1b;
      }
      .comment-menu-item.danger:hover {
        background: #fee2e2;
      }
      .comment-mini-btn {
        border: 0;
        background: transparent;
        color: #475569;
        border-radius: 999px;
        padding: 5px 9px;
        font-size: 12px;
        font-weight: 700;
        line-height: 1;
      }
      .comment-mini-btn:hover {
        background: #eef2f7;
        color: #0f172a;
      }
      .comment-mini-btn.save {
        background: #dcfce7;
        color: #166534;
      }
      .comment-mini-btn.cancel {
        background: #eef2f7;
        color: #475569;
      }
      .comment-mini-btn.danger {
        color: #991b1b;
      }
      .comment-mini-btn.danger:hover {
        background: #fee2e2;
      }

      .comment-edit-form {
        margin-left: 0;
        margin-top: 10px;
      }
      .comment-reply-form {
        margin-top: 10px;
      }
      .comment-edit-form textarea {
        min-height: 86px;
        border-radius: 12px;
        border: 1px solid #d8e2ee;
      }
      .comment-reply-form textarea {
        min-height: 78px;
        border-radius: 12px;
        border: 1px solid #d8e2ee;
      }
      .comment-edit-form textarea:focus {
        border-color: #7dd3fc;
        box-shadow: 0 0 0 0.2rem rgba(56, 189, 248, 0.16);
      }
      .comment-reply-form textarea:focus {
        border-color: #7dd3fc;
        box-shadow: 0 0 0 0.2rem rgba(56, 189, 248, 0.16);
      }
      .comment-edit-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
      }
      .comment-replies {
        position: relative;
        margin-left: 52px;
        padding-left: 18px;
      }
      .comment-replies::before {
        content: "";
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 2px;
        border-radius: 999px;
        background: linear-gradient(180deg, #dbe7f1, rgba(219, 231, 241, 0.1));
      }
      .comment-replies > .comment-item + .comment-item {
        border-top: 1px dashed #e7edf5;
      }
.detail-footer {
        margin-top: 22px;
        padding: 16px;
        background:
          radial-gradient(900px 260px at -8% -22%, rgba(255, 255, 255, 0.16), transparent 56%),
          #0ea5a3;
        color: #f7fffd;
      }
      .detail-footer p {
        margin: 0;
        line-height: 1.75;
      }

      .manga-cover-box,
      .manga-info-card,
      .manga-side-card,
      .manga-section-card,
      .detail-footer {
        animation: riseIn 0.34s ease both;
      }
      @keyframes riseIn {
        from {
          opacity: 0;
          transform: translateY(8px);
        }
        to {
          opacity: 1;
          transform: translateY(0);
        }
      }

      @media (max-width: 1140px) {
        .manga-detail-main {
          grid-template-columns: 260px minmax(0, 1fr);
        }
        .manga-side-card {
          grid-column: 1 / -1;
        }
        .manga-side-card .side-list {
          gap: 10px;
        }
      }
      @media (max-width: 860px) {
        .manga-detail-main {
          grid-template-columns: 1fr;
        }
        .manga-cover-box {
          position: static;
        }
        .cover-art-wrap img {
          max-height: 450px;
          width: 100%;
          object-position: top center;
        }
        .manga-title {
          font-size: clamp(32px, 10vw, 46px);
        }
        .manga-meta-grid {
          grid-template-columns: 1fr;
        }
        .section-title {
          font-size: 26px;
        }
        .manga-library-head,
        .library-panel-form {
          flex-direction: column;
          align-items: stretch;
        }
        .library-panel-actions {
          width: 100%;
        }
        .comment-text {
          margin-left: 0;
        }
        .comment-edit-form {
          margin-left: 0;
        }
        .comment-replies {
          margin-left: 18px;
          padding-left: 14px;
        }
      }
    </style>
      <script src="scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app manga-page">
      <header class="site-header">
        <div class="container header-inner">
          <div class="brand"><a class="logo" href="index.html">BLToon</a></div>
          <nav class="main-nav">
            <a href="home.html">Original</a>
            <a href="kategori.html">Kategori</a>
            <a href="populer.html">Populer</a>
            <a href="kanvas.html">Kanvas</a>
          </nav>
          <div class="header-actions">
            <?php if (!$isLoggedIn): ?>
              <a class="btn btn-outline" href="auth/register.php">Daftar</a>
              <a class="btn btn-solid" href="auth/login.php">Masuk</a>
            <?php else: ?>
              <?php if ($viewerRole === 'author'): ?>
                <a class="btn btn-outline" href="author/">Dashboard Author</a>
              <?php elseif ($viewerRole === 'admin'): ?>
                <a class="btn btn-outline" href="admin/">Dashboard Admin</a>
              <?php endif; ?>
              <a class="profile-icon" href="auth/profile.php" title="Profil">
                <?php if ($viewerAvatarSrc !== ''): ?>
                  <img class="profile-avatar" src="<?php echo htmlspecialchars($viewerAvatarSrc); ?>" alt="<?php echo htmlspecialchars($viewerName); ?>" />
                <?php else: ?>
                  <span><?php echo htmlspecialchars($initials); ?></span>
                <?php endif; ?>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </header>

      <main class="manga-detail-wrap">
        <section class="manga-detail-main">
          <aside class="manga-cover-box">
            <div class="cover-art-wrap">
              <img src="<?php echo htmlspecialchars($coverSrc); ?>" alt="<?php echo htmlspecialchars((string)$manga['title']); ?>" />
            </div>
            <div class="manga-cover-actions">
              <a class="action-btn action-btn-solid" href="#chapter-list">CHAPTER LIST</a>
              <?php if ($chapterCount > 0): ?>
                <a class="action-btn action-btn-accent" href="chapter.php?manga_id=<?php echo (int)$mangaId; ?>&chapter_id=<?php echo (int)($latestChapter['id'] ?? 0); ?>">START READING</a>
                <a class="action-btn action-btn-ghost" href="chapter.php?manga_id=<?php echo (int)$mangaId; ?>&chapter_id=<?php echo (int)($latestChapter['id'] ?? 0); ?>">NEWEST: CHAPTER <?php echo htmlspecialchars((string)$latestChapter['chapter_number']); ?></a>
              <?php else: ?>
                <button class="action-btn action-btn-muted" type="button" disabled>BELUM ADA CHAPTER</button>
              <?php endif; ?>
            </div>
          </aside>

          <article class="manga-info-card">
            <div class="manga-title-row">
              <h1 class="manga-title"><?php echo htmlspecialchars((string)$manga['title']); ?></h1>
              <span class="status-pill <?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
            </div>
            <?php if (!empty($manga['alternative_title'])): ?>
              <div class="manga-alt">Alternative: <?php echo htmlspecialchars((string)$manga['alternative_title']); ?></div>
            <?php endif; ?>

            <div class="creator-grid" aria-label="Informasi kreator manga">
              <div class="creator-group">
                <h3 class="creator-label">Authors</h3>
                <div class="creator-chip-wrap">
                  <?php foreach ($authorList as $authorName): ?>
                    <span class="creator-chip"><?php echo htmlspecialchars($authorName); ?></span>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="creator-group">
                <h3 class="creator-label">Artist</h3>
                <div class="creator-chip-wrap">
                  <?php foreach ($artistList as $artistName): ?>
                    <span class="creator-chip"><?php echo htmlspecialchars($artistName); ?></span>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <div class="stat-chips">
              <span class="stat-chip"><strong>View</strong><?php echo number_format((int)($manga['views_count'] ?? 0)); ?></span>
              <span class="stat-chip"><strong>Chapter</strong><?php echo $chapterCount; ?></span>
              <span class="stat-chip"><strong>Updated</strong><?php echo htmlspecialchars(manga_fmt_datetime((string)$manga['updated_at'])); ?></span>
            </div>

            <div class="manga-library-panel" id="library-panel">
              <div class="manga-library-head">
                <div>
                  <h3>My Follows</h3>
                  <p>Simpan manga ini ke library pribadi lalu atur status bacanya kapan saja.</p>
                </div>
                <span class="library-current-pill"><?php echo htmlspecialchars($currentLibraryLabel); ?></span>
              </div>

              <?php if ($libraryErr !== ''): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($libraryErr); ?></div>
              <?php endif; ?>
              <?php if ($libraryMsg !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($libraryMsg); ?></div>
              <?php endif; ?>

              <?php if ($isLoggedIn): ?>
                <form method="post" class="library-panel-form">
                  <input type="hidden" name="action" value="library_save" />
                  <select name="library_status" class="form-select" aria-label="Pilih status library">
                    <?php foreach ($libraryStatusMap as $statusKey => $statusLabelOption): ?>
                      <option value="<?php echo htmlspecialchars($statusKey); ?>"<?php echo $statusKey === $currentLibraryStatus ? ' selected' : ''; ?>>
                        <?php echo htmlspecialchars($statusLabelOption); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <div class="library-panel-actions">
                    <button class="library-panel-btn save" type="submit">
                      <?php echo $libraryEntry ? 'Perbarui Status' : 'Simpan ke Library'; ?>
                    </button>
                    <a class="library-panel-link" href="auth/follows.php?tab=<?php echo htmlspecialchars($currentLibraryStatus); ?>">
                      Buka My Follows
                    </a>
                  </div>
                </form>
                <?php if ($libraryEntry): ?>
                  <form method="post" class="library-remove-form-inline" onsubmit="return confirm('Hapus manga ini dari library?');">
                    <input type="hidden" name="action" value="library_remove" />
                    <input type="hidden" name="manga_id" value="<?php echo (int)$mangaId; ?>" />
                    <button class="library-panel-btn remove" type="submit">Hapus dari Library</button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <p class="library-login-hint">
                  <a href="auth/login.php">Login dulu</a> supaya kamu bisa menyimpan manga ini ke Reading, Plan To Read,
                  Completed, On Hold, Re-reading, atau Dropped.
                </p>
              <?php endif; ?>
            </div>

            <dl class="manga-meta-grid">
              <div class="meta-item">
                <dt>Author(s)</dt>
                <dd><?php echo htmlspecialchars($authorInline); ?></dd>
              </div>
              <div class="meta-item">
                <dt>Status</dt>
                <dd><?php echo htmlspecialchars($statusLabel); ?></dd>
              </div>
              <div class="meta-item">
                <dt>Last updated</dt>
                <dd><?php echo htmlspecialchars(manga_fmt_datetime((string)$manga['updated_at'])); ?></dd>
              </div>
              <div class="meta-item">
                <dt>Published at</dt>
                <dd><?php echo htmlspecialchars(manga_fmt_datetime((string)$manga['created_at'])); ?></dd>
              </div>
            </dl>
          </article>

          <aside class="manga-side-card">
            <h3 class="side-title">GENRES</h3>
            <div class="side-list">
              <?php foreach ($genres as $g): ?>
                <span class="genre-pill"><?php echo htmlspecialchars($g); ?></span>
              <?php endforeach; ?>
              <?php if (!$genres): ?>
                <span class="genre-pill">General</span>
              <?php endif; ?>
            </div>
          </aside>
        </section>

        <section class="manga-section-card" id="summarySection">
          <h2 class="section-title">Summary</h2>
          <div id="summaryText" class="summary-text is-collapsed"><?php echo nl2br(htmlspecialchars($summary)); ?></div>
          <button id="summaryToggle" class="summary-toggle" type="button">SHOW MORE</button>
        </section>

        <section class="manga-section-card" id="chapter-list">
          <h2 class="section-title">Chapter List</h2>
          <div class="table-responsive">
            <table class="chapter-table">
              <thead>
                <tr>
                  <th>Chapter</th>
                  <th>View</th>
                  <th>Uploaded</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$chapters): ?>
                  <tr>
                    <td colspan="3" class="text-muted">Belum ada chapter yang dirilis author.</td>
                  </tr>
                <?php endif; ?>
                <?php foreach ($chapters as $ch): ?>
                  <tr>
                    <td>
                      <a class="chapter-row-link" href="chapter.php?manga_id=<?php echo (int)$mangaId; ?>&chapter_id=<?php echo (int)($ch['id'] ?? 0); ?>">
                        Chapter <?php echo htmlspecialchars((string)$ch['chapter_number']); ?> - <?php echo htmlspecialchars((string)$ch['chapter_title']); ?>
                      </a>
                    </td>
                    <td><?php echo number_format((int)($ch['views_count'] ?? 0)); ?></td>
                    <td><?php echo htmlspecialchars(manga_fmt_datetime((string)$ch['published_at'])); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="manga-section-card" id="comments">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <h2 class="section-title m-0" style="font-size: 30px">Comments</h2>
            <div class="text-muted small"><?php echo count($comments); ?> comments</div>
          </div>

          <?php if ($commentErr !== ''): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($commentErr); ?></div>
          <?php endif; ?>
          <?php if ($commentMsg !== ''): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($commentMsg); ?></div>
          <?php endif; ?>

          <?php if ($isLoggedIn): ?>
            <form method="post" class="comment-form mb-3">
              <input type="hidden" name="action" value="comment" />
              <textarea name="comment_text" class="form-control" placeholder="Join the discussion..." required></textarea>
              <button class="comment-submit mt-2" type="submit">Kirim Komentar</button>
            </form>
          <?php else: ?>
            <div class="alert alert-light border">Log in to join the conversation. <a href="auth/login.php">Login</a></div>
          <?php endif; ?>

          <?php if (!$comments): ?>
            <div class="text-muted">Belum ada komentar.</div>
          <?php endif; ?>

          <?php
            manga_render_comment_items(
                $groupedComments,
                0,
                [
                    'lookup' => $commentLookup,
                    'viewerId' => $viewerId,
                    'viewerRole' => $viewerRole,
                    'mangaAuthorId' => (int)($manga['author_id'] ?? 0),
                    'isLoggedIn' => $isLoggedIn,
                    'depth' => 0,
                ]
            );
          ?>

        </section>

        <footer class="detail-footer">
          <p>
            Privacy Policy - Terms Conditions<br />
            Halaman detail manga ini menampilkan data yang diisi author: judul, genre, sinopsis, cover, dan daftar chapter.
            Komentar ditulis oleh user yang login.
          </p>
        </footer>
      </main>
    </div>

    <script>
      (function () {
        var summaryText = document.getElementById("summaryText");
        var summaryToggle = document.getElementById("summaryToggle");
        if (summaryText && summaryToggle) {
          summaryToggle.addEventListener("click", function () {
            var collapsed = summaryText.classList.contains("is-collapsed");
            if (collapsed) {
              summaryText.classList.remove("is-collapsed");
              summaryToggle.textContent = "SHOW LESS";
            } else {
              summaryText.classList.add("is-collapsed");
              summaryToggle.textContent = "SHOW MORE";
            }
          });
        }

        var menuButtons = document.querySelectorAll("[data-comment-menu-toggle]");
        var replyButtons = document.querySelectorAll("[data-comment-reply-toggle]");
        var editForms = document.querySelectorAll("[data-comment-edit-form]");

        function closeEditForms(exceptId) {
          editForms.forEach(function (form) {
            var id = form.getAttribute("data-comment-edit-form");
            if (exceptId && id === String(exceptId)) {
              return;
            }

            form.classList.add("d-none");
            var textBlock = document.querySelector('[data-comment-text="' + id + '"]');
            if (textBlock) {
              textBlock.classList.remove("d-none");
            }
          });
        }

        function closeReplyForms(exceptId) {
          var forms = document.querySelectorAll("[data-comment-reply-form]");
          forms.forEach(function (form) {
            var id = form.getAttribute("data-comment-reply-form");
            if (exceptId && id === String(exceptId)) {
              return;
            }
            form.classList.add("d-none");
          });
        }

        function closeCommentMenus(exceptId) {
          var menus = document.querySelectorAll("[data-comment-menu]");
          menus.forEach(function (menu) {
            var id = menu.getAttribute("data-comment-menu");
            if (exceptId && id === String(exceptId)) {
              return;
            }
            menu.classList.add("d-none");
          });

          var toggles = document.querySelectorAll("[data-comment-menu-toggle]");
          toggles.forEach(function (toggle) {
            var id = toggle.getAttribute("data-comment-menu-toggle");
            if (exceptId && id === String(exceptId)) {
              return;
            }
            toggle.setAttribute("aria-expanded", "false");
          });
        }

        menuButtons.forEach(function (btn) {
          btn.addEventListener("click", function (e) {
            e.stopPropagation();
            var id = btn.getAttribute("data-comment-menu-toggle");
            var menu = document.querySelector('[data-comment-menu="' + id + '"]');
            if (!menu) return;

            var willOpen = menu.classList.contains("d-none");
            closeCommentMenus();
            if (willOpen) {
              menu.classList.remove("d-none");
              btn.setAttribute("aria-expanded", "true");
            } else {
              menu.classList.add("d-none");
              btn.setAttribute("aria-expanded", "false");
            }
          });
        });

        document.addEventListener("click", function () {
          closeCommentMenus();
        });

        var menus = document.querySelectorAll("[data-comment-menu]");
        menus.forEach(function (menu) {
          menu.addEventListener("click", function (e) {
            e.stopPropagation();
          });
        });

        var editButtons = document.querySelectorAll("[data-comment-edit-toggle]");
        editButtons.forEach(function (btn) {
          btn.addEventListener("click", function () {
            var id = btn.getAttribute("data-comment-edit-toggle");
            var textBlock = document.querySelector('[data-comment-text="' + id + '"]');
            var form = document.querySelector('[data-comment-edit-form="' + id + '"]');
            if (!form) return;
            closeCommentMenus();
            closeEditForms(id);
            closeReplyForms(id);
            if (textBlock) textBlock.classList.add("d-none");
            form.classList.remove("d-none");
            var toggleBtn = document.querySelector('[data-comment-menu-toggle="' + id + '"]');
            if (toggleBtn) {
              toggleBtn.setAttribute("aria-expanded", "false");
            }
            var textarea = form.querySelector("textarea");
            if (textarea) {
              textarea.focus();
              textarea.setSelectionRange(textarea.value.length, textarea.value.length);
            }
          });
        });

        var cancelButtons = document.querySelectorAll("[data-comment-edit-cancel]");
        cancelButtons.forEach(function (btn) {
          btn.addEventListener("click", function () {
            var id = btn.getAttribute("data-comment-edit-cancel");
            var textBlock = document.querySelector('[data-comment-text="' + id + '"]');
            var form = document.querySelector('[data-comment-edit-form="' + id + '"]');
            if (form) form.classList.add("d-none");
            if (textBlock) textBlock.classList.remove("d-none");
          });
        });

        replyButtons.forEach(function (btn) {
          btn.addEventListener("click", function () {
            var id = btn.getAttribute("data-comment-reply-toggle");
            var form = document.querySelector('[data-comment-reply-form="' + id + '"]');
            if (!form) return;

            var willOpen = form.classList.contains("d-none");
            closeCommentMenus();
            closeEditForms();
            closeReplyForms();

            if (willOpen) {
              form.classList.remove("d-none");
              var textarea = form.querySelector("textarea");
              if (textarea) {
                textarea.focus();
                textarea.setSelectionRange(textarea.value.length, textarea.value.length);
              }
            } else {
              form.classList.add("d-none");
            }
          });
        });

        var replyCancelButtons = document.querySelectorAll("[data-comment-reply-cancel]");
        replyCancelButtons.forEach(function (btn) {
          btn.addEventListener("click", function () {
            var id = btn.getAttribute("data-comment-reply-cancel");
            var form = document.querySelector('[data-comment-reply-form="' + id + '"]');
            if (form) {
              form.classList.add("d-none");
            }
          });
        });
      })();
    </script>
  </body>
</html>





