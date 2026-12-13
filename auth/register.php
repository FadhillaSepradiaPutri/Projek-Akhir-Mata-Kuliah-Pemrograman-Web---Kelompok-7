<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';

$error = '';
$success = '';
$name = $email = $phone = '';
$role = 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $role     = $_POST['role'] ?? 'customer';

    if (!in_array($role, ['customer', 'courier', 'admin'], true)) {
        $role = 'customer';
    }

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Nama, email, dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $cek = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, "s", $email);
        mysqli_stmt_execute($cek);
        mysqli_stmt_store_result($cek);

        if (mysqli_stmt_num_rows($cek) > 0) {
            $error = 'Email sudah terdaftar. Silakan gunakan email lain atau masuk.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $ins = mysqli_prepare($conn, "INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, "sssss", $name, $email, $hash, $phone, $role);

            if (mysqli_stmt_execute($ins)) {
                $success = 'Registrasi berhasil! Silakan masuk menggunakan akun baru Anda.';
                $name = $email = $phone = '';
                $role = 'customer';
            } else {
                $error = 'Gagal menyimpan akun ke database.';
            }
        }
    }
}

$register_bg_url = htmlspecialchars(base_url('assets/image/registerimage.png'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar Akun - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    body.reg-page {
      position: relative;
      margin: 0;
      min-height: 100vh;
      background-image: var(--page-bg-image) !important;
      background-size: cover !important;
      background-position: center !important;
      background-repeat: no-repeat !important;
      background-attachment: fixed !important;
      overflow-x: hidden;
    }

    /* Overlay gelap lembut agar kartu glassmorphism menonjol seperti contoh */
    body.reg-page::before {
      content: "";
      position: fixed;
      inset: 0;
      background: rgba(10, 15, 28, 0.36);
      pointer-events: none;
      z-index: 0;
    }

    .reg-wrapper {
      position: relative;
      z-index: 1;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 28px 18px;
    }

    /* Kartu tengah dengan efek blur kaca */
    .reg-card {
      width: 100%;
      max-width: 450px;
      background: rgba(15, 23, 42, 0.52);
      backdrop-filter: blur(22px) saturate(1.3);
      -webkit-backdrop-filter: blur(22px) saturate(1.3);
      border-radius: 24px;
      border: 1px solid rgba(255, 255, 255, 0.24);
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.42);
      padding: 28px 26px;
      color: #f8fafc;
    }

    .reg-card .brand-title {
      color: #ffffff;
    }

    .reg-card .brand-sub {
      color: rgba(226, 232, 240, 0.8);
    }

    .reg-card h2 {
      color: #ffffff;
      letter-spacing: 0.2px;
    }

    .reg-card .reg-subtitle {
      color: rgba(226, 232, 240, 0.82);
      font-size: 14px;
      margin-bottom: 18px;
    }

    .reg-card .form-label {
      color: rgba(241, 245, 249, 0.92);
      font-size: 13px;
      font-weight: 500;
    }

    .reg-card .form-control {
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.26);
      color: #ffffff;
      border-radius: 12px;
    }

    .reg-card .form-control::placeholder {
      color: rgba(226, 232, 240, 0.6);
    }

    .reg-card .form-control:focus {
      background: rgba(255, 255, 255, 0.2);
      border-color: rgba(255, 255, 255, 0.55);
      outline: none;
    }

    .reg-card select.form-control option {
      background: #0f172a;
      color: #f8fafc;
    }

    .password-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }

    .password-wrapper .form-control {
      padding-right: 44px;
    }

    .toggle-password-btn {
      position: absolute;
      right: 10px;
      background: transparent;
      border: none;
      color: rgba(226, 232, 240, 0.82);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 30px;
      height: 30px;
      border-radius: 8px;
      transition: color 0.2s ease, background-color 0.2s ease;
    }

    .toggle-password-btn:hover {
      color: #ffffff;
      background: rgba(255, 255, 255, 0.14);
    }

    .reg-submit-btn {
      width: 100%;
      margin-top: 6px;
      padding: 11px 16px;
      border-radius: 12px;
      font-weight: 600;
    }

    .reg-footer-text {
      text-align: center;
      font-size: 13px;
      color: rgba(226, 232, 240, 0.85);
      margin-top: 16px;
    }

    .reg-footer-text a {
      color: #93c5fd;
      font-weight: 600;
      text-decoration: none;
    }

    .reg-footer-text a:hover {
      text-decoration: underline;
    }

    .alert-error {
      background: rgba(127, 29, 29, 0.65);
      color: #fecaca;
      border: 1px solid rgba(252, 165, 165, 0.45);
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 14px;
    }

    .alert-success {
      background: rgba(20, 83, 45, 0.65);
      color: #bbf7d0;
      border: 1px solid rgba(134, 239, 172, 0.45);
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 14px;
    }
  </style>
