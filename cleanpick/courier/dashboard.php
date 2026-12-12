<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_role(['courier']);

$courier_id   = (int)$_SESSION['user_id'];
$courier_name =$_SESSION['name'] ?? 'Kurir';
$msg = '';$err = '';

// Proses tombol aksi perubahan status oleh kurir
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $order_id   = (int) ($_POST['order_id'] ?? 0);
    $new_status =$_POST['new_status'] ?? '';

    $allowed_transitions = [
        'picked_up'  => 'Pakaian telah diambil kurir dari lokasi pelanggan.',
        'processing' => 'Pakaian tiba di outlet laundry dan siap ditimbang/diproses.',
        'delivering' => 'Kurir sedang dalam perjalanan mengantar cucian ke pelanggan.',
        'completed'  => 'Cucian telah diterima pelanggan (pesanan selesai).'
    ];

    if ($order_id > 0 && array_key_exists($new_status,$allowed_transitions)) {
        mysqli_begin_transaction($conn);
        try {
            $upd = mysqli_prepare($conn, "
                UPDATE orders
                SET status = ?
                WHERE id = ? AND (courier_pickup_id = ? OR courier_delivery_id = ?)
            ");
            mysqli_stmt_bind_param($upd, "siii", $new_status,$order_id, $courier_id,$courier_id);
            mysqli_stmt_execute($upd);

            if (mysqli_stmt_affected_rows($upd) > 0) {
                $note = $allowed_transitions[$new_status] . ' (Oleh: ' .$courier_name . ')';
                $log = mysqli_prepare($conn, "INSERT INTO order_status_logs (order_id, status, notes) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($log, "iss", $order_id,$new_status, $note);
                mysqli_stmt_execute($log);$msg = 'Status pesanan berhasil diperbarui ke "' . $new_status . '".';
            } else {
                $err = 'Pesanan tidak ditemukan atau bukan tugas Anda.';
            }
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);$err = 'Gagal memperbarui status pesanan.';
        }
    }
}

