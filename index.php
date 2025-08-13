<?php
session_start();

// =================================================================
// KUMPULAN FUNGSI AJAX DI ATAS
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    // PENGAMANAN: Hanya admin yang boleh menghapus user
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Akses ditolak: Aksi ini hanya untuk admin.']);
        exit;
    }
    require 'helpers.php'; header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Permintaan tidak valid.'];
    if (isset($_POST['router_id'], $_POST['user_id'])) {
        try {
            $router_id = $_POST['router_id']; $user_mikrotik_id = $_POST['user_id'];
            $current = getRouterById($router_id); if (!$current) { throw new Exception("Router tidak ditemukan."); }
            $API = connectRouter($current);
            $API->comm('/ppp/secret/remove', ['.id' => $user_mikrotik_id]); $API->disconnect();
            $response = ['success' => true];
        } catch (Exception $e) { $response['error'] = 'Gagal menghapus user: ' . $e->getMessage(); }
    }
    echo json_encode($response); exit;
}
if (isset($_GET['action']) && $_GET['action'] === 'get_profiles') {
    require 'helpers.php'; header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Permintaan tidak valid.', 'data' => []]; $router_id = $_GET['router_id'] ?? null;
    if ($router_id) {
        try {
            // Jika router_id adalah 'all', gunakan router pertama untuk mengambil contoh profil
            if ($router_id === 'all') {
                $all_routers = loadRouters();
                if (empty($all_routers)) throw new Exception("Tidak ada router terdaftar.");
                $current = $all_routers[0];
            } else {
                 $current = getRouterById($router_id); if (!$current) throw new Exception("Router tidak ditemukan.");
            }
            $API = connectRouter($current); $profiles = $API->comm('/ppp/profile/print'); $API->disconnect();
            $response = ['success' => true, 'data' => $profiles];
        } catch (Exception $e) { $response['error'] = 'Gagal mengambil profil: ' . $e->getMessage(); }
    }
    echo json_encode($response); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    // PENGAMANAN: Hanya admin yang boleh menambah user
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Akses ditolak: Aksi ini hanya untuk admin.']);
        exit;
    }
    require 'helpers.php'; header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Data tidak lengkap.'];
    
    if (isset($_POST['router_id'], $_POST['name'], $_POST['password'], $_POST['service'], $_POST['profile'])) {
        try {
            $router_id = $_POST['router_id'];
            if ($router_id === 'all') {
                throw new Exception("Silakan pilih satu router spesifik untuk menambahkan user.");
            }
            $current = getRouterById($router_id);
            if (!$current) throw new Exception("Router tidak ditemukan.");

            $sales = $_POST['sales'] ?? '';
            $nominal_raw = $_POST['nominal'] ?? '';
            $tgl_pasang_raw = $_POST['tgl_pasang'] ?? '';
            
            $new_comment_parts = [];
            if (!empty($sales)) {
                $new_comment_parts[] = 'sales:' . $sales;
            }

            if (is_numeric($nominal_raw) && $nominal_raw >= 1000) {
                $formatted_nominal = ($nominal_raw / 1000) . 'k';
                $new_comment_parts[] = $formatted_nominal;
            }

            if (!empty($tgl_pasang_raw)) {
                try {
                    $date_obj = new DateTime($tgl_pasang_raw);
                    $formatted_tgl = $date_obj->format('d-m-Y');
                    $new_comment_parts[] = $formatted_tgl;
                } catch (Exception $e) {
                    $new_comment_parts[] = $tgl_pasang_raw;
                }
            }

            $final_comment = implode(' ', $new_comment_parts);

            $API = connectRouter($current);
            $API->comm('/ppp/secret/add', [
                'name'     => $_POST['name'],
                'password' => $_POST['password'],
                'service'  => $_POST['service'],
                'profile'  => $_POST['profile'],
                'comment'  => $final_comment,
            ]);
            $API->disconnect();
            $response = ['success' => true];
        } catch (Exception $e) {
            $response['error'] = 'Gagal menambah user: ' . $e->getMessage();
        }
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user') {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Akses ditolak: Aksi ini hanya untuk admin.']);
        exit;
    }
    require 'helpers.php'; header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Data tidak lengkap.'];
    if (isset($_POST['router_id'], $_POST['user_mikrotik_id'], $_POST['name'], $_POST['password'], $_POST['service'], $_POST['profile'])) {
        try {
            $router_id = $_POST['router_id']; $user_mikrotik_id = $_POST['user_mikrotik_id'];
            $current = getRouterById($router_id); if (!$current) throw new Exception("Router tidak ditemukan.");
            $API = connectRouter($current);
            $params = [ '.id' => $user_mikrotik_id, 'name' => $_POST['name'], 'password' => $_POST['password'], 'service' => $_POST['service'], 'profile' => $_POST['profile'], 'comment' => $_POST['comment'] ?? '', ];
            $API->comm('/ppp/secret/set', $params); $API->disconnect();
            $response = ['success' => true];
        } catch (Exception $e) { $response['error'] = 'Gagal memperbarui user: ' . $e->getMessage(); }
    }
    echo json_encode($response); exit;
}
// =================================================================
// AKHIR DARI FUNGSI AJAX
// =================================================================


