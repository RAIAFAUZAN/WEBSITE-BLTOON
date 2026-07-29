<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function auth_users_columns(mysqli $mysqli): array
{
    $map = [];
    $res = $mysqli->query('SHOW COLUMNS FROM users');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $field = strtolower((string)($row['Field'] ?? ''));
            if ($field !== '') {
                $map[$field] = true;
            }
        }
    }

    return $map;
}

function auth_users_indexes(mysqli $mysqli): array
{
    $map = [];
    $res = $mysqli->query('SHOW INDEX FROM users');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $keyName = strtolower((string)($row['Key_name'] ?? ''));
            if ($keyName !== '') {
                $map[$keyName] = true;
            }
        }
    }

    return $map;
}

function auth_ensure_user_auth_columns(mysqli $mysqli): void
{
    $columns = auth_users_columns($mysqli);

    if (empty($columns['phone_number'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN phone_number VARCHAR(30) NULL AFTER email');
    }
    if (empty($columns['auth_provider'])) {
        $mysqli->query("ALTER TABLE users ADD COLUMN auth_provider VARCHAR(32) NOT NULL DEFAULT 'local' AFTER password");
    }
    if (empty($columns['provider_user_id'])) {
        $mysqli->query('ALTER TABLE users ADD COLUMN provider_user_id VARCHAR(191) NULL AFTER auth_provider');
    }

    $indexes = auth_users_indexes($mysqli);
    if (empty($indexes['idx_users_phone_number'])) {
        $mysqli->query('CREATE INDEX idx_users_phone_number ON users (phone_number)');
    }
    if (empty($indexes['uniq_users_provider_user'])) {
        $mysqli->query('CREATE UNIQUE INDEX uniq_users_provider_user ON users (auth_provider, provider_user_id)');
    }
}

function auth_has_column(mysqli $mysqli, string $columnName): bool
{
    $columnName = strtolower(trim($columnName));
    if ($columnName === '') {
        return false;
    }

    $columns = auth_users_columns($mysqli);
    return !empty($columns[$columnName]);
}

function auth_normalize_phone(string $raw): string
{
    $value = trim($raw);
    if ($value === '') {
        return '';
    }

    $value = preg_replace('/[^0-9+]/', '', $value);
    if ($value === '' || $value === null) {
        return '';
    }

    if (strpos($value, '+') === 0) {
        $digits = preg_replace('/\D/', '', $value);
        if ($digits === null) {
            return '';
        }
        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return '';
        }

        return '+' . $digits;
    }

    if (strpos($value, '0') === 0) {
        $value = '62' . ltrim($value, '0');
    }

    if (strpos($value, '62') === 0) {
        $digits = preg_replace('/\D/', '', $value);
        if ($digits === null) {
            return '';
        }
        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return '';
        }

        return '+' . $digits;
    }

    $digits = preg_replace('/\D/', '', $value);
    if ($digits === null) {
        return '';
    }
    if (strlen($digits) < 9 || strlen($digits) > 15) {
        return '';
    }

    return '+' . $digits;
}

function auth_role_redirect(string $role): string
{
    $r = strtolower(trim($role));
    if ($r === 'admin') {
        return '../admin/';
    }
    if ($r === 'author') {
        return '../author/';
    }

    return '../home.html';
}

function auth_base64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function auth_base64url_decode(string $raw): string
{
    $value = strtr($raw, '-_', '+/');
    $padding = strlen($value) % 4;
    if ($padding > 0) {
        $value .= str_repeat('=', 4 - $padding);
    }

    $decoded = base64_decode($value, true);
    return $decoded !== false ? $decoded : '';
}

function auth_oauth_callback_url(string $provider): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/auth')));
    $scriptDir = rtrim($scriptDir, '/');
    if ($scriptDir === '') {
        $scriptDir = '/auth';
    }

    return $scheme . '://' . $host . $scriptDir . '/oauth_callback.php?provider=' . rawurlencode($provider);
}

