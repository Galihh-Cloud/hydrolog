<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;
$status_labels = pelanggan_status_labels();

pelanggan_ensure_csrf();
pelanggan_require_profile($conn, $id_user);

$order_data = pelanggan_fetch_orders($conn, $id_user, $biaya_admin_kg);
$orders = $order_data['orders'];
$item_count = $order_data['item_count'];

$active_order_count = 0;
foreach ($orders as $order) {
    if (in_array($order['status'], ['Diproses', 'Dikemas', 'Dikirim'], true)) {
        $active_order_count++;
    }
}

$recent_orders = array_slice($orders, 0, 5, true);

$notifications = $orders;
uasort($notifications, function ($first, $second) {
    return strcmp($second['diperbarui_pada'], $first['diperbarui_pada']);
});
$notifications = array_slice($notifications, 0, 3, true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Pelanggan - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro" style="align-items: flex-end;">
            <div>
                <span class="eyebrow">Portal Pelanggan</span>
                <h1>Selamat Datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Pesan hasil panen segar langsung dari kebun mitra, lacak pengiriman, dan pantau asal batch produk Anda.</p>
            </div>
            <img class="dashboard-intro-mascot" style="margin-bottom: -28px;" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="pelanggan_katalog.php">Pesan Hasil Panen</a>
            </div>
        </section>

        <section class="dashboard-stats customer-stats" aria-label="Ringkasan pembelian">
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Total Transaksi</span>
                <strong><?= number_format(count($orders)); ?></strong>
                <span class="dashboard-stat-note">Transaksi yang tercatat untuk akun Anda</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Pesanan Aktif</span>
                <strong><?= number_format($active_order_count); ?></strong>
                <span class="dashboard-stat-note">Sedang diproses, dikemas, atau dikirim</span>
            </article>
            <article class="dashboard-stat">
                <span class="dashboard-stat-label">Batch Produk Terlacak</span>
                <strong><?= number_format($item_count); ?></strong>
                <span class="dashboard-stat-note">Detail hasil panen pada transaksi Anda</span>
            </article>
        </section>

        <section class="dashboard-overview" aria-label="Ringkasan aktivitas pelanggan">
            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Pesanan Terbaru</h2>
                        <p>Status transaksi terakhir Anda.</p>
                    </div>
                    <a href="pelanggan_pesanan.php">Semua Pesanan <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-table-wrap">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>Pesanan</th>
                                <th>Berat</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$recent_orders): ?>
                                <tr><td class="dashboard-empty" colspan="4">Belum ada pesanan tercatat.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_orders as $id_penjualan => $order): ?>
                                    <?php
                                    $status_class = $status_labels[$order['status']] ?? 'is-processing';
                                    $label_kebun = !empty($order['kebun_list']) ? implode(', ', $order['kebun_list']) : 'Kebun';
                                    ?>
                                    <tr>
                                        <td>
                                            <strong>Pesanan #<?= (int) $id_penjualan; ?></strong>
                                            <span><?= htmlspecialchars($label_kebun, ENT_QUOTES, 'UTF-8'); ?> · <?= date('d/m/Y', strtotime($order['tanggal'])); ?></span>
                                        </td>
                                        <td><?= number_format($order['berat'], 2, ',', '.'); ?> kg</td>
                                        <td><strong>Rp <?= number_format($order['total'], 0, ',', '.'); ?></strong></td>
                                        <td><span class="table-status <?= $status_class; ?>"><?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Status Pesanan Terbaru</h2>
                        <p>Pembaruan status pengiriman terakhir.</p>
                    </div>
                    <a href="pelanggan_notifikasi.php">Semua Status <span aria-hidden="true">→</span></a>
                </div>
                <?php if (!$notifications): ?>
                    <p class="dashboard-empty">Belum ada pembaruan status pesanan.</p>
                <?php else: ?>
                    <div class="customer-notification-list">
                        <?php foreach ($notifications as $id_penjualan => $notification): ?>
                            <article class="dashboard-panel customer-notification">
                                <span class="customer-notification-mark" aria-hidden="true">✓</span>
                                <div>
                                    <strong>Pesanan #<?= (int) $id_penjualan; ?>: <?= htmlspecialchars($notification['status'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <p><?= $notification['resi'] ? 'Resi ' . htmlspecialchars($notification['resi'], ENT_QUOTES, 'UTF-8') . ' · ' : ''; ?>Diperbarui <?= date('d/m/Y H:i', strtotime($notification['diperbarui_pada'])); ?></p>
                                </div>
                                <a href="pelanggan_pesanan.php">Lihat</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </article>
        </section>
    </main>
</body>
</html>