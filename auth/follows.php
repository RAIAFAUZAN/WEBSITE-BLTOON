<?php
require_once __DIR__ . '/_library_common.php';

bltoon_library_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$userId = (int)($user['id'] ?? 0);
$role = (string)($user['role'] ?? 'user');
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src($user['avatar_url'] ?? '');
$initials = bltoon_groups_user_initials((string)($user['user_name'] ?? 'User'));
$statusMap = bltoon_library_status_map();

$tab = bltoon_library_normalize_status((string)($_GET['tab'] ?? 'reading'));
$msg = '';
$msgType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $mangaId = (int)($_POST['manga_id'] ?? 0);
    $redirectTab = bltoon_library_normalize_status((string)($_POST['redirect_tab'] ?? $tab));

    if ($action === 'library_move' && $mangaId > 0) {
        $targetStatus = bltoon_library_normalize_status((string)($_POST['library_status'] ?? 'reading'));
        if (bltoon_library_set_status($mysqli, $userId, $mangaId, $targetStatus)) {
            header('Location: follows.php?tab=' . rawurlencode($targetStatus) . '&msg_type=success&msg=' . rawurlencode('Status library berhasil diperbarui.'));
            exit;
        }
        header('Location: follows.php?tab=' . rawurlencode($redirectTab) . '&msg_type=danger&msg=' . rawurlencode('Status library gagal diperbarui.'));
        exit;
    }

    if ($action === 'library_remove' && $mangaId > 0) {
        if (bltoon_library_remove($mysqli, $userId, $mangaId)) {
            header('Location: follows.php?tab=' . rawurlencode($redirectTab) . '&msg_type=success&msg=' . rawurlencode('Manga berhasil dihapus dari library.'));
            exit;
        }
        header('Location: follows.php?tab=' . rawurlencode($redirectTab) . '&msg_type=danger&msg=' . rawurlencode('Manga gagal dihapus dari library.'));
        exit;
    }
}

$msg = trim((string)($_GET['msg'] ?? ''));
$msgType = strtolower(trim((string)($_GET['msg_type'] ?? 'info')));
if (!in_array($msgType, ['success', 'danger', 'warning', 'info'], true)) {
    $msgType = 'info';
}

$counts = bltoon_library_fetch_counts($mysqli, $userId);
$items = bltoon_library_fetch_items($mysqli, $userId, $tab);
$totalTitles = array_sum($counts);

function bltoon_library_excerpt(string $text, int $limit = 220): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if ($text === '') {
        return 'Belum ada ringkasan manga. Saat author menambahkan synopsis, tampilannya akan muncul di sini.';
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        return rtrim((string)mb_substr($text, 0, $limit - 1)) . '...';
    }

    if (strlen($text) <= $limit) {
        return $text;
    }

    return rtrim(substr($text, 0, $limit - 1)) . '...';
}

