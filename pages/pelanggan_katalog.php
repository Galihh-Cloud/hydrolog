<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;
$persen_komisi = (float) PERSEN_KOMISI_PLATFORM;

pelanggan_ensure_csrf();
$profile = pelanggan_require_profile($conn, $id_user);
$id_pelanggan = (int) $profile['id_pelanggan'];

$order_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_pesanan_mandiri'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $id_panen = isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0;
    $berat_kg = isset($_POST['berat_kg']) ? (float) $_POST['berat_kg'] : 0;

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $order_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_panen < 1 || $berat_kg <= 0) {
        $order_error = 'Masukkan jumlah berat pembelian (kg) yang valid.';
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

            $sold_statement = mysqli_prepare($conn, 'SELECT COALESCE(SUM(berat_kg), 0) AS terjual FROM detail_penjualan WHERE id_panen = ?');
            mysqli_stmt_bind_param($sold_statement, 'i', $id_panen);
            mysqli_stmt_execute($sold_statement);
            $sold = mysqli_fetch_assoc(mysqli_stmt_get_result($sold_statement)) ?: ['terjual' => 0];
            mysqli_stmt_close($sold_statement);

            $available = (float) $lot['berat_kg'] - (float) $sold['terjual'];
            if ($berat_kg > $available + 0.00001) {
                throw new DomainException('Jumlah pesanan melebihi sisa stok yang tersedia (' . number_format($available, 2, ',', '.') . ' kg).');
            }

            $harga_dasar_petani = (float) $lot['harga_per_kg'];
            $subtotal_petani = $berat_kg * $harga_dasar_petani;
            $biaya_layanan = round($berat_kg * $biaya_admin_kg, 2);
            $komisi_platform = round($subtotal_petani * $persen_komisi, 2);

            $id_penjual = isset($lot['id_penjual']) && $lot['id_penjual'] !== null ? (string) $lot['id_penjual'] : null;
            $sale_statement = mysqli_prepare($conn, "INSERT INTO penjualan (tanggal, status_pesanan, biaya_layanan, komisi_platform, id_pelanggan, id_user) VALUES (NOW(), 'Diproses', ?, ?, ?, ?)");
            mysqli_stmt_bind_param($sale_statement, 'ddis', $biaya_layanan, $komisi_platform, $id_pelanggan, $id_penjual);
            mysqli_stmt_execute($sale_statement);
            $id_penjualan_baru = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($sale_statement);

            $detail_statement = mysqli_prepare($conn, 'INSERT INTO detail_penjualan (id_penjualan, id_panen, berat_kg, harga_per_kg) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($detail_statement, 'iidd', $id_penjualan_baru, $id_panen, $berat_kg, $harga_dasar_petani);
            mysqli_stmt_execute($detail_statement);
            mysqli_stmt_close($detail_statement);

            mysqli_commit($conn);
            header('Location: pelanggan_pesanan.php?pesan=berhasil_pesan');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $order_error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat pesanan pelanggan: ' . $exception->getMessage());
            $order_error = 'Pesanan belum berhasil diproses. Silakan coba kembali.';
        }
    }
}

$catalog_query = "SELECT panen.id_panen, panen.tgl_panen, panen.grade, panen.berat_kg, panen.harga_per_kg,
                         tanaman.nama_tanaman, tanaman.gambar,
                         users.nama_kebun, users.nama AS nama_petani, users.paket_langganan,
                         COALESCE(sold.berat_terjual, 0) AS berat_terjual,
                         GREATEST(panen.berat_kg - COALESCE(sold.berat_terjual, 0), 0) AS stok_tersedia
                  FROM panen
                  JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
                  JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
                  JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
                  LEFT JOIN users ON users.id_user = instalasi.id_user
                  LEFT JOIN (
                      SELECT id_panen, SUM(berat_kg) AS berat_terjual
                      FROM detail_penjualan
                      GROUP BY id_panen
                  ) AS sold ON sold.id_panen = panen.id_panen
                  WHERE instalasi.id_user IS NULL OR users.status_akun = 'mitra_aktif'
                  ORDER BY (stok_tersedia > 0) DESC, (users.paket_langganan = 'pro') DESC, panen.tgl_panen DESC, panen.id_panen DESC";
