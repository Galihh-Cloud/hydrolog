<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
pelanggan_ensure_csrf();
$profile = pelanggan_require_profile($conn, $id_user);
$id_pelanggan = (int) $profile['id_pelanggan'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;
$persen_komisi = (float) PERSEN_KOMISI_PLATFORM;

$metode_options = [
    'Transfer Bank (BCA / BRI / BSI)' => 'Transfer bank ke rekening HydroLog (BCA / BRI / BSI).',
    'QRIS' => 'Pindai kode QRIS pada halaman pembayaran berikutnya.',
    'E-Wallet (DANA / GoPay / ShopeePay)' => 'Kirim ke nomor e-wallet HydroLog pada halaman pembayaran berikutnya.',
    'COD - Bayar di Tempat' => 'Bayar tunai kepada kurir ketika barang diterima.',
];

$id_panen = isset($_GET['id_panen']) ? (int) $_GET['id_panen'] : (isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0);
$berat_awal = isset($_REQUEST['berat_kg']) ? (float) $_REQUEST['berat_kg'] : 1.0;
if ($berat_awal <= 0) {
    $berat_awal = 1.0;
}
$order_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_checkout'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $berat_kg = isset($_POST['berat_kg']) ? (float) $_POST['berat_kg'] : 0;
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_panen < 1 || $berat_kg <= 0 || !array_key_exists($metode, $metode_options)) {
        $order_error = 'Pilih produk, jumlah berat (kg), dan metode pembayaran yang valid.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $lot_statement = mysqli_prepare(
                $conn,
                'SELECT p.berat_kg, p.harga_per_kg, u.status_akun, i.id_user AS id_penjual
                 FROM panen p
                 JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                 JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                 LEFT JOIN users u ON u.id_user = i.id_user
                 WHERE p.id_panen = ? FOR UPDATE'
            );
            mysqli_stmt_bind_param($lot_statement, 'i', $id_panen);
            mysqli_stmt_execute($lot_statement);
            $lot = mysqli_fetch_assoc(mysqli_stmt_get_result($lot_statement));
            mysqli_stmt_close($lot_statement);

            if (!$lot || (float) $lot['harga_per_kg'] <= 0) {
                throw new DomainException('Produk tidak ditemukan atau harga belum tersedia.');
            }
            if (!empty($lot['status_akun']) && $lot['status_akun'] !== 'mitra_aktif') {
                throw new DomainException('Produk dari kebun ini sedang tidak tersedia untuk dipesan.');
            }

            $sold_statement = mysqli_prepare(
                $conn,
                "SELECT COALESCE(SUM(d.berat_kg), 0) AS terjual
                 FROM detail_penjualan d
                 JOIN penjualan p ON p.id_penjualan = d.id_penjualan
                 WHERE d.id_panen = ? AND p.status_pesanan <> 'Dibatalkan'"
            );
            mysqli_stmt_bind_param($sold_statement, 'i', $id_panen);
            mysqli_stmt_execute($sold_statement);
            $sold = mysqli_fetch_assoc(mysqli_stmt_get_result($sold_statement));
            mysqli_stmt_close($sold_statement);

            $available = (float) $lot['berat_kg'] - (float) ($sold['terjual'] ?? 0);
            if ($berat_kg > $available + 0.00001) {
                throw new DomainException('Jumlah pesanan melebihi sisa stok yang tersedia (' . number_format($available, 2, ',', '.') . ' kg).');
            }

            $harga_dasar = (float) $lot['harga_per_kg'];
            $subtotal = $berat_kg * $harga_dasar;
            $biaya_layanan = round($berat_kg * $biaya_admin_kg, 2);
            $komisi = round($subtotal * $persen_komisi, 2);
            $total_bayar = round($subtotal + $biaya_layanan, 2);
            $id_penjual = isset($lot['id_penjual']) && $lot['id_penjual'] !== null ? (string) $lot['id_penjual'] : null;
            $batas_bayar = $metode === 'COD - Bayar di Tempat' ? null : date('Y-m-d H:i:s', strtotime('+24 hours'));

            $sale_statement = mysqli_prepare(
                $conn,
                "INSERT INTO penjualan (tanggal, status_pesanan, status_pembayaran, biaya_layanan, komisi_platform, id_pelanggan, id_user)
                 VALUES (NOW(), 'Diproses', 'Belum Dibayar', ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param($sale_statement, 'ddis', $biaya_layanan, $komisi, $id_pelanggan, $id_penjual);
            mysqli_stmt_execute($sale_statement);
            $id_penjualan_baru = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($sale_statement);

            $detail_statement = mysqli_prepare($conn, 'INSERT INTO detail_penjualan (id_penjualan, id_panen, berat_kg, harga_per_kg) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($detail_statement, 'iidd', $id_penjualan_baru, $id_panen, $berat_kg, $harga_dasar);
            mysqli_stmt_execute($detail_statement);
            mysqli_stmt_close($detail_statement);

            $pay_statement = mysqli_prepare(
                $conn,
                "INSERT INTO pembayaran (id_penjualan, metode_pembayaran, nominal_bayar, status_bayar, batas_bayar, nomor_referensi)
                 VALUES (?, ?, ?, 'Belum Dibayar', ?, ?)"
            );
            $nomor_ref = 'HDL-' . $id_penjualan_baru . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
            mysqli_stmt_bind_param($pay_statement, 'isdss', $id_penjualan_baru, $metode, $total_bayar, $batas_bayar, $nomor_ref);
            mysqli_stmt_execute($pay_statement);
            mysqli_stmt_close($pay_statement);

            mysqli_commit($conn);
            header('Location: pelanggan_pembayaran.php?id_penjualan=' . $id_penjualan_baru);
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $order_error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat checkout: ' . $exception->getMessage());
            $order_error = 'Checkout belum berhasil diproses. Silakan coba kembali.';
        }
    }
    $berat_awal = $berat_kg;
}

