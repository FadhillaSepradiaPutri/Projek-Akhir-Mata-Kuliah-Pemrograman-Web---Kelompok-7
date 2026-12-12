<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    require_role([$_SESSION['role']]);
}

$error = '';
$email_val = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_val = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($email_val === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, password, phone, role FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email_val);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user   = mysqli_fetch_assoc($result);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];

            if ($user['role'] === 'admin') {
                header('Location: ' . base_url('admin/dashboard.php'));
            } elseif ($user['role'] === 'courier') {
                header('Location: ' . base_url('courier/dashboard.php'));
            } else {
                header('Location: ' . base_url('customer/dashboard.php'));
            }
            exit;
        } else {
            $error = 'Email atau password tidak sesuai.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    .auth-wrapper {
      min-height: 100vh;
      display: grid;
      grid-template-columns: 1fr 1fr;
      background: var(--bg-page);
    }
    .auth-left {
      background: linear-gradient(160deg, #e8f1ff 0%, #f8fbff 100%);
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      padding: 40px;
      text-align: center;
      border-right: 1px solid var(--border-color);
    }
    .auth-right {
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 32px 20px;
      background: var(--bg-surface);
    }
    .auth-box {
      width: 100%;
      max-width: 410px;
    }
    .role-tabs {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 8px;
      margin-bottom: 18px;
    }
    .role-btn {
      padding: 9px;
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      color: #475569;
      border-radius: 10px;
      font-weight: 600;
      font-size: 13px;
      cursor: pointer;
    }
    .role-btn.active {
      background: var(--primary);
      color: #ffffff;
      border-color: var(--primary);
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
    @media (max-width: 820px) {
      .auth-wrapper { grid-template-columns: 1fr; }
      .auth-left { display: none; }
    }
  </style>
</head>
<body>
  <div class="auth-wrapper">
    <div class="auth-left">
      <div class="brand-box" style="border:none; padding:0; margin-bottom:10px; justify-content:center;">
        <div class="brand-mark">C</div>
        <div style="text-align:left;">
          <span class="brand-title" style="font-size:24px;">CleanPick</span>
          <span class="brand-sub">Pickup &amp; Delivery</span>
        </div>
      </div>
      <p style="color:#475569; max-width:340px; margin-bottom:16px;">
        Laundry Pickup &amp; Delivery — Bersih, Praktis, Hemat Waktu.
      </p>
      <div class="card" style="max-width:340px; text-align:left; font-size:13px; color:#475569;">
        <strong style="color:#0f172a; display:block; margin-bottom:6px;">Akun Uji Coba (jika sudah di-seed):</strong>
        <div>Pelanggan: <code>dila@cleanpick.com</code></div>
        <div>Kurir: <code>kurir@cleanpick.com</code></div>
        <div>Admin: <code>admin@cleanpick.com</code></div>
      </div>
    </div>

    <div class="auth-right">
      <div class="auth-box">
        <h2 style="font-size:24px; margin-bottom:6px;">Selamat Datang!</h2>
        <p style="color:#64748b; font-size:14px; margin-bottom:18px;">Masuk untuk melanjutkan ke akun CleanPick Anda.</p>

        <div class="role-tabs">
          <button type="button" class="role-btn active" onclick="setDemoRole('customer', this)">Pelanggan</button>
          <button type="button" class="role-btn" onclick="setDemoRole('courier', this)">Kurir</button>
          <button type="button" class="role-btn" onclick="setDemoRole('admin', this)">Admin</button>
        </div>

        <?php if ($error !== ''): ?>
          <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
          <div class="form-group">
            <label class="form-label" for="email">Email</label>
            <input class="form-control" type="email" id="email" name="email" value="<?= htmlspecialchars($email_val) ?>" placeholder="nama@email.com" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" required>
          </div>

          <button type="submit" class="btn btn-primary" style="width:100%; margin-top:4px;">Masuk &rarr;</button>
        </form>

        <p style="text-align:center; font-size:13px; color:#64748b; margin-top:18px;">
          Belum punya akun? <a href="<?= htmlspecialchars(base_url('auth/register.php')) ?>" style="color:var(--primary); font-weight:600; text-decoration:none;">Daftar sekarang</a>
        </p>
      </div>
    </div>
  </div>

  <script>
    function setDemoRole(role, btn) {
      document.querySelectorAll('.role-btn').forEach(el => el.classList.remove('active'));
      btn.classList.add('active');
      const emailInput = document.getElementById('email');
      if (role === 'admin') emailInput.value = 'admin@cleanpick.com';
      else if (role === 'courier') emailInput.value = 'kurir@cleanpick.com';
      else emailInput.value = 'dila@cleanpick.com';
    }
  </script>
</body>
</html>