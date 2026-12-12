<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['admin']);

$admin_name = $_SESSION['name'] ?? 'Admin CleanPick';

// KPI 1: Total Pesanan & Pendapatan
$q_ord = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_price ELSE 0 END), 0) AS total_revenue,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_orders
    FROM orders
");
$ord_kpi = mysqli_fetch_assoc($q_ord) ?: ['total_orders' => 0, 'total_revenue' => 0, 'pending_orders' => 0];

// KPI 2 & 3: Jumlah Pelanggan & Kurir
$q_usr = mysqli_query($conn, "
    SELECT 
        SUM(CASE WHEN role = 'customer' THEN 1 ELSE 0 END) AS total_customers,
        SUM(CASE WHEN role = 'courier' THEN 1 ELSE 0 END) AS total_couriers
    FROM users
");
$usr_kpi = mysqli_fetch_assoc($q_usr) ?: ['total_customers' => 0, 'total_couriers' => 0];

// Rekap Status Pesanan
$status_summary = [];
$q_st = mysqli_query($conn, "SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status ORDER BY cnt DESC");
while ($r = mysqli_fetch_assoc($q_st)) {
    $status_summary[] = $r;
}

// 7 Pesanan Terbaru
$recent_orders = [];
$q_rec = mysqli_query($conn, "
    SELECT o.*, u.name AS customer_name, cp.name AS pickup_courier, cd.name AS delivery_courier
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    LEFT JOIN users cp ON o.courier_pickup_id = cp.id
    LEFT JOIN users cd ON o.courier_delivery_id = cd.id
    ORDER BY o.created_at DESC
    LIMIT 7
");
while ($r = mysqli_fetch_assoc($q_rec)) {
    $recent_orders[] = $r;
}

// Rekap Rating Rata-rata
$q_rev = mysqli_query($conn, "
    SELECT COUNT(*) AS total_rev, ROUND(AVG(laundry_rating), 1) AS avg_laundry, ROUND(AVG(courier_rating), 1) AS avg_courier
    FROM reviews
");
$rev_kpi = mysqli_fetch_assoc($q_rev) ?: ['total_rev' => 0, 'avg_laundry' => 0, 'avg_courier' => 0];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Admin - CleanPick</title>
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
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('admin/dashboard.php')) ?>">Dashboard</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>">Kelola Pesanan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_layanan.php')) ?>">Kelola Layanan</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/kelola_pengguna.php')) ?>">Kelola Pengguna</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fca5a5; margin-top:auto;">Logout</a>
    </aside>

    <main class="main-content">
      <div class="topbar">
        <div>
          <h1 style="font-size:22px;">Dashboard Admin Panel</h1>
          <p style="color:var(--text-muted); font-size:13.5px;">Halo, <?= htmlspecialchars($admin_name) ?> &mdash; Ringkasan operasional CleanPick.</p>
        </div>
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
          <a href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>" class="btn btn-primary">Kelola &amp; Timbang Pesanan &rarr;</a>
          <div class="user-pill">
            <div class="user-avatar"><?= strtoupper(substr($admin_name, 0, 1)) ?></div>
            <span style="font-size:13px; font-weight:600;"><?= htmlspecialchars($admin_name) ?></span>
          </div>
        </div>
      </div>

      <div class="grid-4" style="margin-bottom:20px;">
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Total Pesanan</div>
          <div style="font-size:26px; font-weight:700; margin-top:4px;"><?= (int)$ord_kpi['total_orders'] ?></div>
          <div style="font-size:12px; color:#d97706;"><?= (int)$ord_kpi['pending_orders'] ?> menunggu kurir</div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Pelanggan Terdaftar</div>
          <div style="font-size:26px; font-weight:700; margin-top:4px;"><?= (int)$usr_kpi['total_customers'] ?></div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Kurir Aktif</div>
          <div style="font-size:26px; font-weight:700; margin-top:4px;"><?= (int)$usr_kpi['total_couriers'] ?></div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Total Pendapatan (Lunas)</div>
          <div style="font-size:24px; font-weight:700; color:var(--primary); margin-top:4px;">
            Rp<?= number_format((float)$ord_kpi['total_revenue'], 0, ',', '.') ?>
          </div>
        </div>
      </div>

      <div class="grid-3" style="margin-bottom:20px;">
        <div class="card" style="grid-column: span 2;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h2 style="font-size:17px;">Pesanan Terbaru</h2>
            <a href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>" style="font-size:13px; color:var(--primary); font-weight:600; text-decoration:none;">Lihat Semua &rarr;</a>
          </div>
          <?php if (empty($recent_orders)): ?>
            <p style="color:var(--text-muted); font-size:14px;">Belum ada pesanan masuk.</p>
          <?php else: ?>
            <div style="overflow-x:auto;">
              <table>
                <thead>
                  <tr>
                    <th>Kode</th>
                    <th>Pelanggan</th>
                    <th>Pickup</th>
                    <th>Total</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($recent_orders as $o): ?>
                    <tr>
                      <td><strong><?= htmlspecialchars($o['order_code']) ?></strong></td>
                      <td><?= htmlspecialchars($o['customer_name']) ?></td>
                      <td><?= htmlspecialchars($o['pickup_date']) ?></td>
                      <td><?= $o['total_price'] !== null ? 'Rp' . number_format((float)$o['total_price'], 0, ',', '.') : '-' ?></td>
                      <td><span class="badge"><?= htmlspecialchars($o['status']) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <div class="card">
          <h2 style="font-size:17px; margin-bottom:12px;">Ringkasan Status &amp; Rating</h2>
          <?php if (empty($status_summary)): ?>
            <p style="color:var(--text-muted); font-size:13px;">Belum ada rekap status.</p>
          <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:16px;">
              <?php foreach ($status_summary as $st): ?>
                <div style="display:flex; justify-content:space-between; font-size:13px; padding:6px 10px; background:var(--primary-light); border-radius:8px;">
                  <span><?= htmlspecialchars($st['status']) ?></span>
                  <strong><?= (int)$st['cnt'] ?></strong>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div style="border-top:1px solid var(--border-color); padding-top:12px; font-size:13px;">
            <div><strong>Rating Laundry:</strong> <?= htmlspecialchars((string)($rev_kpi['avg_laundry'] ?? 0)) ?> / 5.0</div>
            <div><strong>Rating Kurir:</strong> <?= htmlspecialchars((string)($rev_kpi['avg_courier'] ?? 0)) ?> / 5.0</div>
            <div style="color:var(--text-muted); font-size:12px; margin-top:4px;">Dari <?= (int)($rev_kpi['total_rev'] ?? 0) ?> ulasan</div>
          </div>
        </div>
      </div>
    </main>
  </div>
  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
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