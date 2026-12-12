<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['customer']);

$customer_id = (int) $_SESSION['user_id'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    $order_id       = (int) ($_POST['order_id'] ?? 0);
    $laundry_rating = (int) ($_POST['laundry_rating'] ?? 5);
    $courier_rating = (int) ($_POST['courier_rating'] ?? 5);
    $comment        = trim($_POST['review_comment'] ?? '');

    if ($laundry_rating < 1 || $laundry_rating > 5 || $courier_rating < 1 || $courier_rating > 5) {
        $err = 'Rating harus antara 1 sampai 5.';
    } else {
        $ins = mysqli_prepare($conn, "
            INSERT INTO reviews (order_id, customer_id, laundry_rating, courier_rating, review_comment)
            VALUES (?, ?, ?, ?, ?)
        ");
        mysqli_stmt_bind_param($ins, "iiiis", $order_id, $customer_id, $laundry_rating, $courier_rating, $comment);
        if (mysqli_stmt_execute($ins)) {
            $msg = 'Terima kasih! Ulasan Anda berhasil disimpan.';
        } else {
            $err = 'Gagal menyimpan ulasan.';
        }
    }
}

$orders = [];
$q = mysqli_prepare($conn, "
    SELECT o.*, ca.label_address, r.id AS review_id, r.laundry_rating, r.courier_rating, r.review_comment
    FROM orders o
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN reviews r ON r.order_id = o.id
    WHERE o.customer_id = ?
    ORDER BY o.created_at DESC
");
mysqli_stmt_bind_param($q, "i", $customer_id);
mysqli_stmt_execute($q);
$res = mysqli_stmt_get_result($q);
while ($row = mysqli_fetch_assoc($res)) {
    $orders[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Riwayat &amp; Ulasan - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
</head>
<body class="theme-customer">
  <div class="app-layout">
    <aside class="sidebar">
      <div class="brand-box">
        <div class="brand-mark">C</div>
        <div>
          <span class="brand-title">CleanPick</span>
          <span class="brand-sub">Area Pelanggan</span>
        </div>
      </div>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/dashboard.php')) ?>">Dashboard</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>">Buat Pesanan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>">Alamat Saya</a>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('customer/riwayat.php')) ?>">Riwayat &amp; Ulasan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#dc2626; margin-top:auto;">Logout</a>
    </aside>

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Riwayat Pesanan &amp; Ulasan</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Lihat detail transaksi dan berikan penilaian untuk layanan serta kurir.</p>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div style="display:flex; flex-direction:column; gap:14px;">
        <?php if (empty($orders)): ?>
          <div class="card" style="color:var(--text-muted);">Belum ada riwayat pesanan.</div>
        <?php else: ?>
          <?php foreach ($orders as $ord): ?>
            <div class="card">
              <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                <div>
                  <strong><?= htmlspecialchars($ord['order_code']) ?></strong>
                  <span style="color:var(--text-muted); font-size:13px;">&bull; <?= htmlspecialchars($ord['label_address']) ?></span>
                </div>
                <span class="badge"><?= htmlspecialchars($ord['status']) ?></span>
              </div>
              <div style="font-size:13px; color:#475569; margin-bottom:10px;">
                Pickup: <?= htmlspecialchars($ord['pickup_date']) ?> (<?= htmlspecialchars($ord['pickup_time_slot']) ?>) |
                Berat: <?= $ord['total_weight'] !== null ? number_format((float)$ord['total_weight'], 2) . ' kg' : '-' ?> |
                Total: <?= $ord['total_price'] !== null ? 'Rp' . number_format((float)$ord['total_price'], 0, ',', '.') : 'Menunggu timbangan' ?>
              </div>

              <?php if ($ord['review_id']): ?>
                <div style="background:var(--primary-light); padding:10px 12px; border-radius:10px; font-size:13px; border:1px solid var(--border-color);">
                  <strong>Ulasan Anda:</strong> Laundry <?= (int)$ord['laundry_rating'] ?>/5 &bull; Kurir <?= (int)$ord['courier_rating'] ?>/5
                  <?php if ($ord['review_comment']): ?>
                    <div style="color:#475569; margin-top:4px;">"<?= htmlspecialchars($ord['review_comment']) ?>"</div>
                  <?php endif; ?>
                </div>
              <?php elseif ($ord['status'] === 'completed'): ?>
                <form method="POST" style="border-top:1px solid #e2e8f0; padding-top:12px; margin-top:8px;">
                  <input type="hidden" name="action" value="review">
                  <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                  <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:8px;">
                    <div>
                      <label class="form-label">Rating Laundry (1–5)</label>
                      <select class="form-control" name="laundry_rating">
                        <option value="5">5 - Sangat Bersih &amp; Rapi</option>
                        <option value="4">4 - Bagus</option>
                        <option value="3">3 - Cukup</option>
                        <option value="2">2 - Kurang</option>
                        <option value="1">1 - Buruk</option>
                      </select>
                    </div>
                    <div>
                      <label class="form-label">Rating Kurir (1–5)</label>
                      <select class="form-control" name="courier_rating">
                        <option value="5">5 - Sangat Ramah &amp; Tepat Waktu</option>
                        <option value="4">4 - Bagus</option>
                        <option value="3">3 - Cukup</option>
                        <option value="2">2 - Kurang</option>
                        <option value="1">1 - Buruk</option>
                      </select>
                    </div>
                  </div>
                  <div class="form-group">
                    <input class="form-control" type="text" name="review_comment" placeholder="Tulis komentar singkat (opsional)...">
                  </div>
                  <button type="submit" class="btn btn-primary">Kirim Ulasan</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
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
            <span class="brand-sub">Kurir Lapangan</span>
          </div>
        </div>
        <button type="button" id="sidebarToggle" class="sidebar-toggle-btn" title="Tutup menu" aria-label="Tutup menu">&laquo;</button>
      </div>

      <hr style="border:none; border-top:1px solid var(--border-color); margin:0 0 12px 0;">

      <a class="nav-link active" href="<?= htmlspecialchars(base_url('courier/dashboard.php')) ?>">
        <span class="nav-icon">&#9776;</span>
        <span class="nav-text">Tugas Hari Ini</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fef2f2; margin-top:auto;">
        <span class="nav-icon">&#10162;</span>
        <span class="nav-text">Logout</span>
      </a>
    </aside>