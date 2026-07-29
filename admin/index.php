<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user']) && !empty($_COOKIE['remember_token'])) {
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

if (empty($_SESSION['user'])) {
    header('Location: ../auth/login.php');
    exit;
}
if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header('Location: ../home.html');
    exit;
}

$msg = $_GET['msg'] ?? '';
$users_pending = [];
$users_all = [];
$stats = [
    'total_users' => 0,
    'active_users' => 0,
    'pending_users' => 0,
    'total_authors' => 0
];

$resStats = $mysqli->query("SELECT COUNT(*) AS total_users, SUM(CASE WHEN COALESCE(is_active,0)=1 THEN 1 ELSE 0 END) AS active_users, SUM(CASE WHEN COALESCE(is_active,0)=0 THEN 1 ELSE 0 END) AS pending_users, SUM(CASE WHEN role='author' THEN 1 ELSE 0 END) AS total_authors FROM users");
if ($resStats && ($row = $resStats->fetch_assoc())) {
    $stats['total_users'] = (int)($row['total_users'] ?? 0);
    $stats['active_users'] = (int)($row['active_users'] ?? 0);
    $stats['pending_users'] = (int)($row['pending_users'] ?? 0);
    $stats['total_authors'] = (int)($row['total_authors'] ?? 0);
}

$res = $mysqli->query("SELECT id,user_name,email,role,is_active,created_at FROM users WHERE COALESCE(is_active,0)=0 ORDER BY created_at DESC LIMIT 100");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $users_pending[] = $row;
    }
}

