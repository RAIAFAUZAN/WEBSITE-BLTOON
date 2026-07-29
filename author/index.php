<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_common.php';

$currentUser = author_require_user($mysqli);
author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_comment_table($mysqli);
author_ensure_comment_vote_table($mysqli);

$uid = (int)$currentUser['id'];
$msg = trim($_GET['msg'] ?? '');
$msgType = strtolower(trim((string)($_GET['msg_type'] ?? 'success')));
if (!in_array($msgType, ['success', 'danger', 'warning', 'info'], true)) {
    $msgType = 'success';
}
$editId = (int)($_GET['edit'] ?? 0);

$stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active,created_at,updated_at FROM users WHERE id=? LIMIT 1');
$stmt->bind_param('i', $uid);
$stmt->execute();
$author = $stmt->get_result()->fetch_assoc();

$editManga = null;
if ($editId > 0) {
    $stmtEdit = $mysqli->prepare('SELECT id,title,alternative_title,author_names,artist_names,genre,cover_url,synopsis,status,release_day,views_count,created_at,updated_at FROM mangas WHERE id=? AND author_id=? LIMIT 1');
    $stmtEdit->bind_param('ii', $editId, $uid);
    $stmtEdit->execute();
    $editManga = $stmtEdit->get_result()->fetch_assoc() ?: null;
}

$mangas = [];
$stmtManga = $mysqli->prepare('SELECT id,title,alternative_title,author_names,artist_names,genre,cover_url,synopsis,status,release_day,views_count,created_at,updated_at FROM mangas WHERE author_id=? ORDER BY updated_at DESC, id DESC');
$stmtManga->bind_param('i', $uid);
$stmtManga->execute();
$resManga = $stmtManga->get_result();
while ($row = $resManga->fetch_assoc()) {
    $mangas[] = $row;
}

$chapterCountMap = [];
$stmtChapter = $mysqli->prepare('SELECT manga_id, COUNT(*) AS total_chapters FROM manga_chapters WHERE author_id=? GROUP BY manga_id');
$stmtChapter->bind_param('i', $uid);
$stmtChapter->execute();
$resChapter = $stmtChapter->get_result();
while ($row = $resChapter->fetch_assoc()) {
    $chapterCountMap[(int)$row['manga_id']] = (int)$row['total_chapters'];
}

$stats = [
    'total' => count($mangas),
    'draft' => 0,
    'released' => 0,
    'chapters' => 0
];

foreach ($mangas as $manga) {
    $mid = (int)$manga['id'];
    $stats['chapters'] += (int)($chapterCountMap[$mid] ?? 0);
    if (($manga['status'] ?? 'draft') === 'released') {
        $stats['released']++;
    } else {
        $stats['draft']++;
    }
}

$defaultAuthorNames = trim((string)($currentUser['user_name'] ?? ''));
$isEditing = $editManga !== null;
$formTitle = $isEditing ? 'Edit Manga' : 'Tambah Manga Baru';
$formSubmit = $isEditing ? 'Simpan Perubahan' : 'Tambah Manga';
$formAction = $isEditing ? 'update' : 'create';

$formData = [
    'id' => $editManga['id'] ?? 0,
    'title' => $editManga['title'] ?? '',
    'alternative_title' => $editManga['alternative_title'] ?? '',
    'author_names' => $editManga['author_names'] ?? $defaultAuthorNames,
    'artist_names' => $editManga['artist_names'] ?? '',
    'genre' => $editManga['genre'] ?? '',
    'cover_url' => $editManga['cover_url'] ?? '',
    'synopsis' => $editManga['synopsis'] ?? '',
    'status' => $editManga['status'] ?? 'draft',
    'release_day' => $editManga['release_day'] ?? ''
];
$currentCoverSrc = author_cover_src($formData['cover_url']);
$releaseDayLabels = [
    'SEN' => 'Senin',
    'SEL' => 'Selasa',
    'RAB' => 'Rabu',
    'KAM' => 'Kamis',
    'JUM' => 'Jumat',
    'SAB' => 'Sabtu',
    'MIN' => 'Minggu'
];

function author_dashboard_fmt_datetime(?string $raw): string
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

