<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

function ensure_profile_media_columns(mysqli $mysqli): void
{
    $columns = [];
    $res = $mysqli->query('SHOW COLUMNS FROM users');
    if ($res) {
        while ($col = $res->fetch_assoc()) {
            $columns[strtolower((string)$col['Field'])] = true;
        }
    }

    if (empty($columns['avatar_url'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN avatar_url VARCHAR(500) NULL AFTER email');
    }
    if (empty($columns['banner_url'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN banner_url VARCHAR(500) NULL AFTER avatar_url');
    }
}

function profile_media_columns_ready(mysqli $mysqli): bool
{
    $hasAvatar = false;
    $hasBanner = false;

    $resAvatar = $mysqli->query("SHOW COLUMNS FROM users LIKE 'avatar_url'");
    if ($resAvatar && $resAvatar->num_rows > 0) {
        $hasAvatar = true;
    }

    $resBanner = $mysqli->query("SHOW COLUMNS FROM users LIKE 'banner_url'");
    if ($resBanner && $resBanner->num_rows > 0) {
        $hasBanner = true;
    }

    return $hasAvatar && $hasBanner;
}
function restore_user_from_cookie(mysqli $mysqli): void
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

function is_local_media_path(string $path, string $folder): bool
{
    $escaped = preg_quote($folder, '#');
    return (bool)preg_match('#^uploads/' . $escaped . '/[A-Za-z0-9_.-]+$#', $path);
}

function media_src(?string $path): string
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

    return '../' . ltrim($path, '/');
}

function delete_local_media(?string $path, string $folder): void
{
    $path = trim((string)$path);
    if ($path === '' || !is_local_media_path($path, $folder)) {
        return;
    }

    $safeRelative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $safeRelative;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function store_media_upload(?array $file, string $folder, int $maxSizeBytes, string $label): array
{
    if (empty($file) || !isset($file['error'])) {
        return ['ok' => true, 'path' => null, 'error' => ''];
    }

    if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => ''];
    }

    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload ' . $label . ' gagal.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxSizeBytes) {
        $maxMb = (int)round($maxSizeBytes / 1024 / 1024);
        return ['ok' => false, 'path' => null, 'error' => 'Ukuran ' . $label . ' maksimal ' . $maxMb . 'MB.'];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'path' => null, 'error' => 'File ' . $label . ' tidak valid.'];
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
        return ['ok' => false, 'path' => null, 'error' => 'Format ' . $label . ' harus JPG, PNG, WEBP, atau GIF.'];
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Folder upload ' . $label . ' gagal dibuat.'];
    }

    try {
        $token = bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        $token = uniqid($folder . '_', true);
    }

    $safeToken = preg_replace('/[^A-Za-z0-9_.-]/', '', $token);
    $filename = $folder . '_' . date('Ymd_His') . '_' . $safeToken . '.' . $allowed[$mime];
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal menyimpan file ' . $label . '.'];
    }

    return ['ok' => true, 'path' => 'uploads/' . $folder . '/' . $filename, 'error' => ''];
}

restore_user_from_cookie($mysqli);
if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

ensure_profile_media_columns($mysqli);
$mediaColumnsReady = profile_media_columns_ready($mysqli);

