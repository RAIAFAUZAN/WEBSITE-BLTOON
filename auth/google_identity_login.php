<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

function google_identity_redirect_login(string $message, string $type = 'danger'): void
{
    header('Location: login.php?msg_type=' . rawurlencode($type) . '&msg=' . rawurlencode($message));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    google_identity_redirect_login('Metode login Google tidak valid.', 'warning');
}

$postedState = trim((string)($_POST['bltoon_google_state'] ?? ''));
$sessionState = trim((string)($_SESSION['google_identity_state'] ?? ''));
if ($postedState === '' || $sessionState === '' || !hash_equals($sessionState, $postedState)) {
    google_identity_redirect_login('Sesi Google Identity tidak valid. Coba muat ulang halaman login.');
}

unset($_SESSION['google_identity_state']);

$credential = trim((string)($_POST['credential'] ?? ''));
if ($credential === '') {
    google_identity_redirect_login('Credential Google tidak diterima.');
}

$config = auth_oauth_config('google');
$clientId = trim((string)($config['client_id'] ?? ''));
if ($clientId === '') {
    google_identity_redirect_login('Google Identity Services belum aktif di BLToon.', 'warning');
}

$verifyRes = auth_verify_google_id_token($credential, $clientId);
if (empty($verifyRes['ok'])) {
    google_identity_redirect_login((string)($verifyRes['error'] ?? 'Gagal memverifikasi akun Google.'));
}

$payload = (array)($verifyRes['payload'] ?? []);
$aud = trim((string)($payload['aud'] ?? ''));
$iss = trim((string)($payload['iss'] ?? ''));
$sub = trim((string)($payload['sub'] ?? ''));
$email = trim((string)($payload['email'] ?? ''));
$displayName = trim((string)($payload['name'] ?? ''));
$avatarUrl = trim((string)($payload['picture'] ?? ''));
$exp = (int)($payload['exp'] ?? 0);

if ($aud === '' || !hash_equals($clientId, $aud)) {
    google_identity_redirect_login('Client ID Google tidak cocok dengan token yang diterima.');
}

if (!in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true)) {
    google_identity_redirect_login('Issuer token Google tidak valid.');
}

if ($sub === '') {
    google_identity_redirect_login('Identitas akun Google tidak lengkap.');
}

if ($exp > 0 && $exp < time()) {
    google_identity_redirect_login('Token Google sudah kedaluwarsa. Coba login lagi.');
}

if ($displayName === '') {
    $displayName = $email !== '' ? $email : 'Google User';
}

$result = auth_find_or_create_social_user($mysqli, 'google', $sub, $email, $displayName, $avatarUrl);
if (!$result['ok'] || empty($result['user'])) {
    google_identity_redirect_login((string)($result['error'] ?? 'Gagal login dengan Google.'));
}

$user = (array)$result['user'];
auth_login_session($user);

header('Location: ' . auth_role_redirect((string)($user['role'] ?? 'user')));
exit;
