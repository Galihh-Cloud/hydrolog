<?php
require_once '../auth/role_guard.php';
require_roles(['petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

$id_user = (int) $_SESSION['id_user'];
$komisi_persen = defined('KOMISI_PLATFORM_PERSEN') ? (float) KOMISI_PLATFORM_PERSEN : 0.05;
$harga_pro_bulanan = defined('HARGA_PAKET_PRO_BULANAN') ? (int) HARGA_PAKET_PRO_BULANAN : 49000;

// Cek status Paket Pro petani
$stmt_u = mysqli_prepare($conn, 'SELECT nama, nama_kebun, alamat_kebun, kontak, paket_langganan, pro_berlaku_hingga FROM users WHERE id_user = ?');
mysqli_stmt_bind_param($stmt_u, 'i', $id_user);
mysqli_stmt_execute($stmt_u);
$user_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_u)) ?: [];
mysqli_stmt_close($stmt_u);

$is_pro = (($user_data['paket_langganan'] ?? 'gratis') === 'pro'
    && (empty($user_data['pro_berlaku_hingga']) || $user_data['pro_berlaku_hingga'] >= date('Y-m-d')));

// Filter bulan (format YYYY-MM)
$bulan_pilih = (string) ($_GET['bulan'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan_pilih)) {
    $bulan_pilih = date('Y-m');
}
$awal_bulan = $bulan_pilih . '-01';
$akhir_bulan = date('Y-m-t', strtotime($awal_bulan));
$label_bulan = date('F Y', strtotime($awal_bulan));

// Rentang bulan sebelumnya untuk deteksi penurunan
$bulan_lalu = date('Y-m', strtotime($awal_bulan . ' -1 month'));
$awal_lalu = $bulan_lalu . '-01';
$akhir_lalu = date('Y-m-t', strtotime($awal_lalu));

$ringkasan = [
    'total_batch' => 0,
    'total_panen_kg' => 0.0,
    'panen_lalu_kg' => 0.0,
    'jumlah_lot' => 0,
    'terjual_kg' => 0.0,
    'omzet_kotor' => 0.0,
    'omzet_lalu' => 0.0,
    'potongan_komisi' => 0.0,
    'pendapatan_bersih' => 0.0,
    'jumlah_transaksi' => 0,
    'jumlah_komplain' => 0,
    'komplain_aktif' => 0,
];
$daftar_panen = [];
$daftar_penjualan = [];
$daftar_komplain = [];