function bltoon_library_render_cards(array $items, string $activeTab, array $statusMap): void
{
    if (empty($items)) {
        echo '<div class="community-empty-state library-empty-state">';
        echo '<strong>Belum ada judul di kategori ini.</strong>';
        echo '<p>Pindah ke halaman manga lalu simpan status baca ke library. Setelah itu judul akan langsung muncul di tab ini.</p>';
        echo '</div>';
        return;
    }

    echo '<div class="library-results" data-library-results>';
    foreach ($items as $item) {
        $mangaId = (int)($item['id'] ?? 0);
        $title = (string)($item['title'] ?? 'Untitled Manga');
        $coverSrc = (string)($item['cover_src'] ?? '');
        $detailUrl = (string)($item['detail_url'] ?? '#');
        $genres = is_array($item['genre'] ?? null) ? $item['genre'] : [];
        $chapterCount = (int)($item['chapter_count'] ?? 0);
        $viewsCount = (int)($item['views_count'] ?? 0);
        $mangaStatus = trim((string)($item['manga_status'] ?? ''));
        $excerpt = bltoon_library_excerpt((string)($item['synopsis'] ?? ''));
        $currentStatus = bltoon_library_normalize_status((string)($item['library_status'] ?? $activeTab));
        $statusLabel = bltoon_library_status_label($currentStatus);

        echo '<article class="library-card">';
        echo '<a class="library-card-cover" href="' . htmlspecialchars($detailUrl) . '">';
        echo '<img src="' . htmlspecialchars($coverSrc) . '" alt="' . htmlspecialchars($title) . '" />';
        echo '</a>';

        echo '<div class="library-card-main">';
        echo '<div class="library-card-head">';
        echo '<div>';
        echo '<div class="library-card-status-row">';
        echo '<span class="library-badge">' . htmlspecialchars($statusLabel) . '</span>';
        if ($mangaStatus !== '') {
            echo '<span class="library-meta-chip">' . htmlspecialchars(ucfirst($mangaStatus)) . '</span>';
        }
        echo '</div>';
        echo '<h3><a href="' . htmlspecialchars($detailUrl) . '">' . htmlspecialchars($title) . '</a></h3>';
        echo '</div>';
        echo '<div class="library-card-numbers">';
        echo '<span>' . number_format($viewsCount) . ' views</span>';
        echo '<span>' . $chapterCount . ' chapter</span>';
        echo '</div>';
        echo '</div>';

        if (!empty($genres)) {
            echo '<div class="library-genre-row">';
            foreach (array_slice($genres, 0, 6) as $genre) {
                echo '<span class="library-genre-chip">' . htmlspecialchars((string)$genre) . '</span>';
            }
            echo '</div>';
        }

        echo '<p class="library-card-summary">' . htmlspecialchars($excerpt) . '</p>';

        echo '<div class="library-card-actions">';
        echo '<form method="post" class="library-status-form">';
        echo '<input type="hidden" name="action" value="library_move" />';
        echo '<input type="hidden" name="manga_id" value="' . $mangaId . '" />';
        echo '<input type="hidden" name="redirect_tab" value="' . htmlspecialchars($activeTab) . '" />';
        echo '<select name="library_status" class="form-select">';
        foreach ($statusMap as $key => $label) {
            $selected = $key === $currentStatus ? ' selected' : '';
            echo '<option value="' . htmlspecialchars($key) . '"' . $selected . '>' . htmlspecialchars($label) . '</option>';
        }
        echo '</select>';
        echo '<button type="submit" class="btn btn-accent btn-sm">Update</button>';
        echo '</form>';

        echo '<form method="post" class="library-remove-form" onsubmit="return confirm(\'Hapus manga ini dari library?\');">';
        echo '<input type="hidden" name="action" value="library_remove" />';
        echo '<input type="hidden" name="manga_id" value="' . $mangaId . '" />';
        echo '<input type="hidden" name="redirect_tab" value="' . htmlspecialchars($activeTab) . '" />';
        echo '<button type="submit" class="btn btn-outline-light btn-sm">Hapus</button>';
        echo '</form>';
        echo '</div>';

        echo '</div>';
        echo '</article>';
    }
    echo '</div>';
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>My Follows - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260406-follows-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page follows-page">
      <div class="community-shell">
        <aside class="community-sidebar">
          <a class="community-brand" href="../home.html">BLToon</a>

          <div class="community-user-card">
            <?php if ($avatarSrc): ?>
              <img class="community-user-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" />
            <?php else: ?>
              <div class="community-user-avatar community-user-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
            <?php endif; ?>
            <div>
              <strong><?php echo htmlspecialchars((string)($user['user_name'] ?? 'User')); ?></strong>
              <span><?php echo htmlspecialchars(ucfirst($role)); ?></span>
            </div>
          </div>

          <nav class="community-menu">
            <a href="../home.html">Original</a>
            <a href="profile.php">My Profile</a>
            <a class="active" href="follows.php?tab=reading">My Follows</a>
            <a href="lists.php?tab=my">My Lists</a>
            <a href="groups.php?tab=my">My Groups</a>
            <a href="reports.php">My Reports</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="profile.php">Kembali ke Profil</a>
              <h1>Library</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="../home.html">Beranda</a>
            </div>
          </header>

          <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($msgType); ?> community-alert">
              <?php echo htmlspecialchars($msg); ?>
            </div>
          <?php endif; ?>

          <section class="community-hero-card library-hero-card">
            <div>
              <span class="community-hero-kicker">Reading Tracker</span>
              <h2>Kelola status baca manga kamu seperti perpustakaan pribadi.</h2>
              <p>
                Simpan manga ke kategori Reading, Plan To Read, Completed, On Hold, Re-reading, atau Dropped.
                Semua judul yang kamu tandai akan terkumpul rapi di sini.
              </p>
            </div>
            <div class="community-hero-metrics">
              <div>
                <strong><?php echo $totalTitles; ?></strong>
                <span>Total Titles</span>
              </div>
              <div>
                <strong><?php echo (int)($counts[$tab] ?? 0); ?></strong>
                <span><?php echo htmlspecialchars(bltoon_library_status_label($tab)); ?></span>
              </div>
            </div>
          </section>

          <div class="community-tabs library-status-tabs">
            <?php foreach ($statusMap as $key => $label): ?>
              <a class="<?php echo $tab === $key ? 'active' : ''; ?>" href="follows.php?tab=<?php echo htmlspecialchars($key); ?>">
                <?php echo htmlspecialchars($label); ?>
                <span><?php echo (int)($counts[$key] ?? 0); ?></span>
              </a>
            <?php endforeach; ?>
          </div>

          <div class="library-toolbar">
            <div class="library-toolbar-copy">
              <strong><?php echo (int)($counts[$tab] ?? 0); ?> Titles</strong>
              <span>View mode bisa diganti sesuai gaya baca yang paling nyaman.</span>
            </div>
            <div class="library-view-toggle" data-library-view-toggle>
              <button type="button" class="is-active" data-library-view="grid" aria-label="Grid view">▦</button>
              <button type="button" data-library-view="list" aria-label="List view">☰</button>
              <button type="button" data-library-view="compact" aria-label="Compact view">▥</button>
            </div>
          </div>

          <?php bltoon_library_render_cards($items, $tab, $statusMap); ?>
        </main>
      </div>
    </div>

    <script>
      (function () {
        var results = document.querySelector('[data-library-results]');
        var toggle = document.querySelector('[data-library-view-toggle]');
        if (!results || !toggle) return;

        var storageKey = 'bltoonLibraryViewMode';
        var buttons = toggle.querySelectorAll('[data-library-view]');

        function applyMode(mode) {
          results.classList.remove('is-grid', 'is-list', 'is-compact');
          results.classList.add('is-' + mode);

          buttons.forEach(function (button) {
            if (button.getAttribute('data-library-view') === mode) {
              button.classList.add('is-active');
            } else {
              button.classList.remove('is-active');
            }
          });
        }

        var initialMode = 'grid';
        try {
          var stored = window.localStorage.getItem(storageKey);
          if (stored === 'grid' || stored === 'list' || stored === 'compact') {
            initialMode = stored;
          }
        } catch (err) {}

        applyMode(initialMode);

        buttons.forEach(function (button) {
          button.addEventListener('click', function () {
            var mode = button.getAttribute('data-library-view') || 'grid';
            applyMode(mode);
            try {
              window.localStorage.setItem(storageKey, mode);
            } catch (err) {}
          });
        });
      })();
    </script>
  </body>
</html>
