<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

function ensure_phone_otp_table(mysqli $mysqli): void
{
    $sql = "CREATE TABLE IF NOT EXISTS phone_otp_codes (
      id INT AUTO_INCREMENT PRIMARY KEY,
      phone_number VARCHAR(30) NOT NULL,
      otp_hash VARCHAR(255) NOT NULL,
      expires_at DATETIME NOT NULL,
      used_at DATETIME NULL,
      created_at DATETIME NOT NULL,
      INDEX idx_phone_otp_phone (phone_number),
      INDEX idx_phone_otp_exp (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $mysqli->query($sql);
}

function phone_login_create_user(mysqli $mysqli, string $phone): ?array
{
    $digits = preg_replace('/\D/', '', $phone);
    if ($digits === null) {
        $digits = '';
    }

    $seed = 'user_' . substr($digits, -6);
    $userName = auth_unique_username($mysqli, $seed);

    $providerUserId = $digits !== '' ? $digits : sha1($phone . time());
    $email = auth_placeholder_email('phone', $providerUserId);
    while (auth_email_taken($mysqli, $email)) {
        $email = auth_placeholder_email('phone', $providerUserId . rand(10, 99));
    }

    $randomPassword = bin2hex(random_bytes(16));
    $hash = password_hash($randomPassword, PASSWORD_DEFAULT);
    $now = date('Y-m-d H:i:s');

    $stmt = $mysqli->prepare('INSERT INTO users (created_at, updated_at, deleted_at, created_by, updated_by, user_name, email, password, remember_token, role, is_active, phone_number, auth_provider, provider_user_id) VALUES (?, ?, NULL, 0, 0, ?, ?, ?, NULL, "user", 1, ?, "phone", ?)');
    $stmt->bind_param('sssssss', $now, $now, $userName, $email, $hash, $phone, $providerUserId);
    if (!$stmt->execute()) {
        return null;
    }

    return auth_fetch_user_by_id($mysqli, (int)$mysqli->insert_id);
}

ensure_phone_otp_table($mysqli);

$errors = [];
$info = '';
$step = 'request';
$phoneInput = trim((string)($_POST['phone_number'] ?? ($_SESSION['phone_auth_phone'] ?? '')));

if (!empty($_SESSION['phone_auth_phone'])) {
    $step = 'verify';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'send_otp' || $action === 'resend_otp') {
        $normalized = auth_normalize_phone($phoneInput);
        if ($normalized === '') {
            $errors[] = 'Nomor telepon tidak valid. Contoh: 0812xxxxxxx';
            $step = 'request';
        } else {
            try {
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } catch (Throwable $e) {
                $otp = str_pad((string)mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
            }

            $otpHash = password_hash($otp, PASSWORD_DEFAULT);
            $now = date('Y-m-d H:i:s');
            $expiresAt = date('Y-m-d H:i:s', time() + 300);

            $stmt = $mysqli->prepare('INSERT INTO phone_otp_codes (phone_number, otp_hash, expires_at, used_at, created_at) VALUES (?, ?, ?, NULL, ?)');
            $stmt->bind_param('ssss', $normalized, $otpHash, $expiresAt, $now);
            $stmt->execute();

            $_SESSION['phone_auth_phone'] = $normalized;
            $phoneInput = $normalized;
            $step = 'verify';

            $info = 'Kode OTP sudah dibuat. Untuk mode lokal/dev, kode kamu: ' . $otp;
        }
    }

    if ($action === 'verify_otp') {
        $sessionPhone = trim((string)($_SESSION['phone_auth_phone'] ?? ''));
        if ($sessionPhone === '') {
            $errors[] = 'Sesi OTP tidak ditemukan. Kirim kode lagi.';
            $step = 'request';
        } else {
            $otpCode = trim((string)($_POST['otp_code'] ?? ''));
            if (!preg_match('/^[0-9]{6}$/', $otpCode)) {
                $errors[] = 'Kode OTP harus 6 digit angka.';
                $step = 'verify';
            } else {
                $stmt = $mysqli->prepare('SELECT id, otp_hash, expires_at FROM phone_otp_codes WHERE phone_number=? AND used_at IS NULL ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('s', $sessionPhone);
                $stmt->execute();
                $otpRow = $stmt->get_result()->fetch_assoc();

                if (!$otpRow) {
                    $errors[] = 'Kode OTP tidak ditemukan. Kirim ulang kode.';
                    $step = 'verify';
                } else {
                    $expiresTs = strtotime((string)$otpRow['expires_at']);
                    if ($expiresTs !== false && $expiresTs < time()) {
                        $errors[] = 'Kode OTP sudah kedaluwarsa. Kirim ulang kode baru.';
                        $step = 'verify';
                    } elseif (!password_verify($otpCode, (string)$otpRow['otp_hash'])) {
                        $errors[] = 'Kode OTP salah.';
                        $step = 'verify';
                    } else {
                        $usedAt = date('Y-m-d H:i:s');
                        $otpId = (int)$otpRow['id'];
                        $stmtUsed = $mysqli->prepare('UPDATE phone_otp_codes SET used_at=? WHERE id=?');
                        $stmtUsed->bind_param('si', $usedAt, $otpId);
                        $stmtUsed->execute();

                        $stmtUser = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE phone_number=? LIMIT 1');
                        $stmtUser->bind_param('s', $sessionPhone);
                        $stmtUser->execute();
                        $user = $stmtUser->get_result()->fetch_assoc();

                        if ($user && (int)($user['is_active'] ?? 0) !== 1) {
                            $errors[] = 'Akun kamu belum aktif. Silakan tunggu persetujuan admin.';
                            $step = 'verify';
                        } else {
                            if (!$user) {
                                $user = phone_login_create_user($mysqli, $sessionPhone);
                            }

                            if (!$user) {
                                $errors[] = 'Gagal membuat akun dari nomor telepon.';
                                $step = 'verify';
                            } else {
                                auth_login_session((array)$user);
                                unset($_SESSION['phone_auth_phone']);

                                header('Location: ' . auth_role_redirect((string)($user['role'] ?? 'user')));
                                exit;
                            }
                        }
                    }
                }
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
    
    <title>Login Nomor Telepon - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260312-auth-social-1" />
      <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app auth-page">
      <section class="auth-wrap">
        <header class="auth-topbar">
          <a class="logo" href="../index.html">BLToon</a>
          <a class="auth-back" href="login.php">Kembali</a>
        </header>

        <div class="auth-shell">
          <aside class="auth-promo">
            <h1>Masuk pakai nomor telepon.</h1>
            <p>Kamu bisa login atau langsung buat akun baru hanya dengan verifikasi OTP.</p>
            <ul class="auth-points">
              <li>OTP aktif 5 menit.</li>
              <li>Nomor baru akan otomatis dibuatkan akun user.</li>
              <li>Setelah masuk, profil tetap bisa kamu edit.</li>
            </ul>
          </aside>

          <article class="auth-card">
            <h2>Verifikasi Telepon</h2>
            <p class="auth-sub">Masukkan nomor, ambil OTP, lalu lanjut login.</p>

            <?php if ($errors): ?>
              <div class="alert alert-danger"><?php echo implode('<br />', array_map('htmlspecialchars', $errors)); ?></div>
            <?php endif; ?>
            <?php if ($info !== ''): ?>
              <div class="alert alert-info"><?php echo htmlspecialchars($info); ?></div>
            <?php endif; ?>

            <?php if ($step === 'request'): ?>
              <form method="post" class="auth-form" novalidate>
                <input type="hidden" name="action" value="send_otp" />
                <div class="mb-3">
                  <label class="form-label">Nomor Telepon</label>
                  <input
                    type="text"
                    name="phone_number"
                    class="form-control"
                    placeholder="Contoh: 081234567890"
                    required
                    value="<?php echo htmlspecialchars($phoneInput); ?>"
                  />
                </div>
                <button class="btn btn-solid w-100" type="submit">Kirim OTP</button>
              </form>
            <?php else: ?>
              <form method="post" class="auth-form" novalidate>
                <input type="hidden" name="action" value="verify_otp" />
                <div class="mb-3">
                  <label class="form-label">Nomor Telepon</label>
                  <input type="text" class="form-control" value="<?php echo htmlspecialchars((string)($_SESSION['phone_auth_phone'] ?? '')); ?>" disabled />
                </div>
                <div class="mb-3">
                  <label class="form-label">Kode OTP (6 digit)</label>
                  <input type="text" name="otp_code" class="form-control" placeholder="Masukkan kode OTP" required />
                </div>
                <button class="btn btn-solid w-100" type="submit">Verifikasi & Masuk</button>
              </form>

              <form method="post" class="mt-2">
                <input type="hidden" name="action" value="resend_otp" />
                <input type="hidden" name="phone_number" value="<?php echo htmlspecialchars((string)($_SESSION['phone_auth_phone'] ?? '')); ?>" />
                <button class="btn btn-outline w-100" type="submit">Kirim Ulang OTP</button>
              </form>
            <?php endif; ?>

            <div class="auth-foot">
              Ingin pakai email/password? <a href="login.php">Kembali ke login biasa</a>
            </div>
          </article>
        </div>
      </section>
    </div>
  </body>
</html>





