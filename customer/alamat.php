<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['customer']);

$customer_id = (int)$_SESSION['user_id'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $label   = trim($_POST['label_address'] ?? '');
        $address = trim($_POST['full_address'] ?? '');
        if ($label === '' || $address === '') {
            $err = 'Label alamat dan alamat lengkap wajib diisi.';
        } else {
            $ins = mysqli_prepare($conn, "INSERT INTO customer_addresses (customer_id, label_address, full_address) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($ins, "iss", $customer_id, $label, $address);
            if (mysqli_stmt_execute($ins)) {
                $msg = 'Alamat baru berhasil disimpan.';
            } else {
                $err = 'Gagal menyimpan alamat.';
            }
        }
    } elseif ($action === 'delete') {
        $addr_id = (int) ($_POST['address_id'] ?? 0);
        $del = mysqli_prepare($conn, "DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?");
        mysqli_stmt_bind_param($del, "ii", $addr_id, $customer_id);
        if (mysqli_stmt_execute($del)) {
            $msg = 'Alamat dihapus.';
        } else {
            $err = 'Alamat tidak dapat dihapus karena sedang digunakan pada pesanan.';
        }
    }
}

$addresses = [];
$q = mysqli_prepare($conn, "SELECT id, label_address, full_address, created_at FROM customer_addresses WHERE customer_id = ? ORDER BY id DESC");
mysqli_stmt_bind_param($q, "i", $customer_id);
mysqli_stmt_execute($q);
$res = mysqli_stmt_get_result($q);
while ($r = mysqli_fetch_assoc($res)) {
    $addresses[] = $r;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Alamat Saya - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
<link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/dashboard-glass.css')) ?>">
</head>
<body class="cp-role-page role-customer" style="--cp-bg-image: url('<?= htmlspecialchars(base_url('assets/image/gambar1.png')) ?>');"></body>
<body class="theme-customer">
  <div class="app-layout">
    <aside class="sidebar">
      <div class="sidebar-header">
        <div class="brand-box" style="margin-bottom:0; padding-bottom:14px; border-bottom:none; flex:1;">
          <div class="brand-mark">C</div>
          <div class="brand-text-group">
            <span class="brand-title">CleanPick</span>
            <span class="brand-sub">Area Pelanggan</span>
          </div>
        </div>
        <button type="button" id="sidebarToggle" class="sidebar-toggle-btn" title="Tutup menu" aria-label="Tutup menu">&laquo;</button>
      </div>

      <hr style="border:none; border-top:1px solid var(--border-color); margin:0 0 12px 0;">

      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/dashboard.php')) ?>">
        <span class="nav-icon">&#8962;</span>
        <span class="nav-text">Dashboard</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>">
        <span class="nav-icon">&#43;</span>
        <span class="nav-text">Buat Pesanan</span>
      </a>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>">
        <span class="nav-icon">&#9906;</span>
        <span class="nav-text">Alamat Saya</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/riwayat.php')) ?>">
        <span class="nav-icon">&#9776;</span>
        <span class="nav-text">Riwayat &amp; Ulasan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#dc2626; margin-top:auto;">
        <span class="nav-icon">&#10162;</span>
        <span class="nav-text">Logout</span>
      </a>
    </aside>

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Alamat Penjemputan</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Simpan daftar alamat kost, rumah, atau kantor untuk pemesanan lebih cepat.</p>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div class="card" style="margin-bottom:20px; max-width:580px;">
        <h2 style="font-size:17px; margin-bottom:12px;">Tambah Alamat Baru</h2>
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="form-group">
            <label class="form-label">Label Alamat</label>
            <input class="form-control" type="text" name="label_address" placeholder="Contoh: Kost Utama / Rumah" required>
          </div>
          <div class="form-group">
            <label class="form-label">Alamat Lengkap</label>
            <textarea class="form-control" name="full_address" rows="3" placeholder="Nama jalan, nomor rumah/kost, patokan..." required></textarea>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Alamat</button>
        </form>
      </div>

      <div class="grid-3">
        <?php if (empty($addresses)): ?>
          <div class="card" style="color:var(--text-muted); font-size:14px;">Belum ada alamat tersimpan.</div>
        <?php else: ?>
          <?php foreach ($addresses as $addr): ?>
            <div class="card">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                <span class="badge"><?= htmlspecialchars($addr['label_address']) ?></span>
                <form method="POST" onsubmit="return confirm('Hapus alamat ini?');">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="address_id" value="<?= (int)$addr['id'] ?>">
                  <button type="submit" style="background:none; border:none; color:#dc2626; font-size:12px; cursor:pointer;">Hapus</button>
                </form>
              </div>
              <p style="font-size:14px; color:#334155;"><?= nl2br(htmlspecialchars($addr['full_address'])) ?></p>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </main>
  </div>

  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</html>