<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

$is_admin = $_SESSION['role'] === 'admin';
$id_user_login = (int) $_SESSION['id_user'];

$batas_peringatan_jumlah = 2;
$batas_peringatan_hari   = 2;
$batas_beku_jumlah       = 3;
$batas_beku_hari         = 3;

$status_mitra = 'mitra_aktif';
$paket_kebun  = 'gratis';
$pro_berlaku_hingga = null;

if (!$is_admin) {
    $q_st = mysqli_query($conn, "SELECT status_akun, paket_langganan, pro_berlaku_hingga FROM users WHERE id_user = $id_user_login");
    $r_st = mysqli_fetch_assoc($q_st);
    $status_mitra = $r_st['status_akun'] ?? 'pending_mitra';
    $pro_berlaku_hingga = $r_st['pro_berlaku_hingga'] ?? null;
    if (($r_st['paket_langganan'] ?? 'gratis') === 'pro' && !empty($pro_berlaku_hingga) && strtotime($pro_berlaku_hingga) >= time()) {
        $paket_kebun = 'pro';
    }
}

if ($is_admin) {
    $active_batches = mysqli_query($conn, "SELECT COUNT(*) AS total FROM batch_tanam WHERE status IN ('Semai', 'Tumbuh')");
} else {
    $active_batches = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM batch_tanam
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE batch_tanam.status IN ('Semai', 'Tumbuh') AND instalasi.id_user = $id_user_login"
    );
}
if (!$active_batches) {
    die("Gagal memuat ringkasan dashboard: " . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

$stats = ['active_batches' => mysqli_fetch_assoc($active_batches)['total']];

// Hitung komplain belum ditanggapi & hari terlama untuk pengawasan SLA
$unanswered_complaints = 0;
$max_overdue_days = 0;
if ($is_admin) {
    $q_kp_stat = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total_tertunda,
                COALESCE(MAX(TIMESTAMPDIFF(DAY, dibuat_pada, NOW())), 0) AS hari_terlama
         FROM komplain_pesanan
         WHERE status_komplain = 'Menunggu Tanggapan'"
    );
} else {
    $q_kp_stat = mysqli_query(
        $conn,
        "SELECT COUNT(DISTINCT kp.id_komplain) AS total_tertunda,
                COALESCE(MAX(TIMESTAMPDIFF(DAY, kp.dibuat_pada, NOW())), 0) AS hari_terlama
         FROM komplain_pesanan kp
         JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
         JOIN panen p ON p.id_panen = dp.id_panen
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE kp.status_komplain = 'Menunggu Tanggapan' AND i.id_user = $id_user_login"
    );
}
if ($q_kp_stat) {
    $r_kp_stat = mysqli_fetch_assoc($q_kp_stat);
    $unanswered_complaints = (int) ($r_kp_stat['total_tertunda'] ?? 0);
    $max_overdue_days = max(0, (int) ($r_kp_stat['hari_terlama'] ?? 0));
}

if ($is_admin) {
    $mitra_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'petani'");
    $pending_mitra_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'petani' AND status_akun = 'pending_mitra'");
    $active_order_count = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM penjualan
         WHERE status_pesanan IN ('Diproses', 'Dikemas', 'Dikirim')"
    );
    $revenue_query = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(biaya_layanan + komisi_platform), 0) AS total_pendapatan
         FROM penjualan
         WHERE status_pesanan <> 'Dibatalkan'"
    );
    $pro_rev_query = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(nominal), 0) AS total_pro
         FROM langganan_petani
         WHERE status_pembayaran = 'Lunas'"
    );
    $recent_orders = mysqli_query(
        $conn,
        "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                penjualan.biaya_layanan, penjualan.komisi_platform,
                pelanggan.nama_pelanggan
         FROM penjualan
         JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
         ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC
         LIMIT 5"
    );
    $pending_mitra_list = mysqli_query(
        $conn,
        "SELECT id_user, nama, nama_kebun, kontak, status_akun, paket_langganan
         FROM users
         WHERE role = 'petani'
         ORDER BY FIELD(status_akun, 'beku_jualan', 'pending_mitra', 'mitra_aktif'), id_user DESC
         LIMIT 5"
    );

    $fee_trx = (float) (mysqli_fetch_assoc($revenue_query)['total_pendapatan'] ?? 0);
    $fee_pro = $pro_rev_query ? (float) (mysqli_fetch_assoc($pro_rev_query)['total_pro'] ?? 0) : 0.0;

    $stats['mitra'] = mysqli_fetch_assoc($mitra_count)['total'];
    $stats['pending_mitra'] = mysqli_fetch_assoc($pending_mitra_count)['total'];
    $stats['active_orders'] = mysqli_fetch_assoc($active_order_count)['total'];
    $stats['platform_revenue'] = $fee_trx + $fee_pro;
    $stats['unanswered_complaints'] = $unanswered_complaints;
} else {
    $plant_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM tanaman WHERE id_user = $id_user_login");
    $installation_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM instalasi WHERE id_user = $id_user_login");
    $harvest_weight = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(panen.berat_kg), 0) AS total
         FROM panen
         JOIN batch_tanam ON panen.id_batch = batch_tanam.id_batch
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login"
    );
    $recent_batches = mysqli_query(
        $conn,
        "SELECT batch_tanam.id_batch, batch_tanam.estimasi_panen, batch_tanam.status,
                tanaman.nama_tanaman, instalasi.nama_instalasi
         FROM batch_tanam
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY batch_tanam.id_batch DESC
         LIMIT 5"
    );
    $recent_monitoring = mysqli_query(
        $conn,
        "SELECT monitoring_nutrisi.tanggal, monitoring_nutrisi.ph, monitoring_nutrisi.ppm,
                tanaman.nama_tanaman, batch_tanam.id_batch
         FROM monitoring_nutrisi
         JOIN batch_tanam ON monitoring_nutrisi.id_batch = batch_tanam.id_batch
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY monitoring_nutrisi.tanggal DESC
         LIMIT 4"
    );
    $recent_harvests = mysqli_query(
        $conn,
        "SELECT panen.id_panen, panen.tgl_panen, panen.berat_kg, panen.grade,
                batch_tanam.id_batch, tanaman.nama_tanaman
         FROM panen
         JOIN batch_tanam ON panen.id_batch = batch_tanam.id_batch
         JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
         JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
         WHERE instalasi.id_user = $id_user_login
         ORDER BY panen.tgl_panen DESC, panen.id_panen DESC
         LIMIT 5"
    );

    $stats['plants'] = mysqli_fetch_assoc($plant_count)['total'];
    $stats['installations'] = mysqli_fetch_assoc($installation_count)['total'];
    $stats['harvest_weight'] = mysqli_fetch_assoc($harvest_weight)['total'];
}

