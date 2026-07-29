<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$msg = 'Fitur temp email sudah dihapus. Silakan gunakan login biasa, nomor telepon, Google, atau Twitter/X.';
header('Location: login.php?msg_type=info&msg=' . rawurlencode($msg));
exit;
