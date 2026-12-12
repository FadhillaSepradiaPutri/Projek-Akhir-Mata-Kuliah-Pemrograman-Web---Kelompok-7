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
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar Akun - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    .reg-wrapper {
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 24px;
    }
    .reg-card {
      width: 100%;
      max-width: 440px;
    }
    .alert-error {
      background: #fef2f2;
      color: #dc2626;
      border: 1px solid #fecaca;
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 14px;
    }
    .alert-success {
      background: #f0fdf4;
      color: #15803d;
      border: 1px solid #bbf7d0;
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 14px;
    }
  </style>
</head>
<body>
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
      <p style="color:#64748b; font-size:14px; margin-bottom:18px;">Jadwalkan pickup &amp; pantau cucianmu dengan mudah.</p>

      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <?php if ($success !== ''): ?>
        <div class="alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <div class="form-group">
          <label class="form-label" for="name">Nama Lengkap</label>
          <input class="form-control" type="text" id="name" name="name" value="<?= htmlspecialchars($name) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email</label>
          <input class="form-control" type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" required>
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
          <input class="form-control" type="password" id="password" name="password" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm_password">Konfirmasi Password</label>
          <input class="form-control" type="password" id="confirm_password" name="confirm_password" required>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">Daftar Sekarang</button>
      </form>

      <p style="text-align:center; font-size:13px; color:#64748b; margin-top:16px;">
        Sudah punya akun? <a href="<?= htmlspecialchars(base_url('auth/login.php')) ?>" style="color:var(--primary); font-weight:600; text-decoration:none;">Masuk di sini</a>
      </p>
    </div>
  </div>
</body>
</html>