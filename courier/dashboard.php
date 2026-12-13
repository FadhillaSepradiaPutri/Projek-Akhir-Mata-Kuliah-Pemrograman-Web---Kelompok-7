<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/payment_helper.php';
require_role(['courier']);

$courier_id   = (int) $_SESSION['user_id'];
$courier_name = $_SESSION['name'] ?? 'Kurir';
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $order_id   = (int) ($_POST['order_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? '';
    $mark_paid  = isset($_POST['mark_paid']) && $_POST['mark_paid'] === '1';

    $allowed_transitions = [
        'picked_up'  => 'Pakaian telah diambil kurir dari lokasi pelanggan.',
        'processing' => 'Pakaian tiba di outlet laundry dan siap ditimbang/diproses.',
        'delivering' => 'Kurir sedang dalam perjalanan mengantar cucian ke pelanggan.',
        'completed'  => 'Cucian telah diterima pelanggan (pesanan selesai).'
    ];

    $cek = mysqli_prepare($conn, "
        SELECT id, order_code, customer_id, status, total_price, payment_status, courier_pickup_id, courier_delivery_id
        FROM orders
        WHERE id = ? AND (courier_pickup_id = ? OR courier_delivery_id = ?)
        LIMIT 1
    ");
    mysqli_stmt_bind_param($cek, "iii", $order_id, $courier_id, $courier_id);
    mysqli_stmt_execute($cek);
    $ord = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
    mysqli_stmt_close($cek);

    if (!$ord) {
        $err = 'Pesanan tidak ditemukan atau bukan tugas Anda.';
    } else {
        $valid_transition = false;
        if ($new_status !== '' && array_key_exists($new_status, $allowed_transitions)) {
            if ($ord['status'] === 'assigned_pickup' && $new_status === 'picked_up' && (int)$ord['courier_pickup_id'] === $courier_id) {
                $valid_transition = true;
            } elseif ($ord['status'] === 'picked_up' && $new_status === 'processing' && (int)$ord['courier_pickup_id'] === $courier_id) {
                $valid_transition = true;
            } elseif ($ord['status'] === 'ready_to_deliver' && $new_status === 'delivering' && (int)$ord['courier_delivery_id'] === $courier_id) {
                $valid_transition = true;
            } elseif ($ord['status'] === 'delivering' && $new_status === 'completed' && (int)$ord['courier_delivery_id'] === $courier_id) {
                $valid_transition = true;
            }
        }

        if (!$valid_transition && !$mark_paid) {
            $err = 'Aksi atau perubahan status tidak valid untuk pesanan ini.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $target_status    = $valid_transition ? $new_status : $ord['status'];
                $final_pay_status = $ord['payment_status'] ?? 'unpaid';
                if ($mark_paid && (int)$ord['courier_delivery_id'] === $courier_id) {
                    $final_pay_status = 'paid';
                }

                $upd = mysqli_prepare($conn, "
                    UPDATE orders
                    SET status = ?, payment_status = ?
                    WHERE id = ? AND (courier_pickup_id = ? OR courier_delivery_id = ?)
                ");
                mysqli_stmt_bind_param($upd, "ssiii", $target_status, $final_pay_status, $order_id, $courier_id, $courier_id);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);

                if ($final_pay_status === 'paid' && $mark_paid) {
                    $existingPay = cp_get_payment_by_order($conn, $order_id);
                    $payMethod   = $existingPay['payment_method'] ?? 'cod';
                    $amount      = ($ord['total_price'] !== null && (float)$ord['total_price'] > 0)
                        ? (float)$ord['total_price']
                        : (float)($existingPay['amount'] ?? 0);
                    $payProof    = $existingPay['payment_proof'] ?? null;
                    $payNotes    = $existingPay['notes'] ?? null;

                    cp_upsert_payment(
                        $conn,
                        $order_id,
                        (int)$ord['customer_id'],
                        $payMethod,
                        $amount,
                        'paid',
                        $payProof,
                        $payNotes,
                        $courier_id
                    );
                }

                $noteParts = [];
                if ($valid_transition) {
                    $noteParts[] = $allowed_transitions[$new_status];
                }
                if ($mark_paid && (int)$ord['courier_delivery_id'] === $courier_id) {
                    $noteParts[] = 'Pembayaran dikonfirmasi LUNAS oleh kurir.';
                }
                $noteParts[] = '(Oleh: ' . $courier_name . ')';
                $note = implode(' ', $noteParts);

                $log = mysqli_prepare($conn, "INSERT INTO order_status_logs (order_id, status, notes) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($log, "iss", $order_id, $target_status, $note);
                mysqli_stmt_execute($log);
                mysqli_stmt_close($log);

                mysqli_commit($conn);
                $msg = 'Data tugas pesanan ' . htmlspecialchars($ord['order_code']) . ' berhasil diperbarui.';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $err = 'Gagal memperbarui status pesanan.';
            }
        }
    }
}

$pickup_tasks = [];
$qp = mysqli_prepare($conn, "
    SELECT
        o.*,
        u.name AS customer_name,
        u.phone AS customer_phone,
        ca.label_address,
        ca.full_address,
        p.payment_method,
        p.payment_status AS pay_row_status,
        p.payment_proof,
        p.notes AS payment_notes
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id FROM payments p2 WHERE p2.order_id = o.id ORDER BY p2.id DESC LIMIT 1
    )
    WHERE o.courier_pickup_id = ? AND o.status IN ('assigned_pickup', 'picked_up')
    ORDER BY o.pickup_date ASC, o.pickup_time_slot ASC
");
mysqli_stmt_bind_param($qp, "i", $courier_id);
mysqli_stmt_execute($qp);
$rp = mysqli_stmt_get_result($qp);
while ($row = mysqli_fetch_assoc($rp)) {
    $pickup_tasks[] = $row;
}
mysqli_stmt_close($qp);

$delivery_tasks = [];
$qd = mysqli_prepare($conn, "
    SELECT
        o.*,
        u.name AS customer_name,
        u.phone AS customer_phone,
        ca.label_address,
        ca.full_address,
        p.payment_method,
        p.payment_status AS pay_row_status,
        p.payment_proof,
        p.notes AS payment_notes
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id FROM payments p2 WHERE p2.order_id = o.id ORDER BY p2.id DESC LIMIT 1
    )
    WHERE o.courier_delivery_id = ? AND o.status IN ('ready_to_deliver', 'delivering')
    ORDER BY o.pickup_date ASC
");
mysqli_stmt_bind_param($qd, "i", $courier_id);
mysqli_stmt_execute($qd);
$rd = mysqli_stmt_get_result($qd);
while ($row = mysqli_fetch_assoc($rd)) {
    $delivery_tasks[] = $row;
}
mysqli_stmt_close($qd);

$q_done = mysqli_prepare($conn, "
    SELECT COUNT(*) AS total_done
    FROM orders
    WHERE (courier_pickup_id = ? OR courier_delivery_id = ?) AND status = 'completed'
");
mysqli_stmt_bind_param($q_done, "ii", $courier_id, $courier_id);
mysqli_stmt_execute($q_done);
$total_done = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($q_done))['total_done'] ?? 0);
mysqli_stmt_close($q_done);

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
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/dashboard-glass.css')) ?>">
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
<body class="cp-role-page role-courier theme-courier" style="--cp-bg-image: url('<?= htmlspecialchars(base_url('assets/image/gambar1.png')) ?>');">
  <div class="app-layout">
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

      <h2 style="font-size:18px; margin-bottom:12px;">1. Tugas Pickup (Penjemputan)</h2>
      <?php if (empty($pickup_tasks)): ?>
        <div class="card" style="color:var(--text-muted); font-size:14px; margin-bottom:24px;">Tidak ada tugas pickup aktif saat ini.</div>
      <?php else: ?>
        <div class="grid-3" style="margin-bottom:24px;">
          <?php foreach ($pickup_tasks as $task):
              $wa = format_wa_phone($task['customer_phone']);
              $payStatus = (($task['payment_status'] ?? '') === 'paid')
                  ? 'paid'
                  : ($task['pay_row_status'] ?? ($task['payment_status'] ?? 'unpaid'));
          ?>
            <div class="card task-card">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; flex-wrap:wrap;">
                <strong><?= htmlspecialchars($task['order_code']) ?></strong>
                <span class="badge"><?= htmlspecialchars($task['status']) ?></span>
              </div>
              <div style="font-size:13px;">
                <strong>Pelanggan:</strong> <?= htmlspecialchars($task['customer_name']) ?><br>
                <strong>Jadwal:</strong> <?= htmlspecialchars($task['pickup_date']) ?> (<?= htmlspecialchars($task['pickup_time_slot']) ?>)<br>
                <strong>Alamat (<?= htmlspecialchars($task['label_address']) ?>):</strong><br>
                <span><?= htmlspecialchars($task['full_address']) ?></span>
              </div>

              <div class="cp-payment-row" style="padding:6px 0;">
                <span>
                  <small class="muted">Metode: <?= htmlspecialchars(cp_payment_method_label($task['payment_method'] ?? null)) ?></small>
                </span>
                <?= cp_payment_status_badge($payStatus) ?>
              </div>

              <?php if (!empty($task['payment_proof'])): ?>
                <div style="font-size:12px;">
                  <strong>Bukti Bayar:</strong>
                  <a href="<?= htmlspecialchars(base_url('assets/uploads/payments/' . basename($task['payment_proof']))) ?>" target="_blank" rel="noopener">Lihat Bukti</a>
                </div>
              <?php endif; ?>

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

      <h2 style="font-size:18px; margin-bottom:12px;">2. Tugas Delivery (Pengantaran)</h2>
      <?php if (empty($delivery_tasks)): ?>
        <div class="card" style="color:var(--text-muted); font-size:14px;">Tidak ada tugas delivery aktif saat ini.</div>
      <?php else: ?>
        <div class="grid-3">
          <?php foreach ($delivery_tasks as $task):
              $wa = format_wa_phone($task['customer_phone']);
              $payStatus = (($task['payment_status'] ?? '') === 'paid')
                  ? 'paid'
                  : ($task['pay_row_status'] ?? ($task['payment_status'] ?? 'unpaid'));
          ?>
            <div class="card task-card delivery">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; flex-wrap:wrap;">
                <strong><?= htmlspecialchars($task['order_code']) ?></strong>
                <span class="badge" style="background:#dcfce7; color:#15803d;"><?= htmlspecialchars($task['status']) ?></span>
              </div>
              <div style="font-size:13px;">
                <strong>Pelanggan:</strong> <?= htmlspecialchars($task['customer_name']) ?><br>
                <strong>Tagihan:</strong> <?= $task['total_price'] !== null ? 'Rp' . number_format((float)$task['total_price'], 0, ',', '.') : '-' ?>
                (<?= htmlspecialchars(cp_payment_method_label($task['payment_method'] ?? null)) ?>)<br>
                <strong>Alamat (<?= htmlspecialchars($task['label_address']) ?>):</strong><br>
                <span><?= htmlspecialchars($task['full_address']) ?></span>
              </div>

              <div class="cp-payment-row" style="padding:6px 0;">
                <span><strong>Status Bayar:</strong></span>
                <?= cp_payment_status_badge($payStatus) ?>
              </div>

              <?php if (!empty($task['payment_proof'])): ?>
                <div style="font-size:12px;">
                  <strong>Bukti Bayar:</strong>
                  <a href="<?= htmlspecialchars(base_url('assets/uploads/payments/' . basename($task['payment_proof']))) ?>" target="_blank" rel="noopener">Lihat Bukti</a>
                </div>
              <?php endif; ?>

              <form method="POST" style="display:flex; flex-direction:column; gap:8px; margin-top:auto;">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="order_id" value="<?= (int)$task['id'] ?>">

                <?php if ($payStatus !== 'paid'): ?>
                  <label style="display:flex; align-items:center; gap:6px; font-size:12px; cursor:pointer;">
                    <input type="checkbox" name="mark_paid" value="1">
                    <span>Tandai Pembayaran Lunas</span>
                  </label>
                <?php endif; ?>

                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                  <?php if ($wa !== ''): ?>
                    <a class="wa-btn" href="https://wa.me/<?= htmlspecialchars($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
                  <?php endif; ?>

                  <?php if ($task['status'] === 'ready_to_deliver'): ?>
                    <input type="hidden" name="new_status" value="delivering">
                    <button type="submit" class="btn btn-primary" style="margin-left:auto; padding:7px 12px; font-size:12px;">Mulai Antar &rarr;</button>
                  <?php elseif ($task['status'] === 'delivering'): ?>
                    <input type="hidden" name="new_status" value="completed">
                    <button type="submit" class="btn btn-primary" style="margin-left:auto; padding:7px 12px; font-size:12px; background:#16a34a;">Tandai Selesai &check;</button>
                  <?php endif; ?>
                </div>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </main>
  </div>

  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</html>