function author_dashboard_csv_items(?string $raw, int $limit = 4): array
{
    $items = array_values(array_filter(array_map('trim', explode(',', (string)$raw))));
    if ($limit > 0 && count($items) > $limit) {
        return array_merge(array_slice($items, 0, $limit), ['+' . (count($items) - $limit)]);
    }

    return $items;
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    
    <title>Dashboard Author - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260429-author-table-2" />
      <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app dashboard-page author-dashboard">
      <header class="site-header">
        <div class="container header-inner">
          <div class="brand"><a class="logo" href="../index.html">BLToon</a></div>
          <nav class="main-nav">
            <a href="../home.html">Home</a>
            <a href="./">Author</a>
          </nav>
          <div class="header-actions">
            <a class="btn btn-outline" href="../auth/profile.php">Profil</a>
            <a class="btn btn-solid" href="../auth/logout.php">Keluar</a>
          </div>
        </div>
      </header>

      <section class="section dashboard-section">
        <div class="container dashboard-shell">
          <h2 class="mb-2 dashboard-title">Dashboard Author</h2>
          <p class="text-muted mb-3 dashboard-subtitle">Kelola detail manga, chapter list, status rilis, dan cover dari akun author.</p>

          <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($msgType); ?>"><?php echo htmlspecialchars($msg); ?></div>
          <?php endif; ?>

          <div class="row g-3 mb-4 dash-stats">
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Manga</div>
                <div class="h4 m-0"><?php echo $stats['total']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Draft</div>
                <div class="h4 m-0"><?php echo $stats['draft']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Sudah Rilis</div>
                <div class="h4 m-0"><?php echo $stats['released']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Chapter</div>
                <div class="h4 m-0"><?php echo $stats['chapters']; ?></div>
              </div>
            </div>
          </div>

          <div class="row g-4 dash-main">
            <div class="col-12 col-lg-4">
              <div class="card p-3 dash-card">
                <h5 class="mb-3"><?php echo $formTitle; ?></h5>
                <form method="post" action="manga_action.php" enctype="multipart/form-data">
                  <input type="hidden" name="action" value="<?php echo $formAction; ?>" />
                  <?php if ($isEditing): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$formData['id']; ?>" />
                  <?php endif; ?>

                  <div class="mb-3">
                    <label class="form-label">Judul Manga</label>
                    <input type="text" name="title" class="form-control" required value="<?php echo htmlspecialchars($formData['title']); ?>" />
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Judul Alternatif (opsional)</label>
                    <input type="text" name="alternative_title" class="form-control" value="<?php echo htmlspecialchars($formData['alternative_title']); ?>" placeholder="Nama lain manga" />
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Author(s)</label>
                    <input type="text" name="author_names" class="form-control" value="<?php echo htmlspecialchars($formData['author_names']); ?>" placeholder="Contoh: Nishiwaki Datto, TYPE-MOON" />
                    <div class="form-text">Pisahkan beberapa author dengan koma.</div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Artist</label>
                    <input type="text" name="artist_names" class="form-control" value="<?php echo htmlspecialchars($formData['artist_names']); ?>" placeholder="Contoh: Nishiwaki Datto" />
                    <div class="form-text">Boleh satu nama atau beberapa nama dipisah koma.</div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Genre</label>
                    <input type="text" name="genre" class="form-control" required value="<?php echo htmlspecialchars($formData['genre']); ?>" placeholder="Contoh: Action, Fantasy" />
                  </div>

                  <?php if ($isEditing && $currentCoverSrc !== ''): ?>
                    <div class="mb-2 small text-muted">Cover saat ini:</div>
                    <div class="mb-3">
                      <img src="<?php echo htmlspecialchars($currentCoverSrc); ?>" alt="cover" style="width:110px;height:150px;object-fit:cover;border-radius:8px;border:1px solid #ddd;" />
                    </div>
                  <?php endif; ?>

                  <div class="mb-3">
                    <label class="form-label">Upload Cover (JPG/PNG/WEBP/GIF, max 3MB)</label>
                    <input type="file" name="cover_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" />
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Atau URL Cover (opsional)</label>
                    <input type="text" name="cover_url" class="form-control" value="<?php echo htmlspecialchars($formData['cover_url']); ?>" placeholder="https://..." />
                  </div>

                  <?php if ($isEditing && $currentCoverSrc !== ''): ?>
                    <div class="form-check mb-3">
                      <input class="form-check-input" type="checkbox" value="1" id="removeCover" name="remove_cover" />
                      <label class="form-check-label" for="removeCover">Hapus cover saat simpan</label>
                    </div>
                  <?php endif; ?>

                  <div class="mb-3">
                    <label class="form-label">Sinopsis</label>
                    <textarea name="synopsis" class="form-control" rows="4" placeholder="Ringkasan manga untuk halaman detail..." required><?php echo htmlspecialchars($formData['synopsis']); ?></textarea>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                      <option value="draft" <?php if ($formData['status'] === 'draft') echo 'selected'; ?>>Draft</option>
                      <option value="released" <?php if ($formData['status'] === 'released') echo 'selected'; ?>>Released</option>
                    </select>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Jadwal Rilis Harian</label>
                    <select name="release_day" class="form-select">
                      <option value="">Ikuti tanggal update (otomatis)</option>
                      <?php foreach ($releaseDayLabels as $dayCode => $dayLabel): ?>
                        <option value="<?php echo $dayCode; ?>" <?php if (($formData['release_day'] ?? '') === $dayCode) echo 'selected'; ?>><?php echo htmlspecialchars($dayLabel); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <div class="form-text">Dipakai untuk tab Jadwal Harian di Home/Index.</div>
                  </div>

                  <button class="btn btn-dark w-100"><?php echo htmlspecialchars($formSubmit); ?></button>
                  <?php if ($isEditing): ?>
                    <a class="btn btn-outline-secondary w-100 mt-2" href="index.php">Batal Edit</a>
                  <?php endif; ?>
                </form>
              </div>

              <div class="card p-3 mt-4 dash-card">
                <h6 class="mb-2">Info Author</h6>
                <div class="small text-muted mb-1"><strong>Nama:</strong> <?php echo htmlspecialchars($author['user_name'] ?? '-'); ?></div>
                <div class="small text-muted mb-1"><strong>Email:</strong> <?php echo htmlspecialchars($author['email'] ?? '-'); ?></div>
                <div class="small text-muted mb-1"><strong>Status Akun:</strong> <?php echo ((int)($author['is_active'] ?? 0) === 1) ? 'Aktif' : 'Menunggu'; ?></div>
              </div>
            </div>

            <div class="col-12 col-lg-8">
              <div class="card dash-card author-library-card">
                <div class="author-library-head">
                  <div>
                    <span class="author-library-eyebrow">Library Author</span>
                    <h5 class="mb-1">Daftar Manga Kamu</h5>
                    <p class="mb-0">Pantau status, jadwal, chapter, dan aksi rilis dari satu tempat.</p>
                  </div>
                  <div class="author-library-score">
                    <strong><?php echo $stats['total']; ?></strong>
                    <span>total manga</span>
                  </div>
                </div>

                <div class="author-library-summary">
                  <span><?php echo $stats['released']; ?> released</span>
                  <span><?php echo $stats['draft']; ?> draft</span>
                  <span><?php echo $stats['chapters']; ?> chapter</span>
                </div>

                <div class="author-manga-list">
                  <?php if (!$mangas): ?>
                    <div class="author-empty-table">
                      <strong>Belum ada manga.</strong>
                      <span>Mulai dengan menambah manga baru dari form di sebelah kiri.</span>
                    </div>
                  <?php endif; ?>

                  <?php foreach ($mangas as $m): ?>
                    <?php
                      $itemCoverSrc = author_cover_src($m['cover_url'] ?? '');
                      $mid = (int)$m['id'];
                      $chaptersTotal = (int)($chapterCountMap[$mid] ?? 0);
                      $authorDisplay = trim((string)($m['author_names'] ?? ''));
                      if ($authorDisplay === '') {
                          $authorDisplay = $defaultAuthorNames !== '' ? $defaultAuthorNames : 'Unknown';
                      }
                      $artistDisplay = trim((string)($m['artist_names'] ?? ''));
                      if ($artistDisplay === '') {
                          $artistDisplay = '-';
                      }
                      $genreItems = author_dashboard_csv_items($m['genre'] ?? '', 4);
                      $releaseDayText = $releaseDayLabels[strtoupper((string)($m['release_day'] ?? ''))] ?? 'Otomatis';
                      $isReleased = ($m['status'] ?? 'draft') === 'released';
                    ?>
                    <article class="author-manga-card">
                      <div class="author-manga-cover">
                        <?php if ($itemCoverSrc !== ''): ?>
                          <img src="<?php echo htmlspecialchars($itemCoverSrc); ?>" alt="Cover <?php echo htmlspecialchars((string)$m['title']); ?>" />
                        <?php else: ?>
                          <span>No Cover</span>
                        <?php endif; ?>
                      </div>

                      <div class="author-manga-card-body">
                        <div class="author-manga-card-top">
                          <div class="author-manga-title-stack">
                            <div class="author-row-kicker">Manga #<?php echo $mid; ?></div>
                            <a class="author-manga-title" href="../manga.php?id=<?php echo $mid; ?>" target="_blank" rel="noopener">
                              <?php echo htmlspecialchars((string)$m['title']); ?>
                            </a>
                            <?php if (!empty($m['alternative_title'])): ?>
                              <div class="author-manga-alt"><?php echo htmlspecialchars((string)$m['alternative_title']); ?></div>
                            <?php endif; ?>
                          </div>

                          <span class="author-status-pill <?php echo $isReleased ? 'is-released' : 'is-draft'; ?>">
                            <?php echo $isReleased ? 'Released' : 'Draft'; ?>
                          </span>
                        </div>

                        <div class="author-meta-grid">
                          <div>
                            <span>Author</span>
                            <strong><?php echo htmlspecialchars($authorDisplay); ?></strong>
                          </div>
                          <div>
                            <span>Artist</span>
                            <strong><?php echo htmlspecialchars($artistDisplay); ?></strong>
                          </div>
                          <div>
                            <span>Jadwal</span>
                            <strong><?php echo htmlspecialchars($releaseDayText); ?></strong>
                          </div>
                          <div>
                            <span>Update</span>
                            <strong><?php echo htmlspecialchars(author_dashboard_fmt_datetime((string)($m['updated_at'] ?? ''))); ?></strong>
                          </div>
                        </div>

                        <div class="author-genre-pills">
                          <?php if ($genreItems): ?>
                            <?php foreach ($genreItems as $genre): ?>
                              <span><?php echo htmlspecialchars($genre); ?></span>
                            <?php endforeach; ?>
                          <?php else: ?>
                            <span>Tanpa genre</span>
                          <?php endif; ?>
                        </div>

                        <div class="author-manga-card-bottom">
                          <div class="author-progress-stack">
                            <span><strong><?php echo $chaptersTotal; ?></strong> chapter</span>
                            <span><strong><?php echo number_format((int)($m['views_count'] ?? 0)); ?></strong> view</span>
                          </div>

                          <div class="author-action-grid">
                            <a class="btn btn-sm btn-dark" href="chapters.php?manga_id=<?php echo $mid; ?>">Chapter</a>
                            <a class="btn btn-sm btn-outline-dark" href="index.php?edit=<?php echo $mid; ?>">Edit</a>
                            <a class="btn btn-sm btn-outline-success" href="../manga.php?id=<?php echo $mid; ?>" target="_blank" rel="noopener">Lihat</a>

                            <?php if (!$isReleased): ?>
                              <form method="post" action="manga_action.php" class="d-inline">
                                <input type="hidden" name="action" value="release" />
                                <input type="hidden" name="id" value="<?php echo $mid; ?>" />
                                <button class="btn btn-sm btn-success w-100">Rilis</button>
                              </form>
                            <?php else: ?>
                              <form method="post" action="manga_action.php" class="d-inline">
                                <input type="hidden" name="action" value="unrelease" />
                                <input type="hidden" name="id" value="<?php echo $mid; ?>" />
                                <button class="btn btn-sm btn-outline-secondary w-100">Draft</button>
                              </form>
                            <?php endif; ?>

                            <form method="post" action="manga_action.php" class="d-inline" onsubmit="return confirm('Hapus manga ini?');">
                              <input type="hidden" name="action" value="delete" />
                              <input type="hidden" name="id" value="<?php echo $mid; ?>" />
                              <button class="btn btn-sm btn-outline-danger w-100">Hapus</button>
                            </form>
                          </div>
                        </div>
                      </div>
                    </article>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
  </body>
</html>