$lot_stmt = mysqli_prepare(
    $conn,
    "SELECT panen.id_panen, panen.tgl_panen, panen.grade, panen.berat_kg, panen.harga_per_kg,
            tanaman.nama_tanaman, tanaman.gambar,
            users.nama_kebun, users.nama AS nama_petani, users.paket_langganan
     FROM panen
     JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
     JOIN tanaman     ON tanaman.id_tanaman = batch_tanam.id_tanaman
     JOIN instalasi   ON instalasi.id_instalasi = batch_tanam.id_instalasi
     LEFT JOIN users  ON users.id_user = instalasi.id_user
     WHERE panen.id_panen = ? LIMIT 1"
);
mysqli_stmt_bind_param($lot_stmt, 'i', $id_panen);
mysqli_stmt_execute($lot_stmt);
$product = mysqli_fetch_assoc(mysqli_stmt_get_result($lot_stmt));
mysqli_stmt_close($lot_stmt);

if ($product) {
    // Stok dihitung sebagai query terpisah: hindari derived-table JOIN dalam prepared statement.
    $sold_stmt = mysqli_prepare(
        $conn,
        "SELECT COALESCE(SUM(d.berat_kg), 0) AS terjual
         FROM detail_penjualan d
         JOIN penjualan p ON p.id_penjualan = d.id_penjualan
         WHERE d.id_panen = ? AND p.status_pesanan <> 'Dibatalkan'"
    );
    mysqli_stmt_bind_param($sold_stmt, 'i', $id_panen);
    mysqli_stmt_execute($sold_stmt);
    $sold_row = mysqli_fetch_assoc(mysqli_stmt_get_result($sold_stmt));
    mysqli_stmt_close($sold_stmt);
    $product['berat_terjual'] = (float) ($sold_row['terjual'] ?? 0);
    $product['stok_tersedia'] = max(0.0, (float) $product['berat_kg'] - $product['berat_terjual']);
}

