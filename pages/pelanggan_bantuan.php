<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];

pelanggan_ensure_csrf();
pelanggan_require_profile($conn, $id_user);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bantuan Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Pusat Informasi</span>
                <h1>Bantuan Pelanggan</h1>
                <p>Panduan singkat penggunaan portal pelanggan Hydrolog mulai dari pemesanan hingga komplain.</p>
            </div>
            <a class="dashboard-primary-action" href="pelanggan_katalog.php">Buka Katalog</a>
        </section>

        <section class="customer-section" aria-labelledby="help-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="help-title">Pertanyaan yang Sering Diajukan</h2>
                    <p>Klik menu terkait di navigasi untuk langsung mengakses fitur yang dimaksud.</p>
                </div>
            </div>
            <div class="customer-help-grid">
                <article class="dashboard-panel customer-help-card">
                    <h3>Bagaimana cara memesan?</h3>
                    <p>Buka halaman <a href="pelanggan_katalog.php">Katalog</a>, pilih produk yang bertanda Tersedia, masukkan jumlah berat (kg), lalu klik Pesan Sekarang.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Bagaimana jika produk bermasalah?</h3>
                    <p>Pada halaman <a href="pelanggan_pesanan.php">Pesanan &amp; Komplain</a>, klik <strong>Pesanan Diterima</strong> saat barang tiba. Setelah berstatus <strong>Diterima</strong>, klik Ajukan Komplain agar kebun penjual menindaklanjuti.</p>
                </article>
                <article class="dashboard-panel customer-help-card">
                    <h3>Perlu memperbarui alamat?</h3>
                    <p>Pastikan nomor kontak dan alamat pengiriman pada halaman <a href="pelanggan_profil.php">Profil</a> selalu terisi dengan benar sebelum memesan.</p>
                </article>
            </div>
        </section>
    </main>
</body>
</html>
