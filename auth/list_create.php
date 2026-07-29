<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_lists_common.php';

/** @var mysqli $mysqli */
bltoon_lists_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$role = isset($user['role']) ? (string)$user['role'] : 'user';
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src(isset($user['avatar_url']) ? (string)$user['avatar_url'] : '');
$userName = isset($user['user_name']) ? (string)$user['user_name'] : 'User';
$initials = bltoon_groups_user_initials($userName);

$errors = [];
$listName = isset($_POST['list_name']) ? trim((string)$_POST['list_name']) : '';
$visibility = isset($_POST['visibility']) ? strtolower(trim((string)$_POST['visibility'])) : 'private';
if (!in_array($visibility, ['public', 'private'], true)) {
    $visibility = 'private';
}
$selectedIds = bltoon_list_normalize_manga_ids(isset($_POST['manga_ids']) ? (array)$_POST['manga_ids'] : []);

$availableTitles = bltoon_list_fetch_available_titles($mysqli);
$availableMap = [];
foreach ($availableTitles as $titleItem) {
    $titleItemId = isset($titleItem['id']) ? (int)$titleItem['id'] : 0;
    if ($titleItemId > 0) {
        $availableMap[$titleItemId] = $titleItem;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (strlen($listName) < 3) {
        $errors[] = 'Nama list minimal 3 karakter.';
    }
    if (strlen($listName) > 120) {
        $errors[] = 'Nama list maksimal 120 karakter.';
    }
    if (count($selectedIds) > 60) {
        $errors[] = 'Maksimal 60 judul manga per list agar tetap nyaman dikelola.';
    }

    $selectedIds = bltoon_list_existing_manga_ids($mysqli, $selectedIds);

    if (empty($errors)) {
        $now = date('Y-m-d H:i:s');
        $slug = bltoon_list_unique_slug($mysqli, $listName);
        $ownerId = isset($user['id']) ? (int)$user['id'] : 0;

        $mysqli->begin_transaction();

        try {
            $stmt = $mysqli->prepare(
                'INSERT INTO community_lists (owner_user_id, list_name, slug, visibility, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('isssss', $ownerId, $listName, $slug, $visibility, $now, $now);
            $stmt->execute();

            $listId = (int)$mysqli->insert_id;
            bltoon_list_insert_items($mysqli, $listId, $selectedIds, $now);

            $mysqli->commit();
            header(
                'Location: lists.php?tab=my&msg_type=success&msg=' .
                rawurlencode('List berhasil dibuat dan sekarang sudah masuk ke halaman My Lists.')
            );
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            $errors[] = 'Gagal membuat list. Silakan coba lagi.';
        }
    }
}

$selectedItems = [];
foreach ($selectedIds as $selectedId) {
    if (isset($availableMap[$selectedId])) {
        $selectedItems[] = $availableMap[$selectedId];
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Create List - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260406-lists-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
    <script src="../scripts/list_create.js?v=20260518-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page list-create-page">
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
              <strong><?php echo htmlspecialchars($userName); ?></strong>
              <span><?php echo htmlspecialchars(ucfirst($role)); ?></span>
            </div>
          </div>

          <nav class="community-menu">
            <a href="../home.html">Original</a>
            <a href="profile.php">My Profile</a>
            <a class="active" href="lists.php?tab=my">My Lists</a>
            <a href="groups.php?tab=my">My Groups</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="lists.php?tab=my">Kembali ke My Lists</a>
              <h1>Create List</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="lists.php?tab=my">Cancel</a>
            </div>
          </header>

          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger community-alert"><?php echo htmlspecialchars($errors[0]); ?></div>
          <?php endif; ?>

          <form method="post" class="list-create-form" data-list-create-form>
            <div class="list-create-header">
              <div class="list-name-field">
                <input
                  type="text"
                  name="list_name"
                  class="form-control list-name-input"
                  maxlength="120"
                  required
                  value="<?php echo htmlspecialchars($listName); ?>"
                  placeholder="MDList name"
                />
              </div>

              <div class="list-visibility-field">
                <label class="form-label">Visibility</label>
                <select name="visibility" class="form-select">
                  <option value="private" <?php echo $visibility === 'private' ? 'selected' : ''; ?>>Private</option>
                  <option value="public" <?php echo $visibility === 'public' ? 'selected' : ''; ?>>Public</option>
                </select>
              </div>
            </div>

            <button type="button" class="community-outline-create list-add-titles-btn" data-open-title-picker>
              <span>+</span>
              <strong>Add some titles</strong>
            </button>

            <div class="selected-title-zone" data-selected-zone>
              <?php if (empty($selectedItems)): ?>
                <div class="selected-title-empty" data-selected-empty>
                  Belum ada judul manga yang dimasukkan ke list ini.
                </div>
              <?php else: ?>
                <div class="selected-title-grid" data-selected-grid>
                  <?php foreach ($selectedItems as $item): ?>
                    <?php
                    $itemId = isset($item['id']) ? (int)$item['id'] : 0;
                    $itemCover = isset($item['cover_src']) ? (string)$item['cover_src'] : '';
                    $itemTitle = isset($item['title']) ? (string)$item['title'] : 'Untitled';
                    $itemGenre = isset($item['genre']) && trim((string)$item['genre']) !== ''
                        ? (string)$item['genre']
                        : 'Genre belum diisi';
                    $itemInitial = strtoupper(substr(trim($itemTitle) !== '' ? trim($itemTitle) : 'M', 0, 1));
                    ?>
                    <article class="selected-title-card" data-selected-card data-manga-id="<?php echo $itemId; ?>">
                      <input type="hidden" name="manga_ids[]" value="<?php echo $itemId; ?>" />
                      <div class="selected-title-cover">
                        <?php if ($itemCover !== ''): ?>
                          <img src="<?php echo htmlspecialchars($itemCover); ?>" alt="<?php echo htmlspecialchars($itemTitle); ?>" />
                        <?php else: ?>
                          <div class="selected-title-fallback"><?php echo htmlspecialchars($itemInitial); ?></div>
                        <?php endif; ?>
                      </div>
                      <div class="selected-title-copy">
                        <strong><?php echo htmlspecialchars($itemTitle); ?></strong>
                        <span><?php echo htmlspecialchars($itemGenre); ?></span>
                      </div>
                      <button type="button" class="selected-title-remove" data-remove-selected>&times;</button>
                    </article>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="group-create-footer">
              <a class="btn btn-outline-light group-cancel-btn" href="lists.php?tab=my">Cancel</a>
              <button class="btn btn-accent group-save-btn" type="submit">Create</button>
            </div>
          </form>
        </main>
      </div>

      <div class="title-picker-modal" data-title-picker-modal hidden>
        <div class="title-picker-overlay" data-close-title-picker></div>
        <div class="title-picker-dialog">
          <div class="title-picker-head">
            <div>
              <h2>Search titles</h2>
              <p>Pilih judul manga yang ingin kamu masukkan ke list ini.</p>
            </div>
            <button type="button" class="title-picker-close" data-close-title-picker>&times;</button>
          </div>

          <div class="title-picker-controls">
            <div class="title-picker-search-wrap">
              <input type="search" class="form-control title-picker-search" placeholder="Search" data-title-search />
            </div>
            <div class="title-picker-sort-wrap">
              <label class="form-label">Sort by</label>
              <select class="form-select" data-title-sort>
                <option value="match">Best Match</option>
                <option value="title">Title A-Z</option>
                <option value="updated">Terbaru</option>
              </select>
            </div>
            <div class="title-picker-view-toggle">
              <button type="button" class="is-active" data-title-view="grid">Grid</button>
              <button type="button" data-title-view="list">List</button>
            </div>
          </div>

          <div class="title-picker-results is-grid" data-title-results></div>
          <div class="title-picker-footer">
            <span data-title-selection-count>0 judul dipilih</span>
            <button type="button" class="btn btn-accent" data-close-title-picker>Selesai</button>
          </div>
        </div>
      </div>
    </div>

    <script id="availableTitleData" type="application/json"><?php echo json_encode($availableTitles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
  </body>
</html>
