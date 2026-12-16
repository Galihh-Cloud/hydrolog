<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
pelanggan_ensure_csrf();
$profile = pelanggan_require_profile($conn, $id_user);
$id_pelanggan = (int) $profile['id_pelanggan'];

$id_penjualan = isset($_GET['id_penjualan']) ? (int) $_GET['id_penjualan'] : 0;
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'terkirim') {
    $notice = 'Bukti pembayaran terkirim. Menunggu verifikasi admin.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_upload') {
    $notice = 'Bukti pembayaran berhasil diunggah. Menunggu verifikasi admin.';
}
$pay_error = '';

$order_stmt = mysqli_prepare(
    $conn,
    'SELECT p.id_penjualan, p.tanggal, p.status_pesanan, p.status_pembayaran,
            p.biaya_layanan, p.komisi_platform, p.kurir_pengiriman, p.nomor_resi
     FROM penjualan p WHERE p.id_penjualan = ? AND p.id_pelanggan = ? LIMIT 1'
);
mysqli_stmt_bind_param($order_stmt, 'ii', $id_penjualan, $id_pelanggan);
mysqli_stmt_execute($order_stmt);
$order = mysqli_fetch_assoc(mysqli_stmt_get_result($order_stmt));
mysqli_stmt_close($order_stmt);