$kena_beku_sla = ($unanswered_complaints >= $batas_beku_jumlah || $max_overdue_days >= $batas_beku_hari);
$kena_peringatan_sla = ($unanswered_complaints >= $batas_peringatan_jumlah || $max_overdue_days >= $batas_peringatan_hari);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ringkasan - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header" data-role="<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
                <span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars(ucfirst($_SESSION['role']), ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content dashboard-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow"><?= $is_admin ? 'Ringkasan Platform' : 'Ringkasan Kebun'; ?></span>
                <h1>Selamat Datang, <?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p><?= $is_admin
                    ? 'Pantau verifikasi mitra petani, transaksi marketplace, SLA komplain kebun, dan pendapatan platform.'
                    : 'Pantau siklus tanam, kondisi nutrisi, komplain pelanggan, dan kapasitas kebun Anda.'; ?></p>
            </div>
            <img class="dashboard-intro-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="<?= $is_admin ? 'petani_admin.php' : 'batch.php'; ?>">
                    <?= $is_admin ? 'Kelola Mitra (' . (int) $stats['pending_mitra'] . ' Pending)' : '＋ Mulai Batch Tanam'; ?>
                </a>
                <?php if (!$is_admin): ?>
                    <a class="dashboard-intro-link" href="laporan_bulanan.php">
                        Laporan Bulanan PDF <?= $paket_kebun === 'pro' ? '(Pro)' : '(Upgrade Pro)'; ?> →
                    </a>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!$is_admin): ?>
            <?php if ($status_mitra === 'beku_jualan'): ?>
                <div class="dashboard-panel farmer-alert is-danger">
                    <strong>Jualan Kebun Dibekukan Sementara</strong>
                    <p>Produk kebun Anda tidak tampil di katalog pelanggan. Segera tanggapi komplain tertunda di <a href="pesanan.php">Pesanan &amp; Komplain</a> lalu hubungi Admin untuk mengaktifkan kembali jualan.</p>
                </div>
            <?php elseif ($status_mitra !== 'mitra_aktif'): ?>
                <div class="dashboard-panel farmer-alert is-warning">
                    <strong>Menunggu Verifikasi Admin</strong>
                    <p>Anda sudah dapat melengkapi <a href="profil_petani.php">Profil Petani</a>, mengatur instalasi, dan mencatat batch tanam. Produk panen Anda akan otomatis tampil di katalog pelanggan setelah Admin menyetujui profil kebun Anda.</p>
                </div>
            <?php else: ?>
                <div class="dashboard-panel farmer-alert is-success">
                    <strong>Mitra Penjual Terverifikasi</strong> · Paket: <strong><?= $paket_kebun === 'pro' ? 'PRO (Aktif s.d. ' . date('d/m/Y', strtotime($pro_berlaku_hingga)) . ')' : 'GRATIS (Maks. ' . (int) BATAS_INSTALASI_GRATIS . ' Unit Instalasi)'; ?></strong> — <a href="profil_petani.php">Kelola Paket &amp; Profil</a>
                </div>
            <?php endif; ?>

            <?php if ($kena_beku_sla || $kena_peringatan_sla): ?>
                <div class="dashboard-panel farmer-alert is-caution">
                    <strong>⚠️ Perhatian Komplain Belum Ditanggapi:</strong>
                    Ada <strong><?= (int) $unanswered_complaints; ?></strong> komplain menunggu tanggapan (terlama <strong><?= (int) $max_overdue_days; ?> hari</strong>). Batas pembekuan jualan adalah <strong><?= (int) $batas_beku_jumlah; ?> komplain</strong> atau <strong><?= (int) $batas_beku_hari; ?> hari</strong>. Silakan cek <a href="pesanan.php">Pesanan &amp; Komplain</a>.
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <section class="dashboard-stats" aria-label="<?= $is_admin ? 'Statistik platform' : 'Statistik kebun'; ?>">
            <?php if ($is_admin): ?>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Mitra Kebun</span>
                    <strong><?= number_format((int) $stats['mitra']); ?></strong>
                    <span class="dashboard-stat-note"><?= (int) $stats['pending_mitra']; ?> menunggu verifikasi</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Pesanan Aktif</span>
                    <strong><?= number_format((int) $stats['active_orders']); ?></strong>
                    <span class="dashboard-stat-note">Sedang diproses/dikirim</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Komplain Tertunda</span>
                    <strong><?= number_format((int) $stats['unanswered_complaints']); ?></strong>
                    <span class="dashboard-stat-note">Menunggu tanggapan kebun</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Pendapatan Platform</span>
                    <strong>Rp <?= number_format((float) $stats['platform_revenue'], 0, ',', '.'); ?></strong>
                    <span class="dashboard-stat-note">Biaya layanan + komisi 5% + Pro</span>
                </article>
            <?php else: ?>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Batch Berjalan</span>
                    <strong><?= number_format((int) $stats['active_batches']); ?></strong>
                    <span class="dashboard-stat-note">Siklus belum dipanen</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Jenis Tanaman</span>
                    <strong><?= number_format((int) $stats['plants']); ?></strong>
                    <span class="dashboard-stat-note">Varietas di kebun Anda</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Unit Instalasi</span>
                    <strong><?= number_format((int) $stats['installations']); ?><?= $paket_kebun === 'gratis' ? ' / ' . (int) BATAS_INSTALASI_GRATIS : ''; ?></strong>
                    <span class="dashboard-stat-note"><?= $paket_kebun === 'pro' ? 'Unlimited (Paket Pro)' : 'Kuota paket Gratis'; ?></span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Total Hasil Panen</span>
                    <strong><?= number_format((float) $stats['harvest_weight'], 2, ',', '.'); ?></strong>
                    <span class="dashboard-stat-note">kg tercatat dari batch Anda</span>
                </article>
            <?php endif; ?>
        </section>

        <section class="dashboard-overview<?= $is_admin ? '' : ' dashboard-overview-farmer'; ?>" aria-label="<?= $is_admin ? 'Ringkasan operasional' : 'Aktivitas kebun terkini'; ?>">
            <?php if ($is_admin): ?>
                <article class="dashboard-panel">
                    <div class="dashboard-panel-heading">
                        <div>
                            <h2>Transaksi &amp; Monetisasi Terbaru</h2>
                            <p>Biaya layanan pembeli &amp; komisi mitra platform.</p>
                        </div>
                        <a href="pesanan.php">Semua Pesanan <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Pelanggan</th>
                                    <th>Fee Platform</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (mysqli_num_rows($recent_orders) === 0): ?>
                                    <tr><td class="dashboard-empty" colspan="3">Belum ada pesanan.</td></tr>
                                <?php else: ?>
                                    <?php while ($order = mysqli_fetch_assoc($recent_orders)): ?>
                                        <?php $fee = (float) $order['biaya_layanan'] + (float) $order['komisi_platform']; ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($order['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span>#<?= (int) $order['id_penjualan']; ?> · <?= date('d/m/Y', strtotime($order['tanggal'])); ?></span>
                                            </td>
                                            <td><strong>Rp <?= number_format($fee, 0, ',', '.'); ?></strong></td>
                                            <td><span class="dashboard-status <?= $order['status_pesanan'] === 'Selesai' ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($order['status_pesanan'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="dashboard-panel">
                    <div class="dashboard-panel-heading">
                        <div>
                            <h2>Status Mitra Petani</h2>
                            <p>Pantau status mitra, paket langganan &amp; kebun yang perlu verifikasi/beku.</p>
                        </div>
                        <a href="petani_admin.php">Kelola Mitra <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="dashboard-table-wrap">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Kebun &amp; Petani</th>
                                    <th>Status &amp; Paket</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (mysqli_num_rows($pending_mitra_list) === 0): ?>
                                    <tr><td class="dashboard-empty" colspan="2">Belum ada mitra petani.</td></tr>
                                <?php else: ?>
                                    <?php while ($m = mysqli_fetch_assoc($pending_mitra_list)): ?>
                                        <?php
                                        $st_m = $m['status_akun'];
                                        $label_m = $st_m === 'mitra_aktif' ? 'Aktif' : ($st_m === 'beku_jualan' ? 'Beku Jualan' : 'Pending');
                                        $pkt_m = ($m['paket_langganan'] ?? 'gratis') === 'pro' ? 'Pro' : 'Gratis';
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($m['nama_kebun'] ?: 'Belum diisi', ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span><?= htmlspecialchars($m['nama'], ENT_QUOTES, 'UTF-8'); ?> · Paket <?= $pkt_m; ?></span>
                                            </td>
                                            <td><span class="dashboard-status <?= $st_m === 'mitra_aktif' ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($label_m, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            <?php else: ?>
            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Batch Tanam Terbaru</h2>
                        <p>Lihat perkembangan siklus dan estimasi panen.</p>
                    </div>
                    <a href="batch.php">Semua Batch <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-table-wrap">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>Tanaman</th>
                                <th>Instalasi</th>
                                <th>Estimasi Panen</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_batches) === 0): ?>
                                <tr><td class="dashboard-empty" colspan="4">Belum ada batch tanam. Mulai siklus pertama Anda.</td></tr>
                            <?php else: ?>
                                <?php while ($batch = mysqli_fetch_assoc($recent_batches)): ?>
                                    <?php $is_complete = in_array($batch['status'], ['Panen', 'Selesai'], true); ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span>Batch #<?= (int) $batch['id_batch']; ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($batch['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= $batch['estimasi_panen'] ? date('d/m/Y', strtotime($batch['estimasi_panen'])) : '—'; ?></td>
                                        <td><span class="dashboard-status <?= $is_complete ? 'is-complete' : 'is-active'; ?>"><?= htmlspecialchars($batch['status'] ?: 'Belum diatur', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Monitoring Nutrisi</h2>
                        <p>Pencatatan kondisi terbaru.</p>
                    </div>
                    <a href="monitoring.php">Buka Monitoring <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-monitoring-list">
                    <?php if (mysqli_num_rows($recent_monitoring) === 0): ?>
                        <p class="dashboard-empty">Belum ada catatan nutrisi.</p>
                    <?php else: ?>
                        <?php while ($entry = mysqli_fetch_assoc($recent_monitoring)): ?>
                            <article class="dashboard-monitoring-item">
                                <div>
                                    <strong><?= htmlspecialchars($entry['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <span>Batch #<?= (int) $entry['id_batch']; ?> · <?= date('d/m/Y H:i', strtotime($entry['tanggal'])); ?></span>
                                </div>
                                <div class="dashboard-nutrient-values">
                                    <span>pH <strong><?= $entry['ph'] !== null ? htmlspecialchars($entry['ph'], ENT_QUOTES, 'UTF-8') : '—'; ?></strong></span>
                                    <span>PPM <strong><?= $entry['ppm'] !== null ? number_format((int) $entry['ppm']) : '—'; ?></strong></span>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>Panen Terbaru</h2>
                        <p>Hasil panen aktual yang tercatat per batch.</p>
                    </div>
                    <a href="panen.php">Semua Panen <span aria-hidden="true">→</span></a>
                </div>
                <div class="dashboard-table-wrap">
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Tanaman</th>
                                <th>Berat</th>
                                <th>Grade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_harvests) === 0): ?>
                                <tr><td class="dashboard-empty" colspan="4">Belum ada hasil panen yang tercatat.</td></tr>
                            <?php else: ?>
                                <?php while ($harvest = mysqli_fetch_assoc($recent_harvests)): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($harvest['tgl_panen'])); ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($harvest['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <span>Batch #<?= (int) $harvest['id_batch']; ?> · Panen #<?= (int) $harvest['id_panen']; ?></span>
                                        </td>
                                        <td><?= number_format((float) $harvest['berat_kg'], 2, ',', '.'); ?> kg</td>
                                        <td><?= htmlspecialchars($harvest['grade'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>