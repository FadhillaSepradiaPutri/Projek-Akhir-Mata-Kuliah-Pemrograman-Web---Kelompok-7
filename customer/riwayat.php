<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/payment_helper.php';
require_role(['customer']);

$customer_id = (int) $_SESSION['user_id'];
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'review') {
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
            mysqli_stmt_close($ins);
        }
    }

    if ($action === 'pay') {
        $order_id       = (int) ($_POST['order_id'] ?? 0);
        $method         = $_POST['payment_method'] ?? 'transfer';
        $notes          = trim($_POST['payment_notes'] ?? '');
        $notesVal       = ($notes !== '') ? $notes : null;
        $allowedMethods = ['cod', 'transfer', 'ewallet'];

        if (!in_array($method, $allowedMethods, true)) {
            $err = 'Metode pembayaran tidak valid.';
        } else {
            $cekOrd = mysqli_prepare($conn, "
                SELECT id, total_price, payment_status
                FROM orders
                WHERE id = ? AND customer_id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param($cekOrd, "ii", $order_id, $customer_id);
            mysqli_stmt_execute($cekOrd);
            $ordData = mysqli_fetch_assoc(mysqli_stmt_get_result($cekOrd));
            mysqli_stmt_close($cekOrd);

            if (!$ordData) {
                $err = 'Pesanan tidak ditemukan.';
            } elseif (($ordData['payment_status'] ?? '') === 'paid') {
                $err = 'Pembayaran pesanan ini sudah berstatus Lunas.';
            } elseif ($ordData['total_price'] === null || (float) $ordData['total_price'] <= 0) {
                $err = 'Total tagihan belum tersedia (menunggu proses penimbangan).';
            } else {
                $amount        = (float) $ordData['total_price'];
                $existingPay   = cp_get_payment_by_order($conn, $order_id);
                $proofFilename = $existingPay['payment_proof'] ?? null;

                if ($method === 'cod') {
                    if (cp_upsert_payment($conn, $order_id, $customer_id, 'cod', $amount, 'unpaid', $proofFilename, $notesVal)) {
                        $updOrd = mysqli_prepare($conn, "
                            UPDATE orders
                            SET payment_status = 'unpaid'
                            WHERE id = ? AND customer_id = ? AND payment_status != 'paid'
                        ");
                        if ($updOrd) {
                            mysqli_stmt_bind_param($updOrd, "ii", $order_id, $customer_id);
                            mysqli_stmt_execute($updOrd);
                            mysqli_stmt_close($updOrd);
                        }
                        $msg = 'Metode pembayaran Tunai / COD berhasil disimpan.';
                    } else {
                        $err = 'Gagal menyimpan metode pembayaran.';
                    }
                } else {
                    $hasNewFile = !empty($_FILES['payment_proof']['name'] ?? '');
                    if ($hasNewFile) {
                        $up = cp_upload_payment_proof($_FILES['payment_proof'], $order_id);
                        if (!$up['ok']) {
                            $err = $up['error'];
                        } else {
                            $proofFilename = $up['filename'];
                        }
                    } elseif (empty($proofFilename)) {
                        $err = 'Silakan unggah bukti pembayaran terlebih dahulu.';
                    }

                    if ($err === '') {
                        if (cp_upsert_payment($conn, $order_id, $customer_id, $method, $amount, 'pending', $proofFilename, $notesVal)) {
                            $updOrd = mysqli_prepare($conn, "
                                UPDATE orders
                                SET payment_status = 'pending'
                                WHERE id = ? AND customer_id = ? AND payment_status != 'paid'
                            ");
                            if ($updOrd) {
                                mysqli_stmt_bind_param($updOrd, "ii", $order_id, $customer_id);
                                mysqli_stmt_execute($updOrd);
                                mysqli_stmt_close($updOrd);
                            }
                            $msg = 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi admin.';
                        } else {
                            $err = 'Gagal menyimpan data pembayaran.';
                        }
                    }
                }
            }
        }
    }
}

$orders = [];
$q = mysqli_prepare($conn, "
    SELECT
        o.*,
        ca.label_address,
        r.id AS review_id,
        r.laundry_rating,
        r.courier_rating,
        r.review_comment,
        p.payment_method,
        p.payment_status AS pay_row_status,
        p.payment_proof,
        p.notes AS payment_notes,
        p.paid_at
    FROM orders o
    JOIN customer_addresses ca ON o.address_id = ca.id
    LEFT JOIN reviews r ON r.order_id = o.id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id FROM payments p2 WHERE p2.order_id = o.id ORDER BY p2.id DESC LIMIT 1
    )
    WHERE o.customer_id = ?
    ORDER BY o.created_at DESC
");
mysqli_stmt_bind_param($q, "i", $customer_id);
mysqli_stmt_execute($q);
$res = mysqli_stmt_get_result($q);
while ($row = mysqli_fetch_assoc($res)) {
    $orders[] = $row;
}
mysqli_stmt_close($q);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Riwayat &amp; Ulasan - CleanPick</title>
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
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>">
        <span class="nav-icon">&#43;</span>
        <span class="nav-text">Buat Pesanan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('customer/alamat.php')) ?>">
        <span class="nav-icon">&#9906;</span>
        <span class="nav-text">Alamat Saya</span>
      </a>
      <a class="nav-link active" href="<?= htmlspecialchars(base_url('customer/riwayat.php')) ?>">
        <span class="nav-icon">&#9776;</span>
        <span class="nav-text">Riwayat &amp; Ulasan</span>
      </a>
      <a class="nav-link" href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" style="color:#dc2626; margin-top:auto;">
        <span class="nav-icon">&#10162;</span>
        <span class="nav-text">Logout</span>
      </a>
    </aside>

    <main class="main-content">
      <h1 style="font-size:24px; margin-bottom:4px;">Riwayat Pesanan &amp; Ulasan</h1>
      <p style="color:var(--text-muted); font-size:14px; margin-bottom:20px;">Lihat detail transaksi, kelola pembayaran, dan berikan penilaian untuk layanan serta kurir.</p>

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
          <?php foreach ($orders as $ord):
              $payStatus = (($ord['payment_status'] ?? '') === 'paid')
                  ? 'paid'
                  : ($ord['pay_row_status'] ?? ($ord['payment_status'] ?? 'unpaid'));
              $payMethod = $ord['payment_method'] ?? null;
              $hasBill   = ($ord['total_price'] !== null && (float) $ord['total_price'] > 0);
          ?>
            <div class="card">
              <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                <div>
                  <strong><?= htmlspecialchars($ord['order_code']) ?></strong>
                  <span style="color:var(--text-muted); font-size:13px;">&bull; <?= htmlspecialchars($ord['label_address']) ?></span>
                </div>
                <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                  <span class="badge"><?= htmlspecialchars($ord['status']) ?></span>
                  <?= cp_payment_status_badge($payStatus) ?>
                </div>
              </div>

              <div style="font-size:13px; margin-bottom:10px;">
                Pickup: <?= htmlspecialchars($ord['pickup_date']) ?> (<?= htmlspecialchars($ord['pickup_time_slot']) ?>) |
                Berat: <?= $ord['total_weight'] !== null ? number_format((float)$ord['total_weight'], 2) . ' kg' : '-' ?> |
                Total: <?= $ord['total_price'] !== null ? 'Rp' . number_format((float)$ord['total_price'], 0, ',', '.') : 'Menunggu timbangan' ?>
              </div>

              <div class="cp-payment-box">
                <div class="cp-payment-row">
                  <span><strong>Status Pembayaran</strong></span>
                  <?= cp_payment_status_badge($payStatus) ?>
                </div>
                <div class="cp-payment-row">
                  <span class="muted">Metode Pembayaran</span>
                  <span><?= htmlspecialchars(cp_payment_method_label($payMethod)) ?></span>
                </div>
                <div class="cp-payment-row cp-payment-total">
                  <span>Total Tagihan</span>
                  <span><?= $hasBill ? 'Rp' . number_format((float) $ord['total_price'], 0, ',', '.') : 'Menunggu timbangan' ?></span>
                </div>

                <?php if (!empty($ord['payment_proof'])): ?>
                  <div class="cp-payment-row">
                    <span class="muted">Bukti Pembayaran</span>
                    <a href="<?= htmlspecialchars(base_url('assets/uploads/payments/' . basename($ord['payment_proof']))) ?>" target="_blank" rel="noopener">Lihat Bukti</a>
                  </div>
                <?php endif; ?>

                <?php if (!empty($ord['payment_notes'])): ?>
                  <div class="cp-payment-row">
                    <span class="muted">Catatan</span>
                    <span><?= htmlspecialchars($ord['payment_notes']) ?></span>
                  </div>
                <?php endif; ?>

                <?php if ($hasBill && $payStatus !== 'paid'): ?>
                  <form method="POST" enctype="multipart/form-data" style="margin-top:10px;">
                    <input type="hidden" name="action" value="pay">
                    <input type="hidden" name="order_id" value="<?= (int) $ord['id'] ?>">

                    <div class="cp-method-grid">
                      <label class="cp-method-option">
                        <input type="radio" name="payment_method" value="transfer" <?= ($payMethod === null || $payMethod === 'transfer') ? 'checked' : '' ?>>
                        <span>Transfer Bank</span>
                      </label>
                      <label class="cp-method-option">
                        <input type="radio" name="payment_method" value="ewallet" <?= $payMethod === 'ewallet' ? 'checked' : '' ?>>
                        <span>E-Wallet / QRIS</span>
                      </label>
                      <label class="cp-method-option">
                        <input type="radio" name="payment_method" value="cod" <?= $payMethod === 'cod' ? 'checked' : '' ?>>
                        <span>Tunai / COD</span>
                      </label>
                    </div>

                    <div class="form-group" style="margin-bottom:10px;">
                      <label class="form-label">Unggah Bukti Bayar (wajib untuk Transfer / E-Wallet, maks 2 MB)</label>
                      <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp" class="form-control">
                    </div>

                    <div class="form-group" style="margin-bottom:10px;">
                      <input type="text" name="payment_notes" class="form-control" value="<?= htmlspecialchars($ord['payment_notes'] ?? '') ?>" placeholder="Catatan pembayaran / nama pengirim (opsional)...">
                    </div>

                    <button type="submit" class="btn btn-primary">Simpan Pembayaran</button>
                  </form>
                <?php endif; ?>
              </div>

              <?php if ($ord['review_id']): ?>
                <div class="cp-review-box">
                  <div class="cp-review-header">
                    <strong>Ulasan Anda:</strong> Laundry <?= (int)$ord['laundry_rating'] ?>/5 &bull; Kurir <?= (int)$ord['courier_rating'] ?>/5
                  </div>
                  <?php if ($ord['review_comment']): ?>
                    <div class="cp-review-comment">"<?= htmlspecialchars($ord['review_comment']) ?>"</div>
                  <?php endif; ?>
                </div>
              <?php elseif ($ord['status'] === 'completed'): ?>
                <form method="POST" style="border-top:1px solid rgba(255,255,255,0.14); padding-top:12px; margin-top:10px;">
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

  <script src="<?= htmlspecialchars(base_url('assets/js/sidebar.js')) ?>"></script>
</body>
</html>