$uid = (int)$_SESSION['user']['id'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $user_name = trim($_POST['user_name'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if (strlen($user_name) < 3) {
            $err = 'Nama pengguna minimal 3 karakter';
        }
        if (!$err && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Email tidak valid';
        }

        if (!$err) {
            $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE (email=? OR user_name=?) AND id<>? LIMIT 1');
            $stmt->bind_param('ssi', $email, $user_name, $uid);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $err = 'Email atau nama pengguna sudah dipakai';
            } else {
                $now = date('Y-m-d H:i:s');
                $stmt2 = $mysqli->prepare('UPDATE users SET user_name=?, email=?, updated_at=? WHERE id=?');
                $stmt2->bind_param('sssi', $user_name, $email, $now, $uid);
                if ($stmt2->execute()) {
                    $_SESSION['user']['user_name'] = $user_name;
                    $_SESSION['user']['email'] = $email;
                    $msg = 'Profil berhasil diperbarui';
                } else {
                    $err = 'Gagal memperbarui profil';
                }
            }
        }
    } elseif ($action === 'media') {
        if (!$mediaColumnsReady) {
            $err = 'Fitur avatar/banner belum siap di database.';
        }

        if (!$err) {
            $stmtMedia = $mysqli->prepare('SELECT avatar_url,banner_url FROM users WHERE id=? LIMIT 1');
            $stmtMedia->bind_param('i', $uid);
            $stmtMedia->execute();
            $current = $stmtMedia->get_result()->fetch_assoc();
        }

        $avatarUrl = trim((string)($current['avatar_url'] ?? ''));
        $bannerUrl = trim((string)($current['banner_url'] ?? ''));

        $removeAvatar = (($_POST['remove_avatar'] ?? '') === '1');
        $removeBanner = (($_POST['remove_banner'] ?? '') === '1');

        if ($removeAvatar && $avatarUrl !== '') {
            delete_local_media($avatarUrl, 'avatars');
            $avatarUrl = '';
        }
        if ($removeBanner && $bannerUrl !== '') {
            delete_local_media($bannerUrl, 'banners');
            $bannerUrl = '';
        }

        $avatarUpload = store_media_upload($_FILES['avatar_file'] ?? null, 'avatars', 2 * 1024 * 1024, 'avatar');
        if (!$avatarUpload['ok']) {
            $err = $avatarUpload['error'];
        }

        $bannerUpload = store_media_upload($_FILES['banner_file'] ?? null, 'banners', 5 * 1024 * 1024, 'banner');
        if (!$err && !$bannerUpload['ok']) {
            $err = $bannerUpload['error'];
        }

        if (!$err) {
            if (!empty($avatarUpload['path'])) {
                if ($avatarUrl !== '' && $avatarUrl !== $avatarUpload['path']) {
                    delete_local_media($avatarUrl, 'avatars');
                }
                $avatarUrl = (string)$avatarUpload['path'];
            }

            if (!empty($bannerUpload['path'])) {
                if ($bannerUrl !== '' && $bannerUrl !== $bannerUpload['path']) {
                    delete_local_media($bannerUrl, 'banners');
                }
                $bannerUrl = (string)$bannerUpload['path'];
            }

            $now = date('Y-m-d H:i:s');
            $stmtUpdateMedia = $mysqli->prepare('UPDATE users SET avatar_url=?, banner_url=?, updated_at=? WHERE id=?');
            $stmtUpdateMedia->bind_param('sssi', $avatarUrl, $bannerUrl, $now, $uid);
            if ($stmtUpdateMedia->execute()) {
                $msg = 'Avatar dan banner berhasil diperbarui';
            } else {
                $err = 'Gagal memperbarui avatar/banner';
            }
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password2'] ?? '';

        if (strlen($new) < 6) {
            $err = 'Password baru minimal 6 karakter';
        }
        if (!$err && $new !== $new2) {
            $err = 'Konfirmasi password tidak sama';
        }

        if (!$err) {
            $stmt = $mysqli->prepare('SELECT password FROM users WHERE id=?');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $hash = $stmt->get_result()->fetch_column();

            if (!$hash || !password_verify($current, $hash)) {
                $err = 'Password saat ini salah';
            } else {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $now = date('Y-m-d H:i:s');
                $stmt2 = $mysqli->prepare('UPDATE users SET password=?, updated_at=? WHERE id=?');
                $stmt2->bind_param('ssi', $newHash, $now, $uid);
                if ($stmt2->execute()) {
                    $msg = 'Password berhasil diganti';
                } else {
                    $err = 'Gagal mengganti password';
                }
            }
        }
    }
}

$userSelectSql = $mediaColumnsReady
    ? 'SELECT id,user_name,email,role,is_active,created_at,updated_at,avatar_url,banner_url FROM users WHERE id=? LIMIT 1'
    : "SELECT id,user_name,email,role,is_active,created_at,updated_at,'' AS avatar_url,'' AS banner_url FROM users WHERE id=? LIMIT 1";
$stmt = $mysqli->prepare($userSelectSql);
$stmt->bind_param('i', $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$role = (string)($user['role'] ?? 'user');
$dashboardHref = '';
$dashboardLabel = '';
if ($role === 'admin') {
    $dashboardHref = '../admin/';
    $dashboardLabel = 'Dashboard Admin';
} elseif ($role === 'author') {
    $dashboardHref = '../author/';
    $dashboardLabel = 'Dashboard Author';
}

$name = (string)($user['user_name'] ?? 'User');
$parts = preg_split('/\s+/', trim($name));
$initials = '';
if (is_array($parts)) {
    for ($i = 0; $i < count($parts) && $i < 2; $i++) {
        if ($parts[$i] !== '') {
            $initials .= strtoupper(substr($parts[$i], 0, 1));
        }
    }
}
if ($initials === '') {
    $initials = 'U';
}

$avatarSrc = media_src($user['avatar_url'] ?? '');
$bannerSrc = media_src($user['banner_url'] ?? '');
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    
    <title>Profil - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260330-profile-3" />
      <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app profile-page">
      <section class="profile-wrapper">
        <header class="profile-topbar">
          <div class="profile-top-left">
            <a class="profile-logo" href="../home.html">BLToon</a>
            <span class="profile-handle">@<?php echo htmlspecialchars($user['user_name'] ?? 'user'); ?></span>
          </div>
          <div class="profile-top-actions">
            <a class="btn btn-outline-light btn-sm" href="../home.html">Beranda</a>
            <?php if ($dashboardHref): ?>
              <a class="btn btn-outline-light btn-sm" href="<?php echo htmlspecialchars($dashboardHref); ?>"><?php echo htmlspecialchars($dashboardLabel); ?></a>
            <?php endif; ?>
            <a class="btn btn-light btn-sm" href="logout.php">Keluar</a>
          </div>
        </header>

        <?php if ($msg): ?>
          <div class="alert alert-success profile-alert"><?php echo htmlspecialchars($msg); ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
          <div class="alert alert-danger profile-alert"><?php echo htmlspecialchars($err); ?></div>
        <?php endif; ?>

        <div class="profile-layout">
          <aside class="profile-sidebar">
            <div class="sidebar-user">
              <?php if ($avatarSrc): ?>
                <img class="sidebar-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" />
              <?php else: ?>
                <div class="sidebar-avatar sidebar-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
              <?php endif; ?>
              <div class="sidebar-name"><?php echo htmlspecialchars($user['user_name'] ?? 'User'); ?></div>
              <div class="sidebar-role"><?php echo htmlspecialchars(ucfirst($role)); ?></div>
            </div>

            <nav class="sidebar-menu">
              <a class="active" href="#profileHeader">My Profile</a>
              <a href="follows.php?tab=reading">My Follows</a>
              <a href="lists.php?tab=my">My Lists</a>
              <a href="groups.php?tab=my">My Groups</a>
              <a href="reports.php">My Reports</a>
              <a href="#mediaCard">My Subscription</a>
              <a href="#metaCard">Announcements</a>
            </nav>
          </aside>

          <main class="profile-main">
            <section id="profileHeader" class="profile-hero <?php echo $bannerSrc ? '' : 'no-banner'; ?>" <?php echo $bannerSrc ? 'style="background-image:url(' . htmlspecialchars($bannerSrc) . ');"' : ''; ?>>
              <a href="#mediaCard" class="hero-edit-btn">Edit Banner</a>
            </section>

            <section class="profile-identity">
              <div class="identity-avatar-wrap">
                <?php if ($avatarSrc): ?>
                  <img class="identity-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" />
                <?php else: ?>
                  <div class="identity-avatar identity-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
                <?php endif; ?>
              </div>
              <div class="identity-text">
                <h1><?php echo htmlspecialchars($user['user_name'] ?? 'User'); ?></h1>
                <div class="identity-handle">@<?php echo htmlspecialchars($user['user_name'] ?? 'user'); ?></div>
                <div class="identity-meta">
                  <span class="meta-chip"><?php echo htmlspecialchars(ucfirst($role)); ?></span>
                  <span class="meta-chip"><?php echo ((int)($user['is_active'] ?? 0) === 1) ? 'Active' : 'Inactive'; ?></span>
                </div>
              </div>
            </section>

            <div class="profile-card-grid">
              <article class="profile-card" id="dataCard">
                <h3>Data Akun</h3>
                <form method="post" class="auth-form">
                  <input type="hidden" name="action" value="profile" />
                  <div class="mb-3">
                    <label class="form-label">Nama Pengguna</label>
                    <input type="text" name="user_name" class="form-control" required value="<?php echo htmlspecialchars($user['user_name'] ?? ''); ?>" />
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" />
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Peran</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($role); ?>" disabled />
                  </div>
                  <button class="btn btn-light w-100">Simpan Data</button>
                </form>
              </article>

              <article class="profile-card" id="mediaCard">
                <h3>Edit Avatar & Banner</h3>
                <form method="post" class="auth-form" enctype="multipart/form-data">
                  <input type="hidden" name="action" value="media" />

                  <div class="media-preview-row">
                    <div class="media-preview-box">
                      <div class="media-label">Avatar Saat Ini</div>
                      <?php if ($avatarSrc): ?>
                        <img src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar Preview" class="media-preview-avatar" />
                      <?php else: ?>
                        <div class="media-preview-avatar media-fallback"><?php echo htmlspecialchars($initials); ?></div>
                      <?php endif; ?>
                    </div>

                    <div class="media-preview-box">
                      <div class="media-label">Banner Saat Ini</div>
                      <?php if ($bannerSrc): ?>
                        <img src="<?php echo htmlspecialchars($bannerSrc); ?>" alt="Banner Preview" class="media-preview-banner" />
                      <?php else: ?>
                        <div class="media-preview-banner media-fallback">No Banner</div>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="avatar-size-panel" data-avatar-size-panel>
                    <div class="avatar-size-head">
                      <div>
                        <div class="media-label">Ukuran Icon Profil</div>
                        <p class="avatar-size-copy">Atur ukuran icon profile yang muncul di header semua halaman BLToon.</p>
                      </div>
                      <div class="avatar-size-pill"><span data-avatar-size-value>38</span>px</div>
                    </div>

                    <div class="avatar-size-workbench">
                      <div class="avatar-size-preview-shell">
                        <div class="profile-icon avatar-size-preview" data-avatar-size-preview="1" aria-hidden="true">
                          <?php if ($avatarSrc): ?>
                            <img class="profile-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="" />
                          <?php else: ?>
                            <span><?php echo htmlspecialchars($initials); ?></span>
                          <?php endif; ?>
                        </div>
                        <div class="avatar-size-preview-caption">Preview icon header</div>
                      </div>

                      <div class="avatar-size-controls-wrap">
                        <input
                          type="range"
                          class="form-range avatar-size-range"
                          min="30"
                          max="82"
                          step="2"
                          value="38"
                          data-avatar-size-slider
                          aria-label="Atur ukuran icon profil"
                        />

                        <div class="avatar-size-presets">
                          <button type="button" class="avatar-size-preset" data-avatar-size-preset="32">Kecil</button>
                          <button type="button" class="avatar-size-preset" data-avatar-size-preset="44">Sedang</button>
                          <button type="button" class="avatar-size-preset" data-avatar-size-preset="58">Besar</button>
                        </div>

                        <p class="avatar-size-note">
                          Ukuran ini disimpan di browser yang sedang kamu pakai, lalu langsung dipakai di halaman
                          Original, Kategori, Populer, Kanvas, detail manga, dan dashboard.
                        </p>
                      </div>
                    </div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Upload Avatar (JPG/PNG/WEBP/GIF, max 2MB)</label>
                    <input type="file" name="avatar_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" />
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Upload Banner (JPG/PNG/WEBP/GIF, max 5MB)</label>
                    <input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" />
                  </div>

                  <div class="row">
                    <div class="col-12 col-md-6">
                      <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="removeAvatar" name="remove_avatar" />
                        <label class="form-check-label" for="removeAvatar">Hapus avatar</label>
                      </div>
                    </div>
                    <div class="col-12 col-md-6">
                      <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="removeBanner" name="remove_banner" />
                        <label class="form-check-label" for="removeBanner">Hapus banner</label>
                      </div>
                    </div>
                  </div>

                  <button class="btn btn-light w-100">Simpan Avatar & Banner</button>
                </form>
              </article>

              <article class="profile-card" id="passwordCard">
                <h3>Ganti Password</h3>
                <form method="post" class="auth-form">
                  <input type="hidden" name="action" value="password" />
                  <div class="mb-3">
                    <label class="form-label">Password Saat Ini</label>
                    <input type="password" name="current_password" class="form-control" required />
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Password Baru</label>
                    <input type="password" name="new_password" class="form-control" required />
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Ulangi Password Baru</label>
                    <input type="password" name="new_password2" class="form-control" required />
                  </div>
                  <button class="btn btn-light w-100">Perbarui Password</button>
                </form>
              </article>

              <article class="profile-card" id="metaCard">
                <h3>Info Akun</h3>
                <div class="meta-list">
                  <div><strong>ID:</strong> <?php echo (int)($user['id'] ?? 0); ?></div>
                  <div><strong>Dibuat:</strong> <?php echo htmlspecialchars($user['created_at'] ?? '-'); ?></div>
                  <div><strong>Diperbarui:</strong> <?php echo htmlspecialchars($user['updated_at'] ?? '-'); ?></div>
                  <div><strong>Status:</strong> <?php echo ((int)($user['is_active'] ?? 0) === 1) ? 'Aktif' : 'Nonaktif'; ?></div>
                </div>
              </article>
            </div>
          </main>
        </div>
      </section>
    </div>
  </body>
</html>




