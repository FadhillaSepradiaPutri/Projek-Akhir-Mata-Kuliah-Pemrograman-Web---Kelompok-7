<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['customer']);

$customer_id = (int) $_SESSION['user_id'];
$customer_name = $_SESSION['name'] ?? 'Pelanggan';

// Hitung total pesanan & pesanan aktif
$q_stats = mysqli_prepare($conn, "
    SELECT 
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) AS active_orders
    FROM orders
    WHERE customer_id = ?
");
mysqli_stmt_bind_param($q_stats, "i", $customer_id);
mysqli_stmt_execute($q_stats);
$stats = mysqli_fetch_assoc(mysqli_stmt_get_result($q_stats)) ?: ['total_orders' => 0, 'active_orders' => 0];

// Hitung jumlah alamat tersimpan
$q_addr_cnt = mysqli_prepare($conn, "SELECT COUNT(*) AS total_addr FROM customer_addresses WHERE customer_id = ?");
mysqli_stmt_bind_param($q_addr_cnt, "i", $customer_id);
mysqli_stmt_execute($q_addr_cnt);
$addr_cnt = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($q_addr_cnt))['total_addr'] ?? 0);

// Ambil pesanan aktif terbaru untuk progress tracker
$q_latest = mysqli_prepare($conn, "
    SELECT o.*, ca.label_address, ca.full_address, u.name AS courier_name
    FROM orders o
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN users u ON COALESCE(o.courier_delivery_id, o.courier_pickup_id) = u.id
    WHERE o.customer_id = ?
    ORDER BY o.created_at DESC
    LIMIT 1
");
mysqli_stmt_bind_param($q_latest, "i", $customer_id);
mysqli_stmt_execute($q_latest);
$latest_order = mysqli_fetch_assoc(mysqli_stmt_get_result($q_latest));

// Ambil log status pesanan terbaru
$status_logs = [];
if ($latest_order) {
    $oid = (int) $latest_order['id'];
    $q_logs = mysqli_prepare($conn, "SELECT status, notes, created_at FROM order_status_logs WHERE order_id = ? ORDER BY created_at DESC");
    mysqli_stmt_bind_param($q_logs, "i", $oid);
    mysqli_stmt_execute($q_logs);
    $res_logs = mysqli_stmt_get_result($q_logs);
    while ($r = mysqli_fetch_assoc($res_logs)) {
        $status_logs[] = $r;
    }
}

// Ambil 5 pesanan terakhir untuk tabel
$recent_orders = [];
$q_list = mysqli_prepare($conn, "
    SELECT o.*, ca.label_address
    FROM orders o
    JOIN customer_addresses ca ON o.address_id = ca.id
    WHERE o.customer_id = ?
    ORDER BY o.created_at DESC
    LIMIT 5
");
mysqli_stmt_bind_param($q_list, "i", $customer_id);
mysqli_stmt_execute($q_list);
$res_list = mysqli_stmt_get_result($q_list);
while ($r = mysqli_fetch_assoc($res_list)) {
    $recent_orders[] = $r;
}

$steps = [
    'pending'          => 'Pesanan Dibuat',
    'assigned_pickup'  => 'Kurir Ditugaskan',
    'picked_up'        => 'Pakaian Di-pickup',
    'processing'       => 'Dicuci / Setrika',
    'ready_to_deliver' => 'Siap Diantar',
    'delivering'       => 'Sedang Diantar',
    'completed'        => 'Selesai'
];
$step_keys = array_keys($steps);
$current_step_idx = $latest_order ? array_search($latest_order['status'], $step_keys, true) : false;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Pelanggan - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    .hero-stat {
      background: linear-gradient(135deg, var(--primary), var(--accent));
      color: #ffffff;
      border: none;
    }
    .stepper {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
      gap: 8px;
      margin-top: 14px;
    }
    .step-item {
      padding: 10px 8px;
      border-radius: 10px;
      border: 1px solid var(--border-color);
      background: #f8fafc;
      font-size: 12px;
      text-align: center;
      color: #64748b;
    }
    .step-item.done {
      background: var(--primary-light);
      border-color: var(--border-color);
      color: var(--primary-dark);
      font-weight: 600;
    }
    .step-item.current {
      background: var(--primary);
      border-color: var(--primary);
      color: #ffffff;
      font-weight: 600;
    }
  </style>
</head>
<body class="theme-customer">
  <div class="app-layout">
    <aside class="sidebar">
      <div class="sidebar-header">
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

      <a class="nav-link active" href="<?= htmlspecialchars(base_url('customer/dashboard.php')) ?>">
        <span class="nav-icon">&#8962;</span>
        <span class="nav-text">Dashboard</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>">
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
      <div class="topbar">
        <div>
          <h1 style="font-size:22px;">Halo, <?= htmlspecialchars($customer_name) ?>!</h1>
          <p style="color:var(--text-muted); font-size:13.5px;">Pantau status cucian dan jadwal penjemputanmu di sini.</p>
        </div>
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
          <a href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>" class="btn btn-primary">+ Buat Pesanan Baru</a>
          <div class="user-pill">
            <div class="user-avatar"><?= strtoupper(substr($customer_name, 0, 1)) ?></div>
            <span style="font-size:13px; font-weight:600;"><?= htmlspecialchars($customer_name) ?></span>
          </div>
        </div>
      </div>

      <div class="grid-3" style="margin-bottom:20px;">
        <div class="card hero-stat">
          <div style="font-size:13px; opacity:0.92;">Pesanan Aktif</div>
          <div style="font-size:28px; font-weight:700; margin:4px 0;"><?= (int)($stats['active_orders'] ?? 0) ?> Pesanan</div>
          <div style="font-size:12px; opacity:0.92;">
            <?= $latest_order ? 'Kode: ' . htmlspecialchars($latest_order['order_code']) : 'Belum ada pesanan aktif' ?>
          </div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Total Pesanan</div>
          <div style="font-size:28px; font-weight:700; margin:4px 0;"><?= (int)($stats['total_orders'] ?? 0) ?></div>
          <div style="font-size:12px; color:var(--text-muted);">Seluruh riwayat transaksi</div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Alamat Tersimpan</div>
          <div style="font-size:28px; font-weight:700; margin:4px 0;"><?= $addr_cnt ?> Alamat</div>
          <a href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>" style="font-size:12px; color:var(--primary); text-decoration:none; font-weight:600;">Kelola Alamat &rarr;</a>
        </div>
      </div>

      <div class="card" style="margin-bottom:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <h2 style="font-size:17px;">Status Pesanan Terbaru</h2>
          <?php if ($latest_order): ?>
            <span class="badge"><?= htmlspecialchars($latest_order['order_code']) ?> &bull; <?= htmlspecialchars($latest_order['label_address']) ?></span>
          <?php endif; ?>
        </div>

        <?php if (!$latest_order): ?>
          <p style="color:var(--text-muted); font-size:14px; margin-top:12px;">
            Kamu belum memiliki pesanan. Klik <strong>Buat Pesanan Baru</strong> untuk menjadwalkan pickup pertama!
          </p>
        <?php else: ?>
          <div class="stepper">
            <?php foreach ($step_keys as $idx => $key):
                $cls = 'step-item';
                if ($current_step_idx !== false) {
                    if ($idx < $current_step_idx) $cls .= ' done';
                    elseif ($idx === $current_step_idx) $cls .= ' current';
                }
            ?>
              <div class="<?= $cls ?>"><?= htmlspecialchars($steps[$key]) ?></div>
            <?php endforeach; ?>
          </div>

          <div style="margin-top:16px; padding-top:14px; border-top:1px solid var(--border-color); display:flex; justify-content:space-between; flex-wrap:wrap; gap:12px; font-size:13px;">
            <div>
              <strong>Jadwal Pickup:</strong> <?= htmlspecialchars($latest_order['pickup_date']) ?> (<?= htmlspecialchars($latest_order['pickup_time_slot']) ?>)<br>
              <strong>Kurir:</strong> <?= htmlspecialchars($latest_order['courier_name'] ?? 'Menunggu penugasan admin') ?>
            </div>
            <div>
              <strong>Berat Timbangan:</strong> <?= $latest_order['total_weight'] !== null ? number_format((float)$latest_order['total_weight'], 2) . ' kg' : 'Belum ditimbang' ?><br>
              <strong>Total Tagihan:</strong> <?= $latest_order['total_price'] !== null ? 'Rp' . number_format((float)$latest_order['total_price'], 0, ',', '.') : 'Menunggu penimbangan' ?>
              (<?= $latest_order['payment_status'] === 'paid' ? 'Lunas' : 'Belum Bayar' ?>)
            </div>
          </div>

          <?php if (!empty($status_logs)): ?>
            <div style="margin-top:14px; font-size:12px; color:#475569;">
              <strong>Catatan Log Terakhir:</strong>
              <ul style="padding-left:18px; margin-top:4px;">
                <?php foreach ($status_logs as $log): ?>
                  <li>[<?= htmlspecialchars($log['created_at']) ?>] <strong><?= htmlspecialchars($log['status']) ?></strong> <?= $log['notes'] ? '- ' . htmlspecialchars($log['notes']) : '' ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2 style="font-size:17px; margin-bottom:12px;">Daftar Pesanan Terakhir</h2>
        <?php if (empty($recent_orders)): ?>
          <p style="color:var(--text-muted); font-size:14px;">Belum ada data transaksi.</p>
        <?php else: ?>
          <div style="overflow-x:auto;">
            <table>
              <thead>
                <tr>
                  <th>Kode Order</th>
                  <th>Alamat</th>
                  <th>Jadwal Pickup</th>
                  <th>Berat</th>
                  <th>Total Harga</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recent_orders as $ord): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($ord['order_code']) ?></strong></td>
                    <td><?= htmlspecialchars($ord['label_address']) ?></td>
                    <td><?= htmlspecialchars($ord['pickup_date']) ?> (<?= htmlspecialchars($ord['pickup_time_slot']) ?>)</td>
                    <td><?= $ord['total_weight'] !== null ? number_format((float)$ord['total_weight'], 2) . ' kg' : '-' ?></td>
                    <td><?= $ord['total_price'] !== null ? 'Rp' . number_format((float)$ord['total_price'], 0, ',', '.') : 'Menunggu' ?></td>
                    <td><span class="badge"><?= htmlspecialchars($ord['status']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </main>
  </div>
  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</body>
</html>