$items = [];
$subtotal = 0.0;
if ($order) {
    $item_stmt = mysqli_prepare(
        $conn,
        'SELECT d.berat_kg, d.harga_per_kg, p.grade, p.tgl_panen, t.nama_tanaman,
                COALESCE(u.nama_kebun, u.nama, \'Kebun\') AS nama_kebun
         FROM detail_penjualan d
         JOIN panen p ON p.id_panen = d.id_panen
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         LEFT JOIN users u ON u.id_user = i.id_user
         WHERE d.id_penjualan = ? ORDER BY d.id_panen ASC'
    );
    mysqli_stmt_bind_param($item_stmt, 'i', $id_penjualan);
    mysqli_stmt_execute($item_stmt);
    $item_result = mysqli_stmt_get_result($item_stmt);
    while ($row = mysqli_fetch_assoc($item_result)) {
        $row['subtotal'] = (float) $row['berat_kg'] * (float) $row['harga_per_kg'];
        $subtotal += $row['subtotal'];
        $items[] = $row;
    }
    mysqli_stmt_close($item_stmt);
}

if ($order) {
    $pay_stmt = mysqli_prepare($conn, 'SELECT * FROM pembayaran WHERE id_penjualan = ? ORDER BY id_pembayaran DESC LIMIT 1');
    mysqli_stmt_bind_param($pay_stmt, 'i', $id_penjualan);
    mysqli_stmt_execute($pay_stmt);
    $payment = mysqli_fetch_assoc(mysqli_stmt_get_result($pay_stmt));
    mysqli_stmt_close($pay_stmt);

    if ($payment && $payment['status_bayar'] === 'Belum Dibayar' && !empty($payment['batas_bayar'])
        && strtotime($payment['batas_bayar']) < time()) {
        mysqli_begin_transaction($conn);
        try {
            $up1 = mysqli_prepare($conn, "UPDATE pembayaran SET status_bayar = 'Kedaluwarsa' WHERE id_pembayaran = ? AND status_bayar = 'Belum Dibayar'");
            mysqli_stmt_bind_param($up1, 'i', $payment['id_pembayaran']);
            mysqli_stmt_execute($up1);
            mysqli_stmt_close($up1);
            $up2 = mysqli_prepare($conn, "UPDATE penjualan SET status_pembayaran = 'Kedaluwarsa', status_pesanan = 'Dibatalkan' WHERE id_penjualan = ? AND id_pelanggan = ?");
            mysqli_stmt_bind_param($up2, 'ii', $id_penjualan, $id_pelanggan);
            mysqli_stmt_execute($up2);
            mysqli_stmt_close($up2);
            mysqli_commit($conn);
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
        }
        header('Location: pelanggan_pembayaran.php?id_penjualan=' . $id_penjualan);
        exit;
    }
} else {
    $payment = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unggah_bukti']) && $order && $payment) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $pay_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($payment['status_bayar'] !== 'Belum Dibayar' || ($payment['metode_pembayaran'] ?? '') === 'COD - Bayar di Tempat') {
        $pay_error = 'Pembayaran untuk pesanan ini tidak dapat diunggah pada status saat ini.';
    } elseif (!isset($_FILES['bukti_bayar']) || ($_FILES['bukti_bayar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $pay_error = 'Pilih berkas bukti pembayaran terlebih dahulu.';
    } else {
        $file = $_FILES['bukti_bayar'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if ($file['size'] > 2 * 1024 * 1024 || !in_array($ext, $allowed, true) || !getimagesize($file['tmp_name'])) {
            $pay_error = 'Bukti pembayaran harus berupa gambar JPG/PNG/WEBP maksimal 2 MB.';
        } else {
            $dir_bukti = __DIR__ . '/../assets/images/bukti_bayar/';
            if (!is_dir($dir_bukti)) {
                mkdir($dir_bukti, 0775, true);
            }
            $nama_file = 'bukti_' . $id_penjualan . '_' . time() . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], $dir_bukti . $nama_file)) {
                $pay_error = 'Bukti pembayaran gagal disimpan. Silakan coba kembali.';
            } else {
                mysqli_begin_transaction($conn);
                try {
                    $upd = mysqli_prepare(
                        $conn,
                        "UPDATE pembayaran SET status_bayar = 'Menunggu Verifikasi', bukti_bayar = ?, dibayar_pada = NOW()
                         WHERE id_pembayaran = ? AND status_bayar = 'Belum Dibayar'"
                    );
                    mysqli_stmt_bind_param($upd, 'si', $nama_file, $payment['id_pembayaran']);
                    mysqli_stmt_execute($upd);
                    $ok_pay = mysqli_stmt_affected_rows($upd) === 1;
                    mysqli_stmt_close($upd);
                    if (!$ok_pay) {
                        throw new DomainException('Status pembayaran sudah berubah.');
                    }
                    $upd2 = mysqli_prepare($conn, "UPDATE penjualan SET status_pembayaran = 'Menunggu Verifikasi' WHERE id_penjualan = ? AND id_pelanggan = ?");
                    mysqli_stmt_bind_param($upd2, 'ii', $id_penjualan, $id_pelanggan);
                    mysqli_stmt_execute($upd2);
                    mysqli_stmt_close($upd2);
                    mysqli_commit($conn);
                    header('Location: pelanggan_pembayaran.php?id_penjualan=' . $id_penjualan . '&pesan=berhasil_upload');
                    exit;
                } catch (Throwable $exception) {
                    mysqli_rollback($conn);
                    error_log('Gagal menyimpan bukti pembayaran: ' . $exception->getMessage());
                    $pay_error = 'Bukti pembayaran belum berhasil disimpan. Silakan coba kembali.';
                }
            }
        }
    }
}

