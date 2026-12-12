<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['admin']);

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name     = trim($_POST['name'] ?? '');
        $category = $_POST['category'] ?? 'kiloan';
        $price    = (float) ($_POST['price_per_unit'] ?? 0);
        $desc     = trim($_POST['description'] ?? '');

        if ($name === '' || $price <= 0) {
            $err = 'Nama layanan dan harga wajib diisi.';
        } else {
            $ins = mysqli_prepare($conn, "INSERT INTO services (name, category, price_per_unit, description) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, "ssds", $name, $category, $price, $desc);
            if (mysqli_stmt_execute($ins)) {
                $msg = 'Layanan berhasil ditambahkan.';
            } else {
                $err = 'Gagal menambah layanan.';
            }
        }
    } elseif ($action === 'delete') {
        $sid = (int) ($_POST['service_id'] ?? 0);
        $del = mysqli_prepare($conn, "DELETE FROM services WHERE id = ?");
        mysqli_stmt_bind_param($del, "i", $sid);
        if (mysqli_stmt_execute($del)) {
            $msg = 'Layanan dihapus.';
        } else {
            $err = 'Layanan tidak bisa dihapus karena sudah dipakai pada transaksi pesanan.';
        }
    }
}

$services = [];
$q = mysqli_query($conn, "SELECT * FROM services ORDER BY id ASC");
while ($r = mysqli_fetch_assoc($q)) {
    $services[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kelola Layanan - CleanPick Admin</title>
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
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('admin/kelola_layanan.php')) ?>">Kelola Layanan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pengguna.php')) ?>">Kelola Pengguna</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fca5a5; margin-top:auto;">Logout</a>
    </aside>

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Kelola Layanan &amp; Harga Dinamis</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Tambah atau kelola master jenis layanan laundry beserta tarif dasarnya.</p>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div class="card" style="margin-bottom:20px; max-width:560px;">
        <h2 style="font-size:17px; margin-bottom:12px;">Tambah Layanan Baru</h2>
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="form-group">
            <label class="form-label">Nama Layanan</label>
            <input class="form-control" type="text" name="name" placeholder="Contoh: Cuci + Setrika Express" required>
          </div>
          <div class="form-group">
            <label class="form-label">Kategori</label>
            <select class="form-control" name="category">
              <option value="kiloan">Kiloan (per kg)</option>
              <option value="satuan">Satuan (per item/pcs)</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Tarif per Unit (Rp)</label>
            <input class="form-control" type="number" step="500" min="500" name="price_per_unit" placeholder="8000" required>
          </div>
          <div class="form-group">
            <label class="form-label">Deskripsi</label>
            <input class="form-control" type="text" name="description" placeholder="Keterangan singkat layanan...">
          </div>
          <button type="submit" class="btn btn-primary">Simpan Layanan</button>
        </form>
      </div>

      <div class="grid-3">
        <?php foreach ($services as $srv): ?>
          <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
              <span class="badge"><?= htmlspecialchars($srv['category']) ?></span>
              <form method="POST" onsubmit="return confirm('Hapus layanan ini?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="service_id" value="<?= (int)$srv['id'] ?>">
                <button type="submit" style="background:none; border:none; color:#dc2626; font-size:12px; cursor:pointer;">Hapus</button>
              </form>
            </div>
            <h3 style="font-size:16px;"><?= htmlspecialchars($srv['name']) ?></h3>
            <div style="font-size:18px; font-weight:700; color:var(--primary); margin:4px 0;">
              Rp<?= number_format((float)$srv['price_per_unit'], 0, ',', '.') ?>
            </div>
            <p style="font-size:13px; color:var(--text-muted);"><?= htmlspecialchars($srv['description'] ?? '') ?></p>
          </div>
        <?php endforeach; ?>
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