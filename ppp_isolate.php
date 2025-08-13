<?php
session_start();
if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? 'user') !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Akses ditolak.']);
    exit;
}

require 'helpers.php';
header('Content-Type: application/json');

$response = ['success' => false, 'error' => 'Permintaan tidak valid.'];

$user_id = $_POST['user_id'] ?? null;
$router_id = $_POST['router_id'] ?? null;
$action = $_POST['action'] ?? null; // 'isolate' atau 'reconnect'

$isolate_profile_name = 'profile-isolir';

if ($user_id && $router_id && $action) {
    try {
        $router = getRouterById($router_id);
        if (!$router) throw new Exception("Router tidak ditemukan.");

        $API = connectRouter($router);
        $secret = $API->comm('/ppp/secret/print', ['?.id' => $user_id]);
        if (empty($secret)) throw new Exception("User PPP tidak ditemukan.");
        
        $user_data = $secret[0];
        $user_name = $user_data['name'];
        $current_comment = $user_data['comment'] ?? '';
        
        // =================================================================
        // AWAL PERUBAHAN LOGIKA REGEX
        // =================================================================
        // Regex baru yang lebih fleksibel, menangkap semua karakter hingga akhir baris
        $profile_tag_pattern_capture = '/profil_asli:(.+)$/';
        $profile_tag_pattern_remove = '/\s?profil_asli:(.+)$/';
        // =================================================================
        // AKHIR PERUBAHAN LOGIKA REGEX
        // =================================================================

        if ($action === 'isolate') {
            $original_profile = $user_data['profile'];
            
            // Hapus tag profil_asli yang mungkin sudah ada
            $new_comment = preg_replace($profile_tag_pattern_remove, '', $current_comment);
            $new_comment = trim($new_comment . ' profil_asli:' . $original_profile);

            $API->comm('/ppp/secret/set', [
                '.id' => $user_id,
                'profile' => $isolate_profile_name,
                'comment' => $new_comment
            ]);
            $response['message'] = "User berhasil diisolir.";

        } elseif ($action === 'reconnect') {
            // Ambil profil asli dari comment menggunakan regex baru
            if (preg_match($profile_tag_pattern_capture, $current_comment, $matches)) {
                $original_profile = trim($matches[1]);
                
                // Hapus tag profil_asli dari comment
                $new_comment = trim(preg_replace($profile_tag_pattern_remove, '', $current_comment));

                $API->comm('/ppp/secret/set', [
                    '.id' => $user_id,
                    'profile' => $original_profile,
                    'comment' => $new_comment
                ]);
                $response['message'] = "Isolir berhasil dilepas.";
            } else {
                throw new Exception("Profil asli user tidak ditemukan di comment. Tidak dapat mengembalikan.");
            }
        }

        // Putus koneksi user agar profil baru diterapkan
        $active_sessions = $API->comm('/ppp/active/print', ['?name' => $user_name]);
        if (!empty($active_sessions)) {
            $API->comm('/ppp/active/remove', ['.id' => $active_sessions[0]['.id']]);
        }
        
        $API->disconnect();
        $response['success'] = true;

    } catch (Exception $e) {
        $response['error'] = 'Gagal memproses: ' . $e->getMessage();
    }
} else {
    $response['error'] = 'Data tidak lengkap.';
}

echo json_encode($response);
exit;