function render_trend_badge(float $sekarang, float $sebelumnya, string $label_lalu = 'bln lalu'): string
{
    if ($sebelumnya <= 0 && $sekarang <= 0) {
        return '<span class="trend-badge trend-neutral">= Tidak ada data ' . htmlspecialchars($label_lalu, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    if ($sebelumnya <= 0 && $sekarang > 0) {
        return '<span class="trend-badge trend-up">↑ Data baru vs ' . htmlspecialchars($label_lalu, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    $selisih = $sekarang - $sebelumnya;
    $persen = ($selisih / $sebelumnya) * 100;
    $persen_fmt = number_format(abs($persen), 1, ',', '.');

    if ($selisih < 0) {
        return '<span class="trend-badge trend-down">↓ Turun ' . $persen_fmt . '% vs ' . htmlspecialchars($label_lalu, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    if ($selisih > 0) {
        return '<span class="trend-badge trend-up">↑ Naik ' . $persen_fmt . '% vs ' . htmlspecialchars($label_lalu, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    return '<span class="trend-badge trend-neutral">= Sama dengan ' . htmlspecialchars($label_lalu, ENT_QUOTES, 'UTF-8') . '</span>';
}

if ($is_pro) {
    $q_batch = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total
         FROM batch_tanam bt
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user AND bt.tgl_tanam <= '$akhir_bulan' AND (bt.estimasi_panen IS NULL OR bt.estimasi_panen >= '$awal_bulan')"
    );
    if ($q_batch) {
        $ringkasan['total_batch'] = (int) (mysqli_fetch_assoc($q_batch)['total'] ?? 0);
    }

    $q_panen_lalu = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(p.berat_kg), 0) AS total_kg
         FROM panen p
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user AND p.tgl_panen BETWEEN '$awal_lalu' AND '$akhir_lalu'"
    );
    if ($q_panen_lalu) {
        $ringkasan['panen_lalu_kg'] = (float) (mysqli_fetch_assoc($q_panen_lalu)['total_kg'] ?? 0);
    }

    $q_panen = mysqli_query(
        $conn,
        "SELECT p.id_panen, p.tgl_panen, p.berat_kg, p.grade, p.harga_per_kg,
                t.nama_tanaman, i.nama_instalasi, bt.id_batch
         FROM panen p
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user AND p.tgl_panen BETWEEN '$awal_bulan' AND '$akhir_bulan'
         ORDER BY p.tgl_panen ASC, p.id_panen ASC"
    );
    if ($q_panen) {
        while ($row = mysqli_fetch_assoc($q_panen)) {
            $daftar_panen[] = $row;
            $ringkasan['jumlah_lot']++;
            $ringkasan['total_panen_kg'] += (float) $row['berat_kg'];
        }
    }

    $q_omzet_lalu = mysqli_query(
        $conn,
        "SELECT COALESCE(SUM(dp.berat_kg * dp.harga_per_kg), 0) AS omzet
         FROM detail_penjualan dp
         JOIN penjualan pj ON pj.id_penjualan = dp.id_penjualan
         JOIN panen p ON p.id_panen = dp.id_panen
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user
           AND pj.status_pesanan <> 'Dibatalkan'
           AND pj.tanggal BETWEEN '$awal_lalu' AND '$akhir_lalu'"
    );
    if ($q_omzet_lalu) {
        $ringkasan['omzet_lalu'] = (float) (mysqli_fetch_assoc($q_omzet_lalu)['omzet'] ?? 0);
    }

    $q_jual = mysqli_query(
        $conn,
        "SELECT pj.id_penjualan, pj.tanggal, pj.status_pesanan,
                pl.nama_pelanggan, t.nama_tanaman,
                dp.berat_kg,
                (dp.berat_kg * dp.harga_per_kg) AS subtotal
         FROM detail_penjualan dp
         JOIN penjualan pj ON pj.id_penjualan = dp.id_penjualan
         JOIN pelanggan pl ON pl.id_pelanggan = pj.id_pelanggan
         JOIN panen p ON p.id_panen = dp.id_panen
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user
           AND pj.status_pesanan <> 'Dibatalkan'
           AND pj.tanggal BETWEEN '$awal_bulan' AND '$akhir_bulan'
         ORDER BY pj.tanggal ASC, pj.id_penjualan ASC"
    );
    $trx_ids = [];
    if ($q_jual) {
        while ($row = mysqli_fetch_assoc($q_jual)) {
            $omzet_item = (float) $row['subtotal'];
            $komisi_item = round($omzet_item * $komisi_persen, 2);
            $bersih_item = $omzet_item - $komisi_item;

            $row['komisi_item'] = $komisi_item;
            $row['bersih_item'] = $bersih_item;
            $daftar_penjualan[] = $row;

            $ringkasan['terjual_kg'] += (float) $row['berat_kg'];
            $ringkasan['omzet_kotor'] += $omzet_item;
            $ringkasan['potongan_komisi'] += $komisi_item;
            $ringkasan['pendapatan_bersih'] += $bersih_item;
            $trx_ids[(int) $row['id_penjualan']] = true;
        }
        $ringkasan['jumlah_transaksi'] = count($trx_ids);
    }

    // Deteksi kolom dinamis tabel komplain_pesanan agar aman di berbagai variasi skema
    $kp_cols = [];
    $q_cols = mysqli_query($conn, 'SHOW COLUMNS FROM komplain_pesanan');
    if ($q_cols) {
        while ($c = mysqli_fetch_assoc($q_cols)) {
            $kp_cols[] = $c['Field'];
        }
    }

    if (!empty($kp_cols) && in_array('id_penjualan', $kp_cols, true)) {
        $col_id = in_array('id_komplain', $kp_cols, true) ? 'kp.id_komplain' : '0';
        $col_tgl = null;
        foreach (['tgl_komplain', 'tanggal', 'tanggal_komplain', 'created_at', 'tgl_dibuat'] as $cand_tgl) {
            if (in_array($cand_tgl, $kp_cols, true)) {
                $col_tgl = "kp.$cand_tgl";
                break;
            }
        }
        $col_jenis = null;
        foreach (['jenis_komplain', 'jenis', 'kategori', 'topik'] as $cand_jenis) {
            if (in_array($cand_jenis, $kp_cols, true)) {
                $col_jenis = "kp.$cand_jenis";
                break;
            }
        }
        $col_catatan = null;
        foreach (['catatan', 'deskripsi', 'keterangan', 'alasan', 'isi_komplain'] as $cand_cat) {
            if (in_array($cand_cat, $kp_cols, true)) {
                $col_catatan = "kp.$cand_cat";
                break;
            }
        }
        $col_status = null;
        foreach (['status_komplain', 'status'] as $cand_st) {
            if (in_array($cand_st, $kp_cols, true)) {
                $col_status = "kp.$cand_st";
                break;
            }
        }

        $select_parts = [
            "$col_id AS id_komplain",
            'kp.id_penjualan',
            ($col_tgl ? "$col_tgl AS tgl_komplain" : 'pj.tanggal AS tgl_komplain'),
            ($col_jenis ? "$col_jenis AS jenis_komplain" : "'Umum' AS jenis_komplain"),
            ($col_catatan ? "$col_catatan AS catatan" : "'' AS catatan"),
            ($col_status ? "$col_status AS status_komplain" : "'Menunggu' AS status_komplain"),
            'pl.nama_pelanggan',
        ];
        $where_bulan = $col_tgl
            ? "DATE($col_tgl) BETWEEN '$awal_bulan' AND '$akhir_bulan'"
            : "pj.tanggal BETWEEN '$awal_bulan' AND '$akhir_bulan'";
        $order_by = $col_tgl ? "ORDER BY $col_tgl DESC, $col_id DESC" : 'ORDER BY kp.id_penjualan DESC';

        $q_komplain = mysqli_query(
            $conn,
            'SELECT ' . implode(', ', $select_parts) . "
             FROM komplain_pesanan kp
             JOIN penjualan pj ON pj.id_penjualan = kp.id_penjualan
             JOIN pelanggan pl ON pl.id_pelanggan = pj.id_pelanggan
             WHERE EXISTS (
                 SELECT 1
                 FROM detail_penjualan dp
                 JOIN panen p ON p.id_panen = dp.id_panen
                 JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                 JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                 WHERE dp.id_penjualan = pj.id_penjualan AND i.id_user = $id_user
             )
             AND $where_bulan
             $order_by"
        );
        if ($q_komplain) {
            while ($row = mysqli_fetch_assoc($q_komplain)) {
                $daftar_komplain[] = $row;
                $ringkasan['jumlah_komplain']++;
                $st = strtolower((string) ($row['status_komplain'] ?? ''));
                if (!str_contains($st, 'selesai') && !str_contains($st, 'ditolak') && !str_contains($st, 'batal')) {
                    $ringkasan['komplain_aktif']++;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Bulanan <?= htmlspecialchars($label_bulan, ENT_QUOTES, 'UTF-8'); ?> - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <style>
        .print-only-header, .print-only-footer { display: none; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            .app-header, .no-print { display: none !important; }
            html, body {
                background: #ffffff !important;
                color: #0f172a !important;
                font-size: 10.5px;
                width: 100% !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .page-content {
                padding: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
            }
            .print-only-header {
                display: flex !important;
                justify-content: space-between;
                align-items: center;
                gap: 16px;
                padding-bottom: 12px;
                margin-bottom: 14px;
                border-bottom: 2px solid #14452b;
            }
            .print-brand { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
            .print-brand-mark {
                width: 40px;
                height: 40px;
                border-radius: 10px;
                background: #f5b81c !important;
                color: #14452b !important;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .print-brand-mark svg {
                width: 22px;
                height: 22px;
                fill: #14452b !important;
            }
            .print-brand-title {
                font-size: 20px;
                font-weight: 800;
                color: #14452b !important;
                line-height: 1.1;
                letter-spacing: -0.3px;
            }
            .print-brand-title span {
                color: #eab308 !important;
            }
            .print-only-footer {
                display: flex !important;
                justify-content: space-between;
                margin-top: 20px;
                padding-top: 10px;
                border-top: 1px solid #cbd5e1;
                font-size: 10px;
                color: #475569;
            }
            .dashboard-panel {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
                break-inside: avoid;
                margin-bottom: 12px !important;
                padding: 12px !important;
                width: 100% !important;
                max-width: 100% !important;
                overflow: visible !important;
            }
            .dashboard-stats {
                display: grid !important;
                grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                gap: 8px !important;
                margin-bottom: 12px !important;
                width: 100% !important;
            }
            .dashboard-stat {
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
                padding: 8px 10px !important;
                min-width: 0 !important;
            }
            .dashboard-stat strong { font-size: 14px !important; }
            .data-table-wrap {
                overflow: visible !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            .data-table {
                width: 100% !important;
                min-width: 0 !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
            }
            .data-table th, .data-table td {
                padding: 5px 5px !important;
                font-size: 9px !important;
                line-height: 1.3 !important;
                white-space: normal !important;
                overflow-wrap: anywhere !important;
                word-break: break-word !important;
            }
        }
    </style>
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true">♧</span>
                <span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · petani</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>

    <main class="page-content">
        <div class="print-only-header">
            <div class="print-brand">
                <div class="print-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M17 3C10.5 3 5 7.5 5 14c0 2.2.6 4.1 1.6 5.7L15.5 10.8c.4-.4 1-.4 1.4 0 .4.4.4 1 0 1.4L8 21.1C9.6 21.7 11.4 22 13.5 22 18.7 22 22 17.8 22 11V3h-5z"/>
                    </svg>
                </div>
                <div>
                    <div class="print-brand-title">Hydro<span>log</span></div>
                    <div style="font-size:9px; font-weight:700; letter-spacing:0.6px; color:#64748b; margin-top:2px;">MANAJEMEN &amp; TRACEABILITY</div>
                </div>
            </div>
            <div style="text-align:right;">
                <div style="font-size:13.5px; font-weight:800; color:#0f172a;">LAPORAN BUDIDAYA &amp; PENJUALAN BULANAN</div>
                <div style="font-size:11px; font-weight:700; color:#1f6f43; margin-top:2px;"><?= htmlspecialchars($user_data['nama_kebun'] ?: $user_data['nama'], ENT_QUOTES, 'UTF-8'); ?> · ★ Terverifikasi Unggul</div>
                <div style="font-size:10px; color:#475569; margin-top:2px;">Periode: <strong><?= htmlspecialchars($label_bulan, ENT_QUOTES, 'UTF-8'); ?></strong> · Dicetak: <?= date('d/m/Y H:i'); ?></div>
            </div>
        </div>

        <section class="dashboard-intro no-print">
            <div>
                <span class="eyebrow">★ Laporan Otomatis Mitra Pro</span>
                <h1>Laporan Budidaya &amp; Penjualan Bulanan</h1>
                <p><?= htmlspecialchars($user_data['nama_kebun'] ?: $user_data['nama'], ENT_QUOTES, 'UTF-8'); ?> (Penanggung jawab: <?= htmlspecialchars($user_data['nama'], ENT_QUOTES, 'UTF-8'); ?>) · Periode <strong><?= htmlspecialchars($label_bulan, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            </div>
            <?php if ($is_pro): ?>
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <form method="get" style="display:flex; gap:8px; align-items:center;">
                        <label style="color:#fff; font-size:13px; display:flex; align-items:center; gap:6px;">
                            Pilih Bulan:
                            <input type="month" name="bulan" value="<?= htmlspecialchars($bulan_pilih, ENT_QUOTES, 'UTF-8'); ?>" style="padding:7px 10px; border-radius:8px; border:none;">
                        </label>
                        <button type="submit" class="form-submit" style="margin:0;">Tampilkan</button>
                    </form>
                    <button type="button" onclick="window.print()" class="form-submit" style="margin:0; background:#1d4ed8;">Cetak / Simpan PDF</button>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!$is_pro): ?>
            <article class="dashboard-panel" style="border-left:5px solid #f59e0b; background:#fffbeb;">
                <h2>Fitur Eksklusif Paket Pro</h2>
                <p>Ekspor dan cetak <strong>Laporan Budidaya &amp; Penjualan Bulanan (PDF)</strong> tersedia khusus untuk mitra kebun dengan <strong>Paket Pro (Rp <?= number_format($harga_pro_bulanan, 0, ',', '.'); ?> / bulan)</strong>.</p>
                <a href="profil_petani.php#paket-pro" class="form-submit" style="display:inline-block; text-decoration:none;">Lihat Info Upgrade ke Paket Pro</a>
            </article>
        <?php else: ?>
            <section class="dashboard-stats" style="margin-bottom:20px;">
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Total Hasil Panen</span>
                    <strong><?= number_format($ringkasan['total_panen_kg'], 2, ',', '.'); ?> kg</strong>
                    <span class="dashboard-stat-note"><?= $ringkasan['jumlah_lot']; ?> lot panen tercatat</span>
                    <?= render_trend_badge($ringkasan['total_panen_kg'], $ringkasan['panen_lalu_kg'], $bulan_lalu); ?>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Volume Terjual</span>
                    <strong><?= number_format($ringkasan['terjual_kg'], 2, ',', '.'); ?> kg</strong>
                    <span class="dashboard-stat-note"><?= $ringkasan['jumlah_transaksi']; ?> transaksi sukses</span>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Omzet Kotor Kebun</span>
                    <strong>Rp <?= number_format($ringkasan['omzet_kotor'], 0, ',', '.'); ?></strong>
                    <span class="dashboard-stat-note">Potongan komisi platform (<?= (int) ($komisi_persen * 100); ?>%): Rp <?= number_format($ringkasan['potongan_komisi'], 0, ',', '.'); ?></span>
                    <?= render_trend_badge($ringkasan['omzet_kotor'], $ringkasan['omzet_lalu'], $bulan_lalu); ?>
                </article>
                <article class="dashboard-stat">
                    <span class="dashboard-stat-label">Komplain Pelanggan</span>
                    <strong><?= (int) $ringkasan['jumlah_komplain']; ?></strong>
                    <span class="dashboard-stat-note">Bersih kebun: Rp <?= number_format($ringkasan['pendapatan_bersih'], 0, ',', '.'); ?></span>
                    <?php if ($ringkasan['komplain_aktif'] > 0): ?>
                        <span class="trend-badge trend-down">! <?= (int) $ringkasan['komplain_aktif']; ?> komplain perlu ditindaklanjuti</span>
                    <?php elseif ($ringkasan['jumlah_komplain'] > 0): ?>
                        <span class="trend-badge trend-neutral">✓ Semua komplain tertangani</span>
                    <?php else: ?>
                        <span class="trend-badge trend-up">✓ Nihil komplain</span>
                    <?php endif; ?>
                </article>
            </section>

            <article class="dashboard-panel" style="margin-bottom:20px;">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>1. Rincian Catatan Panen (<?= htmlspecialchars($bulan_pilih, ENT_QUOTES, 'UTF-8'); ?>)</h2>
                        <p>Rekap produksi lot panen beserta harga dasar petani per kilogram.</p>
                    </div>
                </div>
                <div class="data-table-wrap">
                    <table class="data-table data-table-compact">
                        <thead>
                            <tr>
                                <th>Lot</th>
                                <th>Tanggal</th>
                                <th>Tanaman</th>
                                <th>Instalasi / Batch</th>
                                <th>Grade</th>
                                <th>Berat (kg)</th>
                                <th>Harga Dasar / kg</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_panen)): ?>
                                <tr><td colspan="7" class="dashboard-empty">Belum ada catatan panen pada periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($daftar_panen as $p): ?>
                                    <tr>
                                        <td><strong>#<?= (int) $p['id_panen']; ?></strong></td>
                                        <td><?= date('d/m/Y', strtotime($p['tgl_panen'])); ?></td>
                                        <td><?= htmlspecialchars($p['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= htmlspecialchars($p['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?> (Batch #<?= (int) $p['id_batch']; ?>)</td>
                                        <td><?= htmlspecialchars($p['grade'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= number_format((float) $p['berat_kg'], 2, ',', '.'); ?> kg</td>
                                        <td>Rp <?= number_format((float) $p['harga_per_kg'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="dashboard-panel" style="margin-bottom:20px;">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>2. Rincian Penjualan &amp; Bagi Hasil (<?= htmlspecialchars($bulan_pilih, ENT_QUOTES, 'UTF-8'); ?>)</h2>
                        <p>Transaksi selesai/berjalan dengan perhitungan otomatis komisi platform <?= (int) ($komisi_persen * 100); ?>%.</p>
                    </div>
                </div>
                <div class="data-table-wrap">
                    <table class="data-table data-table-compact">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Tanggal</th>
                                <th>Pelanggan</th>
                                <th>Produk</th>
                                <th>Berat</th>
                                <th>Omzet Kebun</th>
                                <th>Komisi Platform (<?= (int) ($komisi_persen * 100); ?>%)</th>
                                <th>Bersih Petani</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_penjualan)): ?>
                                <tr><td colspan="8" class="dashboard-empty">Belum ada transaksi penjualan pada periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($daftar_penjualan as $j): ?>
                                    <tr>
                                        <td>#<?= (int) $j['id_penjualan']; ?></td>
                                        <td><?= date('d/m/Y', strtotime($j['tanggal'])); ?></td>
                                        <td><?= htmlspecialchars($j['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= htmlspecialchars($j['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= number_format((float) $j['berat_kg'], 2, ',', '.'); ?> kg</td>
                                        <td>Rp <?= number_format((float) $j['subtotal'], 0, ',', '.'); ?></td>
                                        <td>Rp <?= number_format((float) $j['komisi_item'], 0, ',', '.'); ?></td>
                                        <td><strong>Rp <?= number_format((float) $j['bersih_item'], 0, ',', '.'); ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="dashboard-panel">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>3. Rincian Komplain Pelanggan (<?= htmlspecialchars($bulan_pilih, ENT_QUOTES, 'UTF-8'); ?>)</h2>
                        <p>Catatan komplain pesanan untuk evaluasi kualitas panen dan layanan pengiriman.</p>
                    </div>
                </div>
                <div class="data-table-wrap">
                    <table class="data-table data-table-compact">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Tanggal</th>
                                <th>Pesanan</th>
                                <th>Pelanggan</th>
                                <th>Jenis</th>
                                <th>Catatan</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($daftar_komplain)): ?>
                                <tr><td colspan="7" class="dashboard-empty">Tidak ada komplain pelanggan pada periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($daftar_komplain as $k):
                                    $st_raw = (string) ($k['status_komplain'] ?? 'Menunggu');
                                    $st_low = strtolower($st_raw);
                                    if (str_contains($st_low, 'selesai') || str_contains($st_low, 'ditolak')) {
                                        $row_cls = '';
                                        $pill_cls = 'status-pill-ok';
                                    } elseif (str_contains($st_low, 'proses') || str_contains($st_low, 'tinjau')) {
                                        $row_cls = 'row-komplain-progress';
                                        $pill_cls = 'status-pill-warning';
                                    } else {
                                        $row_cls = 'row-komplain-open';
                                        $pill_cls = 'status-pill-danger';
                                    }
                                ?>
                                    <tr class="<?= $row_cls; ?>">
                                        <td><strong>#<?= (int) $k['id_komplain']; ?></strong></td>
                                        <td><?= !empty($k['tgl_komplain']) ? date('d/m/Y', strtotime((string) $k['tgl_komplain'])) : '—'; ?></td>
                                        <td>#<?= (int) $k['id_penjualan']; ?></td>
                                        <td><?= htmlspecialchars($k['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= htmlspecialchars($k['jenis_komplain'] ?: 'Umum', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?= htmlspecialchars($k['catatan'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="status-pill <?= $pill_cls; ?>"><?= htmlspecialchars($st_raw, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <div class="print-only-footer">
                <div>
                    Dokumen ini dihasilkan secara otomatis oleh sistem <strong>HydroLog</strong>.<br>
                    Alamat Kebun: <?= htmlspecialchars($user_data['alamat_kebun'] ?: '-', ENT_QUOTES, 'UTF-8'); ?> · Kontak: <?= htmlspecialchars($user_data['kontak'] ?: '-', ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div style="text-align:center; min-width:160px;">
                    Penanggung Jawab Kebun,<br><br><br>
                    <strong><u><?= htmlspecialchars($user_data['nama'], ENT_QUOTES, 'UTF-8'); ?></u></strong>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>