if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

function uptimeToSeconds($uptime) {
    $totalSeconds = 0; preg_match_all('/(\d+)([wdhms])/', $uptime, $matches, PREG_SET_ORDER);
    $units = ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
    foreach ($matches as $match) { $totalSeconds += (int)$match[1] * ($units[$match[2]] ?? 0); }
    return $totalSeconds;
}

// =================================================================
// BAGIAN AJAX: UNTUK MENGAMBIL DATA UTAMA (GET) - DENGAN MODIFIKASI
// =================================================================
if (isset($_GET['fetch'])) {
    require 'helpers.php';
    header('Content-Type: application/json');

    $all_routers = loadRouters();
    if (!$all_routers) { echo json_encode(['error' => 'Belum ada router terdaftar.']); exit; }

    $is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
    $sales_user = $_SESSION['username'];

    $search = $_GET['search'] ?? '';
    $router_id_get = $_GET['router_id'] ?? ($is_admin ? 'all' : null);
    $sales_filter = $_GET['sales_filter'] ?? 'all';

    $response = [
        'online_list' => [], 'offline_list' => [], 'online_count' => 0,
        'offline_count' => 0, 'total_count' => 0, 'error' => ''
    ];

    $all_online_list_raw = [];
    $all_secrets_raw = [];
    $cumulative_error = [];

    $routers_to_process = [];
    if ($is_admin) {
        if ($router_id_get === 'all') {
            $routers_to_process = $all_routers;
        } else {
            $current = getRouterById($router_id_get);
            if ($current) $routers_to_process[] = $current;
        }
    } else {
        $routers_to_process = $all_routers;
    }

    try {
        foreach ($routers_to_process as $current) {
            try {
                $API = connectRouter($current);
                $online_list = $API->comm('/ppp/active/print');
                $secrets     = $API->comm('/ppp/secret/print');
                $API->disconnect();

                foreach ($secrets as &$secret) { $secret['router_name'] = $current['name']; $secret['router_id_for_action'] = $current['id']; } unset($secret);
                foreach ($online_list as &$online) { $online['router_name'] = $current['name']; $online['router_id_for_action'] = $current['id']; } unset($online);

                $all_secrets_raw = array_merge($all_secrets_raw, $secrets);
                $all_online_list_raw = array_merge($all_online_list_raw, $online_list);
            } catch (Exception $e) {
                $cumulative_error[] = "Router '{$current['name']}': {$e->getMessage()}";
            }
        }

        if (!empty($cumulative_error)) {
             throw new Exception(implode("\n", $cumulative_error));
        }

        $all_secrets = [];
        if (!$is_admin) {
            $all_secrets = array_filter($all_secrets_raw, function($s) use ($sales_user) {
                return isset($s['comment']) && strpos($s['comment'], 'sales:' . $sales_user) !== false;
            });
        } else {
            if ($sales_filter !== 'all') {
                $all_secrets = array_filter($all_secrets_raw, function($s) use ($sales_filter) {
                    return isset($s['comment']) && strpos($s['comment'], 'sales:' . $sales_filter) !== false;
                });
            } else {
                $all_secrets = $all_secrets_raw;
            }
        }
        
        $managed_user_names = array_column($all_secrets, 'name');
        $all_online_list = array_filter($all_online_list_raw, fn($a) => in_array($a['name'], $managed_user_names));

        $secrets_by_name = array_column($all_secrets, null, 'name');
        foreach ($all_online_list as &$active_user) {
            if (isset($secrets_by_name[$active_user['name']])) {
                $active_user = array_merge($secrets_by_name[$active_user['name']], $active_user);
            }
        }
        unset($active_user);

        $online_names = array_column($all_online_list, 'name');
        $offline_names = array_diff(array_keys($secrets_by_name), $online_names);
        $all_offline_list = array_intersect_key($secrets_by_name, array_flip($offline_names));

        usort($all_online_list, fn($a, $b) => uptimeToSeconds($a['uptime'] ?? '0s') <=> uptimeToSeconds($b['uptime'] ?? '0s'));
        
        if ($search) {
            $all_online_list = array_filter($all_online_list, fn($u) => stripos($u['name'], $search) !== false);
            $all_offline_list = array_filter($all_offline_list, fn($u) => stripos($u['name'], $search) !== false);
        }

        $response['online_list']   = array_values($all_online_list);
        $response['offline_list']  = array_values($all_offline_list);
        $response['online_count']  = count($all_online_list);
        $response['offline_count'] = count($all_offline_list);
        $response['total_count']   = count($all_secrets);

    } catch (Exception $e) {
        $response['error'] = $e->getMessage();
    }

    echo json_encode($response);
    exit;
}

