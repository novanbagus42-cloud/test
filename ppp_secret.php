<?php
session_start();
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}
$title = 'PPP Secrets';
$page  = 'pppsecret';

require 'helpers.php';
$routers = loadRouters();
if (empty($routers)) {
    require 'inc_header.php';
    echo "<div class='alert alert-warning'>Belum ada router terdaftar. Silakan <a href='routers.php'>tambah router</a> terlebih dahulu.</div>";
    require 'inc_footer.php';
    exit;
}
$router_id = $_GET['router_id'] ?? $routers[0]['id'];
$current   = getRouterById($router_id) ?? $routers[0];
$search    = trim($_GET['q'] ?? '');

require 'inc_header.php';

$error = '';
$secrets = [];
try {
    $API = connectRouter($current);
    $query = $search ? ['?name' => $search] : [];
    $secrets = $API->comm('/ppp/secret/print', $query);
    $API->disconnect();
} catch (Exception $e) {
    $error = 'Gagal terhubung ke router: ' . $e->getMessage();
}
?>

<!-- ================================================== -->
<!-- TAMBAHKAN BLOK HTML & STYLE INI                    -->
<!-- ================================================== -->
<div class="floating-shapes">
    <div class="shape"></div>
    <div class="shape"></div>
    <div class="shape"></div>
    <div class="shape"></div>
</div>

<style>
/* Style dasar dari index.php */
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
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    overflow: hidden;
    z-index: 0;
    pointer-events: none;
}
.shape {
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.1);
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

/* Penyesuaian untuk halaman ini */
h1 {
    color: white;
}
p.text-muted {
    color: rgba(255, 255, 255, 0.8) !important;
}
.card {
    background-color: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    border: none;
}
.card-header {
    background-color: rgba(255, 255, 255, 0.1);
    border-bottom: 1px solid rgba(255, 255, 255, 0.2);
}
.table {
    --bs-table-color: #333;
    --bs-table-bg: transparent;
    --bs-table-border-color: rgba(0, 0, 0, 0.1);
    --bs-table-striped-bg: rgba(255, 255, 255, 0.05);
    --bs-table-hover-bg: rgba(255, 255, 255, 0.15);
}
.table-hover > tbody > tr:hover > * {
    --bs-table-accent-bg: var(--bs-table-hover-bg);
}
.modal-content {
    background-color: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(15px);
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="mb-0 fw-bold"><i class="bi bi-key-fill me-2"></i>Daftar PPP Secrets</h1>
        <p class="text-muted mb-0">Mengelola user PPPoE pada router: <strong><?= htmlspecialchars($current['name']) ?></strong></p>
    </div>
    <?php // Hanya tampilkan tombol jika user adalah admin ?>
    <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?>
    <a href="ppp_add.php?router_id=<?= $router_id ?>" class="btn btn-light">
        <i class="bi bi-plus-circle me-2"></i>Tambah User Baru
    </a>
    <?php endif; ?>
</div>

<?php if ($error): ?>
  <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-header fw-semibold">
    Total: <span class="badge bg-primary rounded-pill"><?= count($secrets) ?></span> User
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-striped mb-0 align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Status</th>
          <th>Username</th>
          <th>Service</th>
          <th>Profile</th>
          <th>Last Logged Out</th>
          <?php // Hanya tampilkan kolom Aksi jika user adalah admin ?>
          <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?>
          <th class="text-end">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($secrets) && !$error): ?>
          <tr><td colspan="<?= ($_SESSION['role'] ?? 'user') === 'admin' ? '7' : '6' ?>" class="text-center text-muted p-4">Data tidak ditemukan.</td></tr>
        <?php endif; ?>
        <?php foreach ($secrets as $i => $s): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><span class="badge text-bg-<?= ($s['disabled'] ?? 'false') === 'true' ? 'secondary' : 'success' ?>"><?= ($s['disabled'] ?? 'false') === 'true' ? 'Disabled' : 'Enabled' ?></span></td>
            <td><strong><?= htmlspecialchars($s['name']) ?></strong></td>
            <td><?= htmlspecialchars($s['service'] ?? '-') ?></td>
            <td><?= htmlspecialchars($s['profile'] ?? '-') ?></td>
            <td><?= htmlspecialchars($s['last-logged-out'] ?? '-') ?></td>
            <?php // Hanya tampilkan tombol Aksi jika user adalah admin ?>
            <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?>
            <td class="text-end">
                <a href="#" class="btn btn-sm btn-outline-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#secretModal<?= $i ?>" title="Lihat Detail"><i class="bi bi-eye"></i></a>
                <a href="ppp_delete.php?id=<?= urlencode($s['.id']) ?>&router_id=<?= $router_id ?>" class="btn btn-sm btn-outline-danger rounded-pill" onclick="return confirm('Anda yakin ingin menghapus user \'<?= htmlspecialchars($s['name']) ?>\' secara permanen?')" title="Hapus User"><i class="bi bi-trash"></i></a>
            </td>
            <?php endif; ?>
          </tr>
          <!-- Modal -->
          <div class="modal fade" id="secretModal<?= $i ?>" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content rounded-3 shadow">
                <div class="modal-header bg-primary text-white">
                  <h5 class="modal-title">Detail User: <?= htmlspecialchars($s['name']) ?></h5>
                  <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                  <p><strong>Username:</strong> <?= htmlspecialchars($s['name']) ?></p>
                  <p><strong>Password:</strong> <?= htmlspecialchars($s['password'] ?? '-') ?></p>
                  <p><strong>Service:</strong> <?= htmlspecialchars($s['service'] ?? '-') ?></p>
                  <p><strong>Profile:</strong> <?= htmlspecialchars($s['profile'] ?? '-') ?></p>
                  <p><strong>Status:</strong> <span class="badge text-bg-<?= ($s['disabled'] ?? 'false') === 'true' ? 'secondary' : 'success' ?>"><?= ($s['disabled'] ?? 'false') === 'true' ? 'Disabled' : 'Enabled' ?></span></p>
                  <?php if (!empty($s['comment'])): ?>
                    <p class="mb-0"><strong>Komentar:</strong></p>
                    <div class="p-2 bg-light rounded border"><small><?= nl2br(htmlspecialchars($s['comment'])) ?></small></div>
                  <?php endif; ?>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require 'inc_footer.php'; ?>