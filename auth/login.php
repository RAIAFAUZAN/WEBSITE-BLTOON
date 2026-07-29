<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

$errors = [];
$identifierVal = trim((string)($_POST['identifier'] ?? ''));
$rememberChecked = !empty($_POST['remember']);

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
    $identifier = $identifierVal;
    $password = (string)($_POST['password'] ?? '');

    $normalizedPhone = auth_normalize_phone($identifier);
    $phoneLookupA = $identifier;
    $phoneLookupB = $normalizedPhone !== '' ? $normalizedPhone : $identifier;

    $stmt = $mysqli->prepare('SELECT id,user_name,email,password,role,is_active,auth_provider FROM users WHERE email=? OR user_name=? OR phone_number=? OR phone_number=? LIMIT 1');
    $stmt->bind_param('ssss', $identifier, $identifier, $phoneLookupA, $phoneLookupB);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res->fetch_assoc();

    if (!$user) {
        $errors[] = 'Akun tidak ditemukan.';
    } elseif (isset($user['is_active']) && (int)$user['is_active'] === 0) {
        $errors[] = 'Akun kamu belum aktif. Silakan tunggu persetujuan admin.';
    } elseif (!password_verify($password, (string)$user['password'])) {
        $provider = strtolower((string)($user['auth_provider'] ?? 'local'));
        if ($provider === 'google') {
            $errors[] = 'Password salah. Akun ini terhubung ke Google, gunakan tombol login Google.';
        } elseif ($provider === 'twitter') {
            $errors[] = 'Password salah. Akun ini terhubung ke Twitter/X, gunakan tombol login Twitter/X.';
        } elseif ($provider === 'phone') {
            $errors[] = 'Password salah. Akun ini terhubung ke nomor telepon, gunakan login OTP telepon.';
        } else {
            $errors[] = 'Password yang kamu masukkan salah.';
        }
    } else {
        auth_login_session($user);

        if ($rememberChecked) {
            auth_issue_remember_token($mysqli, (int)$user['id']);
        }

        header('Location: ' . auth_role_redirect((string)($user['role'] ?? 'user')));
        exit;
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    
    <title>Masuk - BLToon</title>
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
            <h1>Masuk dan lanjut baca.</h1>
            <p>Pakai email, username, nomor telepon, Google, atau Twitter/X untuk akses akun BLToon.</p>
            <ul class="auth-points">
              <li>Sinkron profil dan avatar di semua halaman.</li>
              <li>Dapatkan akses dashboard sesuai role akunmu.</li>
              <li>Komentar dan interaksi lebih cepat setelah login.</li>
            </ul>
          </aside>

          <article class="auth-card">
            <h2>Masuk</h2>
            <p class="auth-sub">Gunakan email, username, atau nomor telepon.</p>

            <?php if ($flashMsg !== ''): ?>
              <div class="alert alert-<?php echo htmlspecialchars($flashType); ?>">
                <?php echo htmlspecialchars($flashMsg); ?>
              </div>
            <?php endif; ?>

            <?php if ($errors): ?>
              <div class="alert alert-danger">
                <?php echo implode('<br />', array_map('htmlspecialchars', $errors)); ?>
              </div>
            <?php endif; ?>

            <form method="post" class="auth-form" novalidate>
              <div class="mb-3">
                <label class="form-label">Email, Username, atau Nomor Telepon</label>
                <input
                  type="text"
                  name="identifier"
                  class="form-control"
                  placeholder="contoh: reiko / reiko@email.com / 0812xxxx"
                  required
                  value="<?php echo htmlspecialchars($identifierVal); ?>"
                />
              </div>

              <div class="mb-3">
                <label class="form-label">Password</label>
                <div class="input-with-action">
                  <input type="password" id="loginPassword" name="password" class="form-control" placeholder="Masukkan password" required />
                  <button type="button" class="pass-toggle" data-target="loginPassword">Lihat</button>
                </div>
              </div>

              <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember" <?php echo $rememberChecked ? 'checked' : ''; ?> />
                <label class="form-check-label" for="remember">Ingat saya 30 hari</label>
              </div>

              <button class="btn btn-solid w-100" type="submit">Masuk Sekarang</button>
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
                data-context="signin"
                data-ux_mode="popup"
              ></div>
            <?php endif; ?>

            <div class="auth-alt-actions">
              <a class="auth-alt-btn" href="phone_login.php">
                <span class="auth-alt-icon">#</span>
                <span>Lanjutkan dengan nomor telepon</span>
              </a>
              <?php if ($googleIdentityReady): ?>
                <div class="auth-gis-slot" aria-label="Lanjutkan dengan Google">
                  <div
                    class="g_id_signin"
                    data-type="standard"
                    data-shape="pill"
                    data-theme="outline"
                    data-text="continue_with"
                    data-size="large"
                    data-logo_alignment="left"
                    data-width="360"
                  ></div>
                </div>
              <?php else: ?>
                <div class="auth-alt-btn is-disabled" aria-disabled="true">
                  <span class="auth-alt-icon">G</span>
                  <span>Lanjutkan dengan Google</span>
                  <small>Isi `client_id` Google dulu di `auth/oauth_credentials.local.php`.</small>
                </div>
              <?php endif; ?>
              <?php if ($twitterReady): ?>
                <a class="auth-alt-btn" href="oauth_start.php?provider=twitter">
                  <span class="auth-alt-icon">X</span>
                  <span>Lanjutkan dengan Twitter/X</span>
                </a>
              <?php else: ?>
                <div class="auth-alt-btn is-disabled" aria-disabled="true">
                  <span class="auth-alt-icon">X</span>
                  <span>Lanjutkan dengan Twitter/X</span>
                  <small>Isi config Twitter/X dulu kalau mau mengaktifkan login sosial ini.</small>
                </div>
              <?php endif; ?>
            </div>

            <?php if (!$oauthAnyReady): ?>
              <div class="auth-note mt-2">Google/Twitter belum aktif saat ini. Kamu tetap bisa login pakai email, username, atau nomor telepon.</div>
            <?php endif; ?>
            <div class="auth-foot">
              Belum punya akun? <a href="register.php">Daftar di sini</a>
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