// =================================================================
// BAGIAN HALAMAN UTAMA
// =================================================================
$title = 'NOC Panel';
$page  = 'dashboard';
require 'helpers.php';
$routers = loadRouters();
$sales_list = loadSales();

if (!$routers && $is_admin) {
    $title = 'Error';
    require 'inc_header.php';
    echo "<div class='alert alert-danger'>Belum ada router terdaftar. <a href='routers.php'>Klik di sini</a> untuk menambahkan router baru.</div>";
    require 'inc_footer.php';
    exit;
}

if ($is_admin) {
    $current_router_id = $_GET['router_id'] ?? 'all';
    if ($current_router_id === 'all') {
        $current_router_name = 'Semua Router';
    } else {
        $current = getRouterById($current_router_id);
        $current_router_name = $current ? $current['name'] : 'Router Tidak Valid';
    }
} else {
    $current_router_id = null;
    $current_router_name = 'Semua Router';
}

require 'inc_header.php';
?>

<style>
    body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; font-family: 'Poppins', sans-serif; }
    .status-dot { width: 1rem; height: 1rem; border-radius: 50%; flex-shrink: 0; }
    .pulse { animation: pulse-animation 2s infinite; }
    @keyframes pulse-animation { 0% { transform: scale(1); } 50% { transform: scale(1.1); } 100% { transform: scale(1); } }
    .filterable-card { cursor: pointer; transition: transform 0.2s ease-in-out; }
    .filterable-card:hover { transform: translateY(-5px); }
</style>

<div class="row g-3 mb-4">
    <div class="col-4" id="online-card">
        <div class="card text-white bg-success shadow-sm h-100 filterable-card">
            <div class="card-body text-center p-2"><h6 class="card-title mb-0"><i class="bi bi-person-check-fill"></i> Online</h6><p class="card-text fs-2 fw-bold" id="online-count">...</p></div>
        </div>
    </div>
    <div class="col-4" id="offline-card">
        <div class="card text-white bg-danger shadow-sm h-100 filterable-card">
            <div class="card-body text-center p-2"><h6 class="card-title mb-0"><i class="bi bi-person-x-fill"></i> Offline</h6><p class="card-text fs-2 fw-bold" id="offline-count">...</p></div>
        </div>
    </div>
    <div class="col-4" id="total-card">
        <div class="card text-white bg-info shadow-sm h-100 filterable-card">
            <div class="card-body text-center p-2"><h6 class="card-title mb-0"><i class="bi bi-people-fill"></i> Total User</h6><p class="card-text fs-2 fw-bold" id="total-count">...</p></div>
        </div>
    </div>
</div>

