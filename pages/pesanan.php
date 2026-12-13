<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = $_SESSION['role'] === 'admin';
$id_user_login = (int) $_SESSION['id_user'];

// Aturan eskalasi komplain kebun (bisa disesuaikan angkanya)
$batas_peringatan_jumlah = 2;
$batas_peringatan_hari   = 2;
$batas_beku_jumlah       = 3;
$batas_beku_hari         = 3;

$status_petani = 'mitra_aktif';
if (!$is_admin) {
    $stmt_st = mysqli_prepare($conn, 'SELECT status_akun FROM users WHERE id_user = ?');
    mysqli_stmt_bind_param($stmt_st, 'i', $id_user_login);
    mysqli_stmt_execute($stmt_st);
    $res_st = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_st));
    $status_petani = $res_st['status_akun'] ?? 'pending_mitra';
    mysqli_stmt_close($stmt_st);
}

$status_options = ['Diproses', 'Dikemas', 'Dikirim', 'Diterima', 'Selesai', 'Dibatalkan'];
$komplain_status_options = ['Menunggu Tanggapan', 'Diproses', 'Selesai'];
$error = '';
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_update') {
    $notice = 'Status pesanan berhasil diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_komplain') {
    $notice = 'Tanggapan dan status komplain berhasil diperbarui.';
}

