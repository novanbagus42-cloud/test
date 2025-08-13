<?php
session_start();
if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}

require 'helpers.php'; 

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$sales_user = $_SESSION['username'];
$isolate_profile_name = 'profile-isolir';

// --- Pengaturan Cache ---
$cache_dir = __DIR__ . '/cache';
if (!is_dir($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}
$cache_file = $cache_dir . '/billing_data.json';
$cache_lifetime = 300; // dalam detik (300 detik = 5 menit)
// -----------------------


if (isset($_GET['action']) && $_GET['action'] === 'clear_cache') {
    header('Content-Type: application/json');
    if (file_exists($cache_file)) {
        unlink($cache_file);
    }
    echo json_encode(['success' => true, 'message' => 'Cache berhasil dihapus.']);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'manage_sales') {
    header('Content-Type: application/json');
    if (!$is_admin) {
        echo json_encode(['success' => false, 'error' => 'Akses ditolak.']);
        exit;
    }
    $sales_list = loadSales();
    $response = ['success' => true, 'data' => $sales_list];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $new_sales = trim($_POST['name'] ?? '');
        if (!empty($new_sales)) {
            if (!in_array($new_sales, $sales_list)) {
                $sales_list[] = $new_sales;
                saveSales($sales_list);
                $response['data'] = $sales_list;
            } else {
                $response = ['success' => false, 'error' => 'Nama sales sudah ada.'];
            }
        }
    } elseif (isset($_GET['delete'])) {
        $sale_to_delete = trim($_GET['delete']);
        $sales_list = array_values(array_filter($sales_list, fn($s) => $s !== $sale_to_delete));
        saveSales($sales_list);
        $response['data'] = $sales_list;
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_sales') {
    header('Content-Type: application/json');
    if (!$is_admin) {
        echo json_encode(['success' => false, 'error' => 'Akses ditolak.']);
        exit;
    }
    $response = ['success' => false, 'error' => 'Data tidak lengkap.'];
    $user_id = $_POST['user_id'] ?? null;
    $sales_name = $_POST['sales_name'] ?? '';
    $assign_router_id = $_POST['router_id'] ?? null;

    if ($user_id && $assign_router_id) {
        try {
            $router_for_user = getRouterById($assign_router_id);
            if (!$router_for_user) throw new Exception("Router untuk user ini tidak ditemukan.");
            
            $API = connectRouter($router_for_user);
            $userData = $API->comm('/ppp/secret/print', ['?.id' => $user_id]);
            if (empty($userData)) throw new Exception("User tidak ditemukan di router.");

            $current_comment = $userData[0]['comment'] ?? '';
            $base_comment = trim(preg_replace('/\s?sales:[\w-]+/', '', $current_comment));

            if (!empty($sales_name)) {
                $new_comment = 'sales:' . $sales_name . ($base_comment ? ' ' : '') . $base_comment;
            } else {
                $new_comment = $base_comment;
            }
            
            $API->comm('/ppp/secret/set', [
                '.id' => $user_id, 
                'comment' => $new_comment
            ]);

            $API->disconnect();
            if (file_exists($cache_file)) {
                unlink($cache_file);
            }
            $response = ['success' => true];

        } catch (Exception $e) {
            $response['error'] = 'Gagal memperbarui sales: ' . $e->getMessage();
        }
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['save_payment', 'delete_payment'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'error' => 'Permintaan tidak valid.'];
    $billing_data = loadBillingData();
    $action = $_POST['action'];
    $user_id = $_POST['user_id'] ?? null; 
    $user_name = $_POST['user_name'] ?? null;
    $billing_key = $user_id . '_' . $user_name;
    if ($billing_key) {
        try {
            $user_billing = $billing_data[$billing_key] ?? ['history' => []];
            if ($action === 'save_payment') {
                $payments_to_save = json_decode($_POST['payments'] ?? '[]', true);
                
                foreach($payments_to_save as $month => $payment_data) {
                    $clean_amount = (int) preg_replace('/[^\d]/', '', $payment_data['amount']);
                    $payment_date = $payment_data['date'] ?? date('Y-m-d');

                    if ($clean_amount >= 0) {
                        $user_billing['history'][$month] = [
                            'amount' => $clean_amount,
                            'date' => $payment_date
                        ];
                    } else {
                         unset($user_billing['history'][$month]);
                    }
                }
            } elseif ($action === 'delete_payment') {
                $month_to_delete = $_POST['month'] ?? null;
                if ($month_to_delete) unset($user_billing['history'][$month_to_delete]);
            }
            if (empty($user_billing['history'])) unset($billing_data[$billing_key]);
            else { krsort($user_billing['history']); $billing_data[$billing_key] = $user_billing; }
            saveBillingData($billing_data);

            if (file_exists($cache_file)) {
                $cached_data = json_decode(file_get_contents($cache_file), true);
                $user_found_in_cache = false;
                foreach ($cached_data as &$cached_user) {
                    if (($cached_user['.id'] ?? '') === $user_id && ($cached_user['name'] ?? '') === $user_name) {
                        $user_found_in_cache = true;
                        $updated_history = $user_billing['history'] ?? [];
                        $cached_user['payment_history'] = $updated_history;
                        $cached_user['total_paid'] = array_sum(array_map(fn($p) => is_array($p) ? ($p['amount'] ?? 0) : $p, array_values($updated_history)));

                        if (!empty($updated_history)) {
                            $last_payment_month = max(array_keys($updated_history));
                            $last_payment_data = $updated_history[$last_payment_month];
                             if (is_array($last_payment_data) && isset($last_payment_data['date'])) {
                                try {
                                    $payment_date = new DateTime($last_payment_data['date']);
                                    $expiry_date = $payment_date->modify('+1 month');
                                } catch (Exception $e) {
                                    list($year, $month) = explode('-', $last_payment_month);
                                    $expiry_date = new DateTime("$year-$month-01");
                                    $expiry_date->modify('+1 month');
                                }
                            } else {
                                list($year, $month) = explode('-', $last_payment_month);
                                $expiry_date = new DateTime("$year-$month-01");
                                $expiry_date->modify('+1 month');
                            }
                            $today = new DateTime(); $today->setTime(0, 0, 0);
                            if ($today < $expiry_date) {
                                $cached_user['status'] = 'active';
                                $cached_user['days_remaining'] = $today->diff($expiry_date)->days;
                            } else {
                                $cached_user['status'] = 'overdue';
                                $cached_user['days_remaining'] = -$expiry_date->diff($today)->days;
                            }
                        } else {
                            $cached_user['status'] = 'overdue';
                            $cached_user['days_remaining'] = -9999;
                        }
                        break;
                    }
                }
                if ($user_found_in_cache) {
                    file_put_contents($cache_file, json_encode($cached_data));
                }
            }
            $response['success'] = true;
        } catch (Exception $e) {
            $response['error'] = 'Gagal memproses data: ' . $e->getMessage();
        }
    }
    echo json_encode($response);
    exit;
}


if (isset($_GET['fetch_users'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'error' => '', 'data' => []];

    try {
        $all_users_processed = [];
        $use_cache = true;

        if (isset($_GET['force_refresh']) && $_GET['force_refresh'] == '1') {
            $use_cache = false;
        }

        if ($use_cache && file_exists($cache_file) && (time() - filemtime($cache_file) < $cache_lifetime)) {
            $all_users_processed = json_decode(file_get_contents($cache_file), true);
        } else {
            $all_ppp_secrets = [];
            $all_routers = loadRouters();
            
            foreach ($all_routers as $router_to_connect) {
                try {
                    $API = connectRouter($router_to_connect);
                    $secrets_from_router = $API->comm('/ppp/secret/print');
                    $API->disconnect();
                    foreach ($secrets_from_router as &$secret) {
                        $secret['router_id'] = $router_to_connect['id'];
                        $secret['router_name'] = $router_to_connect['name'];
                    }
                    $all_ppp_secrets = array_merge($all_ppp_secrets, $secrets_from_router);
                } catch (Exception $e) {
                    error_log("Gagal koneksi ke router " . $router_to_connect['name'] . ": " . $e->getMessage());
                    continue;
                }
            }
            
            $billing_data = loadBillingData();
            foreach ($all_ppp_secrets as &$secret) {
                $billing_key = $secret['.id'] . '_' . $secret['name'];
                $user_billing = $billing_data[$billing_key] ?? ['history' => []];
                $secret['payment_history'] = $user_billing['history'];
                
                $secret['total_paid'] = array_sum(array_map(function($p) {
                    return is_array($p) ? ($p['amount'] ?? 0) : $p;
                }, array_values($user_billing['history'])));

                $secret['base_comment'] = $secret['comment'] ?? '';
                $secret['sales'] = preg_match('/sales:([\w-]+)/', $secret['base_comment'], $matches) ? $matches[1] : null;
                $secret['is_isolated'] = ($secret['profile'] ?? '') === $isolate_profile_name;

                if (!empty($user_billing['history'])) {
                    $last_payment_month = max(array_keys($user_billing['history']));
                    $last_payment_data = $user_billing['history'][$last_payment_month];
                    
                    if (is_array($last_payment_data) && isset($last_payment_data['date'])) {
                        try {
                            $payment_date = new DateTime($last_payment_data['date']);
                            $expiry_date = $payment_date->modify('+1 month');
                        } catch (Exception $e) {
                            list($year, $month) = explode('-', $last_payment_month);
                            $expiry_date = new DateTime("$year-$month-01");
                            $expiry_date->modify('+1 month');
                        }
                    } else {
                        list($year, $month) = explode('-', $last_payment_month);
                        $expiry_date = new DateTime("$year-$month-01");
                        $expiry_date->modify('+1 month');
                    }

                    $today = new DateTime();
                    $today->setTime(0, 0, 0);
                    if ($today < $expiry_date) {
                        $secret['status'] = 'active';
                        $secret['days_remaining'] = $today->diff($expiry_date)->days;
                    } else {
                        $secret['status'] = 'overdue';
                        $secret['days_remaining'] = -$expiry_date->diff($today)->days;
                    }
                } else {
                    $secret['status'] = 'overdue';
                    $secret['days_remaining'] = -9999;
                }
                $all_users_processed[] = $secret;
            }
            file_put_contents($cache_file, json_encode($all_users_processed));
        }

        $sort_by = $_GET['sort_by'] ?? 'default';
        if ($sort_by !== 'default') {
            usort($all_users_processed, function($a, $b) use ($sort_by) {
                switch ($sort_by) {
                    case 'name_asc': return strcasecmp($a['name'], $b['name']);
                    case 'name_desc': return strcasecmp($b['name'], $a['name']);
                    case 'paid_desc': return ($b['total_paid'] ?? 0) <=> ($a['total_paid'] ?? 0);
                    case 'paid_asc': return ($a['total_paid'] ?? 0) <=> ($b['total_paid'] ?? 0);
                    case 'expiring_soon':
                        if ($a['status'] === 'active' && $b['status'] !== 'active') return -1;
                        if ($a['status'] !== 'active' && $b['status'] === 'active') return 1;
                        return ($a['days_remaining'] ?? 0) <=> ($b['days_remaining'] ?? 0);
                    case 'longest_overdue':
                        if ($a['status'] === 'overdue' && $b['status'] !== 'overdue') return -1;
                        if ($a['status'] !== 'overdue' && $b['status'] === 'overdue') return 1;
                        return ($a['days_remaining'] ?? 0) <=> ($b['days_remaining'] ?? 0);
                    case 'isolated':
                        return ($b['is_isolated'] ?? false) <=> ($a['is_isolated'] ?? false);
                    default: return 0;
                }
            });
        }
        
        $users_for_stats = $all_users_processed;
        if (!$is_admin) {
             $users_for_stats = array_filter($users_for_stats, fn($s) => ($s['sales'] ?? null) === $sales_user);
        } else {
            $filter_sales = $_GET['sales'] ?? '';
            if (!empty($filter_sales)) {
                $users_for_stats = array_filter($users_for_stats, fn($s) => ($s['sales'] ?? null) === $filter_sales);
            }
        }
        
        $active_count = count(array_filter($users_for_stats, fn($s) => $s['status'] === 'active'));
        $overdue_count = count(array_filter($users_for_stats, fn($s) => $s['status'] === 'overdue'));
        $isolated_count = count(array_filter($users_for_stats, fn($s) => $s['is_isolated']));
        $total_users_for_display = count($users_for_stats);
        
        $income_details = [];
        $commission_rates = ['jamal' => 10, 'putra' => 20, 'koirul' => 5, 'kholis' => 10,'boi' => 10,'memet' => 20,'wahab' => 5,'abip' => 10,'joko' => 10,'atok' => 20,];

        foreach ($users_for_stats as $user) { 
            if (!empty($user['payment_history'])) {
                foreach ($user['payment_history'] as $month => $payment_data) {
                    if (!isset($income_details[$month])) {
                        $income_details[$month] = ['total_gross' => 0, 'sales_contributions' => []];
                    }
                    $amount = is_array($payment_data) ? ($payment_data['amount'] ?? 0) : $payment_data;
                    $income_details[$month]['total_gross'] += $amount;
                    $sales_person = $user['sales'] ?? null;
                    if ($sales_person) {
                        if (!isset($income_details[$month]['sales_contributions'][$sales_person])) {
                            $income_details[$month]['sales_contributions'][$sales_person] = 0;
                        }
                        $income_details[$month]['sales_contributions'][$sales_person] += $amount;
                    }
                }
            }
        }
        krsort($income_details);

        $unpaid_by_month = [];
        if (!empty($income_details)) {
            $relevant_months = array_keys($income_details);
            foreach($relevant_months as $month) {
                $unpaid_by_month[$month] = [];
                foreach ($users_for_stats as $user) {
                    if (!isset($user['payment_history'][$month])) {
                        $unpaid_by_month[$month][] = $user['name'];
                    }
                }
            }
        }

        $users_for_pagination = $users_for_stats; 

        $filter_status = $_GET['status'] ?? '';
        if ($filter_status === 'active' || $filter_status === 'overdue' || $filter_status === 'isolated') {
             if ($filter_status === 'isolated') {
                $users_for_pagination = array_filter($users_for_pagination, fn($s) => $s['is_isolated']);
            } else {
                $users_for_pagination = array_filter($users_for_pagination, fn($s) => $s['status'] === $filter_status);
            }
        }

        $search_query = strtolower($_GET['search'] ?? '');
        if (!empty($search_query)) {
            $users_for_pagination = array_filter($users_for_pagination, fn($s) => strpos(strtolower($s['name'] ?? ''), $search_query) !== false);
        }
        
        $total_filtered_for_pagination = count($users_for_pagination);
        $limit = 200;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $offset = ($page - 1) * $limit;
        $paginated_users = array_slice(array_values($users_for_pagination), $offset, $limit);

        $response = ['success' => true, 'data' => $paginated_users, 'total_count' => $total_filtered_for_pagination, 'active_count' => $active_count, 'overdue_count' => $overdue_count, 'isolated_count' => $isolated_count, 'total_all_users' => $total_users_for_display, 'sales_list' => loadSales(), 'page' => $page, 'limit' => $limit, 'is_admin' => $is_admin, 'income_details' => $income_details, 'unpaid_by_month' => $unpaid_by_month, 'commission_rates' => $commission_rates];

    } catch (Exception $e) { $response['error'] = 'Gagal mengambil data: ' . $e->getMessage(); }
    echo json_encode($response);
    exit;
}

$title = 'Manajemen Billing';
$page  = 'billing';
require 'inc_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? 'Billing System' ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root{--primary-color: #3b82f6;--success-color: #10b981;--danger-color: #ef4444;--gradient-primary: linear-gradient(135deg, #667eea 0%, #764ba2 100%)}
        body{background:var(--gradient-primary);font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif}
        .main-container{background:rgba(255,255,255,.1);backdrop-filter:blur(10px);border-radius:20px;border:1px solid rgba(255,255,255,.2);padding:20px}
        .header-card{background:rgba(255,255,255,.95);border-radius:20px;box-shadow:0 8px 32px rgba(0,0,0,.1)}
        .user-card{background:rgba(255,255,255,.95);border-radius:16px;box-shadow:0 8px 32px rgba(0,0,0,.1);margin-bottom:1.5rem;transition:all .3s ease;position:relative;overflow:hidden}
        .user-card:hover{transform:translateY(-5px) scale(1.02);box-shadow:0 15px 45px rgba(0,0,0,.2)}
        .stat-filter{cursor:pointer;transition:all .3s ease;border-radius:15px}
        .stat-filter.active-filter{background:rgba(0,0,0,.1)!important;transform:scale(1.05)}
        .form-control,.form-select,.btn{border-radius:25px!important}
        .modal-content{border-radius:20px}
        .pagination{background:rgba(255,255,255,.1);border-radius:15px;padding:10px}
        .page-link{border-radius:10px;margin:0 2px;border:none;background:rgba(255,255,255,.8)}
        .fade-in{animation:fadeIn .8s ease-in-out}@keyframes fadeIn{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body>
<div class="main-container">
    <div class="header-card p-4 mb-4 fade-in">
        <div class="row g-3 align-items-end">
            <div class="col-6 col-lg-2">
                <label class="form-label fw-semibold"><i class="bi bi-sort-down me-2"></i>Urutkan</label>
                <select id="sortSelect" class="form-select">
                    <option value="default">Urutan Default</option>
                    <option value="name_asc">Nama (A-Z)</option>
                    <option value="name_desc">Nama (Z-A)</option>
                    <option value="expiring_soon">Segera Jatuh Tempo</option>
                    <option value="longest_overdue">Paling Lama Menunggak</option>
                    <option value="paid_desc">Total Bayar (Tertinggi)</option>
                    <option value="paid_asc">Total Bayar (Terendah)</option>
                    <option value="isolated">Diisolir</option>
                </select>
            </div>
            <?php if($is_admin):?>
            <div class="col-6 col-lg-3">
                <label class="form-label fw-semibold"><i class="bi bi-person-badge me-2"></i>Sales</label>
                <div class="input-group"><select id="salesSelect" class="form-select rounded-pill-start"><option value="">Semua Sales</option></select><button class="btn btn-outline-secondary rounded-pill-end" type="button" id="manageSalesBtn" title="Kelola Sales"><i class="bi bi-gear"></i></button></div>
            </div>
            <?php endif;?>
            <div class="col-12 col-lg-4">
                <label class="form-label fw-semibold"><i class="bi bi-search me-2"></i>Cari User</label>
                <input type="text" id="searchInput" class="form-control" placeholder="Ketik nama user...">
            </div>
            <div class="col-12 col-lg-3">
                <div class="d-grid gap-2 d-md-flex justify-content-lg-end">
                    <button type="button" class="btn btn-info text-white" id="showIncomeBtn" title="Total Pendapatan"><i class="bi bi-graph-up"></i></button>
                    <button type="button" class="btn btn-primary" id="refreshDataBtn" title="Refresh Data dari Router"><i class="bi bi-arrow-clockwise"></i></button>
                    <button type="button" class="btn btn-danger" id="clearCacheBtn" title="Hapus Cache dan Paksa Refresh"><i class="bi bi-trash"></i></button>
                </div>
            </div>
        </div>
        <div class="row mt-4 text-center floating-stats">
            <div class="col-3 stat-filter p-3" id="filter-active"><div class="text-success fw-bold fs-4" id="activeUsers">...</div><small class="text-muted fw-semibold">AKTIF</small></div>
            <div class="col-3 stat-filter p-3" id="filter-overdue"><div class="text-danger fw-bold fs-4" id="overdueUsers">...</div><small class="text-muted fw-semibold">JATUH TEMPO</small></div>
            <div class="col-3 stat-filter p-3" id="filter-isolated"><div class="text-warning fw-bold fs-4" id="isolatedUsers">...</div><small class="text-muted fw-semibold">DIISOLIR</small></div>
            <div class="col-3 stat-filter p-3" id="filter-total"><div class="text-primary fw-bold fs-4" id="totalUsers">...</div><small class="text-muted fw-semibold">TOTAL USER</small></div>
        </div>
    </div>
    <div id="loadingState" class="text-center py-5 fade-in"><div class="spinner-border text-white" style="width: 4rem; height: 4rem;"></div><p class="text-white mt-3 fw-semibold">Memuat data...</p></div>
    <div class="row gx-3" id="userList" style="display: none;"></div>
    <div id="emptyState" class="text-center py-5" style="display: none;"><i class="bi bi-inbox text-white-50" style="font-size: 4rem;"></i><h3 class="mt-3 text-white">Tidak ada user ditemukan</h3></div>
    <div class="d-flex justify-content-center mt-4" id="paginationContainer"></div>
</div>

<div class="modal fade" id="assignSalesModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Tetapkan Sales</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p>User: <strong id="assignSalesUserName"></strong></p><div class="mb-3"><label for="assignSalesSelect" class="form-label">Pilih Sales</label><select class="form-select" id="assignSalesSelect"><option value="">- Tanpa Sales -</option></select></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-primary" id="saveAssignedSalesBtn">Simpan</button></div></div></div></div>
<div class="modal fade" id="manageSalesModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Kelola Sales</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form id="addSalesForm" class="input-group mb-3"><input type="text" class="form-control" placeholder="Nama Sales Baru" id="newSalesName" required><button class="btn btn-primary" type="submit">Tambah</button></form><ul class="list-group" id="salesListContainer"></ul></div></div></div></div>
<div class="modal fade" id="paymentModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title"><i class="bi bi-cash-coin me-2"></i>Proses Pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="text-center mb-3"><h6 class="text-muted">User:</h6><h5 id="paymentUserName" class="fw-bold text-primary">-</h5></div><div class="row g-2 mb-3"><div class="col-6"><label class="form-label fw-semibold">Mulai Bulan</label><input type="month" class="form-control" id="startMonth"></div><div class="col-6"><label class="form-label fw-semibold">Durasi</label><select class="form-select" id="durationSelect"></select></div></div><hr><div id="monthlyPaymentsContainer" style="max-height: 250px; overflow-y: auto;"></div><div class="bg-light rounded-3 p-3 mt-3 text-center"><h6 class="text-muted mb-1">Total</h6><h4 id="totalPayment" class="text-success fw-bold mb-0">Rp 0</h4></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-primary" id="savePaymentButton"><i class="bi bi-check-circle me-1"></i>Simpan</button></div></div></div></div>
<div class="modal fade" id="historyModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header bg-info"><h5 class="modal-title text-white"><i class="bi bi-clock-history me-2"></i>Riwayat Pembayaran</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="text-center mb-3"><h6 class="text-muted">User:</h6><h5 id="historyUserName" class="fw-bold text-info">-</h5></div><div id="historyList"></div></div></div></div></div>
<div class="modal fade" id="incomeModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header bg-info"><h5 class="modal-title text-white"><i class="bi bi-bar-chart-line-fill me-2"></i>Laporan Pendapatan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="incomeModalBody"></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button></div></div></div></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const mainElements={paymentModal:new bootstrap.Modal(document.getElementById('paymentModal')),historyModal:new bootstrap.Modal(document.getElementById('historyModal')),manageSalesModal:new bootstrap.Modal(document.getElementById('manageSalesModal')),assignSalesModal:new bootstrap.Modal(document.getElementById('assignSalesModal')),incomeModal:new bootstrap.Modal(document.getElementById('incomeModal')),salesSelect:document.getElementById('salesSelect'),searchInput:document.getElementById('searchInput'),userList:document.getElementById('userList'),loadingState:document.getElementById('loadingState'),emptyState:document.getElementById('emptyState'),paginationContainer:document.getElementById('paginationContainer'),activeUsersEl:document.getElementById('activeUsers'),overdueUsersEl:document.getElementById('overdueUsers'),isolatedUsersEl:document.getElementById('isolatedUsers'),totalUsersEl:document.getElementById('totalUsers'),filterActiveBtn:document.getElementById('filter-active'),filterOverdueBtn:document.getElementById('filter-overdue'),filterIsolatedBtn:document.getElementById('filter-isolated'),filterTotalBtn:document.getElementById('filter-total'),manageSalesBtn:document.getElementById('manageSalesBtn'),addSalesForm:document.getElementById('addSalesForm'),newSalesNameInput:document.getElementById('newSalesName'),salesListContainer:document.getElementById('salesListContainer'),assignSalesUserName:document.getElementById('assignSalesUserName'),assignSalesSelect:document.getElementById('assignSalesSelect'),saveAssignedSalesBtn:document.getElementById('saveAssignedSalesBtn'),paymentUserName:document.getElementById('paymentUserName'),startMonthInput:document.getElementById('startMonth'),durationSelect:document.getElementById('durationSelect'),monthlyPaymentsContainer:document.getElementById('monthlyPaymentsContainer'),totalPaymentEl:document.getElementById('totalPayment'),savePaymentButton:document.getElementById('savePaymentButton'),historyUserName:document.getElementById('historyUserName'),historyList:document.getElementById('historyList'),showIncomeBtn:document.getElementById('showIncomeBtn'),incomeModalBody:document.getElementById('incomeModalBody'),sortSelect:document.getElementById('sortSelect'),refreshDataBtn: document.getElementById('refreshDataBtn'), 
    clearCacheBtn: document.getElementById('clearCacheBtn')
    };
    let currentPage=1,currentStatusFilter="",allUsersOnPage=[],currentUser=null,currentProfilePrice=0,isUserAdmin=!1, historyModified = false;
    const formatCurrency=e=>new Intl.NumberFormat("id-ID",{style:"currency",currency:"IDR",minimumFractionDigits:0}).format(e),debounce=(e,t)=>{let n;return function(...o){clearTimeout(n),n=setTimeout(()=>e.apply(this,o),t)}},escapeHtml=e=>e?e.toString().replace(/[&<>"']/g,e=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[e]):"",formatMonth=e=>{const t=new Date(e+"-02");return t.toLocaleString("id-ID",{month:"long",year:"numeric"})},getPriceFromProfile=e=>{const t=e.match(/(\d+)[kK]/);return t?1e3*parseInt(t[1]):0};
    function formatRupiahInput(e){let t=e.value,n=t.replace(/[^\d]/g,"");e.value=n?"Rp "+new Intl.NumberFormat("id-ID").format(n):""}
    function unformatRupiah(e){return parseInt(String(e).replace(/[^\d]/g,""))||0}
    function renderUserCard(e){const t=e.status,n=-9999===e.days_remaining||-999===e.days_remaining;let o,s;if("active"===t){o="bg-success",s="Aktif";const t=`<small class="text-success"><i class="bi bi-clock me-1"></i>${e.days_remaining} hari lagi</small>`;extraInfo=t}else{o="bg-danger",s="Jatuh Tempo";const t=n?"Belum pernah bayar":`Terlambat ${Math.abs(e.days_remaining)} hari`;extraInfo=`<small class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>${t}</small>`}const a=e.total_paid>0?`<small class="text-muted d-block">Total: ${formatCurrency(e.total_paid)}</small>`:"",l=e.sales?`<span class="badge bg-secondary mb-2 d-block">${escapeHtml(e.sales)}</span>`:"",i=e.router_name?`<span class="badge bg-dark-subtle border border-dark-subtle text-dark-emphasis mb-2 d-block">${escapeHtml(e.router_name)}</span>`:"";let d="";if(isUserAdmin){const t=e.is_isolated,n=t?"btn-warning":"btn-danger",o=t?"bi-check-circle":"bi-slash-circle",s=t?"Lepas Isolir":"Isolir",a=t?"position:relative; z-index:3;":"";d=`<button class="btn ${n} btn-sm btn-action isolir-btn" style="${a}" data-user-id="${e[".id"]}" data-router-id="${e.router_id}" data-action="${t?"reconnect":"isolate"}"><i class="bi ${o} me-1"></i>${s}</button><button class="btn btn-secondary btn-sm btn-action sales-btn" data-user-id="${e[".id"]}" data-router-id="${e.router_id}"><i class="bi bi-person-badge me-1"></i>Sales</button>`}const c=e.is_isolated?`<div class="card-body p-4 position-relative"><div style="position:absolute; top:0; left:0; right:0; bottom:0; background:rgba(255,255,255,0.7); z-index:2; display:flex; align-items:center; justify-content:center; border-radius:16px;"><span class="badge bg-danger fs-6">TERISOLIR</span></div>`:`<div class="card-body p-4">`;return`<div class="col-lg-4 col-md-6 fade-in"><div class="user-card">${c}<div class="d-flex justify-content-between align-items-start mb-3"><div class="flex-grow-1"><h6 class="card-title mb-1 fw-bold">${escapeHtml(e.name)}</h6><small class="text-muted">${escapeHtml(e.profile)}</small>${a}</div><div class="text-end" style="min-width: 120px;">${i}${l}<span class="badge ${o} w-100">${s}</span></div></div><div class="mb-3">${extraInfo}</div><div class="btn-group w-100" role="group"><button class="btn btn-success btn-sm btn-action pay-btn" data-user-id="${e[".id"]}" data-router-id="${e.router_id}"><i class="bi bi-cash-coin me-1"></i>Bayar</button><button class="btn btn-info btn-sm btn-action history-btn" data-user-id="${e[".id"]}" data-router-id="${e.router_id}"><i class="bi bi-clock-history me-1"></i>Riwayat</button>${d}</div></div></div></div>`}
    function renderSalesFilter(e,t){const n=mainElements.salesSelect.value;mainElements.salesSelect.innerHTML='<option value="">Semua Sales</option>',e.forEach(e=>{const t=document.createElement("option");t.value=e,t.textContent=e,mainElements.salesSelect.appendChild(t)}),mainElements.salesSelect.value=t||n}
    function renderIncomeReport(e,t,n){if(!e||0===Object.keys(e).length)return void(mainElements.incomeModalBody.innerHTML='<p class="text-center text-muted">Tidak ada data pendapatan.</p>');let o=0;const s="incomeAccordion";let a=`<div class="accordion" id="${s}">`;Object.entries(e).forEach(([e,r])=>{const i=t[e]||[],l=i.length,d=`collapse-${e}`,c=`header-${e}`;let m="",p=0;Object.entries(r.sales_contributions).forEach(([e,t])=>{const o=n[e]||0,s=t*o/100;p+=s,m+=`
            <div class="row g-2 align-items-center mb-2 sales-row" data-sales-amount="${t}">
                <div class="col-4">${escapeHtml(e)} <small class="text-muted">(${formatCurrency(t)})</small></div>
                <div class="col-4">
                    <div class="input-group input-group-sm">
                        <input type="number" class="form-control commission-percent-input" value="${o}" min="0" max="100" data-sales="${escapeHtml(e)}">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="col-4">
                    <input type="text" class="form-control form-control-sm commission-amount-display" value="${formatCurrency(s)}" readonly>
                </div>
            </div>`});const u=r.total_gross-p;o+=u,a+=`
                <div class="accordion-item" data-month="${e}" data-total-gross="${r.total_gross}">
                    <h2 class="accordion-header" id="${c}">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#${d}">
                            <div class="w-100 d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-calendar-month me-2"></i>${formatMonth(e)}</span>
                                <span class="fw-bold text-primary me-3 month-net-income">Net: ${formatCurrency(u)}</span>
                            </div>
                        </button>
                    </h2>
                    <div id="${d}" class="accordion-collapse collapse" data-bs-parent="#${s}">
                        <div class="accordion-body">
                            <p>Total Pendapatan Kotor: <strong class="text-success">${formatCurrency(r.total_gross)}</strong></p>
                            <hr>
                            <p class="mb-1"><strong>Potongan Komisi:</strong></p>
                            <div class="row g-2 fw-bold text-muted small mb-2"><div class="col-4">Sales</div><div class="col-4">Persentase</div><div class="col-4">Jumlah Komisi</div></div>
                            ${m}
                            <div class="row g-2 mt-2 text-end">
                                <div class="col-8 fw-bold">Total Komisi:</div>
                                <div class="col-4 fw-bold text-danger month-total-commission">-${formatCurrency(p)}</div>
                            </div>
                            <hr>
                            <strong><i class="bi bi-person-x-fill text-danger"></i> ${l} User Belum Bayar:</strong>
                            ${l>0?`<ul class="list-group list-group-flush mt-2" style="max-height: 150px; overflow-y: auto;">${i.map(e=>`<li class="list-group-item py-1">${escapeHtml(e)}</li>`).join("")}</ul>`:'<p class="text-muted mt-2">Semua user terkait telah membayar.</p>'}
                        </div>
                    </div>
                </div>`}),a+="</div>";const r=`
                <div class="mt-3 p-3 bg-light rounded text-end">
                    <h6 class="text-muted mb-1">Total Pendapatan Bersih (dari bulan yang ditampilkan)</h6>
                    <h4 class="fw-bold text-primary mb-0" id="grandTotalNetIncome">${formatCurrency(o)}</h4>
                </div>`;mainElements.incomeModalBody.innerHTML=a+r}
    const updateStats=(e,t,n,o)=>{mainElements.activeUsersEl.textContent=e,mainElements.overdueUsersEl.textContent=t,mainElements.totalUsersEl.textContent=n,mainElements.isolatedUsersEl.textContent=o},showLoadingState=()=>{mainElements.loadingState.style.display="block",mainElements.userList.style.display="none",mainElements.emptyState.style.display="none"},showEmptyState=()=>{mainElements.loadingState.style.display="none",mainElements.userList.style.display="none",mainElements.emptyState.style.display="block"},showUserList=()=>{mainElements.loadingState.style.display="none",mainElements.userList.style.display="flex",mainElements.emptyState.style.display="none"};
    async function fetchData(e=1,t=!1){currentPage=e,showLoadingState(),mainElements.paginationContainer.innerHTML="";try{const e=mainElements.salesSelect?mainElements.salesSelect.value:"",n=mainElements.sortSelect.value,o=`?fetch_users=1&router_id=all&search=${encodeURIComponent(mainElements.searchInput.value)}&page=${currentPage}&status=${currentStatusFilter}&sales=${e}&sort_by=${n}${t?"&force_refresh=1":""}`,s=await fetch(o);if(!s.ok)throw new Error(`HTTP error! status: ${s.status}`);const a=await s.json();if(!a.success)throw new Error(a.error);allUsersOnPage=a.data,isUserAdmin=a.is_admin,mainElements.userList.innerHTML=allUsersOnPage.map(renderUserCard).join(""),0===allUsersOnPage.length?showEmptyState():showUserList(),updateStats(a.active_count,a.overdue_count,a.total_all_users, a.isolated_count),renderPagination(a.total_count,a.limit,a.page),mainElements.salesSelect&&renderSalesFilter(a.sales_list,e),renderIncomeReport(a.income_details,a.unpaid_by_month,a.commission_rates)}catch(e){showEmptyState(),alert(`Terjadi kesalahan: ${e.message}`)}finally{mainElements.refreshDataBtn.disabled=!1,mainElements.refreshDataBtn.innerHTML='<i class="bi bi-arrow-clockwise"></i>'}}
    function renderPagination(e,t,n){const o=Math.ceil(e/t);if(o<=1)return;let a='<ul class="pagination pagination-sm mb-0">';a+=`<li class="page-item ${1===n?"disabled":""}"><a class="page-link" href="#" data-page="${n-1}">‹</a></li>`;let s=Math.max(1,n-2),r=Math.min(o,n+2);s>1&&(a+='<li class="page-item"><a class="page-link" href="#" data-page="1">1</a></li><li class="page-item disabled"><span class="page-link">...</span></li>');for(let e=s;e<=r;e++)a+=`<li class="page-item ${e===n?"active":""}"><a class="page-link" href="#" data-page="${e}">${e}</a></li>`;r<o&&(a+='<li class="page-item disabled"><span class="page-link">...</span></li><li class="page-item"><a class="page-link" href="#" data-page="${o}">${o}</a></li>'),a+=`<li class="page-item ${n===o?"disabled":""}"><a class="page-link" href="#" data-page="${n+1}">›</a></li>`,a+="</ul>",mainElements.paginationContainer.innerHTML=`<nav>${a}</nav>`}
    async function refreshSalesListInModal(){try{const e=await fetch("?action=manage_sales"),t=await e.json();t.success&&(mainElements.salesListContainer.innerHTML=t.data.map(e=>`<li class="list-group-item d-flex justify-content-between align-items-center">${escapeHtml(e)}<button class="btn btn-sm btn-outline-danger delete-sales-btn" data-name="${escapeHtml(e)}"><i class="bi bi-trash"></i></button></li>`).join(""))}catch(e){alert("Gagal memuat daftar sales.")}}
    function findUser(e,t){return allUsersOnPage.find(n=>n[".id"]===e&&n.router_id===t)}
    function openAssignSalesModal(e,t){(currentUser=findUser(e,t))&&(mainElements.assignSalesUserName.textContent=currentUser.name,mainElements.assignSalesSelect.innerHTML='<option value="">- Tanpa Sales -</option>',mainElements.assignSalesSelect.innerHTML+=Array.from(mainElements.salesSelect.querySelectorAll("option")).filter(e=>""!==e.value).map(e=>`<option value="${escapeHtml(e.value)}">${escapeHtml(e.textContent)}</option>`).join(""),mainElements.assignSalesSelect.value=currentUser.sales||"",mainElements.assignSalesModal.show())}
    function populateDurationSelect(){const e=mainElements.durationSelect;e.innerHTML="";for(let t=1;t<=60;t++){const n=document.createElement("option");n.value=t,n.textContent=`${t} Bulan`,1===t&&(n.selected=!0),e.appendChild(n)}}
    function openPaymentModal(e,t){const n=new Date().toISOString().slice(0,7);(currentUser=findUser(e,t))&&(currentProfilePrice=getPriceFromProfile(currentUser.profile),mainElements.paymentUserName.textContent=currentUser.name,mainElements.startMonthInput.value=n,mainElements.durationSelect.value="1",generatePaymentRows(),mainElements.paymentModal.show())}
    function generatePaymentRows(){const startMonthValue=mainElements.startMonthInput.value,duration=parseInt(mainElements.durationSelect.value,10);if(!startMonthValue||isNaN(duration))return void(mainElements.monthlyPaymentsContainer.innerHTML='<p class="text-danger text-center">Periode tidak valid.</p>');let content='<div class="row g-2 mb-2 fw-bold text-muted"><div class="col-4">Bulan</div><div class="col-4">Jumlah</div><div class="col-4">Tgl. Bayar</div></div>';const today=new Date,today_YM=`${today.getFullYear()}-${(today.getMonth()+1).toString().padStart(2,"0")}`,today_date_string=today.toISOString().slice(0,10);let currentDate=new Date(startMonthValue+"-02");for(let i=0;i<duration;i++){const year=currentDate.getFullYear(),month=(currentDate.getMonth()+1).toString().padStart(2,"0"),monthKey=`${year}-${month}`,historyEntry=currentUser.payment_history[monthKey],amount="object"==typeof historyEntry?historyEntry.amount:historyEntry||currentProfilePrice;let defaultDate;defaultDate="object"==typeof historyEntry&&historyEntry.date?historyEntry.date:monthKey===today_YM?today_date_string:`${monthKey}-01`,content+=`<div class="row g-2 mb-2 align-items-center"><div class="col-4"><label for="payment-amount-${monthKey}" class="form-label mb-0">${formatMonth(monthKey)}</label></div><div class="col-4"><input type="text" id="payment-amount-${monthKey}" class="form-control form-control-sm payment-amount" data-month="${monthKey}" value="${amount?formatCurrency(amount).replace("Rp","Rp "):""}" oninput="formatRupiahInput(this)" inputmode="numeric"></div><div class="col-4"><input type="date" class="form-control form-control-sm payment-date" data-month="${monthKey}" value="${defaultDate}"></div></div>`,currentDate.setMonth(currentDate.getMonth()+1)}mainElements.monthlyPaymentsContainer.innerHTML=content||'<p class="text-center text-muted">Pilih periode.</p>',updateTotalPayment()}
    function updateTotalPayment(){const e=Array.from(document.querySelectorAll(".payment-amount")).reduce((e,t)=>e+unformatRupiah(t.value),0);mainElements.totalPaymentEl.textContent=formatCurrency(e)}
    async function handleSavePayment(){if(currentUser){mainElements.savePaymentButton.disabled=!0;const e={};document.querySelectorAll(".payment-amount").forEach(t=>{const n=t.dataset.month,o=unformatRupiah(t.value),s=document.querySelector(`.payment-date[data-month="${n}"]`).value;o>=0&&(e[n]={amount:o,date:s})});try{const t=new FormData;t.append("action","save_payment"),t.append("user_id",currentUser[".id"]),t.append("user_name",currentUser.name),t.append("payments",JSON.stringify(e));const n=await fetch(window.location.pathname,{method:"POST",body:t}),o=await n.json();if(!o.success)throw new Error(o.error);mainElements.paymentModal.hide(),await fetchData(currentPage)}catch(e){alert("Gagal menyimpan: "+e.message)}finally{mainElements.savePaymentButton.disabled=!1}}}
    function openHistoryModal(e,t){(currentUser=findUser(e,t))&&(mainElements.historyUserName.textContent=currentUser.name,mainElements.historyList.innerHTML=0===Object.keys(currentUser.payment_history||{}).length?'<p class="text-center text-muted">Tidak ada riwayat.</p>':`<ul class="list-group list-group-flush">${Object.entries(currentUser.payment_history).map(([e,t])=>{const n="object"==typeof t?t.amount:t,o="object"==typeof t&&t.date?t.date:"---";let s=o;if("---"!==o){const e=new Date(o),t=e.getDate().toString().padStart(2,"0"),n=(e.getMonth()+1).toString().padStart(2,"0"),a=e.getFullYear();s=`${t}-${n}-${a}`}return`<li class="list-group-item d-flex justify-content-between align-items-center"><div><span class="d-block">${formatMonth(e)}</span><span class="fw-bold text-success">${formatCurrency(n)}</span><small class="d-block text-muted">Tgl: ${s}</small></div><button class="btn btn-sm btn-outline-danger delete-payment-btn" data-month="${e}"><i class="bi bi-trash"></i></button></li>`}).join("")}</ul>`,mainElements.historyModal.show())}
    function recalculateMonthReport(e){const t=document.querySelector(`.accordion-item[data-month="${e}"]`),n=parseFloat(t.dataset.totalGross);let o=0;t.querySelectorAll(".sales-row").forEach(e=>{const t=parseFloat(e.dataset.salesAmount),n=e.querySelector(".commission-percent-input"),s=e.querySelector(".commission-amount-display");let a=parseFloat(n.value);(isNaN(a)||a<0)&&(a=0),a>100&&(a=100);const r=t*a/100;o+=r,s.value=formatCurrency(r)}),t.querySelector(".month-total-commission").textContent=`-${formatCurrency(o)}`,t.querySelector(".month-net-income").textContent=`Net: ${formatCurrency(n-o)}`,recalculateGrandTotal()}
    function recalculateGrandTotal(){let e=0;document.querySelectorAll(".accordion-item").forEach(t=>{const n=parseFloat(t.dataset.totalGross);let o=0;t.querySelectorAll(".sales-row").forEach(e=>{const t=parseFloat(e.dataset.salesAmount),n=parseFloat(e.querySelector(".commission-percent-input").value)||0;o+=t*n/100}),e+=n-o});const t=document.getElementById("grandTotalNetIncome");t&&(t.textContent=formatCurrency(e))}
    mainElements.refreshDataBtn.addEventListener("click",function(){this.disabled=!0,this.innerHTML='<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Loading...';fetchData(1,!0)});
    mainElements.clearCacheBtn.addEventListener("click", async function() {
        if (confirm("Anda yakin ingin menghapus semua data cache? Tindakan ini akan memaksa data dimuat ulang dari router.")) {
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            try {
                const response = await fetch('?action=clear_cache');
                const result = await response.json();
                if (result.success) {
                    alert('Cache berhasil dihapus. Memuat ulang data...');
                    location.reload();
                } else {
                    throw new Error(result.error || 'Gagal menghapus cache.');
                }
            } catch (error) {
                alert('Error: ' + error.message);
                this.disabled = false;
                this.innerHTML = '<i class="bi bi-trash"></i>';
            }
        }
    });
    mainElements.addSalesForm&&mainElements.addSalesForm.addEventListener("submit",async e=>{e.preventDefault();const t=mainElements.newSalesNameInput.value.trim();if(t){const e=new FormData;e.append("name",t);const n=await fetch("?action=manage_sales",{method:"POST",body:e}),o=await n.json();o.success?(mainElements.newSalesNameInput.value="",await refreshSalesListInModal(),renderSalesFilter(o.data)):alert(o.error)}});
    mainElements.salesListContainer&&mainElements.salesListContainer.addEventListener("click",async e=>{const t=e.target.closest(".delete-sales-btn");if(t){const e=t.dataset.name;if(confirm(`Yakin ingin menghapus sales "${e}"?`)){const t=await fetch(`?action=manage_sales&delete=${encodeURIComponent(e)}`),n=await t.json();n.success&&(await refreshSalesListInModal(),renderSalesFilter(n.data,""),fetchData(1,!0))}}});
    mainElements.saveAssignedSalesBtn.addEventListener("click",async()=>{if(currentUser){mainElements.saveAssignedSalesBtn.disabled=!0;try{const e=new FormData;e.append("action","assign_sales"),e.append("router_id",currentUser.router_id),e.append("user_id",currentUser[".id"]),e.append("sales_name",mainElements.assignSalesSelect.value);const t=await fetch(window.location.pathname,{method:"POST",body:e}),n=await t.json();if(!n.success)throw new Error(n.error);mainElements.assignSalesModal.hide(),await fetchData(currentPage,!0)}catch(e){alert("Gagal menyimpan sales: "+e.message)}finally{mainElements.saveAssignedSalesBtn.disabled=!1}}});
    mainElements.historyList.addEventListener("click",async function(e){const t=e.target.closest(".delete-payment-btn");if(t){const e=t.dataset.month;if(currentUser&&e){t.disabled=!0,t.innerHTML='<span class="spinner-border spinner-border-sm"></span>';try{const n=new FormData;n.append("action","delete_payment"),n.append("user_id",currentUser[".id"]),n.append("user_name",currentUser.name),n.append("month",e);const o=await fetch(window.location.pathname,{method:"POST",body:n}),s=await o.json();if(!s.success)throw new Error(s.error||"Gagal menghapus.");historyModified=!0,t.closest("li").remove(),delete currentUser.payment_history[e],0===Object.keys(currentUser.payment_history).length&&(mainElements.historyList.innerHTML='<p class="text-center text-muted">Tidak ada riwayat.</p>')}catch(e){alert("Gagal: "+e.message),t.disabled=!1,t.innerHTML='<i class="bi bi-trash"></i>'}}}});
    document.querySelectorAll(".stat-filter").forEach(e=>{e.addEventListener("click",function(){const e=this.id.replace("filter-","");currentStatusFilter="total"===e?"":e,document.querySelectorAll(".stat-filter").forEach(e=>e.classList.remove("active-filter")),this.classList.add("active-filter"),fetchData(1)})});
    mainElements.sortSelect.addEventListener("change",()=>fetchData(1));
    mainElements.salesSelect&&mainElements.salesSelect.addEventListener("change",()=>fetchData(1));
    mainElements.searchInput.addEventListener("input",debounce(()=>fetchData(1),350));
    mainElements.paginationContainer.addEventListener("click",function(e){const t=e.target.closest("a[data-page]");if(t){e.preventDefault();const n=parseInt(t.dataset.page,10);!isNaN(n)&&n>0&&fetchData(n)}});
    mainElements.userList.addEventListener("click",async e=>{const t=e.target.closest(".btn-action");if(t){const n=t.dataset.userId,o=t.dataset.routerId;if(t.classList.contains("pay-btn"))openPaymentModal(n,o);else if(t.classList.contains("history-btn"))openHistoryModal(n,o);else if(t.classList.contains("sales-btn"))openAssignSalesModal(n,o);else if(t.classList.contains("isolir-btn")){const a=t.dataset.action;if(confirm(`Anda yakin ingin ${"isolate"===a?"mengisolir":"melepas isolir"} user ini?`)){t.disabled=!0,t.innerHTML='<span class="spinner-border spinner-border-sm"></span>';try{const e=new FormData;e.append("user_id",n),e.append("router_id",o),e.append("action",a);const i=await fetch("ppp_isolate.php",{method:"POST",body:e}),l=await i.json();if(!l.success)throw new Error(l.error);alert(l.message),await fetchData(currentPage,!0)}catch(e){alert("Error: "+e.message),await fetchData(currentPage)}}}}});
    mainElements.manageSalesBtn&&mainElements.manageSalesBtn.addEventListener("click",()=>{refreshSalesListInModal(),mainElements.manageSalesModal.show()});
    document.getElementById('paymentModal').addEventListener("input",e=>{e.target.classList.contains("payment-amount")&&updateTotalPayment()});
    mainElements.startMonthInput.addEventListener("change", generatePaymentRows);
    mainElements.durationSelect.addEventListener("change", generatePaymentRows);
    mainElements.savePaymentButton.addEventListener("click",handleSavePayment);
    mainElements.showIncomeBtn.addEventListener("click",()=>mainElements.incomeModal.show());
    document.getElementById('historyModal').addEventListener('hidden.bs.modal',()=>{if(historyModified)fetchData(currentPage),historyModified=!1});
    mainElements.incomeModalBody.addEventListener('input', e => { if (e.target.classList.contains('commission-percent-input')) { const accordionItem = e.target.closest('.accordion-item'); const month = accordionItem.dataset.month; recalculateMonthReport(month); } });
    populateDurationSelect();
    fetchData();
    mainElements.filterTotalBtn.classList.add("active-filter");
});
</script>
</body>
</html>