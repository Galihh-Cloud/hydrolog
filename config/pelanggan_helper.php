<?php
declare(strict_types=1);

/**
 * Ensure CSRF token exists in session.
 */
function pelanggan_ensure_csrf(): void
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * Return status badge CSS classes keyed by order status.
 */
function pelanggan_status_labels(): array
{
    return [
        'Diproses' => 'is-processing',
        'Dikemas' => 'is-packed',
        'Dikirim' => 'is-shipped',
        'Diterima' => 'is-complete',
        'Selesai' => 'is-complete',
        'Dibatalkan' => 'is-cancelled',
    ];
}

/**
 * Fetch authenticated customer profile joined with user account.
 */
function pelanggan_require_profile(mysqli $conn, int $id_user): array
{
    $statement = mysqli_prepare(
        $conn,
        'SELECT pelanggan.id_pelanggan, pelanggan.nama_pelanggan, pelanggan.kontak, pelanggan.alamat, pelanggan.jenis, users.username
         FROM pelanggan
         JOIN users ON users.id_user = pelanggan.id_user
         WHERE pelanggan.id_user = ?'
    );
    mysqli_stmt_bind_param($statement, 'i', $id_user);
    mysqli_stmt_execute($statement);
    $profile = mysqli_fetch_assoc(mysqli_stmt_get_result($statement));
    mysqli_stmt_close($statement);

    if (!$profile) {
        die('Profil pelanggan untuk akun ini belum terhubung. Hubungi admin kebun.');
    }

    return $profile;
}

/**
 * Fetch all orders and line items for a customer account.
 *
 * @return array{orders: array<int, array<string, mixed>>, item_count: int}
 */
function pelanggan_fetch_orders(mysqli $conn, int $id_user, float $biaya_admin_kg): array
{
    $query = "SELECT penjualan.id_penjualan, penjualan.tanggal, penjualan.status_pesanan,
                     penjualan.kurir_pengiriman, penjualan.nomor_resi, penjualan.catatan_pengiriman,
                     penjualan.biaya_layanan, penjualan.status_pembayaran, penjualan.diperbarui_pada, detail_penjualan.berat_kg, detail_penjualan.harga_per_kg,
                     panen.tgl_panen, panen.grade, batch_tanam.id_batch, tanaman.nama_tanaman,
                     COALESCE(users.nama_kebun, users.nama, 'Kebun') AS nama_kebun
              FROM pelanggan
              JOIN penjualan ON penjualan.id_pelanggan = pelanggan.id_pelanggan
              JOIN detail_penjualan ON detail_penjualan.id_penjualan = penjualan.id_penjualan
              JOIN panen ON panen.id_panen = detail_penjualan.id_panen
              JOIN batch_tanam ON batch_tanam.id_batch = panen.id_batch
              JOIN tanaman ON tanaman.id_tanaman = batch_tanam.id_tanaman
              JOIN instalasi ON instalasi.id_instalasi = batch_tanam.id_instalasi
              LEFT JOIN users ON users.id_user = instalasi.id_user
              WHERE pelanggan.id_user = ?
              ORDER BY penjualan.tanggal DESC, penjualan.id_penjualan DESC, panen.tgl_panen DESC";
    $statement = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($statement, 'i', $id_user);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);

    $orders = [];
    $item_count = 0;
    while ($row = mysqli_fetch_assoc($result)) {
        $id_penjualan = (int) $row['id_penjualan'];
        if (!isset($orders[$id_penjualan])) {
            $orders[$id_penjualan] = [
                'tanggal' => $row['tanggal'],
                'status' => $row['status_pesanan'],
                'status_pembayaran' => $row['status_pembayaran'] ?? 'Belum Dibayar',
                'kurir' => $row['kurir_pengiriman'],
                'resi' => $row['nomor_resi'],
                'catatan' => $row['catatan_pengiriman'],
                'biaya_layanan' => (float) $row['biaya_layanan'],
                'diperbarui_pada' => $row['diperbarui_pada'],
                'total' => (float) $row['biaya_layanan'],
                'berat' => 0,
                'kebun_list' => [],
                'items' => [],
            ];
        }

        if (!empty($row['nama_kebun']) && !in_array($row['nama_kebun'], $orders[$id_penjualan]['kebun_list'], true)) {
            $orders[$id_penjualan]['kebun_list'][] = $row['nama_kebun'];
        }

        $subtotal = (float) $row['berat_kg'] * (float) $row['harga_per_kg'];
        $orders[$id_penjualan]['total'] += $subtotal;
        $orders[$id_penjualan]['berat'] += (float) $row['berat_kg'];
        $row['harga_tampil_kg'] = (float) $row['harga_per_kg'] + $biaya_admin_kg;
        $row['subtotal'] = $subtotal;
        $orders[$id_penjualan]['items'][] = $row;
        $item_count++;
    }
    mysqli_stmt_close($statement);

    return [
        'orders' => $orders,
        'item_count' => $item_count,
    ];
}

/**
 * Render the shared customer portal header and navigation sidebar.
 */
function pelanggan_render_header(string $current_page): void
{
    ?>
    <header class="app-header" data-role="pelanggan">
        <div class="header-inner">
            <a class="brand" href="pelanggan.php">
                <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
                <span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · Pelanggan</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation($current_page); ?>
    </header>
    <?php
}