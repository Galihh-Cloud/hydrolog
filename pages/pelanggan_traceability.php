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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Traceability Produk - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Asal Produk</span>
                <h1>Riwayat Pembelian &amp; Traceability</h1>
                <p>Setiap item pada pesanan Anda terhubung langsung ke hasil panen dan batch budidayanya.</p>
            </div>
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="pelanggan_pesanan.php">Lihat Status Pesanan</a>
            </div>
        </section>

        <section class="customer-section" aria-labelledby="customer-history-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="customer-history-title">Detail Hasil &amp; Batch Panen</h2>
                    <p>Jejak tanggal panen, grade, berat, dan harga per kg untuk setiap transaksi.</p>
                </div>
            </div>
            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum Ada Transaksi</h3>
                    <p>Riwayat pembelian dan informasi traceability akan muncul di sini setelah transaksi tercatat.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h3>Transaksi #<?= (int) $id_penjualan; ?></h3>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <span class="table-status <?= $status_labels[$order['status']] ?? 'is-processing'; ?>">
                                    <?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <div class="dashboard-table-wrap">
                                <table class="dashboard-table customer-table">
                                    <thead>
                                        <tr>
                                            <th>Produk</th>
                                            <th>Batch</th>
                                            <th>Tanggal Panen</th>
                                            <th>Grade</th>
                                            <th>Berat</th>
                                            <th>Harga / kg</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order['items'] as $item): ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($item['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                                <td>#<?= (int) $item['id_batch']; ?></td>
                                                <td><?= date('d/m/Y', strtotime($item['tgl_panen'])); ?></td>
                                                <td><span class="table-status is-complete"><?= htmlspecialchars($item['grade'] ?: 'Standar', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td><?= number_format((float) $item['berat_kg'], 2, ',', '.'); ?> kg</td>
                                                <td>Rp <?= number_format((float) $item['harga_tampil_kg'], 0, ',', '.'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>