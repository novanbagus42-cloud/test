<?php
session_start();
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}
if (($_SESSION['role'] ?? 'user') !== 'admin') {
    require 'inc_header.php';
    echo "<div class='alert alert-danger'><h3>Akses Ditolak</h3><p>Hanya <strong>admin</strong> yang dapat mengakses halaman ini.</p></div>";
    require 'inc_footer.php';
    exit;
}

$title = 'Kelola Router';
$page  = 'routers';

require 'helpers.php';
$routers = loadRouters();

if (isset($_GET['del'])) {
  $routers = array_values(array_filter($routers, fn($r) => $r['id'] !== $_GET['del']));
  saveRouters($routers);
  header('Location: routers.php?status=deleted');
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_router'])) {
  $data = [
    'name'           => trim($_POST['name'] ?? ''),
    'host'           => trim($_POST['host'] ?? ''),
    'user'           => trim($_POST['user'] ?? ''),
    'pass'           => trim($_POST['pass'] ?? ''),
    'port'           => (int)($_POST['port'] ?? 8728),
    'public_forward' => trim($_POST['public_forward'] ?? ''),
    'nat_fixed_port' => (int)($_POST['nat_fixed_port'] ?? 4001),
    'local_port'     => (int)($_POST['local_port'] ?? 80),
  ];

  if ($data['name'] && $data['host']) { // Validasi dasar
    $edit_id = $_POST['edit_id'] ?? '';
    if ($edit_id) {
      foreach ($routers as &$r) {
        if ($r['id'] === $edit_id) {
          $r = array_merge($r, $data);
          break;
        }
      }
      $status = 'updated';
    } else {
      $data['id'] = uniqid('r');
      $routers[]  = $data;
      $status = 'added';
    }
    saveRouters($routers);
    header("Location: routers.php?status=$status");
    exit;
  }
}

$edit_id = $_GET['edit'] ?? '';
$edit_router = $edit_id ? getRouterById($edit_id) : null;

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
    height: 100%;
}
.card-header {
    background-color: rgba(255, 255, 255, 0.1);
    border-bottom: 1px solid rgba(255, 255, 255, 0.2);
}
.table {
    --bs-table-color: #333;
    --bs-table-bg: transparent;
    --bs-table-border-color: rgba(0, 0, 0, 0.1);
    --bs-table-hover-bg: rgba(255, 255, 255, 0.15);
}
.table-hover > tbody > tr:hover > * {
    --bs-table-accent-bg: var(--bs-table-hover-bg);
}
</style>

<h1 class="mb-4 fw-bold">Kelola Router</h1>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card shadow-sm">
      <div class="card-header fw-semibold <?= $edit_router ? 'text-dark' : 'text-dark' ?>">
        <i class="bi <?= $edit_router ? 'bi-pencil-square' : 'bi-plus-circle' ?> me-2"></i>
        <?= $edit_router ? 'Edit Router' : 'Tambah Router Baru' ?>
      </div>
      <div class="card-body">
        <form method="post" class="row g-3">
          <input type="hidden" name="save_router" value="1">
          <input type="hidden" name="edit_id"  value="<?= $edit_router['id'] ?? '' ?>">
          <div class="col-12"><label class="form-label">Nama Router</label><input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($edit_router['name'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label">IP / Host</label><input type="text" name="host" class="form-control" required value="<?= htmlspecialchars($edit_router['host'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label">Username</label><input type="text" name="user" class="form-control" required value="<?= htmlspecialchars($edit_router['user'] ?? 'admin') ?>"></div>
          <div class="col-md-6"><label class="form-label">Password</label><input type="password" name="pass" class="form-control" value="<?= htmlspecialchars($edit_router['pass'] ?? '') ?>"></div>
          <div class="col-md-4"><label class="form-label">Port API</label><input type="number" name="port" class="form-control" value="<?= htmlspecialchars($edit_router['port'] ?? 8728) ?>"></div>
          <div class="col-md-4"><label class="form-label">Port Publik</label><input type="number" name="nat_fixed_port" class="form-control" value="<?= htmlspecialchars($edit_router['nat_fixed_port'] ?? 4001) ?>"></div>
          <div class="col-md-4"><label class="form-label">Port Lokal</label><input type="number" name="local_port" class="form-control" value="<?= htmlspecialchars($edit_router['local_port'] ?? 80) ?>"></div>
          <div class="col-12"><label class="form-label">IP Publik (Forward)</label><input type="text" name="public_forward" class="form-control" placeholder="Opsional" value="<?= htmlspecialchars($edit_router['public_forward'] ?? '') ?>"></div>
          <div class="col-12 d-grid gap-2">
            <button class="btn <?= $edit_router ? 'btn-warning' : 'btn-primary' ?>"><i class="bi bi-check-circle me-2"></i><?= $edit_router ? 'Simpan Perubahan' : 'Tambah Router' ?></button>
            <?php if ($edit_router): ?><a href="routers.php" class="btn btn-outline-secondary">Batal Edit</a><?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-header fw-semibold">
        <i class="bi bi-list-ul me-2"></i>Router Terdaftar (<?= count($routers) ?>)
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>#</th><th>Nama</th><th>Host:Port</th><th>User</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php if (empty($routers)): ?>
                <tr><td colspan="5" class="text-center text-muted p-4">Belum ada router yang ditambahkan.</td></tr>
            <?php endif; ?>
            <?php foreach ($routers as $i => $r): ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td><strong><?= htmlspecialchars($r['name']) ?></strong></td>
                <td><?= htmlspecialchars($r['host']) ?>:<?= $r['port'] ?></td>
                <td><?= htmlspecialchars($r['user']) ?></td>
                <td>
                  <a href="?edit=<?= $r['id'] ?>" class="btn btn-sm btn-outline-warning rounded-pill"><i class="bi bi-pencil"></i></a>
                  <a href="?del=<?= $r['id'] ?>" class="btn btn-sm btn-outline-danger rounded-pill" onclick="return confirm('Anda yakin ingin menghapus router ini?');"><i class="bi bi-trash"></i></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require 'inc_footer.php'; ?>