function auth_auth_url(string $relativePath): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/auth')));
    $scriptDir = rtrim($scriptDir, '/');
    if ($scriptDir === '') {
        $scriptDir = '/auth';
    }

    return $scheme . '://' . $host . $scriptDir . '/' . ltrim($relativePath, '/');
}

function auth_google_identity_login_url(): string
{
    return auth_auth_url('google_identity_login.php');
}

function auth_session_form_token(string $sessionKey): string
{
    $token = trim((string)($_SESSION[$sessionKey] ?? ''));
    if ($token !== '') {
        return $token;
    }

    try {
        $token = bin2hex(random_bytes(24));
    } catch (Throwable $e) {
        $token = sha1(uniqid($sessionKey, true));
    }

    $_SESSION[$sessionKey] = $token;
    return $token;
}

function auth_oauth_local_config(): array
{
    $path = __DIR__ . DIRECTORY_SEPARATOR . 'oauth_credentials.local.php';
    if (!is_file($path)) {
        return [];
    }

    $data = require $path;
    if (!is_array($data)) {
        return [];
    }

    return $data;
}

function auth_oauth_read_value(array $localConfig, string $provider, string $key, string $envKey, string $default = ''): string
{
    $envVal = trim((string)(getenv($envKey) ?: ''));
    if ($envVal !== '') {
        return $envVal;
    }

    $localVal = trim((string)($localConfig[$provider][$key] ?? ''));
    if ($localVal === '') {
        return $default;
    }

    $placeholderPrefixes = ['isi_', 'your_', 'replace_', 'contoh_', 'paste_'];
    $lower = strtolower($localVal);
    foreach ($placeholderPrefixes as $prefix) {
        if (strpos($lower, $prefix) === 0) {
            return $default;
        }
    }

    return $localVal;
}

function auth_oauth_config(string $provider): array
{
    $provider = strtolower(trim($provider));
    $localConfig = auth_oauth_local_config();

    if ($provider === 'google') {
        return [
            'provider' => 'google',
            'client_id' => auth_oauth_read_value($localConfig, 'google', 'client_id', 'GOOGLE_CLIENT_ID'),
            'client_secret' => auth_oauth_read_value($localConfig, 'google', 'client_secret', 'GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => auth_oauth_read_value($localConfig, 'google', 'redirect_uri', 'GOOGLE_REDIRECT_URI', auth_oauth_callback_url('google')),
            'scope' => 'openid email profile'
        ];
    }

    if ($provider === 'twitter') {
        return [
            'provider' => 'twitter',
            'client_id' => auth_oauth_read_value($localConfig, 'twitter', 'client_id', 'TWITTER_CLIENT_ID'),
            'client_secret' => auth_oauth_read_value($localConfig, 'twitter', 'client_secret', 'TWITTER_CLIENT_SECRET'),
            'redirect_uri' => auth_oauth_read_value($localConfig, 'twitter', 'redirect_uri', 'TWITTER_REDIRECT_URI', auth_oauth_callback_url('twitter')),
            'scope' => 'tweet.read users.read'
        ];
    }

    return [
        'provider' => $provider,
        'client_id' => '',
        'client_secret' => '',
        'redirect_uri' => '',
        'scope' => ''
    ];
}

function auth_http_post_form(string $url, array $fields, array $headers = [], string $basicAuth = ''): array
{
    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'status' => 0,
            'data' => [],
            'error' => 'cURL extension belum aktif di PHP.'
        ];
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));

    $finalHeaders = array_merge(['Accept: application/json'], $headers);
    if ($basicAuth !== '') {
        $finalHeaders[] = 'Authorization: Basic ' . base64_encode($basicAuth);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);

    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return [
            'ok' => false,
            'status' => $status,
            'data' => [],
            'error' => $error !== '' ? $error : 'Permintaan HTTP gagal.'
        ];
    }

    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = [];
    }

    return [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'data' => $data,
        'error' => ''
    ];
}

