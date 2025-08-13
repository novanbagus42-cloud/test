<?php
/* inc_header.php — Header & Navigasi Modern */
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title><?= $title ?? 'NOC MW' ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #f4f7f6;
      min-height: 100vh;
    }
    .navbar {
      background: white !important;
      box-shadow: 0 2px 10px rgba(0,0,0,0.05);
      padding: 0.75rem 0;
    }
    .navbar-brand {
      font-weight: 700;
    }
    .nav-link {
        font-weight: 500;
        color: #555;
        padding: 0.5rem 1rem;
        border-radius: 0.375rem;
        transition: all 0.2s ease-in-out;
    }
    .nav-link.active, .nav-link:hover {
        color: #fff;
        background-color: #007bff; /* Bootstrap primary blue */
    }
    .nav-link.active {
        background-color: #0d6efd; /* A bit darker for active */
    }
    .user-info {
        display: flex;
        align-items: center;
        margin-left: 1rem;
    }
    .user-avatar {
        width: 36px;
        height: 36px;
        background-color: #6c757d; /* grey */
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 0.9rem;
    }
    .main-content {
      padding-top: 20px;
      padding-bottom: 40px;
    }
  </style>
</head>
<body>
  <nav class="navbar navbar-expand-lg navbar-light bg-light sticky-top">
    <div class="container">
      <a class="navbar-brand" href="index.php">NOC MW</a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="navbarNav">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item"><a class="nav-link <?= ($page === 'home') ? 'active' : '' ?>" href="index.php"><i class="bi bi-speedometer2"></i>Beranda</a></li>
          <!-- <li class="nav-item"><a class="nav-link <?= ($page === 'dashboard') ? 'active' : '' ?>" href="dashboard.php"><i class="bi bi-person-lines-fill"></i>PPPoE Users</a></li> -->
          <!-- <li class="nav-item"><a class="nav-link <?= ($page === 'remote') ? 'active' : '' ?>" href="remote_ap.php"><i class="bi bi-box-arrow-in-right"></i>Remote AP</a></li> -->
          <!-- <li class="nav-item"><a class="nav-link <?= ($page === 'hotspot') ? 'active' : '' ?>" href="hotspot_active.php"><i class="bi bi-wifi"></i>Hotspot Aktif</a></li> -->
          <li class="nav-item"><a class="nav-link <?= ($page === 'billing') ? 'active' : '' ?>" href="billing.php"><i class="bi bi-currency-dollar"></i>Pembayaran Billing</a></li>
          <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
          <!-- <li class="nav-item"><a class="nav-link <?= ($page === 'routers') ? 'active' : '' ?>" href="routers.php"><i class="bi bi-router-fill"></i>Routers</a></li> -->
          <?php endif; ?>
        </ul>
        <?php if (isset($_SESSION['username'])): ?>
        <div class="d-flex align-items-center user-info">
          <div class="user-avatar me-2"><?= strtoupper(substr($_SESSION['username'], 0, 1)) ?></div>
          <span class="fw-semibold me-3 d-none d-lg-inline"><?= htmlspecialchars($_SESSION['username']) ?></span>
          <a href="logout.php" class="btn btn-sm btn-outline-danger">
            <i class="bi bi-box-arrow-right"></i> Logout
          </a>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </nav>
  <div class="container main-content">