$total_bayar = $payment ? (float) $payment['nominal_bayar'] : ($subtotal + (float) ($order['biaya_layanan'] ?? 0));
$sisa_waktu = '';
if ($payment && !empty($payment['batas_bayar']) && $payment['status_bayar'] === 'Belum Dibayar') {
    $selisih = strtotime($payment['batas_bayar']) - time();
    if ($selisih > 0) {
        $sisa_waktu = 'Sisa waktu bayar: ' . floor($selisih / 3600) . ' jam ' . floor(($selisih % 3600) / 60) . ' menit';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran Pesanan - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <style>
        .pay-panel { background:#fff; border:1px solid #e1e9e5; border-radius:16px; box-shadow:0 10px 26px rgb(16 57 45 / 5%); padding:20px 22px; margin-bottom:18px; }
        .pay-panel h3 { margin:0 0 14px; color:#10392d; font-size:17px; }
        .pay-row { display:flex; justify-content:space-between; padding:7px 0; border-bottom:1px solid #edf2ef; font-size:13px; }
        .pay-row.total { border-bottom:0; font-weight:800; color:#10392d; font-size:16px; }
        .pay-amount { font-size:28px; font-weight:800; color:#10392d; margin:4px 0 10px; }
        .pay-instruksi { background:#f2f7f4; border:1px solid #e7f0eb; border-radius:12px; padding:14px 16px; font-size:13px; }
        .pay-qr { border:2px dashed #205744; border-radius:14px; padding:26px 16px; text-align:center; color:#205744; font-weight:800; letter-spacing:2px; margin:12px 0; }
    </style>
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Pembayaran</span>
                <h1>Selesaikan Pembayaran</h1>
                <p>Periksa rincian pesanan lalu selesaikan pembayaran sesuai metode yang dipilih. Pesanan akan dikirim setelah pembayaran terverifikasi atau untuk COD setelah barang diterima.</p>
            </div>
            <a class="dashboard-primary-action" href="pelanggan_pesanan.php">Pesanan Saya</a>
        </section>

        <?php if ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <?php if ($pay_error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($pay_error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <?php if (!$order): ?>
            <article class="dashboard-panel customer-empty">
                <h3>Pesanan tidak ditemukan</h3>
                <p>Pesanan ini tidak ada atau bukan milik akun Anda.</p>
            </article>
        <?php else: ?>
            <section class="pay-panel">
                <h3>Rincian Pesanan #<?= (int) $order['id_penjualan']; ?></h3>
                <?php foreach ($items as $item): ?>
                    <div class="pay-row">
                        <span><?= htmlspecialchars($item['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($item['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?>
                        <br><small style="color:#71817a;"><?= htmlspecialchars($item['grade'] ?: 'Grade standar', ENT_QUOTES, 'UTF-8'); ?> · Panen <?= date('d/m/Y', strtotime($item['tgl_panen'])); ?> · <?= number_format((float) $item['berat_kg'], 2, ',', '.'); ?> kg × Rp <?= number_format((float) $item['harga_per_kg'], 0, ',', '.'); ?></small></span>
                        <strong>Rp <?= number_format($item['subtotal'], 0, ',', '.'); ?></strong>
                    </div>
                <?php endforeach; ?>
                <div class="pay-row"><span>Subtotal produk</span><strong>Rp <?= number_format($subtotal, 0, ',', '.'); ?></strong></div>
                <div class="pay-row"><span>Biaya layanan platform</span><strong>Rp <?= number_format((float) $order['biaya_layanan'], 0, ',', '.'); ?></strong></div>
                <div class="pay-row total"><span>Total yang Dibayar</span><strong>Rp <?= number_format($total_bayar, 0, ',', '.'); ?></strong></div>
                <p style="margin:10px 0 0;">
                    Status pesanan: <span class="table-status"><?= htmlspecialchars($order['status_pesanan'], ENT_QUOTES, 'UTF-8'); ?></span>
                    Status pembayaran: <span class="table-status <?= ($payment['status_bayar'] ?? $order['status_pembayaran']) === 'Lunas' ? 'is-complete' : ''; ?>"><?= htmlspecialchars($payment['status_bayar'] ?? $order['status_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></span>
                </p>
            </section>

            <?php if (!$payment): ?>
                <section class="pay-panel">
                    <h3>Pembayaran</h3>
                    <p>Pesanan lama yang dibuat sebelum fitur pembayaran tidak memiliki catatan pembayaran. Status pembayarannya dianggap mengikuti status pesanan.</p>
                </section>
            <?php elseif ($payment['status_bayar'] === 'Lunas'): ?>
                <section class="pay-panel">
                    <h3>Pembayaran Lunas</h3>
                    <p class="pay-instruksi">Pembayaran sebesar <strong>Rp <?= number_format((float) $payment['nominal_bayar'], 0, ',', '.'); ?></strong> sudah tercatat lunas. Pesanan dapat diproses dan dikirim oleh kebun.</p>
                </section>
            <?php elseif ($payment['status_bayar'] === 'Menunggu Verifikasi'): ?>
                <section class="pay-panel">
                    <h3>Menunggu Verifikasi Admin</h3>
                    <p class="pay-instruksi">Bukti pembayaran Anda sudah diterima dan sedang diperiksa admin. Mohon tunggu hingga status pembayaran berubah menjadi Lunas.</p>
                    <?php if (!empty($payment['bukti_bayar'])): ?>
                        <p style="margin:12px 0 0;"><img src="../assets/images/bukti_bayar/<?= htmlspecialchars($payment['bukti_bayar'], ENT_QUOTES, 'UTF-8'); ?>" alt="Bukti pembayaran" style="max-width:320px; border-radius:12px; border:1px solid #e1e9e5;"></p>
                    <?php endif; ?>
                </section>
            <?php elseif ($payment['status_bayar'] === 'Kedaluwarsa' || $payment['status_bayar'] === 'Gagal'): ?>
                <section class="pay-panel">
                    <h3>Pembayaran <?= htmlspecialchars($payment['status_bayar'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p class="pay-instruksi">Pembayaran untuk pesanan ini tidak berlaku lagi dan pesanan dibatalkan. Silakan kembali ke katalog untuk membuat pesanan baru.</p>
                </section>
            <?php elseif (($payment['metode_pembayaran'] ?? '') === 'COD - Bayar di Tempat'): ?>
                <section class="pay-panel">
                    <h3>Bayar di Tempat (COD)</h3>
                    <p class="pay-amount">Rp <?= number_format((float) $payment['nominal_bayar'], 0, ',', '.'); ?></p>
                    <p class="pay-instruksi">Siapkan pembayaran tunai sebesar total di atas kepada kurir ketika barang diterima. Setelah Anda menekan <strong>Pesanan Diterima</strong>, status pembayaran akan berubah menjadi Lunas.</p>
                </section>
            <?php else: ?>
                <section class="pay-panel">
                    <h3>Instruksi Pembayaran — <?= htmlspecialchars($payment['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p class="pay-amount">Rp <?= number_format((float) $payment['nominal_bayar'], 0, ',', '.'); ?></p>
                    <?php if (!empty($payment['batas_bayar'])): ?>
                        <p style="margin:0 0 10px; color:#946200; font-weight:700;">Batas bayar: <?= date('d/m/Y H:i', strtotime($payment['batas_bayar'])); ?> WIB<?= $sisa_waktu ? ' · ' . htmlspecialchars($sisa_waktu, ENT_QUOTES, 'UTF-8') : ''; ?></p>
                    <?php endif; ?>
                    <?php if (strpos($payment['metode_pembayaran'], 'Transfer Bank') === 0): ?>
                        <p class="pay-instruksi">Transfer tepat sampai nominal di atas ke rekening HydroLog (BCA / BRI / BSI) yang ditampilkan admin pada komunikasi resmi, lalu unggah bukti transfer di bawah ini. Referensi pembayaran: <strong><?= htmlspecialchars($payment['nomor_referensi'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong></p>
                    <?php elseif ($payment['metode_pembayaran'] === 'QRIS'): ?>
                        <div class="pay-qr">KODE QRIS DEMO<br><small style="letter-spacing:0;">Pindai dengan aplikasi pembayaran apa pun (simulasi demo)</small></div>
                        <p class="pay-instruksi">Referensi pembayaran: <strong><?= htmlspecialchars($payment['nomor_referensi'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>. Setelah membayar, unggah bukti tangkapan layar di bawah ini.</p>
                    <?php else: ?>
                        <p class="pay-instruksi">Kirim pembayaran ke e-wallet HydroLog, lalu unggah bukti pembayaran di bawah ini. Referensi pembayaran: <strong><?= htmlspecialchars($payment['nomor_referensi'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong></p>
                    <?php endif; ?>

                    <form method="post" enctype="multipart/form-data" style="margin-top:16px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <label for="bukti_bayar" style="font-weight:700; color:#52635c; font-size:12px;">Unggah Bukti Pembayaran (JPG/PNG/WEBP, maks 2 MB)</label>
                        <input type="file" id="bukti_bayar" name="bukti_bayar" accept="image/png,image/jpeg,image/webp" required style="display:block; margin:8px 0 14px;">
                        <button type="submit" name="unggah_bukti" value="1" class="form-submit" style="width:100%;">Kirim Bukti Pembayaran</button>
                    </form>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
