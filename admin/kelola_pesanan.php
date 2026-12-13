<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/payment_helper.php';
require_role(['admin']);

$admin_id = (int) ($_SESSION['user_id'] ?? 0);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_order') {
    $order_id            = (int) ($_POST['order_id'] ?? 0);
    $courier_pickup_id   = ($_POST['courier_pickup_id'] ?? '') !== '' ? (int) $_POST['courier_pickup_id'] : null;
    $courier_delivery_id = ($_POST['courier_delivery_id'] ?? '') !== '' ? (int) $_POST['courier_delivery_id'] : null;
    $weight_input        = trim($_POST['total_weight'] ?? '');
    $status              = $_POST['status'] ?? 'pending';
    $payment_status      = $_POST['payment_status'] ?? 'unpaid';

    $allowed_payment_statuses = ['unpaid', 'pending', 'paid', 'rejected'];
    if (!in_array($payment_status, $allowed_payment_statuses, true)) {
        $payment_status = 'unpaid';
    }

    mysqli_begin_transaction($conn);
    try {
        $q_item = mysqli_prepare($conn, "
            SELECT oi.id AS item_id, s.price_per_unit
            FROM order_items oi
            JOIN services s ON oi.service_id = s.id
            WHERE oi.order_id = ?
            ORDER BY oi.id ASC
            LIMIT 1
        ");
        mysqli_stmt_bind_param($q_item, "i", $order_id);
        mysqli_stmt_execute($q_item);
        $item_row = mysqli_fetch_assoc(mysqli_stmt_get_result($q_item));
        mysqli_stmt_close($q_item);

        $total_weight = null;
        $total_price  = null;

        if ($weight_input !== '' && (float)$weight_input > 0) {
            $total_weight = (float) $weight_input;
            $unit_price   = $item_row ? (float) $item_row['price_per_unit'] : 0.0;
            $total_price  = $total_weight * $unit_price;

            if ($item_row) {
                $iid = (int) $item_row['item_id'];
                $upd_item = mysqli_prepare($conn, "UPDATE order_items SET quantity = ?, subtotal_price = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd_item, "ddi", $total_weight, $total_price, $iid);
                mysqli_stmt_execute($upd_item);
                mysqli_stmt_close($upd_item);
            }
        }

        if ($status === 'pending' && $courier_pickup_id !== null) {
            $status = 'assigned_pickup';
        }

        $upd_ord = mysqli_prepare($conn, "
            UPDATE orders
            SET courier_pickup_id = ?,
                courier_delivery_id = ?,
                total_weight = COALESCE(?, total_weight),
                total_price = COALESCE(?, total_price),
                status = ?,
                payment_status = ?
            WHERE id = ?
        ");
        mysqli_stmt_bind_param(
            $upd_ord,
            "iiddssi",
            $courier_pickup_id,
            $courier_delivery_id,
            $total_weight,
            $total_price,
            $status,
            $payment_status,
            $order_id
        );
        mysqli_stmt_execute($upd_ord);
        mysqli_stmt_close($upd_ord);

        // Sinkronkan status ke tabel payments bila sudah ada record pembayaran untuk pesanan ini
        $existingPay = cp_get_payment_by_order($conn, $order_id);
        if ($existingPay) {
            $payId = (int) $existingPay['id'];
            $verifiedVal = ($admin_id > 0) ? $admin_id : null;

            if ($payment_status === 'paid') {
                $updPay = mysqli_prepare($conn, "
                    UPDATE payments
                    SET payment_status = 'paid',
                        verified_by = COALESCE(?, verified_by),
                        paid_at = COALESCE(paid_at, NOW())
                    WHERE id = ?
                ");
                mysqli_stmt_bind_param($updPay, "ii", $verifiedVal, $payId);
                mysqli_stmt_execute($updPay);
                mysqli_stmt_close($updPay);
            } else {
                $updPay = mysqli_prepare($conn, "
                    UPDATE payments
                    SET payment_status = ?,
                        verified_by = ?,
                        paid_at = NULL
                    WHERE id = ?
                ");
                mysqli_stmt_bind_param($updPay, "sii", $payment_status, $verifiedVal, $payId);
                mysqli_stmt_execute($updPay);
                mysqli_stmt_close($updPay);
            }
        }

        $note = 'Diperbarui oleh Admin (Status: ' . $status . ', Pembayaran: ' . $payment_status . ')';
        if ($total_weight !== null && $total_price !== null) {
            $note .= ' | Berat: ' . number_format($total_weight, 2) . ' kg, Total: Rp' . number_format($total_price, 0, ',', '.');
        }
        $log = mysqli_prepare($conn, "INSERT INTO order_status_logs (order_id, status, notes) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($log, "iss", $order_id, $status, $note);
        mysqli_stmt_execute($log);
        mysqli_stmt_close($log);

        mysqli_commit($conn);
        $msg = 'Data pesanan #' . $order_id . ' berhasil diperbarui.';
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $err = 'Gagal memperbarui pesanan.';
    }
}

$couriers = [];
$qc = mysqli_query($conn, "SELECT id, name FROM users WHERE role = 'courier' ORDER BY name ASC");
while ($c = mysqli_fetch_assoc($qc)) {
    $couriers[] = $c;
}
if ($qc) {
    mysqli_free_result($qc);
}

$orders = [];
$qo = mysqli_query($conn, "
    SELECT
        o.*,
        u.name AS customer_name,
        ca.label_address,
        ca.full_address,
        s.name AS service_name,
        p.payment_method,
        p.payment_proof,
        p.notes AS payment_notes,
        p.payment_status AS pay_row_status
    FROM orders o
    JOIN users u ON o.customer_id = u.id
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN order_items oi_first ON oi_first.id = (
        SELECT oi2.id FROM order_items oi2 WHERE oi2.order_id = o.id ORDER BY oi2.id ASC LIMIT 1
    )
    LEFT JOIN services s ON oi_first.service_id = s.id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id FROM payments p2 WHERE p2.order_id = o.id ORDER BY p2.id DESC LIMIT 1
    )
    ORDER BY o.created_at DESC
");
while ($r = mysqli_fetch_assoc($qo)) {
    $orders[] = $r;
}
if ($qo) {
    mysqli_free_result($qo);
}

$all_statuses = [
    'pending',
    'assigned_pickup',
    'picked_up',
    'processing',
    'ready_to_deliver',
    'delivering',
    'completed',
    'cancelled'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kelola Pesanan - CleanPick Admin</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/dashboard-glass.css')) ?>">
</head>
<body class="cp-role-page role-admin theme-admin" style="--cp-bg-image: url('<?= htmlspecialchars(base_url('assets/image/gambar1.png')) ?>');">
  <div class="app-layout">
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

      <a class="nav-link" href="<?= htmlspecialchars(base_url('admin/dashboard.php')) ?>">
        <span class="nav-icon">&#8962;</span>
        <span class="nav-text">Dashboard</span>
      </a>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('admin/kelola_pesanan.php')) ?>">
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

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Kelola Pesanan, Kurir &amp; Penimbangan</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Tugaskan kurir pickup/delivery, input berat final untuk hitung tagihan otomatis, dan perbarui status.</p>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      <?php if ($err): ?>
        <div class="alert alert-error"><?= htmlspecialchars($err) ?></div>
      <?php endif; ?>

      <div style="display:flex; flex-direction:column; gap:14px;">
        <?php if (empty($orders)): ?>
          <div class="card" style="color:var(--text-muted);">Belum ada pesanan masuk.</div>
        <?php else: ?>
          <?php foreach ($orders as $ord):
              $effectivePayStatus = (($ord['payment_status'] ?? '') === 'paid')
                  ? 'paid'
                  : ($ord['pay_row_status'] ?? ($ord['payment_status'] ?? 'unpaid'));
          ?>
            <div class="card">
              <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                <div>
                  <strong><?= htmlspecialchars($ord['order_code']) ?></strong>
                  <span style="color:var(--text-muted); font-size:13px;">&bull; <?= htmlspecialchars($ord['customer_name']) ?> (<?= htmlspecialchars($ord['service_name'] ?? 'Layanan') ?>)</span>
                  <div style="font-size:12.5px; color:var(--text-muted);">
                    Alamat (<?= htmlspecialchars($ord['label_address']) ?>): <?= htmlspecialchars($ord['full_address']) ?> | Pickup: <?= htmlspecialchars($ord['pickup_date']) ?> (<?= htmlspecialchars($ord['pickup_time_slot']) ?>)
                  </div>
                </div>
                <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                  <span class="badge"><?= htmlspecialchars($ord['status']) ?></span>
                  <?= cp_payment_status_badge($effectivePayStatus) ?>
                </div>
              </div>

              <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; align-items:end; border-top:1px solid var(--border-color); padding-top:12px;">
                <input type="hidden" name="action" value="update_order">
                <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">

                <div>
                  <label class="form-label">Kurir Pickup</label>
                  <select class="form-control" name="courier_pickup_id">
                    <option value="">-- Pilih Kurir --</option>
                    <?php foreach ($couriers as $c): ?>
                      <option value="<?= (int)$c['id'] ?>" <?= ((int)$ord['courier_pickup_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div>
                  <label class="form-label">Kurir Delivery</label>
                  <select class="form-control" name="courier_delivery_id">
                    <option value="">-- Pilih Kurir --</option>
                    <?php foreach ($couriers as $c): ?>
                      <option value="<?= (int)$c['id'] ?>" <?= ((int)$ord['courier_delivery_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div>
                  <label class="form-label">Berat / Qty Final</label>
                  <input class="form-control" type="number" step="0.1" min="0" name="total_weight" value="<?= htmlspecialchars((string)($ord['total_weight'] ?? '')) ?>" placeholder="Contoh: 3.5">
                </div>

                <div>
                  <label class="form-label">Status Pesanan</label>
                  <select class="form-control" name="status">
                    <?php foreach ($all_statuses as $st): ?>
                      <option value="<?= htmlspecialchars($st) ?>" <?= ($ord['status'] === $st) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($st) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div>
                  <label class="form-label">Pembayaran</label>
                  <select class="form-control" name="payment_status">
                    <option value="unpaid" <?= ($effectivePayStatus === 'unpaid') ? 'selected' : '' ?>>Belum Bayar</option>
                    <option value="pending" <?= ($effectivePayStatus === 'pending') ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                    <option value="rejected" <?= ($effectivePayStatus === 'rejected') ? 'selected' : '' ?>>Ditolak</option>
                    <option value="paid" <?= ($effectivePayStatus === 'paid') ? 'selected' : '' ?>>Lunas</option>
                  </select>
                </div>

                <div>
                  <button type="submit" class="btn btn-primary" style="width:100%;">Simpan Perubahan</button>
                </div>
              </form>

              <div style="margin-top:10px; font-size:12.5px; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
                <span>
                  <strong>Berat Tercatat:</strong> <?= $ord['total_weight'] !== null ? number_format((float)$ord['total_weight'], 2) . ' kg' : 'Belum ditimbang' ?> &bull;
                  <strong>Total Tagihan:</strong> <?= $ord['total_price'] !== null ? 'Rp' . number_format((float)$ord['total_price'], 0, ',', '.') : 'Belum dihitung' ?> &bull;
                  <strong>Metode:</strong> <?= htmlspecialchars(cp_payment_method_label($ord['payment_method'] ?? null)) ?>
                  <?php if (!empty($ord['payment_notes'])): ?>
                    &bull; <strong>Catatan:</strong> <?= htmlspecialchars($ord['payment_notes']) ?>
                  <?php endif; ?>
                </span>
                <?php if (!empty($ord['payment_proof'])): ?>
                  <a href="<?= htmlspecialchars(base_url('assets/uploads/payments/' . basename($ord['payment_proof']))) ?>" target="_blank" rel="noopener">Lihat Bukti Bayar</a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </main>
  </div>

  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</html>