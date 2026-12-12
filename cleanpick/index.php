<?php
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/koneksi.php';

$services = [];
$res = mysqli_query($conn, "SELECT * FROM services ORDER BY id ASC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $services[] =$row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CleanPick — Layanan Antar Jemput Laundry Modern</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css')) ?>">
  <style>
    .landing-wrap {
      max-width: 1120px;
      margin: 0 auto;
      padding: 24px 20px 60px;
    }
    .navbar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(10px);
      border: 1px solid var(--border-color);
      border-radius: var(--radius-lg);
      padding: 14px 22px;
      box-shadow: var(--shadow-card);
      margin-bottom: 34px;
    }
    .hero {
      display: grid;
      grid-template-columns: 1.25fr 0.9fr;
      gap: 28px;
      align-items: center;
      margin-bottom: 42px;
    }
    .hero-card {
      background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 55%, var(--accent) 100%);
      color: #ffffff;
      border-radius: 24px;
      padding: 36px 32px;
      box-shadow: 0 20px 40px -12px rgba(29, 78, 216, 0.35);
    }
    .hero-pill {
      display: inline-block;
      background: rgba(255, 255, 255, 0.18);
      padding: 5px 12px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 600;
      margin-bottom: 14px;
    }
    .hero h1 {
      font-size: 34px;
      line-height: 1.2;
      margin-bottom: 14px;
      font-weight: 800;
    }
    .hero p {
      color: #e0f2fe;
      font-size: 15px;
      margin-bottom: 24px;
    }
    .btn-light {
      background: #ffffff;
      color: var(--primary-dark);
    }
    .btn-light:hover {
      background: var(--primary-light);
    }
    .btn-ghost-white {
      background: rgba(255, 255, 255, 0.14);
      color: #ffffff;
      border: 1px solid rgba(255, 255, 255, 0.35);
    }
    @media (max-width: 820px) {
      .hero { grid-template-columns: 1fr; }
      .hero h1 { font-size: 27px; }
    }
  </style>
</head>
<body>
  <div class="landing-wrap">
    <header class="navbar">
      <div class="brand-box" style="padding:0;margin:0;border:none;">
        <div class="brand-mark">C</div>
        <div>
          <span class="brand-title">CleanPick</span>
          <span class="brand-sub">Pickup &amp; Delivery Laundry</span>
        </div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <?php if (!empty($_SESSION['user_id'])): ?>
          <?php
            $dash = 'customer/dashboard.php';
            if ($_SESSION['role'] === 'admin')$dash = 'admin/dashboard.php';
            elseif ($_SESSION['role'] === 'courier')$dash = 'courier/dashboard.php';
          ?>
          <a href="<?= htmlspecialchars(base_url($dash)) ?>" class="btn btn-primary">Buka Dashboard</a>
          <a href="<?= htmlspecialchars(base_url('auth/logout.php')) ?>" class="btn btn-outline">Logout</a>
        <?php else: ?>
          <a href="<?= htmlspecialchars(base_url('auth/login.php')) ?>" class="btn btn-outline">Masuk</a>
          <a href="<?= htmlspecialchars(base_url('auth/register.php')) ?>" class="btn btn-primary">Daftar Gratis</a>
        <?php endif; ?>
      </div>
    </header>

    <section class="hero">
      <div class="hero-card">
        <span class="hero-pill">Cepat • Terjadwal • Transparan</span>
        <h1>Cucian Menumpuk? Kurir CleanPick Jemput &amp; Antar ke Rumahmu.</h1>
        <p>Atur jadwal penjemputan, pantau status cucian secara real-time, dan nikmati layanan cuci bersih, rapi, serta tepat waktu.</p>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
          <a href="<?= htmlspecialchars(base_url('customer/buat_pesanan.php')) ?>" class="btn btn-light">Pesan Penjemputan</a>
          <a href="#layanan" class="btn btn-ghost-white">Lihat Layanan</a>
        </div>
      </div>

      <div class="card">
        <h3 style="font-size:17px;margin-bottom:14px;">Alur Layanan Praktis</h3>
        <div style="display:flex;flex-direction:column;gap:12px;font-size:13.5px;">
          <div style="background:var(--primary-light);padding:12px;border-radius:12px;border:1px solid var(--border-color);">
            <strong>1. Jadwalkan Pickup</strong><br>
            <span style="color:var(--text-muted);">Pilih alamat, layanan, tanggal, dan slot waktu.</span>
          </div>
          <div style="background:var(--primary-light);padding:12px;border-radius:12px;border:1px solid var(--border-color);">
            <strong>2. Penimbangan &amp; Pencucian</strong><br>
            <span style="color:var(--text-muted);">Kurir menjemput dan tim laundry memproses sesuai standar.</span>
          </div>
          <div style="background:var(--primary-light);padding:12px;border-radius:12px;border:1px solid var(--border-color);">
            <strong>3. Diantar Kembali</strong><br>
            <span style="color:var(--text-muted);">Cucian bersih diantar ke alamatmu dan siap diberi ulasan.</span>
          </div>
        </div>
      </div>
    </section>

    <section id="layanan">
      <div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:16px;flex-wrap:wrap;gap:8px;">
        <div>
          <h2 style="font-size:22px;">Daftar Layanan Tersedia</h2>
          <p style="color:var(--text-muted);font-size:14px;">Harga jelas per satuan/kilogram sesuai jenis perawatan pakaian.</p>
        </div>
      </div>

      <div class="grid-3">
        <?php if (empty($services)): ?>
          <div class="card"><p style="color:var(--text-muted);">Belum ada data layanan di database.</p></div>
        <?php else: ?>
          <?php foreach ($services as$srv): ?>
            <div class="card">
              <span class="badge" style="margin-bottom:10px;"><?= htmlspecialchars($srv['unit'] ?? ($srv['category'] ?? 'kg')) ?></span>
              <h3 style="font-size:17px;margin-bottom:6px;"><?= htmlspecialchars($srv['name']) ?></h3>
              <p style="color:var(--text-muted);font-size:13.5px;margin-bottom:14px;">
                <?= htmlspecialchars($srv['description'] ?? 'Perawatan profesional dengan deterjen & pewangi pilihan.') ?>
              </p>
              <?php $price_val = (float)($srv['price'] ?? ($srv['price_per_unit'] ?? 0)); ?>
              <div style="font-size:18px;font-weight:800;color:var(--primary);">
                Rp <?= number_format($price_val, 0, ',', '.') ?>
                <span style="font-size:12px;font-weight:500;color:var(--text-muted);">/ <?= htmlspecialchars($srv['unit'] ?? ($srv['category'] ?? 'kg')) ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>
</body>
</html>