// PROSES TANGGAPAN KOMPLAIN OLEH PETANI PEMILIK KEBUN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tanggapi_komplain'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_komplain = (int) ($_POST['id_komplain'] ?? 0);
    $status_komplain = trim((string) ($_POST['status_komplain'] ?? ''));
    $tanggapan = trim((string) ($_POST['tanggapan_penjual'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif ($is_admin) {
        $error = 'Tanggapan komplain ditangani langsung oleh pihak kebun terkait.';
    } elseif ($id_komplain < 1 || !in_array($status_komplain, $komplain_status_options, true)) {
        $error = 'Data komplain tidak valid.';
    } else {
        $cek_kp = mysqli_prepare(
            $conn,
            'SELECT 1
             FROM komplain_pesanan kp
             JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
             JOIN panen p ON p.id_panen = dp.id_panen
             JOIN batch_tanam bt ON bt.id_batch = p.id_batch
             JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
             WHERE kp.id_komplain = ? AND i.id_user = ?
             LIMIT 1'
        );
        mysqli_stmt_bind_param($cek_kp, 'ii', $id_komplain, $id_user_login);
        mysqli_stmt_execute($cek_kp);
        mysqli_stmt_store_result($cek_kp);
        $boleh_balas_komplain = mysqli_stmt_num_rows($cek_kp) > 0;
        mysqli_stmt_close($cek_kp);

        if (!$boleh_balas_komplain) {
            $error = 'Anda tidak memiliki akses untuk menanggapi komplain ini.';
        } else {
            $stmt_kp = mysqli_prepare($conn, 'UPDATE komplain_pesanan SET status_komplain = ?, tanggapan_penjual = ? WHERE id_komplain = ?');
            mysqli_stmt_bind_param($stmt_kp, 'ssi', $status_komplain, $tanggapan, $id_komplain);
            if (mysqli_stmt_execute($stmt_kp)) {
                mysqli_stmt_close($stmt_kp);
                header('Location: pesanan.php?pesan=berhasil_komplain');
                exit;
            }
            mysqli_stmt_close($stmt_kp);
            $error = 'Gagal menyimpan tanggapan komplain.';
        }
    }
}

// PROSES UPDATE STATUS PESANAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pesanan'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_penjualan = isset($_POST['id_penjualan']) ? (int) $_POST['id_penjualan'] : 0;
    $status = isset($_POST['status_pesanan']) ? trim((string) $_POST['status_pesanan']) : '';
    $kurir = isset($_POST['kurir_pengiriman']) ? trim((string) $_POST['kurir_pengiriman']) : '';
    $resi = isset($_POST['nomor_resi']) ? trim((string) $_POST['nomor_resi']) : '';
    $catatan = isset($_POST['catatan_pengiriman']) ? trim((string) $_POST['catatan_pengiriman']) : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_penjualan < 1 || !in_array($status, $status_options, true)) {
        $error = 'Pesanan atau status yang dipilih tidak valid.';
    } else {
        $boleh_update = $is_admin;
        if (!$is_admin) {
            $cek_milik = mysqli_prepare(
                $conn,
                'SELECT 1 FROM detail_penjualan dp
                 JOIN panen p ON p.id_panen = dp.id_panen
                 JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                 JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                 WHERE dp.id_penjualan = ? AND i.id_user = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($cek_milik, 'ii', $id_penjualan, $id_user_login);
            mysqli_stmt_execute($cek_milik);
            mysqli_stmt_store_result($cek_milik);
            $boleh_update = mysqli_stmt_num_rows($cek_milik) > 0;
            mysqli_stmt_close($cek_milik);
        }

        if (!$boleh_update) {
            $error = 'Anda tidak memiliki akses untuk mengubah pesanan ini.';
        } else {
            $query_update = 'UPDATE penjualan
                             SET status_pesanan = ?, kurir_pengiriman = ?, nomor_resi = ?, catatan_pengiriman = ?,
                                 id_user = COALESCE(id_user, ?)
                             WHERE id_penjualan = ?';
            $statement = mysqli_prepare($conn, $query_update);
            $kurir = $kurir === '' ? null : $kurir;
            $resi = $resi === '' ? null : $resi;
            $catatan = $catatan === '' ? null : $catatan;
            mysqli_stmt_bind_param($statement, 'ssssii', $status, $kurir, $resi, $catatan, $id_user_login, $id_penjualan);

            if (mysqli_stmt_execute($statement)) {
                mysqli_stmt_close($statement);
                header('Location: pesanan.php?pesan=berhasil_update');
                exit;
            }
            $error = 'Gagal memperbarui pesanan.';
            mysqli_stmt_close($statement);
        }
    }
}

$filter_owner_join = $is_admin ? '' : "WHERE instalasi.id_user = $id_user_login";
$query_orders = "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                        penjualan.kurir_pengiriman, penjualan.nomor_resi, penjualan.catatan_pengiriman,
                        penjualan.biaya_layanan, penjualan.komisi_platform,
                        penjualan.diperbarui_pada, pelanggan.nama_pelanggan, pelanggan.kontak, pelanggan.alamat,
                        order_summary.total_berat,
                        order_summary.total_harga,
                        order_summary.produk,
                        order_summary.kebun_asal
                 FROM penjualan
                 JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
                 JOIN (
                     SELECT detail_penjualan.id_penjualan,
                            SUM(detail_penjualan.berat_kg) AS total_berat,
                            SUM(detail_penjualan.berat_kg * detail_penjualan.harga_per_kg) AS total_harga,
                            GROUP_CONCAT(DISTINCT tanaman.nama_tanaman ORDER BY tanaman.nama_tanaman SEPARATOR ', ') AS produk,
                            GROUP_CONCAT(DISTINCT COALESCE(users.nama_kebun, users.nama, 'Kebun Utama') SEPARATOR ', ') AS kebun_asal
                     FROM detail_penjualan
                     JOIN panen ON panen.id_panen = detail_penjualan.id_panen
                     JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                     JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                     JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
                     LEFT JOIN users ON users.id_user = instalasi.id_user
                     $filter_owner_join
                     GROUP BY detail_penjualan.id_penjualan
                 ) AS order_summary ON order_summary.id_penjualan = penjualan.id_penjualan
                 ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC";
$orders_result = mysqli_query($conn, $query_orders);
$orders_list = [];
$rekap = [
    'jumlah_transaksi' => 0,
    'omzet_produk' => 0.0,
    'total_layanan' => 0.0,
    'total_komisi' => 0.0,
    'bersih_kebun' => 0.0,
];

if ($orders_result) {
    while ($row_order = mysqli_fetch_assoc($orders_result)) {
        $orders_list[] = $row_order;
        if ($row_order['status_pesanan'] !== 'Dibatalkan') {
            $sub = (float) $row_order['total_harga'];
            $lay = (float) $row_order['biaya_layanan'];
            $kom = (float) $row_order['komisi_platform'];
            $bersih = max($sub - $kom, 0.0);

            $rekap['jumlah_transaksi']++;
            $rekap['omzet_produk'] += $sub;
            $rekap['total_layanan'] += $lay;
            $rekap['total_komisi'] += $kom;
            $rekap['bersih_kebun'] += $bersih;
        }
    }
}

// Ambil daftar komplain sesuai role + info kebun & umur komplain
$komplain_filter = $is_admin ? '' : "WHERE instalasi.id_user = $id_user_login";
$query_komplain = "SELECT DISTINCT kp.*, pel.nama_pelanggan, pel.kontak, pel.alamat,
                          COALESCE(u.nama_kebun, u.nama, 'Kebun') AS nama_kebun,
                          TIMESTAMPDIFF(DAY, kp.dibuat_pada, NOW()) AS hari_terlewat
                   FROM komplain_pesanan kp
                   JOIN pelanggan pel ON pel.id_pelanggan = kp.id_pelanggan
                   JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
                   JOIN panen p ON p.id_panen = dp.id_panen
                   JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                   JOIN instalasi ON instalasi.id_instalasi = bt.id_instalasi
                   LEFT JOIN users u ON u.id_user = instalasi.id_user
                   $komplain_filter
                   ORDER BY FIELD(kp.status_komplain, 'Menunggu Tanggapan', 'Diproses', 'Selesai'), kp.dibuat_pada DESC";
$komplain_result = mysqli_query($conn, $query_komplain);
$komplain_rows = [];
$unanswered_count = 0;
$max_overdue_days = 0;

if ($komplain_result) {
    while ($kp_row = mysqli_fetch_assoc($komplain_result)) {
        $komplain_rows[] = $kp_row;
        if ($kp_row['status_komplain'] === 'Menunggu Tanggapan') {
            $unanswered_count++;
            $days = max(0, (int) ($kp_row['hari_terlewat'] ?? 0));
            if ($days > $max_overdue_days) {
                $max_overdue_days = $days;
            }
        }
    }
}

$status_eskalasi_kebun = 'aman';
if ($unanswered_count >= $batas_beku_jumlah || $max_overdue_days >= $batas_beku_hari) {
    $status_eskalasi_kebun = 'beku';
} elseif ($unanswered_count >= $batas_peringatan_jumlah || $max_overdue_days >= $batas_peringatan_hari) {
    $status_eskalasi_kebun = 'peringatan';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan, Laporan Monetisasi &amp; Komplain - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>

    <main class="page-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow"><?= $is_admin ? 'Pengawasan Transaksi & Eskalasi Mitra' : 'Penjualan, Laporan & Komplain Kebun'; ?></span>
                <h1><?= $is_admin ? 'Pesanan, Laporan Monetisasi & Pengawasan Komplain' : 'Pesanan Masuk, Laporan & Komplain'; ?></h1>
                <p><?= $is_admin
                    ? 'Rekap pendapatan biaya layanan (Rp 2.000), komisi platform (5%), status transaksi, serta pengawasan SLA komplain kebun.'
                    : 'Rekap pendapatan kotor vs bersih kebun setelah komisi platform (5%), kelola pengiriman, dan tanggapi komplain pelanggan kebun Anda.'; ?></p>
            </div>
        </section>

        <?php if (!$is_admin && $status_petani !== 'mitra_aktif'): ?>
            <article class="dashboard-panel customer-empty">
                <h2>Akun belum berstatus Mitra Penjual</h2>
                <p>Saat ini akun Anda berstatus <strong>Menunggu Verifikasi Admin</strong>. Produk dan pesanan masuk akan aktif setelah Admin menyetujui profil kebun Anda.</p>
            </article>
        <?php else: ?>

            <?php if (!$is_admin && $status_eskalasi_kebun === 'beku'): ?>
                <p class="form-message is-error" role="alert">
                    <strong>Peringatan Pembekuan Jualan:</strong> Terdapat <strong><?= (int) $unanswered_count; ?></strong> komplain menunggu tanggapan (terlama <strong><?= (int) $max_overdue_days; ?> hari</strong>), melewati batas maksimal (<?= (int) $batas_beku_jumlah; ?> komplain / <?= (int) $batas_beku_hari; ?> hari). Segera tanggapi komplain dan koordinasikan pembukaan status jualan dengan Admin.
                </p>
            <?php elseif (!$is_admin && $status_eskalasi_kebun === 'peringatan'): ?>
                <p class="form-message is-error" role="alert">
                    <strong>Peringatan SLA Komplain:</strong> Ada <strong><?= (int) $unanswered_count; ?></strong> komplain belum ditanggapi (terlama <strong><?= (int) $max_overdue_days; ?> hari</strong>). Jika mencapai <?= (int) $batas_beku_jumlah; ?> komplain atau <?= (int) $batas_beku_hari; ?> hari tanpa tanggapan, jualan kebun berisiko dibekukan sementara.
                </p>
            <?php endif; ?>

            <?php if ($error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php elseif ($notice): ?>
                <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <section style="margin-bottom:28px;" aria-label="Laporan monetisasi">
                <h2>Laporan Monetisasi (Transaksi Aktif / Tidak Dibatalkan)</h2>
                <section class="dashboard-stats" style="margin-top:12px;">
                    <article class="dashboard-stat">
                        <span class="dashboard-stat-label">Transaksi Terhitung</span>
                        <strong><?= number_format($rekap['jumlah_transaksi']); ?></strong>
                        <span class="dashboard-stat-note">Di luar status Dibatalkan</span>
                    </article>
                    <article class="dashboard-stat">
                        <span class="dashboard-stat-label">Nilai Produk Terjual</span>
                        <strong>Rp <?= number_format($rekap['omzet_produk'], 0, ',', '.'); ?></strong>
                        <span class="dashboard-stat-note">Subtotal berat × harga/kg</span>
                    </article>
                    <?php if ($is_admin): ?>
                        <article class="dashboard-stat">
                            <span class="dashboard-stat-label">Biaya Layanan + Komisi (5%)</span>
                            <strong>Rp <?= number_format($rekap['total_layanan'] + $rekap['total_komisi'], 0, ',', '.'); ?></strong>
                            <span class="dashboard-stat-note">Layanan Rp <?= number_format($rekap['total_layanan'], 0, ',', '.'); ?> · Komisi Rp <?= number_format($rekap['total_komisi'], 0, ',', '.'); ?></span>
                        </article>
                        <article class="dashboard-stat">
                            <span class="dashboard-stat-label">Pencairan Bersih Mitra</span>
                            <strong>Rp <?= number_format($rekap['bersih_kebun'], 0, ',', '.'); ?></strong>
                            <span class="dashboard-stat-note">Nilai produk dikurangi komisi 5%</span>
                        </article>
                    <?php else: ?>
                        <article class="dashboard-stat">
                            <span class="dashboard-stat-label">Potongan Komisi Platform (5%)</span>
                            <strong>Rp <?= number_format($rekap['total_komisi'], 0, ',', '.'); ?></strong>
                            <span class="dashboard-stat-note">Biaya layanan Rp 2.000 ditanggung pembeli</span>
                        </article>
                        <article class="dashboard-stat">
                            <span class="dashboard-stat-label">Pendapatan Bersih Kebun</span>
                            <strong>Rp <?= number_format($rekap['bersih_kebun'], 0, ',', '.'); ?></strong>
                            <span class="dashboard-stat-note">Setelah potongan komisi 5%</span>
                        </article>
                    <?php endif; ?>
                </section>

                <?php if (!empty($orders_list)): ?>
                    <article class="dashboard-panel" style="margin-top:16px;">
                        <div class="dashboard-panel-heading">
                            <div>
                                <h3>Rincian Monetisasi per Transaksi</h3>
                                <p>Ringkasan nilai produk, biaya layanan, komisi platform, dan hasil bersih per pesanan.</p>
                            </div>
                        </div>
                        <div class="data-table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Pesanan</th>
                                        <th>Tanggal</th>
                                        <th>Status</th>
                                        <th>Produk</th>
                                        <th>Biaya Layanan</th>
                                        <th>Komisi (5%)</th>
                                        <th><?= $is_admin ? 'Total Fee Platform' : 'Bersih Kebun'; ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders_list as $row_rekap): ?>
                                        <?php
                                        $is_batal = $row_rekap['status_pesanan'] === 'Dibatalkan';
                                        $sub_r = $is_batal ? 0.0 : (float) $row_rekap['total_harga'];
                                        $lay_r = $is_batal ? 0.0 : (float) $row_rekap['biaya_layanan'];
                                        $kom_r = $is_batal ? 0.0 : (float) $row_rekap['komisi_platform'];
                                        $kolom_akhir = $is_admin ? ($lay_r + $kom_r) : max($sub_r - $kom_r, 0.0);
                                        ?>
                                        <tr>
                                            <td><strong>#<?= (int) $row_rekap['id_penjualan']; ?></strong> · <?= htmlspecialchars($row_rekap['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= date('d/m/Y', strtotime($row_rekap['tanggal'])); ?></td>
                                            <td><?= htmlspecialchars($row_rekap['status_pesanan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>Rp <?= number_format($sub_r, 0, ',', '.'); ?></td>
                                            <td>Rp <?= number_format($lay_r, 0, ',', '.'); ?></td>
                                            <td>Rp <?= number_format($kom_r, 0, ',', '.'); ?></td>
                                            <td><strong>Rp <?= number_format($kolom_akhir, 0, ',', '.'); ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </article>
                <?php endif; ?>
            </section>

            <?php if (!empty($komplain_rows)): ?>
                <section style="margin-bottom:28px;">
                    <h2>Pusat Komplain Pelanggan (<?= count($komplain_rows); ?>)</h2>
                    <div class="admin-order-list">
                        <?php foreach ($komplain_rows as $kp): ?>
                            <?php $days_kp = max(0, (int) ($kp['hari_terlewat'] ?? 0)); ?>
                            <article class="dashboard-panel" style="border-left: 5px solid <?= $kp['status_komplain'] === 'Selesai' ? '#10b981' : '#ef4444'; ?>;">
                                <div class="dashboard-panel-heading">
                                    <div>
                                        <h3>Komplain #<?= (int) $kp['id_komplain']; ?> · Pesanan #<?= (int) $kp['id_penjualan']; ?> · <?= htmlspecialchars($kp['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <p><strong>Kebun:</strong> <?= htmlspecialchars($kp['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?> · <strong>Kontak &amp; Alamat:</strong> <?= htmlspecialchars($kp['kontak'] ?: '-', ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($kp['alamat'] ?: 'Alamat belum diisi', ENT_QUOTES, 'UTF-8'); ?></p>
                                        <p><strong>Kategori:</strong> <?= htmlspecialchars($kp['kategori'], ENT_QUOTES, 'UTF-8'); ?> · <?= date('d/m/Y H:i', strtotime($kp['dibuat_pada'])); ?> (<?= $days_kp; ?> hari lalu)</p>
                                    </div>
                                    <span class="status-badge"><?= htmlspecialchars($kp['status_komplain'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <p style="margin:8px 0 12px 0;"><strong>Keluhan:</strong> <?= htmlspecialchars($kp['deskripsi'], ENT_QUOTES, 'UTF-8'); ?></p>

                                <?php if (!$is_admin): ?>
                                    <form method="post" class="order-update-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_komplain" value="<?= (int) $kp['id_komplain']; ?>">
                                        <div class="order-form-grid">
                                            <label>Status Penanganan
                                                <select name="status_komplain">
                                                    <?php foreach ($komplain_status_options as $opt): ?>
                                                        <option value="<?= $opt; ?>" <?= $kp['status_komplain'] === $opt ? 'selected' : ''; ?>><?= $opt; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label style="grid-column: span 3;">Tanggapan / Solusi Kebun
                                                <input type="text" name="tanggapan_penjual" value="<?= htmlspecialchars($kp['tanggapan_penjual'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Tulis tanggapan atau solusi dari pihak kebun...">
                                            </label>
                                        </div>
                                        <button class="form-submit" type="submit" name="tanggapi_komplain" value="1">Kirim Tanggapan</button>
                                    </form>
                                <?php else: ?>
                                    <p style="margin:0; font-size:13px; color:#5a6b61;">
                                        <strong>Tanggapan Kebun saat ini:</strong> <?= htmlspecialchars($kp['tanggapan_penjual'] ?: 'Belum ada tanggapan dari kebun', ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <h2>Daftar Pesanan</h2>
            <?php if (empty($orders_list)): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum ada pesanan</h3>
                    <p>Transaksi hasil panen akan muncul di halaman ini saat pelanggan melakukan pemesanan.</p>
                </article>
            <?php else: ?>
                <section class="admin-order-list" aria-label="Daftar pesanan">
                    <?php foreach ($orders_list as $order): ?>
                        <?php
                        $subtotal_produk = (float) $order['total_harga'];
                        $komisi = (float) $order['komisi_platform'];
                        $biaya_layanan = (float) $order['biaya_layanan'];
                        $pendapatan_bersih_petani = max($subtotal_produk - $komisi, 0);
                        ?>
                        <article class="dashboard-panel admin-order-card">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h2>Pesanan #<?= (int) $order['id_penjualan']; ?> · <?= htmlspecialchars($order['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></h2>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format((float) $order['total_berat'], 2, ',', '.'); ?> kg · Kebun: <strong><?= htmlspecialchars($order['kebun_asal'], ENT_QUOTES, 'UTF-8'); ?></strong></p>
                                    <p><strong>Kontak &amp; Alamat Pembeli:</strong> <?= htmlspecialchars($order['kontak'] ?: '-', ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($order['alamat'] ?: 'Alamat belum diisi', ENT_QUOTES, 'UTF-8'); ?></p>
                                </div>
                                <div class="admin-order-total-wrap">
                                    <strong class="customer-order-total">Rp <?= number_format($subtotal_produk, 0, ',', '.'); ?></strong>
                                    <div class="admin-order-total-note">
                                        <?php if ($is_admin): ?>
                                            Fee Platform: <strong>Rp <?= number_format($komisi + $biaya_layanan, 0, ',', '.'); ?></strong> (Komisi 5% + Layanan)
                                        <?php else: ?>
                                            Bersih Kebun (-Komisi 5%): <strong>Rp <?= number_format($pendapatan_bersih_petani, 0, ',', '.'); ?></strong>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="admin-order-body">
                                <p><strong>Produk:</strong> <?= htmlspecialchars($order['produk'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="admin-order-updated">Terakhir diperbarui <?= date('d/m/Y H:i', strtotime($order['diperbarui_pada'])); ?></p>
                                <form method="post" class="order-update-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_penjualan" value="<?= (int) $order['id_penjualan']; ?>">
                                    <div class="order-form-grid">
                                        <label>Status pesanan
                                            <select name="status_pesanan" required>
                                                <?php foreach ($status_options as $status_option): ?>
                                                    <option value="<?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>" <?= $order['status_pesanan'] === $status_option ? 'selected' : ''; ?>>
                                                        <?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label>Kurir
                                            <input type="text" name="kurir_pengiriman" maxlength="100" value="<?= htmlspecialchars($order['kurir_pengiriman'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: Kurir kebun / JNE">
                                        </label>
                                        <label>Nomor resi
                                            <input type="text" name="nomor_resi" maxlength="100" value="<?= htmlspecialchars($order['nomor_resi'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Masukkan nomor resi">
                                        </label>
                                        <label>Catatan pengiriman
                                            <input type="text" name="catatan_pengiriman" maxlength="255" value="<?= htmlspecialchars($order['catatan_pengiriman'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Opsional">
                                        </label>
                                    </div>
                                    <button class="form-submit" type="submit" name="update_pesanan" value="1">Simpan pembaruan</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>