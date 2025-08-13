<?php
session_start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $user = $_POST['username'] ?? '';
  $pass = $_POST['password'] ?? '';

  // Daftar user dan password (bisa ditambah)
  $users = [
    'admin'     => 'jj',
    'memet'   => '2025',
    'atok'   => 'at2025',
    'abip'      => 'ab2025',
    'joko'      => 'jk2025',
    'putra'      => 'pt2020',
    'koirul'      => '2025',
    'boi'     => 'ab2025',
    'kholis'     => 'ab2025',
    'jamal'     => '123',
  ];

  if (isset($users[$user]) && $pass === $users[$user]) {
    $_SESSION['username'] = $user;
    $_SESSION['role']     = ($user === 'admin') ? 'admin' : 'teknisi';
    header('Location: index.php');
    exit;
  } else {
    $error = 'Username atau password salah.';
  }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Login | NOC MW</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Poppins', sans-serif;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
    }
    
    body::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: 
        radial-gradient(circle at 20% 80%, rgba(120, 119, 198, 0.3) 0%, transparent 50%),
        radial-gradient(circle at 80% 20%, rgba(255, 119, 198, 0.3) 0%, transparent 50%),
        radial-gradient(circle at 40% 40%, rgba(120, 219, 255, 0.2) 0%, transparent 50%);
      animation: float 6s ease-in-out infinite;
    }
    
    @keyframes float {
      0%, 100% { transform: translateY(0px); }
      50% { transform: translateY(-20px); }
    }
    
    .login-container {
      position: relative;
      z-index: 1;
      width: 100%;
      padding: 1rem;
    }
    
    .login-box {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.2);
      padding: 3rem 2.5rem;
      border-radius: 20px;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
      width: 100%;
      max-width: 420px;
      margin: 0 auto;
      transform: translateY(0);
      transition: all 0.3s ease;
    }
    
    .login-box:hover {
      transform: translateY(-5px);
      box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
    }
    
    .brand-icon {
      width: 70px;
      height: 70px;
      background: linear-gradient(135deg, #667eea, #764ba2);
      border-radius: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 1rem;
      box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
      animation: pulse 2s infinite;
    }
    
    @keyframes pulse {
      0% { transform: scale(1); }
      50% { transform: scale(1.05); }
      100% { transform: scale(1); }
    }
    
    .brand-icon i {
      font-size: 2rem;
      color: white;
    }
    
    .brand-title {
      font-size: 2rem;
      font-weight: 700;
      background: linear-gradient(135deg, #667eea, #764ba2);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
      margin-bottom: 0.5rem;
    }
    
    .brand-subtitle {
      color: #6c757d;
      font-weight: 300;
      margin-bottom: 2rem;
    }
    
    .form-control {
      border: 1px solid #e9ecef;
      border-radius: 12px;
      padding: 1rem 1.25rem;
      font-size: 1rem;
      transition: all 0.3s ease;
      background: rgba(248, 249, 250, 0.8);
    }
    
    .form-control:focus {
      border-color: #667eea;
      box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.2);
      background: white;
    }
    
    .password-container {
      position: relative;
    }
    
    .toggle-password {
      position: absolute;
      right: 15px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: #6c757d;
      font-size: 1.2rem;
    }
    
    .btn-login {
      background: linear-gradient(135deg, #667eea, #764ba2);
      border: none;
      padding: 1rem;
      border-radius: 12px;
      font-weight: 600;
      font-size: 1.1rem;
      transition: all 0.3s ease;
    }
    
    .btn-login:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
    }
    
    .alert {
      border-radius: 12px;
      border: none;
      background: #f8d7da;
      color: #721c24;
    }
  </style>
</head>
<body>

<div class="login-container">
  <div class="login-box">
    <div class="text-center mb-4">
      <div class="brand-icon">
        <i class="bi bi-hdd-network"></i>
      </div>
      <h2 class="brand-title">NOC MW</h2>
      <p class="brand-subtitle">Network Operations Center</p>
    </div>

    <?php if ($error): ?>
      <div class="alert d-flex align-items-center">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <div class="mb-3">
        <label class="form-label fw-semibold"><i class="bi bi-person me-2"></i>Username</label>
        <input type="text" name="username" class="form-control" placeholder="Masukkan username" required autofocus>
      </div>
      
      <div class="mb-4">
        <label class="form-label fw-semibold"><i class="bi bi-lock me-2"></i>Password</label>
        <div class="password-container">
          <input type="password" name="password" id="password" class="form-control" placeholder="Masukkan password" required>
          <i class="bi bi-eye-slash toggle-password" onclick="togglePassword(this)"></i>
        </div>
      </div>
      
      <button type="submit" class="btn btn-login w-100 text-white">
        <i class="bi bi-box-arrow-in-right me-2"></i>Masuk
      </button>
    </form>
    
    <div class="text-center mt-4">
      <small class="text-muted"><i class="bi bi-shield-check me-1"></i>Akses terbatas untuk tim NOC</small>
    </div>
  </div>
</div>

<script>
  function togglePassword(el) {
    const input = document.getElementById('password');
    if (input.type === 'password') {
      input.type = 'text';
      el.classList.replace('bi-eye-slash', 'bi-eye');
    } else {
      input.type = 'password';
      el.classList.replace('bi-eye', 'bi-eye-slash');
    }
  }

  // Animasi saat halaman dimuat
  window.addEventListener('load', function() {
    const loginBox = document.querySelector('.login-box');
    loginBox.style.opacity = '0';
    loginBox.style.transform = 'translateY(20px)';
    setTimeout(() => {
      loginBox.style.transition = 'all 0.5s ease-out';
      loginBox.style.opacity = '1';
      loginBox.style.transform = 'translateY(0)';
    }, 100);
  });
</script>

</body>
</html>