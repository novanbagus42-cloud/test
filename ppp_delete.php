<?php
session_start();
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}

// Tambahkan pengecekan role di sini
if ($_SESSION['role'] !== 'admin') {
    $router_id = $_GET['router_id'] ?? '';
    // Kembali ke halaman daftar user tanpa melakukan apa-apa
    header('Location: ppp_secret.php?router_id=' . $router_id);
    exit;
}

require 'helpers.php';

if (isset($_GET['id']) && isset($_GET['router_id'])) {
    $router_id = $_GET['router_id'];
    $user_id = $_GET['id'];
    
    $router = getRouterById($router_id);

    if ($router) {
        try {
            $API = connectRouter($router);
            $API->comm('/ppp/secret/remove', [
                '.id' => $user_id
            ]);
            $API->disconnect();
        } catch (Exception $e) {
            // Opsional: simpan pesan error di session untuk ditampilkan
            $_SESSION['error_message'] = "Gagal menghapus user: " . $e->getMessage();
        }
    }
}

// Kembali ke halaman daftar user
header('Location: ppp_secret.php?router_id=' . $router_id);
exit;