$stok_tersedia = $product ? (float) $product['stok_tersedia'] : 0;
$harga_dasar = $product ? (float) $product['harga_per_kg'] : 0;
$berat_awal = min($berat_awal, $stok_tersedia > 0 ? $stok_tersedia : 1.0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <style>
        .co-panel { background:#fff; border:1px solid #e1e9e5; border-radius:16px; box-shadow:0 10px 26px rgb(16 57 45 / 5%); padding:20px 22px; margin-bottom:18px; }
        .co-panel h3 { margin:0 0 14px; color:#10392d; font-size:17px; }
        .co-panel label { display:block; color:#52635c; font-size:11px; font-weight:700; margin:12px 0 6px; }
        .co-panel input[type="number"], .co-panel input[type="text"] { width:100%; min-height:44px; padding:10px 13px; border:1px solid #d5e0dc; border-radius:9px; background:#fff; font:inherit; }
        .co-metode { display:flex; gap:12px; align-items:flex-start; padding:13px 14px; border:1px solid #e1e9e5; border-radius:12px; margin-bottom:10px; cursor:pointer; }
        .co-metode input { margin-top:3px; accent-color:#10392d; }
        .co-metode strong { color:#10392d; font-size:13px; display:block; }
        .co-metode small { color:#71817a; font-size:11px; }
        .co-ringkas-row { display:flex; justify-content:space-between; padding:7px 0; border-bottom:1px solid #edf2ef; font-size:13px; }
        .co-ringkas-row.total { border-bottom:0; font-weight:800; color:#10392d; font-size:16px; }
        .co-thumb { width:100%; max-width:420px; height:180px; object-fit:cover; border-radius:12px; border:1px solid #dce8e2; display:block; margin-bottom:12px; }
    </style>
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Checkout</span>
                <h1>Periksa Pesanan &amp; Pembayaran</h1>
                <p>Periksa alamat pengiriman, jumlah produk, metode pembayaran, dan total yang harus dibayar sebelum pesanan dibuat.</p>
            </div>
            <a class="dashboard-primary-action" href="pelanggan_katalog.php">Kembali ke Katalog</a>
        </section>

        <?php if ($order_error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($order_error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <?php if (!$product): ?>
            <article class="dashboard-panel customer-empty">
                <h3>Produk tidak ditemukan</h3>
                <p>Lot panen ini tidak tersedia. Kembali ke katalog dan pilih produk lain.</p>
            </article>
        <?php else: ?>
            <form method="post" id="checkoutForm" data-harga-dasar="<?= htmlspecialchars((string) $harga_dasar, ENT_QUOTES, 'UTF-8'); ?>" data-layanan-kg="<?= htmlspecialchars((string) $biaya_admin_kg, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id_panen" value="<?= (int) $product['id_panen']; ?>">

                <section class="co-panel">
                    <h3>Alamat Pengiriman</h3>
                    <p style="margin:0;"><strong><?= htmlspecialchars($profile['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    · <?= htmlspecialchars($profile['kontak'] ?: 'Kontak belum diisi', ENT_QUOTES, 'UTF-8'); ?></p>
                    <p style="margin:6px 0 0; color:#52635c;"><?= htmlspecialchars($profile['alamat'] ?: 'Alamat belum diisi — lengkapi di halaman Profil sebelum memesan.', ENT_QUOTES, 'UTF-8'); ?></p>
                    <p style="margin:6px 0 0;"><a href="pelanggan_profil.php">Ubah alamat di Profil</a></p>
                </section>

                <section class="co-panel">
                    <h3>Produk yang Dibeli</h3>
                    <?php if (!empty($product['gambar'])): ?>
                        <img class="co-thumb" src="../assets/images/tanaman/<?= htmlspecialchars($product['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php endif; ?>
                    <p style="margin:0;"><strong><?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></strong>
                    · Lot #<?= (int) $product['id_panen']; ?></p>
                    <p style="margin:4px 0 0; color:#52635c;">
                        <?= htmlspecialchars($product['nama_kebun'] ?: ($product['nama_petani'] ?: 'Kebun Utama HydroLog'), ENT_QUOTES, 'UTF-8'); ?>
                        <?php if (($product['paket_langganan'] ?? '') === 'pro'): ?> · <span class="customer-pro-badge">★ Mitra Unggul</span><?php endif; ?>
                        <br><?= htmlspecialchars($product['grade'] ?: 'Grade standar', ENT_QUOTES, 'UTF-8'); ?> · Panen <?= date('d/m/Y', strtotime($product['tgl_panen'])); ?>
                        · Harga dasar Rp <?= number_format($harga_dasar, 0, ',', '.'); ?>/kg
                        · Stok tersedia <?= number_format($stok_tersedia, 2, ',', '.'); ?> kg
                    </p>
                    <label for="berat_kg">Jumlah (kg)</label>
                    <input type="number" id="berat_kg" name="berat_kg" min="0.1" max="<?= htmlspecialchars((string) $stok_tersedia, ENT_QUOTES, 'UTF-8'); ?>" step="0.1" value="<?= htmlspecialchars(rtrim(rtrim(number_format($berat_awal, 2, '.', ''), '0'), '.'), ENT_QUOTES, 'UTF-8'); ?>" required>
                </section>

                <section class="co-panel">
                    <h3>Metode Pembayaran</h3>
                    <?php foreach ($metode_options as $metode => $keterangan): ?>
                        <label class="co-metode">
                            <input type="radio" name="metode_pembayaran" value="<?= htmlspecialchars($metode, ENT_QUOTES, 'UTF-8'); ?>" <?= $metode === 'Transfer Bank (BCA / BRI / BSI)' ? 'checked' : ''; ?>>
                            <span><strong><?= htmlspecialchars($metode, ENT_QUOTES, 'UTF-8'); ?></strong><small><?= htmlspecialchars($keterangan, ENT_QUOTES, 'UTF-8'); ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </section>

                <section class="co-panel">
                    <h3>Ringkasan Pembayaran</h3>
                    <div class="co-ringkas-row"><span>Subtotal produk</span><strong id="ringkasanSubtotal">Rp 0</strong></div>
                    <div class="co-ringkas-row"><span>Biaya layanan platform</span><strong id="ringkasanLayanan">Rp 0</strong></div>
                    <div class="co-ringkas-row"><span>Ongkos kirim</span><strong>Diatur kurir saat pengiriman</strong></div>
                    <div class="co-ringkas-row total"><span>Total yang Dibayar</span><strong id="ringkasanTotal">Rp 0</strong></div>
                    <p style="margin:10px 0 0; color:#71817a; font-size:11px;">Komisi platform 5% dipotong dari bagian petani dan tidak menambah total bayar pelanggan.</p>
                </section>

                <button type="submit" name="buat_checkout" value="1" class="form-submit" style="width:100%;">Buat Pesanan &amp; Bayar</button>
            </form>
        <?php endif; ?>
    </main>

    <script>
        (function () {
            var form = document.getElementById('checkoutForm');
            if (!form) return;
            var harga = parseFloat(form.dataset.hargaDasar || '0');
            var layananKg = parseFloat(form.dataset.layananKg || '0');
            var qty = document.getElementById('berat_kg');
            function rupiah(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
            function hitung() {
                var q = parseFloat(qty.value || '0');
                var subtotal = q > 0 ? q * harga : 0;
                var layanan = q > 0 ? q * layananKg : 0;
                document.getElementById('ringkasanSubtotal').textContent = rupiah(subtotal);
                document.getElementById('ringkasanLayanan').textContent = rupiah(layanan);
                document.getElementById('ringkasanTotal').textContent = rupiah(subtotal + layanan);
            }
            qty.addEventListener('input', hitung);
            hitung();
        })();
    </script>
</body>
</html>