function auth_http_get_json(string $url, array $headers = []): array
{
    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'status' => 0,
            'data' => [],
            'error' => 'cURL extension belum aktif di PHP.'
        ];
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(['Accept: application/json'], $headers));

    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return [
            'ok' => false,
            'status' => $status,
            'data' => [],
            'error' => $error !== '' ? $error : 'Permintaan HTTP gagal.'
        ];
    }

    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = [];
    }

    return [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'data' => $data,
        'error' => ''
    ];
}

function auth_google_client_class_name(): string
{
    $autoloadCandidates = [
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
        __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
    ];

    foreach ($autoloadCandidates as $autoloadPath) {
        if (is_file($autoloadPath)) {
            require_once $autoloadPath;
        }
    }

    if (class_exists('Google_Client')) {
        return 'Google_Client';
    }
    if (class_exists('\\Google\\Client')) {
        return '\\Google\\Client';
    }

    return '';
}

function auth_google_verify_id_token_with_library(string $idToken, string $clientId): array
{
    $className = auth_google_client_class_name();
    if ($className === '') {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Google API Client Library untuk PHP belum terpasang.'
        ];
    }

    try {
        $client = new $className(['client_id' => $clientId]);
        $payload = $client->verifyIdToken($idToken);
    } catch (Throwable $e) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Verifikasi Google library gagal.'
        ];
    }

    if (!is_array($payload) || empty($payload)) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Token Google tidak valid menurut Google API Client Library.'
        ];
    }

    return [
        'ok' => true,
        'payload' => $payload,
        'error' => ''
    ];
}

function auth_google_verify_id_token_manually(string $idToken, string $clientId): array
{
    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Format ID token Google tidak valid.'
        ];
    }

    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $header = json_decode(auth_base64url_decode($encodedHeader), true);
    $payload = json_decode(auth_base64url_decode($encodedPayload), true);
    $signature = auth_base64url_decode($encodedSignature);

    if (!is_array($header) || !is_array($payload) || $signature === '') {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Isi ID token Google tidak bisa dibaca.'
        ];
    }

    $alg = trim((string)($header['alg'] ?? ''));
    $kid = trim((string)($header['kid'] ?? ''));
    if ($alg !== 'RS256' || $kid === '') {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Header token Google tidak valid.'
        ];
    }

    $certRes = auth_http_get_json('https://www.googleapis.com/oauth2/v1/certs');
    if (!$certRes['ok']) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Gagal mengambil public key Google. HTTP ' . (int)($certRes['status'] ?? 0)
        ];
    }

    $certMap = (array)($certRes['data'] ?? []);
    $publicCert = trim((string)($certMap[$kid] ?? ''));
    if ($publicCert === '') {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Public key Google untuk token ini tidak ditemukan.'
        ];
    }

    $publicKey = openssl_pkey_get_public($publicCert);
    if ($publicKey === false) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Public key Google tidak bisa dipakai.'
        ];
    }

    $signedData = $encodedHeader . '.' . $encodedPayload;
    $verified = openssl_verify($signedData, $signature, $publicKey, OPENSSL_ALGO_SHA256);
    if (is_resource($publicKey) && function_exists('openssl_free_key')) {
        openssl_free_key($publicKey);
    }

    if ($verified !== 1) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Signature ID token Google tidak valid.'
        ];
    }

    $aud = trim((string)($payload['aud'] ?? ''));
    $iss = trim((string)($payload['iss'] ?? ''));
    $sub = trim((string)($payload['sub'] ?? ''));
    $exp = (int)($payload['exp'] ?? 0);

    if ($aud === '' || !hash_equals($clientId, $aud)) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Audience token Google tidak cocok.'
        ];
    }

    if (!in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true)) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Issuer token Google tidak valid.'
        ];
    }

    if ($sub === '') {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'Subject token Google tidak ditemukan.'
        ];
    }

    if ($exp <= 0 || $exp < time()) {
        return [
            'ok' => false,
            'payload' => [],
            'error' => 'ID token Google sudah kedaluwarsa.'
        ];
    }

    return [
        'ok' => true,
        'payload' => $payload,
        'error' => ''
    ];
}

