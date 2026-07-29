<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!empty($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/');
}
$_SESSION = [];
session_destroy();
header('Location: ../index.html');
exit;
