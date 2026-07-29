<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

$errors = [];
$success = false;

$user_name = trim((string)($_POST['user_name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$phone_number = trim((string)($_POST['phone_number'] ?? ''));
$role = (string)($_POST['role'] ?? 'user');

$flashMsg = trim((string)($_GET['msg'] ?? ''));
$flashType = strtolower(trim((string)($_GET['msg_type'] ?? 'info')));
if (!in_array($flashType, ['success', 'danger', 'warning', 'info'], true)) {
    $flashType = 'info';
}

$googleConfig = auth_oauth_config('google');
$twitterConfig = auth_oauth_config('twitter');
$googleIdentityReady = trim((string)($googleConfig['client_id'] ?? '')) !== '';
$googleReady = $googleIdentityReady && trim((string)($googleConfig['client_secret'] ?? '')) !== '';
$twitterReady = trim((string)($twitterConfig['client_id'] ?? '')) !== '' && trim((string)($twitterConfig['client_secret'] ?? '')) !== '';
$oauthAnyReady = $googleIdentityReady || $twitterReady;
$googleIdentityState = $googleIdentityReady ? auth_session_form_token('google_identity_state') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $allowed_roles = ['user', 'admin', 'author'];

    if (!in_array($role, $allowed_roles, true)) {
        $role = 'user';
    }

    if (strlen($user_name) < 3) {
        $errors[] = 'Nama pengguna minimal 3 karakter.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }

    $normalizedPhone = '';
    if ($phone_number !== '') {
        $normalizedPhone = auth_normalize_phone($phone_number);
        if ($normalizedPhone === '') {
            $errors[] = 'Nomor telepon tidak valid.';
        }
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($password !== $password2) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors) {
        if ($normalizedPhone !== '') {
            $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE email=? OR user_name=? OR phone_number=? LIMIT 1');
            $stmt->bind_param('sss', $email, $user_name, $normalizedPhone);
        } else {
            $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE email=? OR user_name=? LIMIT 1');
            $stmt->bind_param('ss', $email, $user_name);
        }
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $errors[] = 'Email, nama pengguna, atau nomor telepon sudah terdaftar.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $now = date('Y-m-d H:i:s');
            $is_active = 0;

            $stmt2 = $mysqli->prepare('INSERT INTO users (created_at, updated_at, deleted_at, created_by, updated_by, user_name, email, password, remember_token, role, is_active, phone_number, auth_provider, provider_user_id) VALUES (?, ?, NULL, 0, 0, ?, ?, ?, NULL, ?, ?, ?, "local", NULL)');
            $stmt2->bind_param('ssssssis', $now, $now, $user_name, $email, $hash, $role, $is_active, $normalizedPhone);

            if ($stmt2->execute()) {
                $success = true;
                $user_name = '';
                $email = '';
                $phone_number = '';
                $role = 'user';
            } else {
                $errors[] = 'Gagal menyimpan akun ke database.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    
    <title>Daftar - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260312-auth-social-2" />
    <?php if ($googleIdentityReady): ?>
      <script src="https://accounts.google.com/gsi/client" async defer></script>
    <?php endif; ?>
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app auth-page">
      <section class="auth-wrap">
        <header class="auth-topbar">
          <a class="logo" href="../index.html">BLToon</a>
          <a class="auth-back" href="../index.html">Kembali</a>
        </header>

        <div class="auth-shell">
          <aside class="auth-promo">
            <h1>Buat akun baru.</h1>
            <p>Kamu bisa daftar via email/password, OTP nomor telepon, Google, atau Twitter/X.</p>
            <ul class="auth-points">
              <li>User: baca, simpan, dan komentari manga favorit.</li>
              <li>Author: rilis manga, tambah chapter, kelola detail.</li>
              <li>Admin: kelola akun dan moderasi platform.</li>
            </ul>
          </aside>

          <article class="auth-card">
            <h2>Daftar Akun</h2>
            <p class="auth-sub">Isi data di bawah ini. Akun lokal menunggu persetujuan admin.</p>

            <?php if ($flashMsg !== ''): ?>
              <div class="alert alert-<?php echo htmlspecialchars($flashType); ?>">
                <?php echo htmlspecialchars($flashMsg); ?>
              </div>
            <?php endif; ?>

            <?php if ($success): ?>
              <div class="alert alert-success">
                Pendaftaran berhasil. Akun kamu sedang menunggu persetujuan admin.
                <div class="mt-2"><a href="login.php" class="btn btn-sm btn-dark">Lanjut ke Halaman Login</a></div>
              </div>
            <?php endif; ?>

            <?php if ($errors): ?>
              <div class="alert alert-danger">
                <?php echo implode('<br />', array_map('htmlspecialchars', $errors)); ?>
              </div>
            <?php endif; ?>

            <form method="post" class="auth-form" novalidate>
              <div class="mb-3">
                <label class="form-label">Nama Pengguna</label>
                <input type="text" name="user_name" class="form-control" placeholder="Minimal 3 karakter" required value="<?php echo htmlspecialchars($user_name); ?>" />
              </div>

              <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control" placeholder="nama@email.com" required value="<?php echo htmlspecialchars($email); ?>" />
              </div>

              <div class="mb-3">
                <label class="form-label">Nomor Telepon (opsional)</label>
                <input type="text" name="phone_number" class="form-control" placeholder="0812xxxx" value="<?php echo htmlspecialchars($phone_number); ?>" />
              </div>

              <div class="mb-3">
                <label class="form-label">Peran</label>
                <select name="role" class="form-select" required>
                  <?php
                    foreach (['user' => 'User', 'admin' => 'Admin', 'author' => 'Author'] as $val => $label) {
                        $sel = $role === $val ? 'selected' : '';
                        echo '<option value="' . htmlspecialchars($val) . '" ' . $sel . '>' . htmlspecialchars($label) . '</option>';
                    }
                  ?>
                </select>
              </div>

              <div class="mb-3">
                <label class="form-label">Password</label>
                <div class="input-with-action">
                  <input type="password" id="regPassword" name="password" class="form-control" placeholder="Minimal 6 karakter" required />
                  <button type="button" class="pass-toggle" data-target="regPassword">Lihat</button>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Ulangi Password</label>
                <div class="input-with-action">
                  <input type="password" id="regPassword2" name="password2" class="form-control" placeholder="Ulangi password" required />
                  <button type="button" class="pass-toggle" data-target="regPassword2">Lihat</button>
                </div>
              </div>

              <button class="btn btn-solid w-100" type="submit">Daftar Sekarang</button>
            </form>

            <div class="auth-divider"><span>atau</span></div>

            <?php if ($googleIdentityReady): ?>
              <form id="googleIdentityForm" method="post" action="google_identity_login.php" class="d-none">
                <input type="hidden" name="credential" id="googleIdentityCredential" />
                <input type="hidden" name="bltoon_google_state" value="<?php echo htmlspecialchars($googleIdentityState); ?>" />
              </form>
              <div
                id="g_id_onload"
                data-client_id="<?php echo htmlspecialchars((string)($googleConfig['client_id'] ?? '')); ?>"
                data-callback="bltoonGoogleIdentityResponse"
                data-auto_prompt="false"
                data-itp_support="true"
                data-context="signup"
                data-ux_mode="popup"
              ></div>
            <?php endif; ?>

            <div class="auth-alt-actions">
              <a class="auth-alt-btn" href="phone_login.php">
                <span class="auth-alt-icon">#</span>
                <span>Daftar dengan nomor telepon</span>
              </a>
              <?php if ($googleIdentityReady): ?>
                <div class="auth-gis-slot" aria-label="Daftar dengan Google">
                  <div
                    class="g_id_signin"
                    data-type="standard"
                    data-shape="pill"
                    data-theme="outline"
                    data-text="signup_with"
                    data-size="large"
                    data-logo_alignment="left"
                    data-width="360"
                  ></div>
                </div>
              <?php else: ?>
                <div class="auth-alt-btn is-disabled" aria-disabled="true">
                  <span class="auth-alt-icon">G</span>
                  <span>Daftar dengan Google</span>
                  <small>Isi `client_id` Google dulu di `auth/oauth_credentials.local.php`.</small>
                </div>
              <?php endif; ?>
              <?php if ($twitterReady): ?>
                <a class="auth-alt-btn" href="oauth_start.php?provider=twitter">
                  <span class="auth-alt-icon">X</span>
                  <span>Daftar dengan Twitter/X</span>
                </a>
              <?php else: ?>
                <div class="auth-alt-btn is-disabled" aria-disabled="true">
                  <span class="auth-alt-icon">X</span>
                  <span>Daftar dengan Twitter/X</span>
                  <small>Isi config Twitter/X dulu kalau mau mengaktifkan login sosial ini.</small>
                </div>
              <?php endif; ?>
            </div>

            <?php if (!$oauthAnyReady): ?>
              <div class="auth-note mt-2">Google/Twitter belum aktif saat ini, gunakan email atau nomor telepon dulu.</div>
            <?php endif; ?>
            <div class="auth-foot">
              Sudah punya akun? <a href="login.php">Masuk di sini</a>
            </div>
          </article>
        </div>
      </section>
    </div>

    <script>
      (function () {
        var toggles = document.querySelectorAll('.pass-toggle');
        toggles.forEach(function (btn) {
          btn.addEventListener('click', function () {
            var targetId = btn.getAttribute('data-target');
            var input = document.getElementById(targetId);
            if (!input) {
              return;
            }
            var hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            btn.textContent = hidden ? 'Sembunyi' : 'Lihat';
          });
        });

        window.bltoonGoogleIdentityResponse = function (response) {
          if (!response || !response.credential) {
            return;
          }

          var form = document.getElementById('googleIdentityForm');
          var credentialInput = document.getElementById('googleIdentityCredential');
          if (!form || !credentialInput) {
            return;
          }

          credentialInput.value = response.credential;
          form.submit();
        };
      })();
    </script>
  </body>
</html>