$catalog = mysqli_query($conn, $catalog_query);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Hasil Panen - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Belanja Segar</span>
                <h1>Katalog Hasil Panen</h1>
                <p>Pilih produk panen yang tersedia dan masukkan berat (kg) untuk langsung membuat pesanan (harga sudah termasuk biaya layanan platform).</p>
            </div>
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="pelanggan_pesanan.php">Lihat Pesanan Saya</a>
            </div>
        </section>

        <section class="customer-section" aria-labelledby="catalog-title">
            <div class="dashboard-section-heading">
                <div>
                    <span class="section-kicker">Produk Tersedia</span>
                    <h2 id="catalog-title">Daftar Hasil Panen Mitra</h2>
                    <p>Cari tanaman atau urutkan berdasarkan nama maupun harga terendah.</p>
                </div>
                <div class="catalog-toolbar" role="search">
                    <label class="catalog-search">
                        <span aria-hidden="true">⌕</span>
                        <input type="search" id="catalog-search-input" placeholder="Cari tanaman..." autocomplete="off">
                    </label>
                    <label class="catalog-sort">
                        <span class="sr-only">Urutkan katalog</span>
                        <select id="catalog-sort-select" aria-label="Urutkan katalog">
                            <option value="default">Urutkan</option>
                            <option value="name">Nama A–Z</option>
                            <option value="price-low">Harga Terendah</option>
                        </select>
                    </label>
                </div>
            </div>

            <?php if ($order_error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($order_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <?php if (mysqli_num_rows($catalog) === 0): ?>
                <article class="dashboard-panel customer-empty">
                    <h3>Belum Ada Produk Panen</h3>
                    <p>Produk akan muncul di katalog setelah hasil panen dicatat oleh mitra kebun aktif.</p>
                </article>
            <?php else: ?>
                <div class="customer-product-grid">
                    <?php $idx = 0; ?>
                    <?php while ($product = mysqli_fetch_assoc($catalog)): ?>
                        <?php
                        $available = (float) $product['stok_tersedia'];
                        $base_price = (float) $product['harga_per_kg'];
                        $display_price = $base_price > 0 ? ($base_price + $biaya_admin_kg) : 0;
                        $can_order = ($available > 0 && $display_price > 0);
                        $is_pro_seller = ($product['paket_langganan'] ?? 'gratis') === 'pro';
                        ?>
                        <article class="dashboard-panel customer-product" data-order="<?= $idx++; ?>" data-name="<?= htmlspecialchars(strtolower($product['nama_tanaman']), ENT_QUOTES, 'UTF-8'); ?>" data-price="<?= $display_price > 0 ? (int) $display_price : 0; ?>">
                            <div class="customer-product-media">
                                <?php if (!empty($product['gambar'])): ?>
                                    <img src="../assets/images/tanaman/<?= htmlspecialchars($product['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                    <span class="customer-product-placeholder" aria-hidden="true">♧</span>
                                <?php endif; ?>
                            </div>
                            <div class="customer-product-topline">
                                <span class="table-status <?= $available > 0 ? 'is-complete' : 'is-unavailable'; ?>">
                                    <?= $available > 0 ? 'Tersedia' : 'Stok Habis'; ?>
                                </span>
                                <span class="customer-product-lot">Panen #<?= (int) $product['id_panen']; ?></span>
                            </div>
                            <h3><?= htmlspecialchars($product['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="customer-seller">
                                <span aria-hidden="true">♧</span>
                                <?= htmlspecialchars($product['nama_kebun'] ?: ($product['nama_petani'] ?: 'Kebun Utama HydroLog'), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($is_pro_seller): ?>
                                    <span class="customer-pro-badge">★ Mitra Unggul</span>
                                <?php endif; ?>
                            </p>
                            <p><?= htmlspecialchars($product['grade'] ?: 'Grade Standar', ENT_QUOTES, 'UTF-8'); ?> · Panen <?= date('d/m/Y', strtotime($product['tgl_panen'])); ?></p>
                            <dl class="customer-product-details">
                                <div><dt>Stok Tersedia</dt><dd><?= number_format($available, 2, ',', '.'); ?> kg</dd></div>
                                <div>
                                    <dt>Harga</dt>
                                    <dd>
                                        <?php if ($display_price > 0): ?>
                                            Rp <?= number_format($display_price, 0, ',', '.'); ?> / kg
                                        <?php else: ?>
                                            Belum ditentukan
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>

                            <?php if ($can_order): ?>
                                <form method="post" class="customer-order-form" data-price="<?= htmlspecialchars((string) $display_price, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_panen" value="<?= (int) $product['id_panen']; ?>">
                                    <div class="customer-order-row">
                                        <label>Jumlah (kg)
                                            <input type="number" name="berat_kg" min="0.1" max="<?= htmlspecialchars((string) $available, ENT_QUOTES, 'UTF-8'); ?>" step="0.1" value="1" required>
                                        </label>
                                        <div class="customer-order-subtotal">
                                            <span>Total Pembayaran</span>
                                            <strong>Rp <?= number_format($display_price, 0, ',', '.'); ?></strong>
                                        </div>
                                    </div>
                                    <button type="submit" name="buat_pesanan_mandiri" value="1" class="form-submit customer-order-btn">Pesan Sekarang</button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="customer-order-btn" disabled><?= $available > 0 ? 'Hubungi Kebun' : 'Stok Habis'; ?></button>
                            <?php endif; ?>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        document.querySelectorAll('.customer-order-form').forEach(function (form) {
            const price = parseFloat(form.dataset.price || '0');
            const input = form.querySelector('input[name="berat_kg"]');
            const totalEl = form.querySelector('.customer-order-subtotal strong');
            if (input && totalEl) {
                input.addEventListener('input', function () {
                    const qty = parseFloat(input.value || '0');
                    const total = qty > 0 ? Math.round(qty * price) : 0;
                    totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
                });
            }
        });

        document.addEventListener('DOMContentLoaded', function () {
            const catalogGrid = document.querySelector('.customer-product-grid');
            const catalogSearch = document.getElementById('catalog-search-input');
            const catalogSort = document.getElementById('catalog-sort-select');

            if (catalogGrid && catalogSearch) {
                const filterCatalog = function () {
                    const query = catalogSearch.value.trim().toLowerCase();
                    let visibleCount = 0;

                    catalogGrid.querySelectorAll('.customer-product').forEach(function (card) {
                        const matches = !query || (card.dataset.name || '').includes(query);
                        card.hidden = !matches;
                        if (matches) visibleCount += 1;
                    });

                    let emptyState = catalogGrid.querySelector('.catalog-no-results');
                    if (visibleCount === 0) {
                        if (!emptyState) {
                            emptyState = document.createElement('div');
                            emptyState.className = 'catalog-no-results';
                            emptyState.innerHTML = '<strong>Produk tidak ditemukan</strong><span>Coba kata kunci tanaman yang berbeda.</span>';
                            catalogGrid.appendChild(emptyState);
                        }
                        emptyState.hidden = false;
                    } else if (emptyState) {
                        emptyState.hidden = true;
                    }
                };

                catalogSearch.addEventListener('input', filterCatalog);

                if (catalogSort) {
                    catalogSort.addEventListener('change', function () {
                        const cards = Array.from(catalogGrid.querySelectorAll('.customer-product'));
                        if (catalogSort.value === 'name') {
                            cards.sort(function (a, b) { return (a.dataset.name || '').localeCompare(b.dataset.name || ''); });
                        } else if (catalogSort.value === 'price-low') {
                            cards.sort(function (a, b) { return (parseInt(a.dataset.price || '0', 10) - parseInt(b.dataset.price || '0', 10)); });
                        } else {
                            cards.sort(function (a, b) { return (parseInt(a.dataset.order || '0', 10) - parseInt(b.dataset.order || '0', 10)); });
                        }

                        cards.forEach(function (card) { catalogGrid.appendChild(card); });
                    });
                }
            }
        });
    </script>
</body>
</html>