<h1 class="mb-3 fw-bold text-white">Dashboard – <span id="router-name"><?= htmlspecialchars($current_router_name) ?></span></h1>

<div class="card shadow-sm mb-4 <?= $is_admin ? '' : 'd-none' ?>">
    <div class="card-body">
        <form id="filter-form" class="row g-3 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label for="router_id" class="form-label fw-semibold">Pilih Router:</label>
                <select id="router_id" name="router_id" class="form-select">
                    <option value="all"<?= 'all' === $current_router_id ? ' selected' : '' ?>>Semua Router</option>
                    <?php foreach ($routers as $r): ?><option value="<?= $r['id'] ?>"<?= $r['id'] === $current_router_id ? ' selected' : '' ?>><?= htmlspecialchars($r['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label for="sales_filter" class="form-label fw-semibold">Pilih Sales:</label>
                <select id="sales_filter" name="sales_filter" class="form-select">
                    <option value="all" selected>Semua Sales</option>
                    <?php foreach ($sales_list as $sale): ?>
                        <option value="<?= htmlspecialchars($sale) ?>"><?= htmlspecialchars($sale) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-6 col-md-12">
                <label for="search" class="form-label fw-semibold">Cari User:</label>
                <div class="input-group"><input type="text" id="search" name="search" class="form-control" placeholder="Ketik nama user lalu klik Cari"><button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button></div>
            </div>
        </form>
    </div>
</div>

<div class="d-flex justify-content-center mb-4">
    <?php if ($is_admin): ?>
    <button class="btn btn-success me-2" type="button" id="show-add-user-modal-btn"><i class="bi bi-plus-circle-fill"></i> Tambah User</button>
    <?php endif; ?>
    <button class="btn btn-info text-white" type="button" id="refresh-data-btn"><i class="bi bi-arrow-clockwise"></i> Refresh Data</button>
</div>


<div id="error-container" class="alert alert-danger shadow-sm d-none"><i class="bi bi-exclamation-triangle-fill me-2"></i><span id="error-message"></span></div>

<div class="row g-4">
    <div class="col-12" id="offline-list-container"><div class="card shadow-sm border-0 h-100"><div class="card-header bg-danger text-white fw-semibold">🔴 User Offline (<span id="offline-header-count">...</span>)</div><div class="list-group list-group-flush" id="offline-user-list"></div></div></div>
    <div class="col-12" id="online-list-container"><div class="card shadow-sm border-0 h-100"><div class="card-header bg-success text-white fw-semibold">🟢 User Online (<span id="online-header-count">...</span>)</div><div class="list-group list-group-flush" id="online-user-list"></div></div></div>
</div>

<div class="modal fade" id="detailUserModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="detailModalTitle">Detail User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="detailModalBody"></div>
<div class="modal-footer">
    <?php if ($is_admin): ?>
    <button type="button" id="delete-user-btn" class="btn btn-danger me-auto"><i class="bi bi-trash-fill"></i> Hapus User</button>
    <button type="button" id="edit-user-btn" class="btn btn-primary"><i class="bi bi-pencil-fill"></i> Edit User</button>
    <?php endif; ?>
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
</div>
</div></div></div>

<?php if ($is_admin): ?>
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Tambah User Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="add-user-form" novalidate>
                    <div class="alert alert-info small"><i class="bi bi-info-circle-fill"></i> Untuk menambahkan user, Anda harus memilih satu router spesifik di filter dashboard.</div>
                    <div class="row g-3">
                        <div class="col-md-6 mb-3"><label for="add-name" class="form-label">Username</label><input type="text" class="form-control" id="add-name" required></div>
                        <div class="col-md-6 mb-3"><label for="add-password" class="form-label">Password</label><input type="text" class="form-control" id="add-password" required></div>
                        <div class="col-md-6 mb-3"><label for="add-service" class="form-label">Service</label><select class="form-select" id="add-service"><option value="pppoe" selected>pppoe</option><option value="any">any</option><option value="l2tp">l2tp</option><option value="ovpn">ovpn</option><option value="sstp">sstp</option></select></div>
                        <div class="col-md-6 mb-3"><label for="add-profile" class="form-label">Profile</label><select class="form-select" id="add-profile" required><option value="" disabled selected>Memuat profil...</option></select></div>
                        <hr>
                        <div class="col-md-6 mb-3"><label for="add-sales" class="form-label">Pilih Sales</label><select class="form-select" id="add-sales"><option value="" selected>- Tanpa Sales -</option><?php foreach ($sales_list as $sale): ?><option value="<?= htmlspecialchars($sale) ?>"><?= htmlspecialchars($sale) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6 mb-3"><label for="add-nominal" class="form-label">Nominal Bulanan</label><input type="text" class="form-control" id="add-nominal" placeholder="Rp 100.000" inputmode="numeric"></div>
                        <div class="col-12 mb-3"><label for="add-tgl-pasang" class="form-label">Tanggal Pemasangan</label><input type="date" class="form-control" id="add-tgl-pasang"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" form="add-user-form" id="add-user-btn">Simpan</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editUserModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Edit User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form id="edit-user-form" novalidate><input type="hidden" id="edit-user-mikrotik-id"><div class="mb-3"><label for="edit-name" class="form-label">Username</label><input type="text" class="form-control" id="edit-name" required></div><div class="mb-3"><label for="edit-password" class="form-label">Password</label><input type="text" class="form-control" id="edit-password" required></div><div class="mb-3"><label for="edit-service" class="form-label">Service</label><select class="form-select" id="edit-service"><option value="pppoe">pppoe</option><option value="any">any</option><option value="l2tp">l2tp</option><option value="ovpn">ovpn</option><option value="sstp">sstp</option></select></div><div class="mb-3"><label for="edit-profile" class="form-label">Profile</label><select class="form-select" id="edit-profile" required><option value="" disabled selected>Memuat profil...</option></select></div><div class="mb-3"><label for="edit-comment" class="form-label">Informasi Penagihan (Opsional)</label><textarea class="form-control" id="edit-comment" rows="2"></textarea></div></form></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary" form="edit-user-form" id="edit-user-submit-btn">Simpan Perubahan</button></div></div></div></div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const isAdmin = <?= json_encode($is_admin) ?>;
    const filterForm = document.getElementById('filter-form');
    const routerSelect = document.getElementById('router_id');
    const salesFilterSelect = document.getElementById('sales_filter');
    const searchInput = document.getElementById('search');
    const errorContainer = document.getElementById('error-container');
    const errorMessage = document.getElementById('error-message');
    const onlineCountEl = document.getElementById('online-count');
    const offlineCountEl = document.getElementById('offline-count');
    const totalCountEl = document.getElementById('total-count');
    const onlineHeaderCountEl = document.getElementById('online-header-count');
    const offlineHeaderCountEl = document.getElementById('offline-header-count');
    const onlineList = document.getElementById('online-user-list');
    const offlineList = document.getElementById('offline-user-list');
    const detailModal = new bootstrap.Modal(document.getElementById('detailUserModal'));
    const refreshDataBtn = document.getElementById('refresh-data-btn');

    const onlineCard = document.getElementById('online-card');
    const offlineCard = document.getElementById('offline-card');
    const totalCard = document.getElementById('total-card');
    const onlineListContainer = document.getElementById('online-list-container');
    const offlineListContainer = document.getElementById('offline-list-container');

    function filterLists(status) {
        const showOnline = (status === 'online' || status === 'all');
        const showOffline = (status === 'offline' || status === 'all');
        onlineListContainer.classList.toggle('d-none', !showOnline);
        offlineListContainer.classList.toggle('d-none', !showOffline);
    }

    onlineCard.addEventListener('click', () => filterLists('online'));
    offlineCard.addEventListener('click', () => filterLists('offline'));
    totalCard.addEventListener('click', () => filterLists('all'));

    let currentUserInModal = null;

    async function fetchData() {
        showLoading();
        let url = `?fetch=true`;
        if (isAdmin) {
            url += `&router_id=${routerSelect.value}&sales_filter=${salesFilterSelect.value}&search=${searchInput.value}`;
        } else {
            url += `&search=${searchInput.value}`;
        }
        
        try {
            const response = await fetch(url);
            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
            const data = await response.json();
            if (data.error) throw new Error(data.error);
            hideError();
            updateUI(data);
        } catch (e) {
            showError(`Gagal memuat data: ${e.message}. Periksa koneksi dan status router.`);
            clearUI();
        }
    }

    function updateUI(data) {
        onlineCountEl.textContent = data.online_count;
        offlineCountEl.textContent = data.offline_count;
        totalCountEl.textContent = data.total_count;
        onlineHeaderCountEl.textContent = data.online_count;
        offlineHeaderCountEl.textContent = data.offline_count;
        if (data.online_count > 0) { onlineCountEl.classList.add('pulse'); } 
        else { onlineCountEl.classList.remove('pulse'); }

        if (isAdmin) {
            document.getElementById('router-name').textContent = routerSelect.options[routerSelect.selectedIndex].text;
        } else {
            document.getElementById('router-name').textContent = 'Semua Router';
        }

        onlineList.innerHTML = data.online_list.length > 0 ? data.online_list.map(user => createSummaryItem(user, true)).join('') : '<div class="list-group-item text-center text-muted p-4">Tidak ada user online</div>';
        offlineList.innerHTML = data.offline_list.length > 0 ? data.offline_list.map(user => createSummaryItem(user, false)).join('') : '<div class="list-group-item text-center text-muted p-4">Semua user online</div>';
        
        filterLists('all');
    }

    function createSummaryItem(user, isOnline) {
        let statusClass, nameDisplay, details, badge;
        const showRouterBadge = (isAdmin && routerSelect.value === 'all') || !isAdmin;
        const routerBadge = showRouterBadge && user.router_name ? `<span class="badge bg-dark ms-2">${escapeHTML(user.router_name)}</span>` : '';
        
        if (isOnline) {
            statusClass = 'bg-success';
            nameDisplay = `<strong>${escapeHTML(user.name)}</strong>${routerBadge}`;
            details = `<small class="d-block text-muted">${escapeHTML(user.address || "N/A")}</small>`;
            badge = `<span class="badge bg-primary rounded-pill">${escapeHTML(user.uptime || "-")}</span>`;
        } else {
            statusClass = 'bg-secondary';
            const disabledBadge = user.disabled === 'true' ? '<span class="badge bg-dark">Disabled</span>' : '';
            nameDisplay = `<strong>${escapeHTML(user.name)}</strong> ${disabledBadge}${routerBadge}`;
            details = `<small class="d-block text-muted">Timeout: ${escapeHTML(user["last-logged-out"] || "N/A")}</small>`;
            badge = "";
        }
        return `<div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3" style="cursor:pointer;" onclick='showDetail(${JSON.stringify(user)})'><div class="d-flex align-items-center"><div class="status-dot ${statusClass} me-3"></div><div>${nameDisplay} ${details}</div></div><div>${badge}</div></div>`;
    }

    window.showDetail = function(user) {
        currentUserInModal = user;
        document.getElementById('detailModalTitle').textContent = `Detail User: ${escapeHTML(user.name)}`;
        const commentHtml = user.comment ? `<p><strong>Informasi Penagihan:</strong><br>${escapeHTML(user.comment).replace(/_/g, " ")}</p>` : "";
        const routerInfo = user.router_name ? `<p><strong>Router:</strong> ${escapeHTML(user.router_name)}</p>` : "";
        document.getElementById('detailModalBody').innerHTML = `
            ${routerInfo}
            <p><strong>Username:</strong> ${escapeHTML(user.name)}</p>
            <p><strong>Password:</strong> ${escapeHTML(user.password || "-")}</p>
            <p><strong>Service:</strong> ${escapeHTML(user.service || "-")}</p>
            <p><strong>Profile:</strong> ${escapeHTML(user.profile || "-")}</p>
            <p><strong>Status:</strong> ${user.disabled === 'true' ? '<span class="badge bg-danger">Disabled</span>' : '<span class="badge bg-success">Enabled</span>'}</p>
            ${commentHtml}`;
        detailModal.show();
    }
    
    async function handleDeleteUser(){if(currentUserInModal&&isAdmin){const e=currentUserInModal.name,t=currentUserInModal[".id"],o=currentUserInModal.router_id_for_action;if(!o){alert("ID Router untuk user ini tidak ditemukan. Aksi dibatalkan.");return}if(confirm(`Anda yakin ingin menghapus user "${e}"? Aksi ini tidak dapat dibatalkan.`)){const n=document.getElementById("delete-user-btn");n.disabled=!0,n.innerHTML='<span class="spinner-border spinner-border-sm"></span> Menghapus...';try{const a=new FormData;a.append("action","delete_user"),a.append("router_id",o),a.append("user_id",t);const r=await fetch(window.location.pathname,{method:"POST",body:a}),s=await r.json();if(s.success)detailModal.hide(),alert(`User "${e}" berhasil dihapus.`),fetchData();else throw new Error(s.error||"Terjadi kesalahan yang tidak diketahui.")}catch(e){alert(`Gagal menghapus user: ${e.message}`)}finally{n.disabled=!1,n.innerHTML='<i class="bi bi-trash-fill"></i> Hapus User'}}}}
    async function loadProfilesIntoSelect(e,t,o=null){e.innerHTML='<option value="" disabled selected>Memuat profil...</option>',e.disabled=!0;try{const n=`?action=get_profiles&router_id=${t}`,s=await fetch(n),a=await s.json();if(a.success&&a.data.length>0)e.innerHTML=a.data.map(e=>`<option value="${escapeHTML(e.name)}"${e.name===o?" selected":""}>${escapeHTML(e.name)}</option>`).join(''),e.disabled=!1;else throw e.innerHTML='<option value="" disabled selected>Tidak ada profil</option>',e.disabled=!0,new Error(a.error||"Tidak ada profil ditemukan.")}catch(t){e.innerHTML='<option value="" disabled selected>Gagal memuat</option>',e.disabled=!0,console.error("Gagal memuat profil:",t.message)}}
    
    const nominalInput = document.getElementById('add-nominal');

    function formatRupiah(inputElement) {
        let value = inputElement.value;
        let number_string = value.replace(/[^,\d]/g, '').toString();
        let formatted = new Intl.NumberFormat('id-ID').format(number_string);
        inputElement.value = number_string.length > 0 ? 'Rp ' + formatted : '';
    }

    if (nominalInput) {
        nominalInput.addEventListener('input', function() { formatRupiah(this); });
    }

    async function openAddUserModal() {
        if (routerSelect.value === 'all') {
            alert('Untuk menambah user baru, silakan pilih salah satu router dari daftar filter.');
            return;
        }
        const form = document.getElementById("add-user-form");
        const profileSelect = document.getElementById("add-profile");
        form.reset();
        
        const nominalField = document.getElementById('add-nominal');
        if(nominalField) { nominalField.value = '100000'; formatRupiah(nominalField); }

        profileSelect.value = "";
        await loadProfilesIntoSelect(profileSelect, routerSelect.value);
        new bootstrap.Modal(document.getElementById("addUserModal")).show();
    }
    
    async function handleAddUserSubmit(e){
        const form = document.getElementById("add-user-form");
        const submitBtn = document.getElementById("add-user-btn");
        e.preventDefault();
        if (!form.checkValidity() || !document.getElementById("add-profile").value) {
            form.classList.add("was-validated");
            alert("Mohon isi semua kolom yang wajib diisi (Username, Password, Profile).");
            return;
        }

        form.classList.remove("was-validated");
        submitBtn.disabled = true; submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Menyimpan...';
        
        const formData = new FormData();
        const unformattedNominal = document.getElementById("add-nominal").value.replace(/\D/g, '');

        formData.append("action", "add_user");
        formData.append("router_id", routerSelect.value);
        formData.append("name", document.getElementById("add-name").value);
        formData.append("password", document.getElementById("add-password").value);
        formData.append("service", document.getElementById("add-service").value);
        formData.append("profile", document.getElementById("add-profile").value);
        formData.append("sales", document.getElementById("add-sales").value);
        formData.append("nominal", unformattedNominal);
        formData.append("tgl_pasang", document.getElementById("add-tgl-pasang").value);
        
        try {
            const response = await fetch(window.location.pathname, { method: "POST", body: formData });
            const result = await response.json();
            if (result.success) {
                bootstrap.Modal.getInstance(document.getElementById("addUserModal")).hide();
                alert("User baru berhasil ditambahkan!");
                fetchData();
            } else { throw new Error(result.error); }
        } catch (error) { alert(`Error: ${error.message}`); } 
        finally { submitBtn.disabled = false; submitBtn.innerHTML = "Simpan"; }
    }

    async function openEditUserModal(){if(currentUserInModal&&isAdmin){detailModal.hide();const routerId=currentUserInModal.router_id_for_action;if(!routerId){alert("ID Router tidak ditemukan, tidak bisa edit.");return}const e=document.getElementById("edit-user-mikrotik-id"),t=document.getElementById("edit-name"),o=document.getElementById("edit-password"),n=document.getElementById("edit-service"),s=document.getElementById("edit-profile"),a=document.getElementById("edit-comment");e.value=currentUserInModal[".id"],t.value=currentUserInModal.name||"",o.value=currentUserInModal.password||"",n.value=currentUserInModal.service||"pppoe",a.value=currentUserInModal.comment||"",await loadProfilesIntoSelect(s,routerId,currentUserInModal.profile),new bootstrap.Modal(document.getElementById("editUserModal")).show()}}
    async function handleEditUserSubmit(e){const t=document.getElementById("edit-user-form"),o=document.getElementById("edit-user-submit-btn");if(e.preventDefault(),!t.checkValidity())return t.classList.add("was-validated"),void alert("Mohon isi semua kolom yang wajib diisi (Username, Password, Profile).");const routerId=currentUserInModal.router_id_for_action;if(!routerId)return void alert("Gagal menyimpan: ID Router tidak ditemukan.");t.classList.remove("was-validated"),o.disabled=!0,o.innerHTML='<span class="spinner-border spinner-border-sm"></span> Menyimpan...';const n=new FormData;n.append("action","update_user"),n.append("router_id",routerId),n.append("user_mikrotik_id",document.getElementById("edit-user-mikrotik-id").value),n.append("name",document.getElementById("edit-name").value),n.append("password",document.getElementById("edit-password").value),n.append("service",document.getElementById("edit-service").value),n.append("profile",document.getElementById("edit-profile").value),n.append("comment",document.getElementById("edit-comment").value);try{const e=await fetch(window.location.pathname,{method:"POST",body:n}),t=await e.json();if(t.success)bootstrap.Modal.getInstance(document.getElementById("editUserModal")).hide(),alert("Perubahan user berhasil disimpan!"),fetchData();else throw new Error(t.error||"Terjadi kesalahan.")}catch(e){alert(`Gagal menyimpan perubahan: ${e.message}`)}finally{o.disabled=!1,o.innerHTML="Simpan Perubahan"}}
    function showLoading(){const e='<div class="list-group-item text-center p-5"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>';onlineList.innerHTML=e,offlineList.innerHTML=e}function clearUI(){const e='<div class="list-group-item text-center text-muted p-4">-</div>';onlineList.innerHTML=e,offlineList.innerHTML=e,onlineCountEl.textContent=offlineCountEl.textContent=totalCountEl.textContent="0",onlineHeaderCountEl.textContent=offlineHeaderCountEl.textContent="0"}function showError(e){errorMessage.textContent=e,errorContainer.classList.remove("d-none")}function hideError(){errorContainer.classList.add("d-none")}
    function escapeHTML(e){return(e?.toString().replace(/[&<>"']/g,e=>({'&':"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[e]))||""}
    
    if (isAdmin) {
        filterForm.addEventListener("submit", e => { e.preventDefault(); fetchData(); });
        routerSelect.addEventListener("change", fetchData);
        salesFilterSelect.addEventListener("change", fetchData);
    }
    refreshDataBtn.addEventListener("click", fetchData);

    if (isAdmin) {
        document.getElementById("delete-user-btn")?.addEventListener("click", handleDeleteUser);
        document.getElementById("edit-user-btn")?.addEventListener("click", openEditUserModal);
        document.getElementById("show-add-user-modal-btn")?.addEventListener("click", openAddUserModal);
        document.getElementById("add-user-form")?.addEventListener("submit", handleAddUserSubmit);
        document.getElementById("edit-user-form")?.addEventListener("submit", handleEditUserSubmit);
    }

    fetchData();
});
</script>

<?php require 'inc_footer.php'; ?>