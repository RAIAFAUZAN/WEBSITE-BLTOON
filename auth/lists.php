<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_lists_common.php';

/** @var mysqli $mysqli */
bltoon_lists_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$userId = isset($user['id']) ? (int)$user['id'] : 0;
$role = isset($user['role']) ? (string)$user['role'] : 'user';
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src(isset($user['avatar_url']) ? (string)$user['avatar_url'] : '');
$initials = bltoon_groups_user_initials(isset($user['user_name']) ? (string)$user['user_name'] : 'User');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? trim((string)$_POST['action']) : '';
    $listId = isset($_POST['list_id']) ? (int)$_POST['list_id'] : 0;

    if ($action === 'delete_list') {
        $deleted = bltoon_list_delete_owned($mysqli, $userId, $listId);
        header(
            'Location: lists.php?tab=my&msg_type=' . ($deleted ? 'success' : 'danger') .
            '&msg=' . rawurlencode($deleted ? 'List berhasil dihapus.' : 'List gagal dihapus atau bukan milik akunmu.')
        );
        exit;
    }

    if ($action === 'unfollow_list') {
        $removed = bltoon_list_unfollow($mysqli, $userId, $listId);
        header(
            'Location: lists.php?tab=followed&msg_type=' . ($removed ? 'success' : 'warning') .
            '&msg=' . rawurlencode($removed ? 'List berhasil dihapus dari Followed Lists.' : 'List tidak ditemukan di daftar Followed kamu.')
        );
        exit;
    }
}

$tab = isset($_GET['tab']) ? strtolower(trim((string)$_GET['tab'])) : 'my';
if (!in_array($tab, ['my', 'followed'], true)) {
    $tab = 'my';
}

$msg = isset($_GET['msg']) ? trim((string)$_GET['msg']) : '';
$msgType = isset($_GET['msg_type']) ? strtolower(trim((string)$_GET['msg_type'])) : 'info';
if (!in_array($msgType, ['success', 'danger', 'warning', 'info'], true)) {
    $msgType = 'info';
}

$myLists = bltoon_list_fetch_owned($mysqli, $userId);
$followedLists = bltoon_list_fetch_followed($mysqli, $userId);
$activeLists = $tab === 'followed' ? $followedLists : $myLists;
$activeListIds = [];
foreach ($activeLists as $activeList) {
    $activeListIds[] = isset($activeList['id']) ? (int)$activeList['id'] : 0;
}
$previewMap = bltoon_list_fetch_preview_map($mysqli, $activeListIds);

