<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/payment_helper.php';
require_role(['customer']);

$customer_id = (int) $_SESSION['user_id'];
$err = '';

// Ambil alamat & layanan
$addresses = [];
$qa = mysqli_prepare($conn, "SELECT id, label_address, full_address FROM customer_addresses WHERE customer_id = ? ORDER BY id DESC");
mysqli_stmt_bind_param($qa, "i", $customer_id);
mysqli_stmt_execute($qa);
$ra = mysqli_stmt_get_result($qa);
while ($row = mysqli_fetch_assoc($ra)) {
    $addresses[] = $row;
}
mysqli_stmt_close($qa);

$services = [];
$qs = mysqli_query($conn, "SELECT id, name, category, price_per_unit FROM services ORDER BY id ASC");
while ($row = mysqli_fetch_assoc($qs)) {
    $services[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address_id  = (int) ($_POST['address_id'] ?? 0);
    $service_id  = (int) ($_POST['service_id'] ?? 0);
    $est_qty     = (float) ($_POST['quantity'] ?? 1);
    $pickup_date = $_POST['pickup_date'] ?? '';
    $time_slot   = $_POST['pickup_time_slot'] ?? '';

    if ($address_id <= 0 || $service_id <= 0 || $pickup_date === '' || $time_slot === '' || $est_qty <= 0) {
        $err = 'Lengkapi seluruh data penjemputan dan layanan.';
    } else {
        $q_addr = mysqli_prepare($conn, "SELECT id FROM customer_addresses WHERE id = ? AND customer_id = ? LIMIT 1");
        mysqli_stmt_bind_param($q_addr, "ii", $address_id, $customer_id);
        mysqli_stmt_execute($q_addr);
        $addr_ok = mysqli_fetch_assoc(mysqli_stmt_get_result($q_addr));
        mysqli_stmt_close($q_addr);

        $q_srv = mysqli_prepare($conn, "SELECT price_per_unit FROM services WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q_srv, "i", $service_id);
        mysqli_stmt_execute($q_srv);
        $srv_row = mysqli_fetch_assoc(mysqli_stmt_get_result($q_srv));
        mysqli_stmt_close($q_srv);

        if (!$addr_ok) {
            $err = 'Alamat penjemputan tidak valid atau bukan milik akun Anda.';
        } elseif (!$srv_row) {
            $err = 'Layanan tidak ditemukan.';
        } else {
            $unit_price = (float) $srv_row['price_per_unit'];
            $subtotal   = $unit_price * $est_qty;
            $order_code = 'CP-' . date('Ymd') . '-' . str_pad((string)random_int(1, 999), 3, '0', STR_PAD_LEFT);

            mysqli_begin_transaction($conn);
            try {
                $ins_ord = mysqli_prepare($conn, "
                    INSERT INTO orders (order_code, customer_id, address_id, pickup_date, pickup_time_slot, status, payment_status)
                    VALUES (?, ?, ?, ?, ?, 'pending', 'unpaid')
                ");
                mysqli_stmt_bind_param($ins_ord, "siiss", $order_code, $customer_id, $address_id, $pickup_date, $time_slot);
                mysqli_stmt_execute($ins_ord);
                $order_id = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($ins_ord);

                $ins_item = mysqli_prepare($conn, "
                    INSERT INTO order_items (order_id, service_id, quantity, subtotal_price)
                    VALUES (?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($ins_item, "iidd", $order_id, $service_id, $est_qty, $subtotal);
                mysqli_stmt_execute($ins_item);
                mysqli_stmt_close($ins_item);

                $status_init = 'pending';
                $notes_init  = 'Pesanan dibuat oleh pelanggan, menunggu penugasan kurir.';
                $ins_log = mysqli_prepare($conn, "
                    INSERT INTO order_status_logs (order_id, status, notes)
                    VALUES (?, ?, ?)
                ");
                mysqli_stmt_bind_param($ins_log, "iss", $order_id, $status_init, $notes_init);
                mysqli_stmt_execute($ins_log);
                mysqli_stmt_close($ins_log);

                cp_upsert_payment($conn, $order_id, $customer_id, 'transfer', 0.0, 'unpaid', null, null);

                mysqli_commit($conn);
                header('Location: ' . base_url('customer/dashboard.php'));
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $err = 'Terjadi kesalahan saat menyimpan pesanan.';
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
  <title>Buat Pesanan - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/dashboard-glass.css')) ?>">
</head>
<body class="cp-role-page role-customer theme-customer" style="--cp-bg-image: url('<?= htmlspecialchars(base_url('assets/image/gambar1.png')) ?>');">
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
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>">
        <span class="nav-icon">&#43;</span>
        <span class="nav-text">Buat Pesanan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>">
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
      <h1 style="font-size:24px; margin-bottom:4px;">Form Pemesanan Cepat</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Pilih alamat penjemputan, jenis layanan, dan slot waktu pickup.</p>

      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <?php if (empty($addresses)): ?>
        <div class="card" style="max-width:540px;">
          <p style="margin-bottom:12px;">Kamu belum menyimpan alamat penjemputan. Tambahkan alamat terlebih dahulu sebelum memesan.</p>
          <a href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>" class="btn btn-primary">+ Tambah Alamat Sekarang</a>
        </div>
      <?php else: ?>
        <div class="card" style="max-width:600px;">
          <form method="POST">
            <div class="form-group">
              <label class="form-label">Alamat Penjemputan</label>
              <select class="form-control" name="address_id" required>
                <?php foreach ($addresses as $addr): ?>
                  <option value="<?= (int)$addr['id'] ?>">
                    <?= htmlspecialchars($addr['label_address']) ?> — <?= htmlspecialchars($addr['full_address']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label">Pilih Jenis Layanan</label>
              <select class="form-control" name="service_id" required>
                <?php foreach ($services as $srv): ?>
                  <option value="<?= (int)$srv['id'] ?>">
                    <?= htmlspecialchars($srv['name']) ?> (<?= ucfirst($srv['category']) ?> - Rp<?= number_format((float)$srv['price_per_unit'], 0, ',', '.') ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label">Estimasi Jumlah (kg / pcs)</label>
              <input class="form-control" type="number" step="0.5" min="0.5" name="quantity" value="2" required>
              <small style="color:var(--text-muted); font-size:12px;">Tagihan final akan dihitung otomatis setelah penimbangan oleh admin.</small>
            </div>

            <div class="form-group">
              <label class="form-label">Tanggal Pickup</label>
              <input class="form-control" type="date" name="pickup_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="form-group">
              <label class="form-label">Slot Waktu Pickup</label>
              <select class="form-control" name="pickup_time_slot" required>
                <option value="09.00–11.00">Pagi (09.00–11.00)</option>
                <option value="13.00–15.00">Siang (13.00–15.00)</option>
                <option value="16.00–18.00">Sore (16.00–18.00)</option>
              </select>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;">Konfirmasi Jadwal Pickup &rarr;</button>
          </form>
        </div>
      <?php endif; ?>
    </main>
  </div>

  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</html>