// Ambil daftar Tugas Pickup aktif
$pickup_tasks = [];
$qp = mysqli_prepare($conn, "
    SELECT o.*, u.name AS customer_name, u.phone AS customer_phone, ca.label_address, ca.full_address
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    JOIN customer_addresses ca ON o.address_id = ca.id
    WHERE o.courier_pickup_id = ? AND o.status IN ('assigned_pickup', 'picked_up')
    ORDER BY o.pickup_date ASC, o.pickup_time_slot ASC
");
mysqli_stmt_bind_param($qp, "i", $courier_id);
mysqli_stmt_execute($qp);
$rp = mysqli_stmt_get_result($qp);
while ($row = mysqli_fetch_assoc($rp)) {
    $pickup_tasks[] =$row;
}

// Ambil daftar Tugas Delivery aktif
$delivery_tasks = [];
$qd = mysqli_prepare($conn, "
    SELECT o.*, u.name AS customer_name, u.phone AS customer_phone, ca.label_address, ca.full_address
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    JOIN customer_addresses ca ON o.address_id = ca.id
    WHERE o.courier_delivery_id = ? AND o.status IN ('ready_to_deliver', 'delivering')
    ORDER BY o.pickup_date ASC
");
mysqli_stmt_bind_param($qd, "i", $courier_id);
mysqli_stmt_execute($qd);
$rd = mysqli_stmt_get_result($qd);
while ($row = mysqli_fetch_assoc($rd)) {
    $delivery_tasks[] =$row;
}

// Hitung jumlah riwayat selesai
$q_done = mysqli_prepare($conn, "
    SELECT COUNT(*) AS total_done
    FROM orders
    WHERE (courier_pickup_id = ? OR courier_delivery_id = ?) AND status = 'completed'
");
mysqli_stmt_bind_param($q_done, "ii", $courier_id,$courier_id);
mysqli_stmt_execute($q_done);
$total_done = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($q_done))['total_done'] ?? 0);

function format_wa_phone(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return '';
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    return $digits;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Kurir - CleanPick</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    .task-card {
      border-left: 4px solid var(--primary);
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .task-card.delivery {
      border-left-color: #16a34a;
    }
    .wa-btn {
      display: inline-block;
      padding: 6px 12px;
      border-radius: 8px;
      background: #dcfce7;
      color: #15803d;
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
    }
  </style>
</head>
<body class="theme-courier">
  <div class="app-layout">
    <aside class="sidebar">
      <div class="brand-box">
        <div class="brand-mark">C</div>
        <div>
          <span class="brand-title">CleanPick</span>
          <span class="brand-sub">Kurir Lapangan</span>
        </div>
      </div>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('courier/dashboard.php')) ?>">Tugas Hari Ini</a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#fef2f2; margin-top:auto;">Logout</a>
    </aside>

    <main class="main-content">
      <div class="topbar">
        <div>
          <h1 style="font-size:22px;">Halo, <?= htmlspecialchars($courier_name) ?>!</h1>
          <p style="color:var(--text-muted); font-size:13.5px;">Daftar tugas penjemputan (pickup) dan pengantaran (delivery) lapangan.</p>
        </div>
        <div class="user-pill">
          <div class="user-avatar"><?= strtoupper(substr($courier_name, 0, 1)) ?></div>
          <span style="font-size:13px; font-weight:600;"><?= htmlspecialchars($courier_name) ?></span>
        </div>
      </div>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div class="grid-3" style="margin-bottom:24px;">
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Tugas Pickup Aktif</div>
          <div style="font-size:28px; font-weight:700; color:var(--primary); margin-top:4px;"><?= count($pickup_tasks) ?></div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Tugas Delivery Aktif</div>
          <div style="font-size:28px; font-weight:700; color:#16a34a; margin-top:4px;"><?= count($delivery_tasks) ?></div>
        </div>
        <div class="card">
          <div style="font-size:13px; color:var(--text-muted);">Riwayat Selesai</div>
          <div style="font-size:28px; font-weight:700; margin-top:4px;"><?= $total_done ?></div>
        </div>
      </div>

      <!-- Bagian Tugas Pickup -->
      <h2 style="font-size:18px; margin-bottom:12px;">1. Tugas Pickup (Penjemputan)</h2>
      <?php if (empty($pickup_tasks)): ?>
        <div class="card" style="color:var(--text-muted); font-size:14px; margin-bottom:24px;">Tidak ada tugas pickup aktif saat ini.</div>
      <?php else: ?>
        <div class="grid-3" style="margin-bottom:24px;">
          <?php foreach ($pickup_tasks as$task):
              $wa = format_wa_phone($task['customer_phone']);
          ?>
            <div class="card task-card">
              <div style="display:flex; justify-content:space-between; align-items:center;">
                <strong><?= htmlspecialchars($task['order_code']) ?></strong>
                <span class="badge"><?= htmlspecialchars($task['status']) ?></span>
              </div>
              <div style="font-size:13px; color:#334155;">
                <strong>Pelanggan:</strong> <?= htmlspecialchars($task['customer_name']) ?><br>
                <strong>Jadwal:</strong> <?= htmlspecialchars($task['pickup_date']) ?> (<?= htmlspecialchars($task['pickup_time_slot']) ?>)<br>
                <strong>Alamat (<?= htmlspecialchars($task['label_address']) ?>):</strong><br>
                <span style="color:#475569;"><?= htmlspecialchars($task['full_address']) ?></span>
              </div>

              <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-top:auto;">
                <?php if ($wa !== ''): ?>
                  <a class="wa-btn" href="https://wa.me/<?= htmlspecialchars($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
                <?php endif; ?>

                <form method="POST" style="margin-left:auto;">
                  <input type="hidden" name="action" value="update_status">
                  <input type="hidden" name="order_id" value="<?= (int)$task['id'] ?>">
                  <?php if ($task['status'] === 'assigned_pickup'): ?>
                    <input type="hidden" name="new_status" value="picked_up">
                    <button type="submit" class="btn btn-primary" style="padding:7px 12px; font-size:12px;">Pakaian Diambil &rarr;</button>
                  <?php elseif ($task['status'] === 'picked_up'): ?>
                    <input type="hidden" name="new_status" value="processing">
                    <button type="submit" class="btn btn-primary" style="padding:7px 12px; font-size:12px;">Tiba di Laundry &rarr;</button>
                  <?php endif; ?>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Bagian Tugas Delivery -->
      <h2 style="font-size:18px; margin-bottom:12px;">2. Tugas Delivery (Pengantaran)</h2>
      <?php if (empty($delivery_tasks)): ?>
        <div class="card" style="color:var(--text-muted); font-size:14px;">Tidak ada tugas delivery aktif saat ini.</div>
      <?php else: ?>
        <div class="grid-3">
          <?php foreach ($delivery_tasks as$task):
              $wa = format_wa_phone($task['customer_phone']);
          ?>
            <div class="card task-card delivery">
              <div style="display:flex; justify-content:space-between; align-items:center;">
                <strong><?= htmlspecialchars($task['order_code']) ?></strong>
                <span class="badge" style="background:#dcfce7; color:#15803d;"><?= htmlspecialchars($task['status']) ?></span>
              </div>
              <div style="font-size:13px; color:#334155;">
                <strong>Pelanggan:</strong> <?= htmlspecialchars($task['customer_name']) ?><br>
                <strong>Tagihan:</strong> <?= $task['total_price'] !== null ? 'Rp' . number_format((float)$task['total_price'], 0, ',', '.') : '-' ?>
                (<?= $task['payment_status'] === 'paid' ? 'Lunas' : 'COD / Belum Bayar' ?>)<br>
                <strong>Alamat (<?= htmlspecialchars($task['label_address']) ?>):</strong><br>
                <span style="color:#475569;"><?= htmlspecialchars($task['full_address']) ?></span>
              </div>

              <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-top:auto;">
                <?php if ($wa !== ''): ?>
                  <a class="wa-btn" href="https://wa.me/<?= htmlspecialchars($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
                <?php endif; ?>

                <form method="POST" style="margin-left:auto;">
                  <input type="hidden" name="action" value="update_status">
                  <input type="hidden" name="order_id" value="<?= (int)$task['id'] ?>">
                  <?php if ($task['status'] === 'ready_to_deliver'): ?>
                    <input type="hidden" name="new_status" value="delivering">
                    <button type="submit" class="btn btn-primary" style="padding:7px 12px; font-size:12px;">Mulai Antar &rarr;</button>
                  <?php elseif ($task['status'] === 'delivering'): ?>
                    <input type="hidden" name="new_status" value="completed">
                    <button type="submit" class="btn btn-primary" style="padding:7px 12px; font-size:12px; background:#16a34a;">Tandai Selesai &check;</button>
                  <?php endif; ?>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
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