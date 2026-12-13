<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;

pelanggan_ensure_csrf();
pelanggan_require_profile($conn, $id_user);

$order_data = pelanggan_fetch_orders($conn, $id_user, $biaya_admin_kg);
$notifications = $order_data['orders'];
uasort($notifications, function ($first, $second) {
    return strcmp($second['diperbarui_pada'], $first['diperbarui_pada']);
});
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Pembaruan Status</span>
                <h1>Notifikasi Terbaru</h1>
                <p>Pembaruan status pemrosesan dan pengiriman pesanan Anda secara berurutan.</p>
            </div>
            <a class="dashboard-primary-action" href="pelanggan_pesanan.php">Kelola Pesanan</a>
        </section>

        <section class="customer-section" aria-labelledby="notifications-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="notifications-title">Riwayat Pembaruan Pesanan</h2>
                    <p>Diurutkan berdasarkan waktu pembaruan terakhir dari kebun.</p>
                </div>
            </div>
            <?php if (!$notifications): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada notifikasi</h3>
                    <p>Informasi status pesanan akan tampil di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-notification-list">
                    <?php foreach ($notifications as $id_penjualan => $notification): ?>
                        <article class="dashboard-panel customer-notification">
                            <span class="customer-notification-mark" aria-hidden="true">✓</span>
                            <div>
                                <strong>Pesanan #<?= (int) $id_penjualan; ?>: <?= htmlspecialchars($notification['status'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <p><?= $notification['resi'] ? 'Resi ' . htmlspecialchars($notification['resi'], ENT_QUOTES, 'UTF-8') . ' · ' : ''; ?>Diperbarui <?= date('d/m/Y H:i', strtotime($notification['diperbarui_pada'])); ?></p>
                            </div>
                            <a href="pelanggan_pesanan.php">Lihat pesanan</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
