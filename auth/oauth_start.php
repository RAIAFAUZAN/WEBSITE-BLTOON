<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_auth_common.php';

auth_ensure_user_auth_columns($mysqli);

function oauth_start_redirect_login(string $message, string $type = 'danger'): void
{
    header('Location: login.php?msg_type=' . rawurlencode($type) . '&msg=' . rawurlencode($message));
    exit;
}

$provider = strtolower(trim((string)($_GET['provider'] ?? '')));
if (!in_array($provider, ['google', 'twitter'], true)) {
    oauth_start_redirect_login('Provider OAuth tidak didukung.');
}

$config = auth_oauth_config($provider);
if (
    trim((string)($config['client_id'] ?? '')) === '' ||
    trim((string)($config['client_secret'] ?? '')) === '' ||
    trim((string)($config['redirect_uri'] ?? '')) === ''
) {
    oauth_start_redirect_login('Login ' . ucfirst($provider) . ' belum aktif di BLToon. Silakan login pakai email, username, atau nomor telepon.', 'warning');
}

try {
    $state = bin2hex(random_bytes(16));
} catch (Throwable $e) {
    $state = sha1(uniqid('oauth_state', true));
}

$_SESSION['oauth_state'] = $state;
$_SESSION['oauth_provider'] = $provider;

if ($provider === 'google') {
    $params = [
        'client_id' => (string)$config['client_id'],
        'redirect_uri' => (string)$config['redirect_uri'],
        'response_type' => 'code',
        'scope' => (string)$config['scope'],
        'state' => $state,
        'prompt' => 'select_account',
        'access_type' => 'online'
    ];

    $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    header('Location: ' . $url);
    exit;
}

if ($provider === 'twitter') {
    try {
        $codeVerifier = auth_base64url_encode(random_bytes(64));
    } catch (Throwable $e) {
        $codeVerifier = auth_base64url_encode(hash('sha256', uniqid('tw_pkce', true), true));
    }
    $codeChallenge = auth_base64url_encode(hash('sha256', $codeVerifier, true));

    $_SESSION['oauth_twitter_verifier'] = $codeVerifier;

    $params = [
        'response_type' => 'code',
        'client_id' => (string)$config['client_id'],
        'redirect_uri' => (string)$config['redirect_uri'],
        'scope' => (string)$config['scope'],
        'state' => $state,
        'code_challenge' => $codeChallenge,
        'code_challenge_method' => 'S256'
    ];

    $url = 'https://x.com/i/oauth2/authorize?' . http_build_query($params);
    header('Location: ' . $url);
    exit;
}

oauth_start_redirect_login('Metode login sosial belum tersedia saat ini.', 'warning');