function bltoon_render_list_cards(array $lists, array $previewMap, string $mode): void
{
    if (empty($lists)) {
        $title = $mode === 'my' ? 'Kamu belum punya list.' : 'Kamu belum follow list mana pun.';
        $copy = $mode === 'my'
            ? 'Buat list pertamamu untuk menyimpan manga favorit, bacaan nanti, atau koleksi genre tertentu.'
            : 'Saat nanti ada fitur follow list atau kamu mengikuti list pengguna lain, tampilannya akan muncul di sini.';
        echo '<div class="community-empty-state">';
        echo '<strong>' . htmlspecialchars($title) . '</strong>';
        echo '<p>' . htmlspecialchars($copy) . '</p>';
        echo '</div>';
        return;
    }

    echo '<div class="mdlist-card-grid">';
    foreach ($lists as $list) {
        $listId = isset($list['id']) ? (int)$list['id'] : 0;
        $previews = isset($previewMap[$listId]) ? $previewMap[$listId] : [];
        $visibility = bltoon_list_visibility_label(isset($list['visibility']) ? (string)$list['visibility'] : 'private');
        $itemCount = isset($list['item_count']) ? (int)$list['item_count'] : 0;
        $ownerName = isset($list['owner_name']) ? (string)$list['owner_name'] : 'BLToon User';
        $listName = isset($list['list_name']) ? (string)$list['list_name'] : 'Untitled List';
        $createdAt = isset($list['created_at']) ? (string)$list['created_at'] : '-';
        $updatedAt = isset($list['updated_at']) ? (string)$list['updated_at'] : '-';

        echo '<article class="mdlist-card">';
        echo '<div class="mdlist-card-top">';
        echo '<div>';
        echo '<div class="mdlist-card-owner">@' . htmlspecialchars($ownerName) . '</div>';
        echo '<h3>' . htmlspecialchars($listName) . '</h3>';
        echo '</div>';
        echo '<div class="mdlist-card-badges">';
        echo '<span class="mdlist-visibility-badge is-' . strtolower($visibility) . '">' . htmlspecialchars($visibility) . '</span>';
        echo '<span class="mdlist-count-badge">' . $itemCount . ' judul</span>';
        echo '</div>';
        echo '</div>';

        if (!empty($previews)) {
            echo '<div class="mdlist-preview-strip">';
            foreach ($previews as $preview) {
                $previewCover = isset($preview['cover_src']) ? (string)$preview['cover_src'] : '';
                $previewTitle = isset($preview['title']) ? (string)$preview['title'] : 'M';
                $previewInitial = strtoupper(substr(trim($previewTitle) !== '' ? trim($previewTitle) : 'M', 0, 1));

                echo '<div class="mdlist-preview-item">';
                if ($previewCover !== '') {
                    echo '<img src="' . htmlspecialchars($previewCover) . '" alt="' . htmlspecialchars($previewTitle) . '" />';
                } else {
                    echo '<div class="mdlist-preview-fallback">' . htmlspecialchars($previewInitial) . '</div>';
                }
                echo '</div>';
            }
            echo '</div>';
        } else {
            echo '<div class="mdlist-preview-empty">Belum ada judul manga di list ini.</div>';
        }

        echo '<div class="mdlist-card-meta">';
        echo '<span>Dibuat: ' . htmlspecialchars($createdAt) . '</span>';
        echo '<span>Update: ' . htmlspecialchars($updatedAt) . '</span>';
        echo '</div>';

        echo '<div class="community-card-actions">';
        if ($mode === 'my') {
            echo '<form method="post" data-confirm="' . htmlspecialchars('Hapus list ini? Semua manga yang ada di list ini akan keluar dari list.', ENT_QUOTES, 'UTF-8') . '">';
            echo '<input type="hidden" name="action" value="delete_list" />';
            echo '<input type="hidden" name="list_id" value="' . $listId . '" />';
            echo '<button type="submit" class="community-danger-action">Hapus List</button>';
            echo '</form>';
        } else {
            echo '<form method="post" data-confirm="' . htmlspecialchars('Hapus list ini dari Followed Lists?', ENT_QUOTES, 'UTF-8') . '">';
            echo '<input type="hidden" name="action" value="unfollow_list" />';
            echo '<input type="hidden" name="list_id" value="' . $listId . '" />';
            echo '<button type="submit" class="community-soft-action">Berhenti Ikuti</button>';
            echo '</form>';
        }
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
    <title>My Lists - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260406-lists-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
    <script src="../scripts/community_actions.js?v=20260518-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page lists-page">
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
              <strong><?php echo htmlspecialchars(isset($user['user_name']) ? (string)$user['user_name'] : 'User'); ?></strong>
              <span><?php echo htmlspecialchars(ucfirst($role)); ?></span>
            </div>
          </div>

          <nav class="community-menu">
            <a href="../home.html">Original</a>
            <a href="profile.php">My Profile</a>
            <a href="follows.php?tab=reading">My Follows</a>
            <a class="active" href="lists.php?tab=my">My Lists</a>
            <a href="groups.php?tab=my">My Groups</a>
            <a href="reports.php">My Reports</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>

          <a class="community-cta" href="list_create.php">+ New List</a>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="profile.php">Kembali ke Profil</a>
              <h1>My Lists</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="../home.html">Beranda</a>
              <a class="btn btn-accent btn-sm" href="list_create.php">+ New List</a>
            </div>
          </header>

          <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($msgType); ?> community-alert">
              <?php echo htmlspecialchars($msg); ?>
            </div>
          <?php endif; ?>

          <section class="community-hero-card">
            <div>
              <span class="community-hero-kicker">Personal Library</span>
              <h2>Simpan koleksi manga kamu dalam list yang rapi.</h2>
              <p>
                Kamu bisa bikin list untuk bacaan nanti, favorit sepanjang masa, genre tertentu, atau list pribadi yang
                hanya kamu yang bisa lihat.
              </p>
            </div>
            <div class="community-hero-metrics">
              <div>
                <strong><?php echo count($myLists); ?></strong>
                <span>My Lists</span>
              </div>
              <div>
                <strong><?php echo count($followedLists); ?></strong>
                <span>Followed Lists</span>
              </div>
            </div>
          </section>

          <div class="community-tabs">
            <a class="<?php echo $tab === 'my' ? 'active' : ''; ?>" href="lists.php?tab=my">My Lists</a>
            <a class="<?php echo $tab === 'followed' ? 'active' : ''; ?>" href="lists.php?tab=followed">Followed Lists</a>
          </div>

          <a class="community-outline-create" href="list_create.php">
            <span>+</span>
            <strong>New List</strong>
          </a>

          <?php bltoon_render_list_cards($activeLists, $previewMap, $tab); ?>
        </main>
      </div>
    </div>
  </body>
</html>