function auth_verify_google_id_token(string $idToken, string $clientId): array
{
    $libraryResult = auth_google_verify_id_token_with_library($idToken, $clientId);
    if (!empty($libraryResult['ok'])) {
        return $libraryResult;
    }

    return auth_google_verify_id_token_manually($idToken, $clientId);
}

function auth_username_base(string $name): string
{
    $base = strtolower(trim($name));
    $base = preg_replace('/[^a-z0-9]+/', '_', $base);
    $base = trim((string)$base, '_');
    if ($base === '') {
        $base = 'user';
    }

    return substr($base, 0, 24);
}

function auth_username_taken(mysqli $mysqli, string $userName): bool
{
    $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE user_name=? LIMIT 1');
    $stmt->bind_param('s', $userName);
    $stmt->execute();
    $stmt->store_result();

    return $stmt->num_rows > 0;
}

function auth_unique_username(mysqli $mysqli, string $seed): string
{
    $base = auth_username_base($seed);
    if (!auth_username_taken($mysqli, $base)) {
        return $base;
    }

    for ($i = 0; $i < 100; $i++) {
        $candidate = $base . rand(10, 99);
        if (!auth_username_taken($mysqli, $candidate)) {
            return $candidate;
        }
    }

    return $base . time();
}

function auth_email_taken(mysqli $mysqli, string $email): bool
{
    $stmt = $mysqli->prepare('SELECT 1 FROM users WHERE email=? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->store_result();

    return $stmt->num_rows > 0;
}

function auth_placeholder_email(string $provider, string $providerUserId): string
{
    $providerKey = strtolower(trim($provider));
    if ($providerKey === '') {
        $providerKey = 'user';
    }

    $local = $providerKey . '_' . preg_replace('/[^a-zA-Z0-9]/', '', $providerUserId);
    if ($local === '' || $local === null) {
        $local = $providerKey . '_' . bin2hex(random_bytes(4));
    }

    $domain = 'social.bltoon.local';

    return $local . '@' . $domain;
}

function auth_fetch_user_by_id(mysqli $mysqli, int $userId): ?array
{
    $stmt = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE id=? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    return $user ?: null;
}

function auth_login_session(array $user): void
{
    $_SESSION['user'] = [
        'id' => (int)($user['id'] ?? 0),
        'user_name' => (string)($user['user_name'] ?? ''),
        'email' => (string)($user['email'] ?? ''),
        'role' => (string)($user['role'] ?? 'user')
    ];
}

function auth_issue_remember_token(mysqli $mysqli, int $userId, int $days = 30): void
{
    $token = bin2hex(random_bytes(32));
    $hashed = hash('sha256', $token);
    $stmt = $mysqli->prepare('UPDATE users SET remember_token=? WHERE id=?');
    $stmt->bind_param('si', $hashed, $userId);
    $stmt->execute();
    setcookie('remember_token', $token, time() + (60 * 60 * 24 * $days), '/');
}

function auth_try_set_avatar(mysqli $mysqli, int $userId, string $avatarUrl): void
{
    $avatarUrl = trim($avatarUrl);
    if ($avatarUrl === '' || !auth_has_column($mysqli, 'avatar_url')) {
        return;
    }

    $stmt = $mysqli->prepare('SELECT avatar_url FROM users WHERE id=? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $existing = trim((string)($row['avatar_url'] ?? ''));

    if ($existing !== '') {
        return;
    }

    $stmtUp = $mysqli->prepare('UPDATE users SET avatar_url=? WHERE id=?');
    $stmtUp->bind_param('si', $avatarUrl, $userId);
    $stmtUp->execute();
}

function auth_find_or_create_social_user(mysqli $mysqli, string $provider, string $providerUserId, string $email, string $displayName, string $avatarUrl = ''): array
{
    $provider = strtolower(trim($provider));
    $providerUserId = trim($providerUserId);
    $email = trim($email);
    $displayName = trim($displayName);

    if ($provider === '' || $providerUserId === '') {
        return ['ok' => false, 'error' => 'Identitas akun sosial tidak valid.', 'user' => null];
    }

    $stmtSocial = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE auth_provider=? AND provider_user_id=? LIMIT 1');
    $stmtSocial->bind_param('ss', $provider, $providerUserId);
    $stmtSocial->execute();
    $socialUser = $stmtSocial->get_result()->fetch_assoc();
    if ($socialUser) {
        if ((int)($socialUser['is_active'] ?? 0) !== 1) {
            return ['ok' => false, 'error' => 'Akun kamu belum aktif. Silakan tunggu persetujuan admin.', 'user' => null];
        }
        auth_try_set_avatar($mysqli, (int)$socialUser['id'], $avatarUrl);
        return ['ok' => true, 'error' => '', 'user' => $socialUser];
    }

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $stmtEmail = $mysqli->prepare('SELECT id,user_name,email,role,is_active FROM users WHERE email=? LIMIT 1');
        $stmtEmail->bind_param('s', $email);
        $stmtEmail->execute();
        $emailUser = $stmtEmail->get_result()->fetch_assoc();
        if ($emailUser) {
            if ((int)($emailUser['is_active'] ?? 0) !== 1) {
                return ['ok' => false, 'error' => 'Akun kamu belum aktif. Silakan tunggu persetujuan admin.', 'user' => null];
            }

            $now = date('Y-m-d H:i:s');
            $stmtLink = $mysqli->prepare('UPDATE users SET auth_provider=?, provider_user_id=?, updated_at=? WHERE id=?');
            $emailUserId = (int)$emailUser['id'];
            $stmtLink->bind_param('sssi', $provider, $providerUserId, $now, $emailUserId);
            $stmtLink->execute();
            auth_try_set_avatar($mysqli, $emailUserId, $avatarUrl);

            $fresh = auth_fetch_user_by_id($mysqli, $emailUserId);
            return ['ok' => true, 'error' => '', 'user' => $fresh];
        }
    }

    $userNameSeed = $displayName !== '' ? $displayName : ($provider . '_user');
    $userName = auth_unique_username($mysqli, $userNameSeed);

    $finalEmail = ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
        ? $email
        : auth_placeholder_email($provider, $providerUserId);

    while (auth_email_taken($mysqli, $finalEmail)) {
        $finalEmail = auth_placeholder_email($provider, $providerUserId . rand(10, 99));
    }

    $randomPassword = bin2hex(random_bytes(16));
    $hash = password_hash($randomPassword, PASSWORD_DEFAULT);
    $now = date('Y-m-d H:i:s');

    $stmtCreate = $mysqli->prepare('INSERT INTO users (created_at, updated_at, deleted_at, created_by, updated_by, user_name, email, password, remember_token, role, is_active, phone_number, auth_provider, provider_user_id) VALUES (?, ?, NULL, 0, 0, ?, ?, ?, NULL, "user", 1, NULL, ?, ?)');
    $stmtCreate->bind_param('sssssss', $now, $now, $userName, $finalEmail, $hash, $provider, $providerUserId);

    if (!$stmtCreate->execute()) {
        return ['ok' => false, 'error' => 'Gagal membuat akun sosial baru.', 'user' => null];
    }

    $newId = (int)$mysqli->insert_id;
    auth_try_set_avatar($mysqli, $newId, $avatarUrl);

    $user = auth_fetch_user_by_id($mysqli, $newId);
    if (!$user) {
        return ['ok' => false, 'error' => 'Akun sosial berhasil dibuat tapi gagal dibaca.', 'user' => null];
    }

    return ['ok' => true, 'error' => '', 'user' => $user];
}
