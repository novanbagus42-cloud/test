<?php
session_start();
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}
// Tambahkan pengecekan role di sini
if (($_SESSION['role'] ?? 'user') !== 'admin') {
    $title = 'Akses Ditolak';
    require 'inc_header.php';
    echo "<div class='alert alert-danger'><h3>Akses Ditolak</h3><p>Hanya <strong>admin</strong> yang dapat mengakses halaman ini.</p></div>";
    require 'inc_footer.php';
    exit; // Hentikan eksekusi skrip
}

$title = 'Tambah User PPPoE';
$page  = 'pppsecret';

require 'helpers.php';
$routers = loadRouters();
if (empty($routers)) {
    require 'inc_header.php';
    echo "<div class='alert alert-warning'>Belum ada router terdaftar.</div>";
    require 'inc_footer.php';
    exit;
}

$router_id = $_GET['router_id'] ?? $routers[0]['id'];
$current_router = getRouterById($router_id);

$success = $error = '';
$profiles = [];

// Ambil daftar profile dari router
if ($current_router) {
    try {
        $API = connectRouter($current_router);
        $profiles = $API->comm('/ppp/profile/print');
        $API->disconnect();
    } catch (Exception $e) {
        $error = "Gagal mengambil daftar profile dari router: " . $e->getMessage();
    }
}

// Proses penambahan user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $data = [
        'name'      => $_POST['username'],
        'password'  => $_POST['password'],
        'service'   => $_POST['service'],
        'profile'   => $_POST['profile'],
        'comment'   => $_POST['comment'] ?? '',
    ];

    if (!empty($data['name']) && !empty($data['password'])) {
        try {
            $API = connectRouter($current_router);
            $API->comm('/ppp/secret/add', $data);
            $API->disconnect();
            $success = "User '{$data['name']}' berhasil ditambahkan.";
        } catch (Exception $e) {
            $error = "Gagal menambahkan user: " . $e->getMessage();
        }
    } else {
        $error = "Username dan Password tidak boleh kosong.";
    }
}

require 'inc_header.php';
?>

<div class="floating-shapes">
    <div class="shape"></div>
    <div class="shape"></div>
    <div class="shape"></div>
    <div class="shape"></div>
</div>

<style>
body {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    font-family: 'Poppins', sans-serif;
}
.container {
    position: relative;
    z-index: 1;
}
.floating-shapes {
    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
    overflow: hidden; z-index: 0; pointer-events: none;
}
.shape {
    position: absolute; border-radius: 50%; background: rgba(255, 255, 255, 0.1);
    animation: float-shapes 6s ease-in-out infinite;
}
.shape:nth-child(1) { width: 80px; height: 80px; top: 10%; left: 10%; animation-delay: -2s; }
.shape:nth-child(2) { width: 120px; height: 120px; top: 20%; right: 10%; animation-delay: -4s; }
.shape:nth-child(3) { width: 60px; height: 60px; bottom: 10%; left: 20%; animation-delay: -1s; }
.shape:nth-child(4) { width: 100px; height: 100px; bottom: 20%; right: 20%; animation-delay: -3s; }

@keyframes float-shapes {
    0%, 100% { transform: translateY(0px) rotate(0deg); }
    50% { transform: translateY(-20px) rotate(180deg); }
}

h1 {
    color: white;
}
.card {
    background-color: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border: none;
}
.btn-outline-secondary {
    color: white;
    border-color: rgba(255, 255, 255, 0.5);
}
.btn-outline-secondary:hover {
    background-color: rgba(255, 255, 255, 0.2);
    border-color: rgba(255, 255, 255, 0.5);
    color: white;
}
</style>

<h1 class="mb-4 fw-bold"><i class="bi bi-person-plus-fill me-2"></i>Tambah User PPPoE</h1>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php elseif ($error): ?>
<div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-body p-4">
        <form method="post">
            <input type="hidden" name="add_user" value="1">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Router Tujuan</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($current_router['name']) ?>" readonly>
                </div>
                 <div class="col-md-6">
                    <label class="form-label fw-semibold">Service</label>
                    <select name="service" class="form-select">
                        <option value="pppoe" selected>PPPoE</option>
                        <option value="any">Any</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Username</label>
                    <input type="text" name="username" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Password</label>
                    <input type="text" name="password" class="form-control" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label fw-semibold">Profile</label>
                    <select name="profile" class="form-select" required>
                        <option value="">-- Pilih Profile --</option>
                        <?php foreach($profiles as $p): ?>
                        <option value="<?= htmlspecialchars($p['name']) ?>"><?= htmlspecialchars($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                     <label class="form-label fw-semibold">Komentar (Opsional)</label>
                     <textarea name="comment" class="form-control" rows="2"></textarea>
                </div>
                <div class="col-12 d-grid">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-2"></i>Simpan User</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="mt-3">
    <a href="ppp_secret.php?router_id=<?= $router_id ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-2"></i>Kembali ke Daftar PPP Secrets
    </a>
</div>