$res2 = $mysqli->query("SELECT id,user_name,email,role,is_active,created_at FROM users ORDER BY created_at DESC LIMIT 200");
if ($res2) {
    while ($row = $res2->fetch_assoc()) {
        $users_all[] = $row;
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    
    <title>Dashboard Admin - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260311-dashboard-1" />
      <script src="../scripts/ui_motion.js?v=20260331-1" defer></script>
  </head>
  <body>
    <div class="k-app dashboard-page admin-dashboard">
      <header class="site-header">
        <div class="container header-inner">
          <div class="brand"><a class="logo" href="../index.html">BLToon</a></div>
          <nav class="main-nav">
            <a href="../home.html">Home</a>
            <a href="./">Admin</a>
          </nav>
          <div class="header-actions">
            <a class="btn btn-outline" href="../auth/profile.php">Profil</a>
            <a class="btn btn-solid" href="../auth/logout.php">Keluar</a>
          </div>
        </div>
      </header>

      <section class="section dashboard-section">
        <div class="container dashboard-shell">
          <h2 class="mb-2 dashboard-title">Dashboard Admin</h2>
          <p class="text-muted mb-4 dashboard-subtitle">Kelola pengguna, approval akun, dan role dari satu panel.</p>
          <?php if ($msg): ?><div class="alert alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>

          <div class="row g-3 mb-4 dash-stats">
            <div class="col-12 col-md-6 col-xl-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Pengguna</div>
                <div class="h4 m-0"><?php echo $stats['total_users']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Pengguna Aktif</div>
                <div class="h4 m-0"><?php echo $stats['active_users']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Menunggu Approval</div>
                <div class="h4 m-0"><?php echo $stats['pending_users']; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Author</div>
                <div class="h4 m-0"><?php echo $stats['total_authors']; ?></div>
              </div>
            </div>
          </div>

          <div class="row g-4 dash-main">
            <div class="col-12 col-lg-4">
              <div class="card p-3 dash-card">
                <h5 class="mb-3">Tambah Pengguna</h5>
                <form method="post" action="user_action.php">
                  <input type="hidden" name="action" value="create" />
                  <div class="mb-2">
                    <label class="form-label">Nama Pengguna</label>
                    <input name="user_name" required class="form-control" />
                  </div>
                  <div class="mb-2">
                    <label class="form-label">Email</label>
                    <input name="email" type="email" required class="form-control" />
                  </div>
                  <div class="mb-2">
                    <label class="form-label">Password</label>
                    <input name="password" type="password" required class="form-control" />
                  </div>
                  <div class="mb-2">
                    <label class="form-label">Peran</label>
                    <select name="role" class="form-select">
                      <option value="user">User</option>
                      <option value="author">Author</option>
                      <option value="admin">Admin</option>
                    </select>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="is_active" class="form-select">
                      <option value="1">Aktif</option>
                      <option value="0">Menunggu</option>
                    </select>
                  </div>
                  <button class="btn btn-dark w-100">Buat</button>
                </form>
              </div>
            </div>

            <div class="col-12 col-lg-8">
              <div class="card p-3 mb-4 dash-card">
                <h5 class="mb-3">Pendaftaran Menunggu Persetujuan</h5>
                <div class="table-responsive">
                  <table class="table table-sm align-middle dash-table">
                    <thead><tr><th>ID</th><th>Nama</th><th>Email</th><th>Role</th><th>Aksi</th></tr></thead>
                    <tbody>
                      <?php if (!$users_pending): ?>
                        <tr><td colspan="5" class="text-muted">Tidak ada pendaftaran menunggu.</td></tr>
                      <?php endif; ?>
                      <?php foreach($users_pending as $u): ?>
                        <tr>
                          <td><?php echo (int)$u['id']; ?></td>
                          <td><?php echo htmlspecialchars($u['user_name']); ?></td>
                          <td><?php echo htmlspecialchars($u['email']); ?></td>
                          <td><?php echo htmlspecialchars($u['role']); ?></td>
                          <td class="d-flex gap-2">
                            <form method="post" action="user_action.php">
                              <input type="hidden" name="action" value="approve" />
                              <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                              <button class="btn btn-sm btn-dark">Setujui</button>
                            </form>
                            <form method="post" action="user_action.php" onsubmit="return confirm('Hapus pengguna ini?');">
                              <input type="hidden" name="action" value="delete" />
                              <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                              <button class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>

              <div class="card p-3 dash-card">
                <h5 class="mb-3">Semua Pengguna</h5>
                <div class="table-responsive">
                  <table class="table table-sm align-middle dash-table">
                    <thead><tr><th>ID</th><th>Nama</th><th>Email</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                      <?php foreach($users_all as $u): ?>
                        <tr>
                          <td><?php echo (int)$u['id']; ?></td>
                          <td><?php echo htmlspecialchars($u['user_name']); ?></td>
                          <td><?php echo htmlspecialchars($u['email']); ?></td>
                          <td>
                            <form method="post" action="user_action.php" class="d-flex gap-2">
                              <input type="hidden" name="action" value="role" />
                              <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                              <select name="role" class="form-select form-select-sm">
                                <option value="user" <?php if($u['role']==='user') echo 'selected'; ?>>User</option>
                                <option value="author" <?php if($u['role']==='author') echo 'selected'; ?>>Author</option>
                                <option value="admin" <?php if($u['role']==='admin') echo 'selected'; ?>>Admin</option>
                              </select>
                              <button class="btn btn-sm btn-dark">Ubah</button>
                            </form>
                          </td>
                          <td><?php echo ((int)$u['is_active']) ? 'Aktif' : 'Menunggu'; ?></td>
                          <td class="d-flex gap-2">
                            <?php if ((int)$u['is_active'] === 1): ?>
                              <form method="post" action="user_action.php">
                                <input type="hidden" name="action" value="deactivate" />
                                <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                                <button class="btn btn-sm btn-outline-secondary">Nonaktifkan</button>
                              </form>
                            <?php else: ?>
                              <form method="post" action="user_action.php">
                                <input type="hidden" name="action" value="approve" />
                                <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                                <button class="btn btn-sm btn-dark">Setujui</button>
                              </form>
                            <?php endif; ?>
                            <form method="post" action="user_action.php" onsubmit="return confirm('Hapus pengguna ini?');">
                              <input type="hidden" name="action" value="delete" />
                              <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                              <button class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
  </body>
</html>





