<?php
require_once '../auth/role_guard.php';
require_roles(['petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

$id_user = (int) $_SESSION['id_user'];
$harga_pro = defined('HARGA_PAKET_PRO_BULANAN') ? (int) HARGA_PAKET_PRO_BULANAN : 49000;

$stmt_user = mysqli_prepare($conn, 'SELECT nama, nama_kebun, alamat_kebun, kontak, paket_langganan, pro_berlaku_hingga FROM users WHERE id_user = ?');
mysqli_stmt_bind_param($stmt_user, 'i', $id_user);
mysqli_stmt_execute($stmt_user);
$profil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_user)) ?: [];
mysqli_stmt_close($stmt_user);

$paket_langganan = $profil['paket_langganan'] ?? 'gratis';
$pro_berlaku = $profil['pro_berlaku_hingga'] ?? null;
$is_pro = ($paket_langganan === 'pro' && (empty($pro_berlaku) || $pro_berlaku >= date('Y-m-d')));

$bulan_pilih = isset($_GET['bulan']) ? (int) $_GET['bulan'] : (int) date('m');
$tahun_pilih = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
if ($bulan_pilih < 1 || $bulan_pilih > 12) $bulan_pilih = (int) date('m');
if ($tahun_pilih < 2020 || $tahun_pilih > 2100) $tahun_pilih = (int) date('Y');

$nama_bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$rekap_panen = [];
$total_panen_kg = 0.0;
$total_penjualan_kotor = 0.0;

if ($is_pro) {
    try {
        $sql_panen = "
            SELECT p.*, b.kode_batch, t.nama_tanaman
            FROM panen p
            LEFT JOIN batch b ON p.id_batch = b.id_batch
            LEFT JOIN tanaman t ON b.id_tanaman = t.id_tanaman
            WHERE b.id_user = ?
              AND MONTH(p.tanggal_panen) = ?
              AND YEAR(p.tanggal_panen) = ?
            ORDER BY p.tanggal_panen ASC
        ";
        $stmt_p = mysqli_prepare($conn, $sql_panen);
        if ($stmt_p) {
            mysqli_stmt_bind_param($stmt_p, 'iii', $id_user, $bulan_pilih, $tahun_pilih);
            mysqli_stmt_execute($stmt_p);
            $res_p = mysqli_stmt_get_result($stmt_p);
            while ($row = mysqli_fetch_assoc($res_p)) {
                $berat = (float) ($row['berat_kg'] ?? $row['jumlah_panen'] ?? 0);
                $harga = (float) ($row['harga_per_kg'] ?? $row['harga_dasar'] ?? 0);
                $row['_berat'] = $berat;
                $row['_harga'] = $harga;
                $rekap_panen[] = $row;
                $total_panen_kg += $berat;
                $total_penjualan_kotor += ($berat * $harga);
            }
            mysqli_stmt_close($stmt_p);
        }
    } catch (Throwable $e) {
        $rekap_panen = [];
    }
}

