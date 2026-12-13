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

$login_bg_url = htmlspecialchars(base_url('assets/image/cleanpickimage.png'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    body.auth-page {
      margin: 0;
      min-height: 100vh;
      background-image: var(--page-bg-image) !important;
      background-size: cover !important;
      background-position: center !important;
      background-repeat: no-repeat !important;
      background-attachment: fixed !important;
      overflow-x: hidden;
    }

    .auth-wrapper {
      min-height: 100vh;
      display: grid;
      grid-template-columns: 1.15fr 0.85fr;
    }

    /* Sisi kiri: gambar full jelas tanpa blur */
    .auth-left {
      min-height: 100vh;
    }

    /* Sisi kanan: panel full tinggi dengan efek blur di atas gambar */
    .auth-right {
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 40px 32px;
      background: rgba(255, 255, 255, 0.72);
      backdrop-filter: blur(20px) saturate(1.2);
      -webkit-backdrop-filter: blur(20px) saturate(1.2);
      border-left: 1px solid rgba(255, 255, 255, 0.55);
      box-shadow: -12px 0 36px rgba(15, 23, 42, 0.14);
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
      border: 1px solid rgba(148, 163, 184, 0.65);
      background: rgba(255, 255, 255, 0.82);
      color: #334155;
      border-radius: 10px;
      font-weight: 600;
      font-size: 13px;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .role-btn.active {
      background: var(--primary);
      color: #ffffff;
      border-color: var(--primary);
    }

    .auth-box .form-control {
      background: rgba(255, 255, 255, 0.92);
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
      color: #64748b;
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
      color: var(--primary);
      background: var(--primary-light);
    }

    .alert-error {
      background: rgba(254, 242, 242, 0.95);
      color: #dc2626;
      border: 1px solid #fecaca;
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 13px;
      margin-bottom: 14px;
    }

    @media (max-width: 820px) {
      .auth-wrapper {
        grid-template-columns: 1fr;
      }
      .auth-left {
        display: none;
      }
      .auth-right {
        padding: 28px 20px;
        border-left: none;
      }
    }
  </style>
</head>
<body class="auth-page" style="--page-bg-image: url('<?= $login_bg_url ?>');">
  <div class="auth-wrapper">
    <div class="auth-left" aria-hidden="true"></div>

    <div class="auth-right">
      <div class="auth-box">
        <div class="brand-box" style="border:none; padding:0; margin-bottom:14px;">
          <div class="brand-mark">C</div>
          <div>
            <span class="brand-title" style="font-size:22px;">CleanPick</span>
            <span class="brand-sub">Pickup &amp; Delivery</span>
          </div>
        </div>

        <h2 style="font-size:24px; margin-bottom:6px; color:#0f172a;">Selamat Datang!</h2>
        <p style="color:#475569; font-size:14px; margin-bottom:18px;">Masuk untuk melanjutkan ke akun CleanPick Anda.</p>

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
            <div class="password-wrapper">
              <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" required>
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

          <button type="submit" class="btn btn-primary" style="width:100%; margin-top:4px;">Masuk &rarr;</button>
        </form>

        <p style="text-align:center; font-size:13px; color:#475569; margin-top:18px;">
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