</head>
<body class="reg-page" style="--page-bg-image: url('<?= $register_bg_url ?>');">
  <div class="reg-wrapper">
    <div class="card reg-card">
      <div class="brand-box" style="border:none; padding:0 0 12px 0; margin-bottom:10px;">
        <div class="brand-mark">C</div>
        <div>
          <span class="brand-title">CleanPick</span>
          <span class="brand-sub">Registrasi Akun</span>
        </div>
      </div>

      <h2 style="font-size:22px; margin-bottom:4px;">Buat Akun CleanPick</h2>
      <p class="reg-subtitle">Jadwalkan pickup &amp; pantau cucianmu dengan mudah.</p>

      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <?php if ($success !== ''): ?>
        <div class="alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <div class="form-group">
          <label class="form-label" for="name">Nama Lengkap</label>
          <input class="form-control" type="text" id="name" name="name" value="<?= htmlspecialchars($name) ?>" placeholder="Masukkan nama lengkap" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email</label>
          <input class="form-control" type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" placeholder="nama@email.com" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="phone">Nomor HP / WhatsApp</label>
          <input class="form-control" type="text" id="phone" name="phone" value="<?= htmlspecialchars($phone) ?>" placeholder="08xxxxxxxxxx">
        </div>

        <div class="form-group">
          <label class="form-label" for="role">Daftar Sebagai</label>
          <select class="form-control" id="role" name="role">
            <option value="customer" <?= ($role === 'customer') ? 'selected' : '' ?>>Pelanggan (customer)</option>
            <option value="courier" <?= ($role === 'courier') ? 'selected' : '' ?>>Kurir (courier)</option>
            <option value="admin" <?= ($role === 'admin') ? 'selected' : '' ?>>Admin (admin)</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="password-wrapper">
            <input class="form-control" type="password" id="password" name="password" placeholder="Minimal 6 karakter" required>
            <button type="button" class="toggle-password-btn" onclick="togglePassword('password', this)" aria-label="Tampilkan atau sembunyikan password" title="Lihat / Sembunyikan Password">
              <svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="icon-eye-off" style="display:none;" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
              </svg>
            </button>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm_password">Konfirmasi Password</label>
          <div class="password-wrapper">
            <input class="form-control" type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password" required>
            <button type="button" class="toggle-password-btn" onclick="togglePassword('confirm_password', this)" aria-label="Tampilkan atau sembunyikan konfirmasi password" title="Lihat / Sembunyikan Konfirmasi Password">
              <svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="icon-eye-off" style="display:none;" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary reg-submit-btn">Daftar Sekarang</button>
      </form>

      <p class="reg-footer-text">
        Sudah punya akun? <a href="<?= htmlspecialchars(base_url('auth/login.php')) ?>">Masuk di sini</a>
      </p>
    </div>
  </div>

  <script>
    function togglePassword(inputId, btn) {
      const input = document.getElementById(inputId);
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';

      const eyeOpen = btn.querySelector('.icon-eye');
      const eyeOff = btn.querySelector('.icon-eye-off');
      if (eyeOpen && eyeOff) {
        eyeOpen.style.display = isHidden ? 'none' : 'block';
        eyeOff.style.display = isHidden ? 'block' : 'none';
      }
    }
  </script>
</body>
</html>