<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = ($_SESSION['role'] ?? '') === 'admin';
$id_user_login = (int) ($_SESSION['id_user'] ?? 0);

function hydrolog_has_column(mysqli $conn, string $table, string $column): bool
{
    $table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($table_safe === '') {
        return false;
    }
    $column_safe = mysqli_real_escape_string($conn, $column);
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table_safe}` LIKE '{$column_safe}'");
    return ($res && mysqli_num_rows($res) > 0);
}

function hydrolog_has_table(mysqli $conn, string $table): bool
{
    $table_safe = mysqli_real_escape_string($conn, preg_replace('/[^a-zA-Z0-9_]/', '', $table));
    if ($table_safe === '') {
        return false;
    }
    $res = mysqli_query($conn, "SHOW TABLES LIKE '{$table_safe}'");
    return ($res && mysqli_num_rows($res) > 0);
}

$has_biaya_layanan = hydrolog_has_column($conn, 'penjualan', 'biaya_layanan');
$has_komisi_platform = hydrolog_has_column($conn, 'penjualan', 'komisi_platform');
$has_diperbarui_pj = hydrolog_has_column($conn, 'penjualan', 'diperbarui_pada');
$has_nama_kebun = hydrolog_has_column($conn, 'users', 'nama_kebun');
$has_tanggapan_kp = hydrolog_has_table($conn, 'komplain_pesanan') && hydrolog_has_column($conn, 'komplain_pesanan', 'tanggapan_penjual');
$has_dibuat_kp = hydrolog_has_table($conn, 'komplain_pesanan') && hydrolog_has_column($conn, 'komplain_pesanan', 'dibuat_pada');
$has_status_pembayaran = hydrolog_has_column($conn, 'penjualan', 'status_pembayaran');
$has_tabel_pembayaran = hydrolog_has_table($conn, 'pembayaran');

$batas_peringatan_jumlah = 2;
$batas_peringatan_hari   = 2;
$batas_beku_jumlah       = 3;
$batas_beku_hari         = 3;

$status_petani = 'mitra_aktif';
if (!$is_admin && $id_user_login > 0) {
    $stmt_st = mysqli_prepare($conn, 'SELECT status_akun FROM users WHERE id_user = ?');
    if ($stmt_st) {
        mysqli_stmt_bind_param($stmt_st, 'i', $id_user_login);
        mysqli_stmt_execute($stmt_st);
        $res_st = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_st));
        $status_petani = $res_st['status_akun'] ?? 'mitra_aktif';
        mysqli_stmt_close($stmt_st);
    }
}

$status_options = ['Diproses', 'Dikemas', 'Dikirim', 'Diterima', 'Selesai', 'Dibatalkan'];
$komplain_status_options = ['Menunggu Tanggapan', 'Diproses', 'Selesai'];
$filter_status = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
if ($filter_status !== '' && !in_array($filter_status, $status_options, true)) {
    $filter_status = '';
}

$error = '';
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_update') {
    $notice = 'Status pesanan berhasil diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_komplain') {
    $notice = 'Tanggapan dan status komplain berhasil diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_pembayaran') {
    $notice = 'Status pembayaran berhasil diperbarui.';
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
        if ($cek_kp) {
            mysqli_stmt_bind_param($cek_kp, 'ii', $id_komplain, $id_user_login);
            mysqli_stmt_execute($cek_kp);
            mysqli_stmt_store_result($cek_kp);
            $boleh_balas_komplain = mysqli_stmt_num_rows($cek_kp) > 0;
            mysqli_stmt_close($cek_kp);
        } else {
            $boleh_balas_komplain = false;
        }

        if (!$boleh_balas_komplain) {
            $error = 'Anda tidak memiliki akses untuk menanggapi komplain ini.';
        } else {
            if ($has_tanggapan_kp) {
                $stmt_kp = mysqli_prepare($conn, 'UPDATE komplain_pesanan SET status_komplain = ?, tanggapan_penjual = ? WHERE id_komplain = ?');
                if ($stmt_kp) {
                    mysqli_stmt_bind_param($stmt_kp, 'ssi', $status_komplain, $tanggapan, $id_komplain);
                }
            } else {
                $stmt_kp = mysqli_prepare($conn, 'UPDATE komplain_pesanan SET status_komplain = ? WHERE id_komplain = ?');
                if ($stmt_kp) {
                    mysqli_stmt_bind_param($stmt_kp, 'si', $status_komplain, $id_komplain);
                }
            }
            if (!empty($stmt_kp) && mysqli_stmt_execute($stmt_kp)) {
                mysqli_stmt_close($stmt_kp);
                header('Location: pesanan.php?pesan=berhasil_komplain');
                exit;
            }
            if (!empty($stmt_kp)) {
                mysqli_stmt_close($stmt_kp);
            }
            $error = 'Gagal menyimpan tanggapan komplain.';
        }
    }
}

// PROSES VERIFIKASI PEMBAYARAN OLEH ADMIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_pembayaran'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_pembayaran = isset($_POST['id_pembayaran']) ? (int) $_POST['id_pembayaran'] : 0;
    $keputusan = trim((string) ($_POST['keputusan'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif (!$is_admin) {
        $error = 'Verifikasi pembayaran hanya dapat dilakukan oleh admin.';
    } elseif ($id_pembayaran < 1 || !in_array($keputusan, ['Lunas', 'Gagal'], true)) {
        $error = 'Data pembayaran tidak valid.';
    } else {
        mysqli_begin_transaction($conn);
        try {
            $cek_bayar = mysqli_prepare($conn, "SELECT id_pembayaran, id_penjualan FROM pembayaran WHERE id_pembayaran = ? AND status_bayar = 'Menunggu Verifikasi' FOR UPDATE");
            mysqli_stmt_bind_param($cek_bayar, 'i', $id_pembayaran);
            mysqli_stmt_execute($cek_bayar);
            $bayar_row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek_bayar));
            mysqli_stmt_close($cek_bayar);
            if (!$bayar_row) {
                throw new DomainException('Pembayaran tidak ditemukan atau sudah diproses.');
            }
            $up_pay = mysqli_prepare($conn, "UPDATE pembayaran SET status_bayar = ?, diverifikasi_pada = NOW() WHERE id_pembayaran = ?");
            mysqli_stmt_bind_param($up_pay, 'si', $keputusan, $id_pembayaran);
            mysqli_stmt_execute($up_pay);
            mysqli_stmt_close($up_pay);
            $up_sale = mysqli_prepare($conn, "UPDATE penjualan SET status_pembayaran = ? WHERE id_penjualan = ?");
            mysqli_stmt_bind_param($up_sale, 'si', $keputusan, $bayar_row['id_penjualan']);
            mysqli_stmt_execute($up_sale);
            mysqli_stmt_close($up_sale);
            mysqli_commit($conn);
            header('Location: pesanan.php?pesan=berhasil_pembayaran');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal verifikasi pembayaran: ' . $exception->getMessage());
            $error = 'Status pembayaran gagal diperbarui.';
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
            if ($cek_milik) {
                mysqli_stmt_bind_param($cek_milik, 'ii', $id_penjualan, $id_user_login);
                mysqli_stmt_execute($cek_milik);
                mysqli_stmt_store_result($cek_milik);
                $boleh_update = mysqli_stmt_num_rows($cek_milik) > 0;
                mysqli_stmt_close($cek_milik);
            }
        }

        if (!$boleh_update) {
            $error = 'Anda tidak memiliki akses untuk mengubah pesanan ini.';
        } else {
            $bayar_row = null;
            if ($has_tabel_pembayaran && $has_status_pembayaran) {
                $bayar_stmt = mysqli_prepare($conn, "SELECT p.status_pembayaran, (SELECT pb.metode_pembayaran FROM pembayaran pb WHERE pb.id_penjualan = p.id_penjualan ORDER BY pb.id_pembayaran DESC LIMIT 1) AS metode_terakhir FROM penjualan p WHERE p.id_penjualan = ?");
                if ($bayar_stmt) {
                    mysqli_stmt_bind_param($bayar_stmt, 'i', $id_penjualan);
                    mysqli_stmt_execute($bayar_stmt);
                    $bayar_row = mysqli_fetch_assoc(mysqli_stmt_get_result($bayar_stmt));
                    mysqli_stmt_close($bayar_stmt);
                }
            }
            $is_cod = (($bayar_row['metode_terakhir'] ?? '') === 'COD - Bayar di Tempat');
            if (in_array($status, ['Dikemas', 'Dikirim'], true) && $bayar_row && (($bayar_row['status_pembayaran'] ?? '') !== 'Lunas') && !$is_cod) {
                $error = 'Pesanan belum lunas sehingga belum dapat dikemas/dikirim. Selesaikan verifikasi pembayaran terlebih dahulu.';
            } else {
                $query_update = 'UPDATE penjualan
                                 SET status_pesanan = ?, kurir_pengiriman = ?, nomor_resi = ?, catatan_pengiriman = ?
                                 WHERE id_penjualan = ?';
                $statement = mysqli_prepare($conn, $query_update);
                $kurir_val = $kurir === '' ? null : $kurir;
                $resi_val = $resi === '' ? null : $resi;
                $catatan_val = $catatan === '' ? null : $catatan;
                if ($statement) {
                    mysqli_stmt_bind_param($statement, 'ssssi', $status, $kurir_val, $resi_val, $catatan_val, $id_penjualan);
                    if (mysqli_stmt_execute($statement)) {
                        mysqli_stmt_close($statement);
                        header('Location: pesanan.php?pesan=berhasil_update');
                        exit;
                    }
                    mysqli_stmt_close($statement);
                }
                $error = 'Gagal memperbarui pesanan.';
            }
        }
    }
}

$select_status_bayar = $has_status_pembayaran ? "COALESCE(penjualan.status_pembayaran, 'Belum Dibayar')" : "'Belum Dibayar'";
$select_layanan = $has_biaya_layanan ? 'COALESCE(penjualan.biaya_layanan, 0)' : '0';
$select_komisi = $has_komisi_platform ? 'COALESCE(penjualan.komisi_platform, 0)' : '0';
$select_diperbarui = $has_diperbarui_pj ? 'COALESCE(penjualan.diperbarui_pada, penjualan.tanggal)' : 'penjualan.tanggal';
$kebun_expr = $has_nama_kebun ? "COALESCE(NULLIF(users.nama_kebun, ''), users.nama, 'Kebun Utama')" : "COALESCE(users.nama, 'Kebun Utama')";

if ($is_admin) {
    $query_orders = "SELECT penjualan.id_penjualan,
                            penjualan.tanggal,
                            penjualan.status_pesanan,
                            {$select_status_bayar} AS status_pembayaran,
                            penjualan.kurir_pengiriman,
                            penjualan.nomor_resi,
                            penjualan.catatan_pengiriman,
                            {$select_layanan} AS biaya_layanan,
                            {$select_komisi} AS komisi_platform,
                            {$select_diperbarui} AS diperbarui_pada,
                            COALESCE(pelanggan.nama_pelanggan, 'Pelanggan') AS nama_pelanggan,
                            COALESCE(pelanggan.kontak, '-') AS kontak,
                            COALESCE(pelanggan.alamat, 'Alamat belum diisi') AS alamat,
                            COALESCE(SUM(detail_penjualan.berat_kg), 0) AS total_berat,
                            COALESCE(SUM(detail_penjualan.berat_kg * detail_penjualan.harga_per_kg), 0) AS total_harga,
                            COALESCE(GROUP_CONCAT(DISTINCT tanaman.nama_tanaman ORDER BY tanaman.nama_tanaman SEPARATOR ', '), '-') AS produk,
                            COALESCE(GROUP_CONCAT(DISTINCT {$kebun_expr} ORDER BY {$kebun_expr} SEPARATOR ', '), 'Kebun Utama') AS kebun_asal
                     FROM penjualan
                     LEFT JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
                     LEFT JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
                     LEFT JOIN panen ON panen.id_panen = detail_penjualan.id_panen
                     LEFT JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                     LEFT JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                     LEFT JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
                     LEFT JOIN users ON users.id_user = instalasi.id_user
                     GROUP BY penjualan.id_penjualan
                     ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC";
} else {
    $query_orders = "SELECT penjualan.id_penjualan,
                            penjualan.tanggal,
                            penjualan.status_pesanan,
                            {$select_status_bayar} AS status_pembayaran,
                            penjualan.kurir_pengiriman,
                            penjualan.nomor_resi,
                            penjualan.catatan_pengiriman,
                            {$select_layanan} AS biaya_layanan,
                            {$select_komisi} AS komisi_platform,
                            {$select_diperbarui} AS diperbarui_pada,
                            COALESCE(pelanggan.nama_pelanggan, 'Pelanggan') AS nama_pelanggan,
                            COALESCE(pelanggan.kontak, '-') AS kontak,
                            COALESCE(pelanggan.alamat, 'Alamat belum diisi') AS alamat,
                            COALESCE(SUM(detail_penjualan.berat_kg), 0) AS total_berat,
                            COALESCE(SUM(detail_penjualan.berat_kg * detail_penjualan.harga_per_kg), 0) AS total_harga,
                            COALESCE(GROUP_CONCAT(DISTINCT tanaman.nama_tanaman ORDER BY tanaman.nama_tanaman SEPARATOR ', '), '-') AS produk,
                            COALESCE(GROUP_CONCAT(DISTINCT {$kebun_expr} ORDER BY {$kebun_expr} SEPARATOR ', '), 'Kebun Utama') AS kebun_asal
                     FROM penjualan
                     JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
                     JOIN panen ON panen.id_panen = detail_penjualan.id_panen
                     JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                     JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi AND instalasi.id_user = {$id_user_login}
                     LEFT JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                     LEFT JOIN users ON users.id_user = instalasi.id_user
                     LEFT JOIN pelanggan ON pelanggan.id_pelanggan = penjualan.id_pelanggan
                     GROUP BY penjualan.id_penjualan
                     ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC";
}

$orders_list = [];
$filtered_orders_list = [];
$rekap = [
    'jumlah_transaksi' => 0,
    'omzet_produk' => 0.0,
    'total_layanan' => 0.0,
    'total_komisi' => 0.0,
    'bersih_kebun' => 0.0,
];

$orders_result = mysqli_query($conn, $query_orders);
if ($orders_result) {
    while ($row_order = mysqli_fetch_assoc($orders_result)) {
        $orders_list[] = $row_order;
        if ($filter_status === '' || ($row_order['status_pesanan'] ?? '') === $filter_status) {
            $filtered_orders_list[] = $row_order;
        }
        if (($row_order['status_pesanan'] ?? '') !== 'Dibatalkan') {
            $sub = (float) ($row_order['total_harga'] ?? 0);
            $lay = (float) ($row_order['biaya_layanan'] ?? 0);
            $kom = (float) ($row_order['komisi_platform'] ?? 0);
            if ($kom <= 0 && (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05) > 0) {
                $kom = round($sub * (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05), 2);
            }
            $bersih = max($sub - $kom, 0.0);

            $rekap['jumlah_transaksi']++;
            $rekap['omzet_produk'] += $sub;
            $rekap['total_layanan'] += $lay;
            $rekap['total_komisi'] += $kom;
            $rekap['bersih_kebun'] += $bersih;
        }
    }
}

$komplain_rows = [];
$unanswered_count = 0;
$max_overdue_days = 0;

if (hydrolog_has_table($conn, 'komplain_pesanan')) {
    $select_dibuat_kp = $has_dibuat_kp ? 'kp.dibuat_pada' : 'NOW()';
    $select_hari_kp = $has_dibuat_kp ? 'TIMESTAMPDIFF(DAY, kp.dibuat_pada, NOW())' : '0';
    $order_by_kp = $has_dibuat_kp
        ? "ORDER BY FIELD(kp.status_komplain, 'Menunggu Tanggapan', 'Diproses', 'Selesai'), kp.dibuat_pada DESC"
        : "ORDER BY FIELD(kp.status_komplain, 'Menunggu Tanggapan', 'Diproses', 'Selesai'), kp.id_komplain DESC";

    if ($is_admin) {
        $query_komplain = "SELECT kp.id_komplain, kp.id_penjualan, kp.id_pelanggan, kp.kategori, kp.deskripsi, kp.status_komplain,
                                  " . ($has_tanggapan_kp ? 'kp.tanggapan_penjual' : "'' AS tanggapan_penjual") . ",
                                  {$select_dibuat_kp} AS dibuat_pada,
                                  {$select_hari_kp} AS hari_terlewat,
                                  COALESCE(pel.nama_pelanggan, 'Pelanggan') AS nama_pelanggan,
                                  COALESCE(pel.kontak, '-') AS kontak,
                                  COALESCE(pel.alamat, 'Alamat belum diisi') AS alamat,
                                  COALESCE(GROUP_CONCAT(DISTINCT {$kebun_expr} ORDER BY {$kebun_expr} SEPARATOR ', '), 'Kebun') AS nama_kebun
                           FROM komplain_pesanan kp
                           LEFT JOIN pelanggan pel ON pel.id_pelanggan = kp.id_pelanggan
                           LEFT JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
                           LEFT JOIN panen p ON p.id_panen = dp.id_panen
                           LEFT JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                           LEFT JOIN instalasi ON instalasi.id_instalasi = bt.id_instalasi
                           LEFT JOIN users ON users.id_user = instalasi.id_user
                           GROUP BY kp.id_komplain
                           {$order_by_kp}";
    } else {
        $query_komplain = "SELECT kp.id_komplain, kp.id_penjualan, kp.id_pelanggan, kp.kategori, kp.deskripsi, kp.status_komplain,
                                  " . ($has_tanggapan_kp ? 'kp.tanggapan_penjual' : "'' AS tanggapan_penjual") . ",
                                  {$select_dibuat_kp} AS dibuat_pada,
                                  {$select_hari_kp} AS hari_terlewat,
                                  COALESCE(pel.nama_pelanggan, 'Pelanggan') AS nama_pelanggan,
                                  COALESCE(pel.kontak, '-') AS kontak,
                                  COALESCE(pel.alamat, 'Alamat belum diisi') AS alamat,
                                  COALESCE(GROUP_CONCAT(DISTINCT {$kebun_expr} ORDER BY {$kebun_expr} SEPARATOR ', '), 'Kebun') AS nama_kebun
                           FROM komplain_pesanan kp
                           JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
                           JOIN panen p ON p.id_panen = dp.id_panen
                           JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                           JOIN instalasi ON instalasi.id_instalasi = bt.id_instalasi AND instalasi.id_user = {$id_user_login}
                           LEFT JOIN users ON users.id_user = instalasi.id_user
                           LEFT JOIN pelanggan pel ON pel.id_pelanggan = kp.id_pelanggan
                           GROUP BY kp.id_komplain
                           {$order_by_kp}";
    }

    $komplain_result = mysqli_query($conn, $query_komplain);
    if ($komplain_result) {
        while ($kp_row = mysqli_fetch_assoc($komplain_result)) {
            $komplain_rows[] = $kp_row;
            if (($kp_row['status_komplain'] ?? '') === 'Menunggu Tanggapan') {
                $unanswered_count++;
                $days = max(0, (int) ($kp_row['hari_terlewat'] ?? 0));
                if ($days > $max_overdue_days) {
                    $max_overdue_days = $days;
                }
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
    <title>Pesanan, Laporan &amp; Komplain - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header" data-role="<?= htmlspecialchars((string) ($_SESSION['role'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
                <span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars((string) ($_SESSION['nama'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars(ucfirst((string) ($_SESSION['role'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php if (function_exists('render_app_navigation')) { render_app_navigation(basename($_SERVER['PHP_SELF'])); } ?>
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
            <div class="dashboard-intro-actions">
                <button type="button" class="dashboard-primary-action" style="border:0; cursor:pointer;" onclick="window.print();">Cetak Laporan</button>
            </div>
        </section>

        <?php if (!$is_admin && $status_petani !== 'mitra_aktif'): ?>
            <article class="dashboard-panel customer-empty">
                <h2>Akun Belum Berstatus Mitra Penjual</h2>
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
                <div class="dashboard-section-heading" style="margin-bottom:14px;">
                    <div>
                        <h2>Laporan Monetisasi</h2>
                        <p>Rekap transaksi aktif di luar status Dibatalkan.</p>
                    </div>
                </div>
                <section class="dashboard-stats">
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
                        <div class="data-table-wrap" style="margin-bottom:0; border:0; box-shadow:none;">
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
                                        $is_batal = ($row_rekap['status_pesanan'] ?? '') === 'Dibatalkan';
                                        $sub_r = $is_batal ? 0.0 : (float) ($row_rekap['total_harga'] ?? 0);
                                        $lay_r = $is_batal ? 0.0 : (float) ($row_rekap['biaya_layanan'] ?? 0);
                                        $kom_r = $is_batal ? 0.0 : (float) ($row_rekap['komisi_platform'] ?? 0);
                                        if (!$is_batal && $kom_r <= 0 && (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05) > 0) {
                                            $kom_r = round($sub_r * (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05), 2);
                                        }
                                        $kolom_akhir = $is_admin ? ($lay_r + $kom_r) : max($sub_r - $kom_r, 0.0);
                                        $tgl_raw = (string) ($row_rekap['tanggal'] ?? '');
                                        $tgl_fmt = $tgl_raw !== '' && strtotime($tgl_raw) !== false ? date('d/m/Y', strtotime($tgl_raw)) : '-';
                                        ?>
                                        <tr>
                                            <td><strong>#<?= (int) ($row_rekap['id_penjualan'] ?? 0); ?></strong> · <?= htmlspecialchars((string) ($row_rekap['nama_pelanggan'] ?? 'Pelanggan'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($tgl_fmt, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><span class="table-status <?= ($row_rekap['status_pesanan'] ?? '') === 'Selesai' ? 'is-complete' : ($is_batal ? 'is-warning' : ''); ?>"><?= htmlspecialchars((string) ($row_rekap['status_pesanan'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></span></td>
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

            <section style="margin-bottom:28px;">
                <div class="dashboard-section-heading" style="margin-bottom:14px;">
                    <div>
                        <h2>Pusat Komplain Pelanggan (<?= count($komplain_rows); ?>)</h2>
                        <p>Pantau dan tanggapi keluhan pelanggan terkait kesegaran atau pengiriman pesanan.</p>
                    </div>
                </div>
                <?php if (empty($komplain_rows)): ?>
                    <article class="dashboard-panel customer-empty">
                        <h3>Tidak Ada Komplain Aktif</h3>
                        <p>Belum ada keluhan yang dikirimkan pelanggan untuk pesanan kebun Anda.</p>
                    </article>
                <?php else: ?>
                    <div class="admin-order-list">
                        <?php foreach ($komplain_rows as $kp): ?>
                            <?php
                            $days_kp = max(0, (int) ($kp['hari_terlewat'] ?? 0));
                            $kp_tgl_raw = (string) ($kp['dibuat_pada'] ?? '');
                            $kp_tgl_fmt = $kp_tgl_raw !== '' && strtotime($kp_tgl_raw) !== false ? date('d/m/Y H:i', strtotime($kp_tgl_raw)) : '-';
                            ?>
                            <article class="dashboard-panel" style="border-left: 5px solid <?= ($kp['status_komplain'] ?? '') === 'Selesai' ? '#10b981' : '#ef4444'; ?>;">
                                <div class="dashboard-panel-heading">
                                    <div>
                                        <h3>Komplain #<?= (int) ($kp['id_komplain'] ?? 0); ?> · Pesanan #<?= (int) ($kp['id_penjualan'] ?? 0); ?> · <?= htmlspecialchars((string) ($kp['nama_pelanggan'] ?? 'Pelanggan'), ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <p><strong>Kebun:</strong> <?= htmlspecialchars((string) ($kp['nama_kebun'] ?? 'Kebun'), ENT_QUOTES, 'UTF-8'); ?> · <strong>Kontak &amp; Alamat:</strong> <?= htmlspecialchars((string) (($kp['kontak'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars((string) (($kp['alamat'] ?? '') ?: 'Alamat belum diisi'), ENT_QUOTES, 'UTF-8'); ?></p>
                                        <p><strong>Kategori:</strong> <?= htmlspecialchars((string) ($kp['kategori'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($kp_tgl_fmt, ENT_QUOTES, 'UTF-8'); ?> (<?= $days_kp; ?> hari lalu)</p>
                                    </div>
                                    <span class="status-badge"><?= htmlspecialchars((string) ($kp['status_komplain'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <div class="admin-order-body">
                                    <p style="margin:0 0 12px 0;"><strong>Keluhan:</strong> <?= htmlspecialchars((string) ($kp['deskripsi'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></p>

                                    <?php if (!$is_admin): ?>
                                        <form method="post" class="order-update-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="id_komplain" value="<?= (int) ($kp['id_komplain'] ?? 0); ?>">
                                            <div class="order-form-grid">
                                                <label>Status Penanganan
                                                    <select name="status_komplain">
                                                        <?php foreach ($komplain_status_options as $opt): ?>
                                                            <option value="<?= $opt; ?>" <?= ($kp['status_komplain'] ?? '') === $opt ? 'selected' : ''; ?>><?= $opt; ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label style="grid-column: span 3;">Tanggapan / Solusi Kebun
                                                    <input type="text" name="tanggapan_penjual" value="<?= htmlspecialchars((string) ($kp['tanggapan_penjual'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Tulis tanggapan atau solusi dari pihak kebun...">
                                                </label>
                                            </div>
                                            <button class="form-submit" type="submit" name="tanggapi_komplain" value="1">Kirim Tanggapan</button>
                                        </form>
                                    <?php else: ?>
                                        <p style="margin:0; font-size:13px; color:#5a6b61;">
                                            <strong>Tanggapan Kebun Saat Ini:</strong> <?= htmlspecialchars((string) ((($kp['tanggapan_penjual'] ?? '') ?: 'Belum ada tanggapan dari kebun')), ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div class="dashboard-section-heading" style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; margin-bottom:16px;">
                <div>
                    <?php if ($is_admin && $has_tabel_pembayaran): ?>
            <?php
            $bayar_result = mysqli_query($conn, "SELECT pb.id_pembayaran, pb.id_penjualan, pb.metode_pembayaran, pb.nominal_bayar, pb.bukti_bayar, pb.dibayar_pada, pel.nama_pelanggan FROM pembayaran pb JOIN penjualan pj ON pj.id_penjualan = pb.id_penjualan LEFT JOIN pelanggan pel ON pel.id_pelanggan = pj.id_pelanggan WHERE pb.status_bayar = 'Menunggu Verifikasi' ORDER BY pb.dibayar_pada ASC");
            $bayar_rows = $bayar_result ? mysqli_fetch_all($bayar_result, MYSQLI_ASSOC) : [];
            ?>
            <section style="margin-bottom:28px;" aria-label="Verifikasi pembayaran">
                <h2>Verifikasi Pembayaran (<?= count($bayar_rows); ?>)</h2>
                <?php if (!$bayar_rows): ?>
                    <article class="dashboard-panel customer-empty">
                        <h3>Tidak ada pembayaran menunggu verifikasi</h3>
                        <p>Bukti pembayaran dari pelanggan akan muncul di sini untuk diperiksa.</p>
                    </article>
                <?php else: ?>
                    <div class="admin-order-list">
                        <?php foreach ($bayar_rows as $pb): ?>
                            <article class="dashboard-panel" style="padding:18px 20px; border-left:5px solid #f8b927;">
                                <h3 style="margin:0 0 6px;">Pembayaran #<?= (int) $pb['id_pembayaran']; ?> · Pesanan #<?= (int) $pb['id_penjualan']; ?> · <?= htmlspecialchars((string) ($pb['nama_pelanggan'] ?? 'Pelanggan'), ENT_QUOTES, 'UTF-8'); ?></h3>
                                <p style="margin:0 0 6px;">Nominal <strong>Rp <?= number_format((float) $pb['nominal_bayar'], 0, ',', '.'); ?></strong> · <?= htmlspecialchars((string) $pb['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?> · Dibayar <?= $pb['dibayar_pada'] ? date('d/m/Y H:i', strtotime($pb['dibayar_pada'])) : '-'; ?></p>
                                <?php if (!empty($pb['bukti_bayar'])): ?>
                                    <p style="margin:0 0 6px;"><a href="../assets/images/bukti_bayar/<?= htmlspecialchars((string) $pb['bukti_bayar'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Lihat Bukti Pembayaran</a></p>
                                <?php endif; ?>
                                <form method="post" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_pembayaran" value="<?= (int) $pb['id_pembayaran']; ?>">
                                    <button class="form-submit" type="submit" name="keputusan" value="Lunas">Setujui (Lunas)</button>
                                    <button class="remove-sale-line" type="submit" name="keputusan" value="Gagal">Tolak Pembayaran</button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <h2>Daftar Pesanan Masuk (<?= count($filtered_orders_list); ?>)</h2>
                    <p>Perbarui status pesanan, kurir pengiriman, dan nomor resi untuk pelanggan.</p>
                </div>
                <form method="get" class="catalog-toolbar" style="margin:0;">
                    <div class="catalog-sort">
                        <select name="status" aria-label="Filter status pesanan" onchange="this.form.submit()">
                            <option value="">Semua Status (<?= count($orders_list); ?>)</option>
                            <?php foreach ($status_options as $opt_st): ?>
                                <option value="<?= htmlspecialchars($opt_st, ENT_QUOTES, 'UTF-8'); ?>" <?= $filter_status === $opt_st ? 'selected' : ''; ?>><?= htmlspecialchars($opt_st, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

            <?php if (empty($filtered_orders_list)): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum Ada Pesanan<?= $filter_status !== '' ? ' dengan Status ' . htmlspecialchars($filter_status, ENT_QUOTES, 'UTF-8') : ''; ?></h3>
                    <p>Transaksi hasil panen akan muncul di halaman ini saat pelanggan melakukan pemesanan.</p>
                </article>
            <?php else: ?>
                <section class="admin-order-list" aria-label="Daftar pesanan">
                    <?php foreach ($filtered_orders_list as $order): ?>
                        <?php
                        $subtotal_produk = (float) ($order['total_harga'] ?? 0);
                        $komisi = (float) ($order['komisi_platform'] ?? 0);
                        if ($komisi <= 0 && (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05) > 0) {
                            $komisi = round($subtotal_produk * (defined('PERSEN_KOMISI_PLATFORM') ? PERSEN_KOMISI_PLATFORM : 0.05), 2);
                        }
                        $biaya_layanan = (float) ($order['biaya_layanan'] ?? 0);
                        $pendapatan_bersih_petani = max($subtotal_produk - $komisi, 0);
                        $ord_tgl_raw = (string) ($order['tanggal'] ?? '');
                        $ord_tgl_fmt = $ord_tgl_raw !== '' && strtotime($ord_tgl_raw) !== false ? date('d/m/Y H:i', strtotime($ord_tgl_raw)) : '-';
                        $upd_tgl_raw = (string) ($order['diperbarui_pada'] ?? '');
                        $upd_tgl_fmt = $upd_tgl_raw !== '' && strtotime($upd_tgl_raw) !== false ? date('d/m/Y H:i', strtotime($upd_tgl_raw)) : '-';
                        ?>
                        <article class="dashboard-panel admin-order-card">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h2>Pesanan #<?= (int) ($order['id_penjualan'] ?? 0); ?> · <?= htmlspecialchars((string) ($order['nama_pelanggan'] ?? 'Pelanggan'), ENT_QUOTES, 'UTF-8'); ?></h2>
                                    <p><?= htmlspecialchars($ord_tgl_fmt, ENT_QUOTES, 'UTF-8'); ?> · <?= number_format((float) ($order['total_berat'] ?? 0), 2, ',', '.'); ?> kg · Kebun: <strong><?= htmlspecialchars((string) (($order['kebun_asal'] ?? '') ?: 'Kebun Utama'), ENT_QUOTES, 'UTF-8'); ?></strong></p>
                                    <p><strong>Kontak &amp; Alamat Pembeli:</strong> <?= htmlspecialchars((string) (($order['kontak'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars((string) (($order['alamat'] ?? '') ?: 'Alamat belum diisi'), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p><strong>Pembayaran:</strong> <?= htmlspecialchars((string) ($order['status_pembayaran'] ?? 'Belum Dibayar'), ENT_QUOTES, 'UTF-8'); ?></p>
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
                                <p><strong>Produk:</strong> <?= htmlspecialchars((string) (($order['produk'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="admin-order-updated">Terakhir diperbarui <?= htmlspecialchars($upd_tgl_fmt, ENT_QUOTES, 'UTF-8'); ?></p>
                                <form method="post" class="order-update-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_penjualan" value="<?= (int) ($order['id_penjualan'] ?? 0); ?>">
                                    <div class="order-form-grid">
                                        <label>Status Pesanan
                                            <select name="status_pesanan" required>
                                                <?php foreach ($status_options as $status_option): ?>
                                                    <option value="<?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>" <?= ($order['status_pesanan'] ?? '') === $status_option ? 'selected' : ''; ?>>
                                                        <?= htmlspecialchars($status_option, ENT_QUOTES, 'UTF-8'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label>Kurir Pengiriman
                                            <input type="text" name="kurir_pengiriman" maxlength="100" value="<?= htmlspecialchars((string) ($order['kurir_pengiriman'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: Kurir kebun / JNE">
                                        </label>
                                        <label>Nomor Resi
                                            <input type="text" name="nomor_resi" maxlength="100" value="<?= htmlspecialchars((string) ($order['nomor_resi'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Masukkan nomor resi">
                                        </label>
                                        <label>Catatan Pengiriman
                                            <input type="text" name="catatan_pengiriman" maxlength="255" value="<?= htmlspecialchars((string) ($order['catatan_pengiriman'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Opsional">
                                        </label>
                                    </div>
                                    <button class="form-submit" type="submit" name="update_pesanan" value="1">Simpan Pembaruan</button>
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