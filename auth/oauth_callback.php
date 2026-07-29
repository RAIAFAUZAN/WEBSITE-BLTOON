<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

function oauth_callback_redirect_login(string $message, string $type = 'danger'): void
{
    header('Location: login.php?msg_type=' . rawurlencode($type) . '&msg=' . rawurlencode($message));
    exit;
}

$provider = strtolower(trim((string)($_GET['provider'] ?? '')));
if (!in_array($provider, ['google', 'twitter'], true)) {
    oauth_callback_redirect_login('Provider OAuth tidak didukung.');
}

$expectedProvider = strtolower((string)($_SESSION['oauth_provider'] ?? ''));
if ($expectedProvider !== '' && $expectedProvider !== $provider) {
    oauth_callback_redirect_login('Sesi OAuth tidak cocok. Ulangi login sosial.');
}

$state = (string)($_GET['state'] ?? '');
$expectedState = (string)($_SESSION['oauth_state'] ?? '');
if ($expectedState === '' || $state === '' || !hash_equals($expectedState, $state)) {
    oauth_callback_redirect_login('State OAuth tidak valid. Ulangi login sosial.');
}

unset($_SESSION['oauth_state'], $_SESSION['oauth_provider']);

$providerError = trim((string)($_GET['error'] ?? ''));
if ($providerError !== '') {
    oauth_callback_redirect_login('Login ' . ucfirst($provider) . ' dibatalkan atau gagal (' . $providerError . ').');
}

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    oauth_callback_redirect_login('Kode OAuth tidak diterima dari provider.');
}

$config = auth_oauth_config($provider);
if (
    trim((string)($config['client_id'] ?? '')) === '' ||
    trim((string)($config['client_secret'] ?? '')) === '' ||
    trim((string)($config['redirect_uri'] ?? '')) === ''
) {
    oauth_callback_redirect_login('Login ' . ucfirst($provider) . ' belum aktif di BLToon. Silakan login pakai email, username, atau nomor telepon.', 'warning');
}

$providerUserId = '';
$email = '';
$displayName = '';
$avatarUrl = '';

if ($provider === 'google') {
    $tokenRes = auth_http_post_form(
        'https://oauth2.googleapis.com/token',
        [
            'code' => $code,
            'client_id' => (string)$config['client_id'],
            'client_secret' => (string)$config['client_secret'],
            'redirect_uri' => (string)$config['redirect_uri'],
            'grant_type' => 'authorization_code'
        ],
        ['Content-Type: application/x-www-form-urlencoded']
    );

    if (!$tokenRes['ok']) {
        oauth_callback_redirect_login('Gagal menukar token Google. HTTP ' . (int)$tokenRes['status']);
    }

    $accessToken = trim((string)($tokenRes['data']['access_token'] ?? ''));
    if ($accessToken === '') {
        oauth_callback_redirect_login('Google tidak mengembalikan access token.');
    }

    $userRes = auth_http_get_json(
        'https://openidconnect.googleapis.com/v1/userinfo',
        ['Authorization: Bearer ' . $accessToken]
    );

    if (!$userRes['ok']) {
        oauth_callback_redirect_login('Gagal mengambil profil Google. HTTP ' . (int)$userRes['status']);
    }

    $providerUserId = trim((string)($userRes['data']['sub'] ?? ''));
    $email = trim((string)($userRes['data']['email'] ?? ''));
    $displayName = trim((string)($userRes['data']['name'] ?? ''));
    $avatarUrl = trim((string)($userRes['data']['picture'] ?? ''));
}

if ($provider === 'twitter') {
    $codeVerifier = trim((string)($_SESSION['oauth_twitter_verifier'] ?? ''));
    unset($_SESSION['oauth_twitter_verifier']);

    if ($codeVerifier === '') {
        oauth_callback_redirect_login('Sesi Twitter PKCE tidak valid. Ulangi login.');
    }

    $tokenRes = auth_http_post_form(
        'https://api.twitter.com/2/oauth2/token',
        [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string)$config['redirect_uri'],
            'code_verifier' => $codeVerifier,
            'client_id' => (string)$config['client_id']
        ],
        ['Content-Type: application/x-www-form-urlencoded'],
        (string)$config['client_id'] . ':' . (string)$config['client_secret']
    );

    if (!$tokenRes['ok']) {
        oauth_callback_redirect_login('Gagal menukar token Twitter/X. HTTP ' . (int)$tokenRes['status']);
    }

    $accessToken = trim((string)($tokenRes['data']['access_token'] ?? ''));
    if ($accessToken === '') {
        oauth_callback_redirect_login('Twitter/X tidak mengembalikan access token.');
    }

    $userRes = auth_http_get_json(
        'https://api.twitter.com/2/users/me?user.fields=profile_image_url,name,username',
        ['Authorization: Bearer ' . $accessToken]
    );

    if (!$userRes['ok']) {
        oauth_callback_redirect_login('Gagal mengambil profil Twitter/X. HTTP ' . (int)$userRes['status']);
    }

    $profile = (array)($userRes['data']['data'] ?? []);
    $providerUserId = trim((string)($profile['id'] ?? ''));
    $displayName = trim((string)($profile['name'] ?? ($profile['username'] ?? 'Twitter User')));
    $avatarUrl = trim((string)($profile['profile_image_url'] ?? ''));
    $email = '';
}

if ($providerUserId === '') {
    oauth_callback_redirect_login('Identitas akun dari provider tidak valid.');
}

$result = auth_find_or_create_social_user($mysqli, $provider, $providerUserId, $email, $displayName, $avatarUrl);
if (!$result['ok'] || empty($result['user'])) {
    oauth_callback_redirect_login((string)($result['error'] ?? 'Gagal login dengan akun sosial.'));
}

$user = (array)$result['user'];
auth_login_session($user);

header('Location: ' . auth_role_redirect((string)($user['role'] ?? 'user')));
exit;
