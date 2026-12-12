<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['admin']);

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_user') {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $role     = $_POST['role'] ?? 'courier';
    $password = $_POST['password'] ?? '';

    if ($name === '' || $email === '' || strlen($password) < 6 || !in_array($role, ['customer', 'courier', 'admin'], true)) {
        $err = 'Lengkapi data pengguna dengan benar (password minimal 6 karakter).';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = mysqli_prepare($conn, "INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($ins, "sssss", $name, $email, $hash, $phone, $role);
        if (mysqli_stmt_execute($ins)) {
            $msg = 'Akun baru berhasil ditambahkan.';
        } else {
            $err = 'Gagal menambah pengguna (email mungkin sudah terdaftar).';
        }
    }
}

$users = [];
$q = mysqli_query($conn, "SELECT id, name, email, phone, role, created_at FROM users ORDER BY id DESC");
while ($r = mysqli_fetch_assoc($q)) {
    $users[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kelola Pengguna - CleanPick Admin</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
</head>
<body class="theme-admin">
  <div class="app-layout">
    <aside class="sidebar">
      <div class="brand-box">
        <div class="brand-mark">C</div>
        <div>
          <span class="brand-title">CleanPick</span>
          <span class="brand-sub">Admin Control</span>
        </div>
      </div>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/dashboard.php')) ?>">Dashboard</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>">Kelola Pesanan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_layanan.php')) ?>">Kelola Layanan</a>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('admin/kelola_pengguna.php')) ?>">Kelola Pengguna</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fca5a5; margin-top:auto;">Logout</a>
    </aside>

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Manajemen Pengguna &amp; Kurir</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Kelola akun pelanggan, kurir lapangan, dan administrator.</p>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div class="card" style="margin-bottom:20px; max-width:560px;">
        <h2 style="font-size:17px; margin-bottom:12px;">Tambah Akun Kurir / Admin</h2>
        <form method="POST">
          <input type="hidden" name="action" value="add_user">
          <div class="form-group">
            <label class="form-label">Nama Lengkap</label>
            <input class="form-control" type="text" name="name" required>
          </div>
          <div class="form-group">
            <label class="form-label">Email</label>
            <input class="form-control" type="email" name="email" required>
          </div>
          <div class="form-group">
            <label class="form-label">Nomor HP</label>
            <input class="form-control" type="text" name="phone" placeholder="08xxxxxxxxxx">
          </div>
          <div class="form-group">
            <label class="form-label">Role</label>
            <select class="form-control" name="role">
              <option value="courier">Kurir (courier)</option>
              <option value="admin">Admin (admin)</option>
              <option value="customer">Pelanggan (customer)</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Password Awal</label>
            <input class="form-control" type="password" name="password" required>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
        </form>
      </div>

      <div class="card">
        <div style="overflow-x:auto;">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Nama</th>
                <th>Email</th>
                <th>No. HP</th>
                <th>Role</th>
                <th>Terdaftar</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td><?= (int)$u['id'] ?></td>
                  <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                  <td><?= htmlspecialchars($u['email']) ?></td>
                  <td><?= htmlspecialchars($u['phone'] ?? '-') ?></td>
                  <td><span class="badge"><?= htmlspecialchars($u['role']) ?></span></td>
                  <td><?= htmlspecialchars($u['created_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>
</body>
</html>
<aside class="sidebar">
      <div class="sidebar-header">
        <div class="brand-box" style="margin-bottom:0; padding-bottom:14px; border-bottom:none; flex:1;">
          <div class="brand-mark">C</div>
          <div class="brand-text-group">
            <span class="brand-title">CleanPick</span>
            <span class="brand-sub">Admin Control</span>
          </div>
        </div>
        <button type="button" id="sidebarToggle" class="sidebar-toggle-btn" title="Tutup menu" aria-label="Tutup menu">&laquo;</button>
      </div>

      <hr style="border:none; border-top:1px solid rgba(255,255,255,0.12); margin:0 0 12px 0;">

      <a class="nav-link active" href="<?= htmlspecialchars(base_url('admin/dashboard.php')) ?>">
        <span class="nav-icon">&#8962;</span>
        <span class="nav-text">Dashboard</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>">
        <span class="nav-icon">&#9776;</span>
        <span class="nav-text">Kelola Pesanan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_layanan.php')) ?>">
        <span class="nav-icon">&#9998;</span>
        <span class="nav-text">Kelola Layanan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pengguna.php')) ?>">
        <span class="nav-icon">&#9823;</span>
        <span class="nav-text">Kelola Pengguna</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fca5a5; margin-top:auto;">
        <span class="nav-icon">&#10162;</span>
        <span class="nav-text">Logout</span>
      </a>
    </aside>