$potongan_komisi = $total_penjualan_kotor * 0.05;
$pendapatan_bersih = $total_penjualan_kotor - $potongan_komisi;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Bulanan - HydroLog</title>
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

    <main class="page-content">
        <section class="dashboard-intro no-print">
            <div>
                <span class="eyebrow">Laporan &amp; Analitik Kebun</span>
                <h1>Laporan Budidaya &amp; Penjualan Bulanan</h1>
                <p>Ringkasan hasil panen, ketertelusuran batch, dan rekap keuangan kebun per periode.</p>
            </div>
            <div class="dashboard-intro-actions">
                <?php if ($is_pro): ?>
                    <button type="button" class="dashboard-primary-action" onclick="window.print()">Cetak / Simpan PDF</button>
                <?php else: ?>
                    <a class="dashboard-primary-action" href="profil_petani.php#paket-pro">Upgrade ke Paket Pro</a>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!$is_pro): ?>
            <section class="pro-feature-card" aria-label="Fitur Eksklusif Paket Pro">
                <div class="pro-feature-header">
                    <div>
                        <span class="pro-badge-pill">Paket Mitra Pro · Rp <?= number_format($harga_pro, 0, ',', '.'); ?> / Bulan</span>
                        <h2>Fitur Eksklusif Paket Pro</h2>
                        <p>Ekspor dan cetak <strong>Laporan Budidaya &amp; Penjualan Bulanan (PDF)</strong> tersedia khusus untuk mitra kebun dengan Paket Pro.</p>
                    </div>
                    <a class="dashboard-primary-action" href="profil_petani.php#paket-pro">Lihat Info Upgrade ke Paket Pro</a>
                </div>

                <div class="pro-feature-benefits">
                    <div class="pro-feature-benefit-item">
                        <strong>Rekap Panen &amp; Batch Lengkap</strong>
                        <span>Ringkasan hasil panen, berat terjual, dan ketertelusuran lot per periode.</span>
                    </div>
                    <div class="pro-feature-benefit-item">
                        <strong>Laporan Keuangan Kebun</strong>
                        <span>Rincian nilai penjualan, potongan komisi platform 5%, dan pendapatan bersih.</span>
                    </div>
                    <div class="pro-feature-benefit-item">
                        <strong>Siap Cetak / Simpan PDF</strong>
                        <span>Tata letak bersih yang langsung siap dicetak atau disimpan sebagai dokumen PDF.</span>
                    </div>
                </div>
            </section>
        <?php else: ?>
            <div class="print-only-header">
                <div class="print-brand-group">
                    <div class="print-brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/>
                            <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="print-brand-title">Hydro<span>Log</span></p>
                        <h2 class="print-doc-title">Laporan Budidaya &amp; Penjualan Bulanan</h2>
                        <p class="print-doc-sub">
                            <strong><?= htmlspecialchars($profil['nama_kebun'] ?: $profil['nama'], ENT_QUOTES, 'UTF-8'); ?></strong> ·
                            <?= htmlspecialchars($profil['alamat_kebun'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
                <div class="print-doc-meta">
                    <div><strong>Periode:</strong> <?= htmlspecialchars($nama_bulan[$bulan_pilih] . ' ' . $tahun_pilih, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div><strong>Dicetak:</strong> <?= date('d/m/Y H:i'); ?> WIB</div>
                </div>
            </div>

            <article class="dashboard-panel report-panel" style="padding:22px;">
                <div class="dashboard-panel-heading no-print" style="padding:0 0 16px; margin-bottom:18px;">
                    <div>
                        <h2>Periode <?= htmlspecialchars($nama_bulan[$bulan_pilih] . ' ' . $tahun_pilih, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p>Kebun: <strong><?= htmlspecialchars($profil['nama_kebun'] ?: $profil['nama'], ENT_QUOTES, 'UTF-8'); ?></strong> · Status Paket Pro Aktif</p>
                    </div>
                    <form method="get" style="display:flex; gap:8px; align-items:center; border:0; padding:0; box-shadow:none; background:transparent;">
                        <select name="bulan" style="min-height:38px; padding:6px 10px; border:1px solid #d5e0dc; border-radius:8px;">
                            <?php foreach ($nama_bulan as $num => $label): ?>
                                <option value="<?= $num; ?>" <?= $num === $bulan_pilih ? 'selected' : ''; ?>><?= $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="tahun" value="<?= $tahun_pilih; ?>" min="2020" max="2100" style="width:90px; min-height:38px; padding:6px 10px; border:1px solid #d5e0dc; border-radius:8px;">
                        <button type="submit" class="form-submit" style="min-height:38px;">Tampilkan</button>
                    </form>
                </div>

                <div class="dashboard-stats report-stats" style="grid-template-columns: repeat(3, minmax(0, 1fr)); margin-bottom:20px;">
                    <div class="dashboard-stat" style="min-height:auto;">
                        <span class="dashboard-stat-label">Total Berat Panen</span>
                        <strong><?= number_format($total_panen_kg, 2, ',', '.'); ?> kg</strong>
                        <span class="dashboard-stat-note"><?= count($rekap_panen); ?> kali pencatatan panen</span>
                    </div>
                    <div class="dashboard-stat" style="min-height:auto;">
                        <span class="dashboard-stat-label">Estimasi Nilai Penjualan</span>
                        <strong>Rp <?= number_format($total_penjualan_kotor, 0, ',', '.'); ?></strong>
                        <span class="dashboard-stat-note">Potongan platform (5%): Rp <?= number_format($potongan_komisi, 0, ',', '.'); ?></span>
                    </div>
                    <div class="dashboard-stat" style="min-height:auto;">
                        <span class="dashboard-stat-label">Pendapatan Bersih Kebun</span>
                        <strong>Rp <?= number_format($pendapatan_bersih, 0, ',', '.'); ?></strong>
                        <span class="dashboard-stat-note">Setelah dikurangi komisi platform</span>
                    </div>
                </div>

                <div class="data-table-wrap" style="border-top-width:1px; border-radius:12px; margin-bottom:0;">
                    <table class="data-table data-table-compact">
                        <thead>
                            <tr>
                                <th>Tanggal Panen</th>
                                <th>Kode Batch</th>
                                <th>Komoditas Tanaman</th>
                                <th>Berat Panen</th>
                                <th>Harga Dasar / kg</th>
                                <th>Nilai Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rekap_panen)): ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:24px; color:#5d6c65;">
                                        Belum ada data panen yang tercatat pada periode <strong><?= htmlspecialchars($nama_bulan[$bulan_pilih] . ' ' . $tahun_pilih, ENT_QUOTES, 'UTF-8'); ?></strong>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rekap_panen as $item): ?>
                                    <?php $subtotal = $item['_berat'] * $item['_harga']; ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($item['tanggal_panen'])); ?></td>
                                        <td><strong><?= htmlspecialchars($item['kode_batch'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td><?= htmlspecialchars($item['nama_tanaman'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= number_format($item['_berat'], 2, ',', '.'); ?> kg</td>
                                        <td>Rp <?= number_format($item['_harga'], 0, ',', '.'); ?></td>
                                        <td><strong>Rp <?= number_format($subtotal, 0, ',', '.'); ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        <?php endif; ?>
    </main>
</body>
</html>