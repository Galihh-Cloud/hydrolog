<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;
$status_labels = pelanggan_status_labels();

pelanggan_ensure_csrf();
$profile = pelanggan_require_profile($conn, $id_user);
$id_pelanggan = (int) $profile['id_pelanggan'];

$order_error = '';
$order_notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_pesan') {
    $order_notice = 'Pesanan Anda berhasil dibuat dan langsung diproses oleh kebun!';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_diterima') {
    $order_notice = 'Pesanan berhasil dikonfirmasi diterima. Jika terdapat kendala kualitas, Anda kini dapat mengajukan komplain.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_komplain') {
    $order_notice = 'Komplain pesanan berhasil dikirim ke kebun penjual untuk ditindaklanjuti.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['konfirmasi_diterima'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_penjualan_terima = (int) ($_POST['id_penjualan'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_penjualan_terima < 1) {
        $order_error = 'Pesanan tidak valid.';
    } else {
        $updated = false;
        mysqli_begin_transaction($conn);
        try {
            $stmt_terima = mysqli_prepare(
                $conn,
                "UPDATE penjualan SET status_pesanan = 'Diterima' WHERE id_penjualan = ? AND id_pelanggan = ? AND status_pesanan = 'Dikirim'"
            );
            mysqli_stmt_bind_param($stmt_terima, 'ii', $id_penjualan_terima, $id_pelanggan);
            mysqli_stmt_execute($stmt_terima);
            $updated = mysqli_stmt_affected_rows($stmt_terima) === 1;
            mysqli_stmt_close($stmt_terima);

            if ($updated) {
                $cek_metode = mysqli_prepare(
                    $conn,
                    "SELECT pb.id_pembayaran, pb.metode_pembayaran FROM pembayaran pb
                     JOIN penjualan pj ON pj.id_penjualan = pb.id_penjualan
                     WHERE pb.id_penjualan = ? AND pj.id_pelanggan = ?
                     ORDER BY pb.id_pembayaran DESC LIMIT 1"
                );
                mysqli_stmt_bind_param($cek_metode, 'ii', $id_penjualan_terima, $id_pelanggan);
                mysqli_stmt_execute($cek_metode);
                $pay_row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek_metode));
                mysqli_stmt_close($cek_metode);

                if ($pay_row && ($pay_row['metode_pembayaran'] ?? '') === 'COD - Bayar di Tempat') {
                    $up_pay = mysqli_prepare($conn, "UPDATE pembayaran SET status_bayar = 'Lunas', dibayar_pada = NOW(), diverifikasi_pada = NOW() WHERE id_pembayaran = ?");
                    mysqli_stmt_bind_param($up_pay, 'i', $pay_row['id_pembayaran']);
                    mysqli_stmt_execute($up_pay);
                    mysqli_stmt_close($up_pay);
                    $up_sale = mysqli_prepare($conn, "UPDATE penjualan SET status_pembayaran = 'Lunas' WHERE id_penjualan = ? AND id_pelanggan = ?");
                    mysqli_stmt_bind_param($up_sale, 'ii', $id_penjualan_terima, $id_pelanggan);
                    mysqli_stmt_execute($up_sale);
                    mysqli_stmt_close($up_sale);
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal konfirmasi penerimaan: ' . $exception->getMessage());
            $updated = false;
        }

        if ($updated) {
            header('Location: pelanggan_pesanan.php?pesan=berhasil_diterima');
            exit;
        }
        $order_error = 'Pesanan tidak dapat dikonfirmasi diterima karena statusnya bukan Dikirim.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_komplain'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_penjualan_komplain = (int) ($_POST['id_penjualan'] ?? 0);
    $kategori_pilihan = trim((string) ($_POST['kategori'] ?? ''));
    $kategori_custom = trim((string) ($_POST['kategori_custom'] ?? ''));
    $kategori_komplain = $kategori_pilihan === '__custom__' ? $kategori_custom : $kategori_pilihan;
    $deskripsi_komplain = trim((string) ($_POST['deskripsi'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_penjualan_komplain < 1 || $kategori_komplain === '' || $deskripsi_komplain === '') {
        $order_error = 'Kategori dan kronologi komplain wajib diisi lengkap.';
    } else {
        $cek_pesanan = mysqli_prepare($conn, 'SELECT status_pesanan FROM penjualan WHERE id_penjualan = ? AND id_pelanggan = ?');
        mysqli_stmt_bind_param($cek_pesanan, 'ii', $id_penjualan_komplain, $id_pelanggan);
        mysqli_stmt_execute($cek_pesanan);
        $pesanan_row = mysqli_fetch_assoc(mysqli_stmt_get_result($cek_pesanan));
        mysqli_stmt_close($cek_pesanan);

        if (!$pesanan_row) {
            $order_error = 'Pesanan tidak ditemukan.';
        } elseif ($pesanan_row['status_pesanan'] !== 'Diterima') {
            $order_error = 'Komplain hanya dapat diajukan setelah pesanan berstatus Diterima.';
        } else {
            $ins_komplain = mysqli_prepare($conn, 'INSERT INTO komplain_pesanan (id_penjualan, id_pelanggan, kategori, deskripsi) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($ins_komplain, 'iiss', $id_penjualan_komplain, $id_pelanggan, $kategori_komplain, $deskripsi_komplain);
            mysqli_stmt_execute($ins_komplain);
            mysqli_stmt_close($ins_komplain);
            header('Location: pelanggan_pesanan.php?pesan=berhasil_komplain');
            exit;
        }
    }
}

$order_data = pelanggan_fetch_orders($conn, $id_user, $biaya_admin_kg);
$orders = $order_data['orders'];

$komplain_by_order = [];
$stmt_komplain = mysqli_prepare($conn, 'SELECT * FROM komplain_pesanan WHERE id_pelanggan = ? ORDER BY dibuat_pada DESC');
mysqli_stmt_bind_param($stmt_komplain, 'i', $id_pelanggan);
mysqli_stmt_execute($stmt_komplain);
$q_komplain = mysqli_stmt_get_result($stmt_komplain);
if ($q_komplain) {
    while ($k = mysqli_fetch_assoc($q_komplain)) {
        $komplain_by_order[(int) $k['id_penjualan']][] = $k;
    }
}
mysqli_stmt_close($stmt_komplain);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan &amp; Komplain - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Transaksi &amp; Layanan</span>
                <h1>Status Pesanan &amp; Pusat Komplain</h1>
                <p>Pantau proses pengiriman atau ajukan komplain langsung ke kebun penjual jika kualitas hasil panen tidak sesuai.</p>
            </div>
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="pelanggan_katalog.php">Pesan Hasil Panen</a>
            </div>
        </section>

        <section class="customer-section" aria-labelledby="orders-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="orders-title">Daftar Pesanan Anda</h2>
                    <p>Informasi kurir, nomor resi, dan riwayat komplain setiap transaksi.</p>
                </div>
            </div>

            <?php if ($order_error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($order_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php elseif ($order_notice): ?>
                <p class="form-message is-success" role="status"><?= htmlspecialchars($order_notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <?php if (!$orders): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum Ada Pesanan</h3>
                    <p>Status pesanan dan informasi pengiriman akan muncul di sini setelah Anda membuat pesanan.</p>
                </article>
            <?php else: ?>
                <div class="customer-order-list">
                    <?php foreach ($orders as $id_penjualan => $order): ?>
                        <?php
                        $status_class = $status_labels[$order['status']] ?? 'is-processing';
                        $label_kebun = !empty($order['kebun_list']) ? implode(', ', $order['kebun_list']) : 'Kebun';
                        ?>
                        <article class="dashboard-panel customer-order">
                            <div class="dashboard-panel-heading customer-order-heading">
                                <div>
                                    <h3>Pesanan #<?= (int) $id_penjualan; ?> · <?= htmlspecialchars($label_kebun, ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <p><?= date('d/m/Y H:i', strtotime($order['tanggal'])); ?> · <?= number_format($order['berat'], 2, ',', '.'); ?> kg</p>
                                </div>
                                <strong class="customer-order-total">Rp <?= number_format($order['total'], 0, ',', '.'); ?></strong>
                            </div>
                            <div class="customer-shipping-details">
                                <span class="table-status <?= $status_class; ?>"><?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <p><strong>Kurir:</strong> <?= htmlspecialchars($order['kurir'] ?: 'Menunggu penugasan kurir', ENT_QUOTES, 'UTF-8'); ?></p>
                                <p><strong>Nomor Resi:</strong> <?= htmlspecialchars($order['resi'] ?: 'Belum tersedia', ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php if ($order['catatan']): ?>
                                    <p><strong>Catatan:</strong> <?= htmlspecialchars($order['catatan'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                                <small>Pembaruan terakhir <?= date('d/m/Y H:i', strtotime($order['diperbarui_pada'])); ?></small>
                            </div>

                            <?php if (!empty($komplain_by_order[$id_penjualan])): ?>
                                <div class="customer-complaint-history">
                                    <strong>Riwayat Komplain Pesanan Ini</strong>
                                    <?php foreach ($komplain_by_order[$id_penjualan] as $kp): ?>
                                        <div class="customer-complaint-card <?= $kp['status_komplain'] === 'Selesai' ? 'is-resolved' : 'is-open'; ?>">
                                            <div class="customer-complaint-heading">
                                                <strong><?= htmlspecialchars($kp['kategori'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="status-badge"><?= htmlspecialchars($kp['status_komplain'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </div>
                                            <p class="customer-complaint-description"><?= htmlspecialchars($kp['deskripsi'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            <div class="customer-complaint-response">
                                                <span>Tanggapan Kebun (<?= htmlspecialchars($label_kebun, ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                <?php if (!empty($kp['tanggapan_penjual'])): ?>
                                                    <p><?= htmlspecialchars($kp['tanggapan_penjual'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                <?php else: ?>
                                                    <p>Menunggu tanggapan dari pihak kebun.</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (($order['status_pembayaran'] ?? 'Belum Dibayar') !== 'Lunas' && $order['status'] !== 'Dibatalkan'): ?>
                                <div class="customer-order-confirm">
                                    <p>Status pembayaran: <strong><?= htmlspecialchars($order['status_pembayaran'] ?? 'Belum Dibayar', ENT_QUOTES, 'UTF-8'); ?></strong> — selesaikan pembayaran agar pesanan dapat diproses dan dikirim.</p>
                                    <a href="pelanggan_pembayaran.php?id_penjualan=<?= (int) $id_penjualan; ?>" class="dashboard-primary-action">Bayar Sekarang</a>
                                </div>
                            <?php endif; ?>

                            <?php if ($order['status'] === 'Dikirim'): ?>
                                <div class="customer-order-confirm">
                                    <p>Pesanan sedang dalam pengiriman. Konfirmasi terima pesanan setelah paket sampai untuk dapat mengajukan komplain bila ada kendala.</p>
                                    <form method="post" onsubmit="return confirm('Konfirmasi bahwa pesanan #<?= (int) $id_penjualan; ?> sudah Anda terima?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_penjualan" value="<?= (int) $id_penjualan; ?>">
                                        <button type="submit" name="konfirmasi_diterima" value="1" class="form-submit customer-confirm-btn">Pesanan Diterima</button>
                                    </form>
                                </div>
                            <?php elseif ($order['status'] === 'Diterima'): ?>
                                <details class="customer-complaint-details">
                                    <summary>Ajukan Komplain Pesanan #<?= (int) $id_penjualan; ?></summary>
                                    <form method="post" class="customer-complaint-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_penjualan" value="<?= (int) $id_penjualan; ?>">
                                        <label>Kategori Masalah
                                            <select name="kategori" class="customer-complaint-category" required>
                                                <option value="Sayur layu / rusak saat diterima">Sayur layu / rusak saat diterima</option>
                                                <option value="Berat kurang / tidak sesuai pesanan">Berat kurang / tidak sesuai pesanan</option>
                                                <option value="Salah jenis sayuran / grade">Salah jenis sayuran / grade</option>
                                                <option value="Kendala pengiriman kurir">Kendala pengiriman kurir</option>
                                                <option value="__custom__">Lainnya — tulis kategori sendiri</option>
                                            </select>
                                        </label>
                                        <label class="customer-custom-category" hidden>Kategori Custom
                                            <input type="text" name="kategori_custom" maxlength="100" placeholder="Contoh: Kemasan bocor">
                                        </label>
                                        <label>Deskripsi Keluhan
                                            <textarea name="deskripsi" rows="3" required placeholder="Jelaskan kondisi produk yang diterima..."></textarea>
                                        </label>
                                        <button type="submit" name="kirim_komplain" value="1" class="form-submit customer-complaint-submit">Kirim Komplain ke Kebun</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        document.querySelectorAll('select[name="kategori"]').forEach(function (select) {
            select.addEventListener('change', function () {
                const customCategory = this.closest('form').querySelector('.customer-custom-category');
                const customInput = customCategory ? customCategory.querySelector('input[name="kategori_custom"]') : null;
                if (this.value === '__custom__') {
                    if (customCategory) customCategory.hidden = false;
                    if (customInput) customInput.required = true;
                } else {
                    if (customCategory) customCategory.hidden = true;
                    if (customInput) {
                        customInput.required = false;
                        customInput.value = '';
                    }
                }
            });
        });
    </script>
</body>
</html>