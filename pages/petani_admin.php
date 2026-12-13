<?php
require_once '../auth/role_guard.php';
require_roles(['admin'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$harga_pro = (int) HARGA_PAKET_PRO_BULANAN;
$batas_peringatan_jumlah = 2;
$batas_peringatan_hari   = 2;
$batas_beku_jumlah       = 3;
$batas_beku_hari         = 3;

$allowed_statuses = ['pending_mitra', 'mitra_aktif', 'beku_jualan'];
$error = '';
$notice = '';

// PROSES UBAH STATUS AKUN MITRA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_petani = (int) ($_POST['id_user'] ?? 0);
    $status_baru = (string) ($_POST['status_akun'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif ($id_petani < 1 || !in_array($status_baru, $allowed_statuses, true)) {
        $error = 'Data atau status tidak valid.';
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE users SET status_akun = ? WHERE id_user = ? AND role = 'petani'");
        mysqli_stmt_bind_param($stmt, 'si', $status_baru, $id_petani);
        if (mysqli_stmt_execute($stmt)) {
            $notice = $status_baru === 'beku_jualan'
                ? 'Status jualan kebun berhasil dibekukan sementara.'
                : 'Status verifikasi mitra petani berhasil diperbarui.';
        } else {
            $error = 'Gagal memperbarui status akun.';
        }
        mysqli_stmt_close($stmt);
    }
}

// PROSES KONFIRMASI / PENOLAKAN PENGAJUAN UPGRADE PRO DARI PETANI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_pengajuan_pro'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_langganan = (int) ($_POST['id_langganan'] ?? 0);
    $keputusan = (string) ($_POST['keputusan'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif ($id_langganan < 1 || !in_array($keputusan, ['Lunas', 'Ditolak'], true)) {
        $error = 'Data pengajuan tidak valid.';
    } else {
        $stmt_cek = mysqli_prepare($conn, "SELECT id_user, durasi_bulan FROM langganan_petani WHERE id_langganan = ? AND status_pembayaran = 'Menunggu Konfirmasi'");
        mysqli_stmt_bind_param($stmt_cek, 'i', $id_langganan);
        mysqli_stmt_execute($stmt_cek);
        $data_req = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));
        mysqli_stmt_close($stmt_cek);

        if (!$data_req) {
            $error = 'Pengajuan langganan tidak ditemukan atau sudah diproses sebelumnya.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $stmt_up_req = mysqli_prepare($conn, 'UPDATE langganan_petani SET status_pembayaran = ?, disetujui_pada = NOW() WHERE id_langganan = ?');
                mysqli_stmt_bind_param($stmt_up_req, 'si', $keputusan, $id_langganan);
                mysqli_stmt_execute($stmt_up_req);
                mysqli_stmt_close($stmt_up_req);

                if ($keputusan === 'Lunas') {
                    $id_petani_req = (int) $data_req['id_user'];
                    $hari_tambah = (int) $data_req['durasi_bulan'] * 30;
                    $stmt_up_user = mysqli_prepare(
                        $conn,
                        "UPDATE users
                         SET paket_langganan = 'pro',
                             pro_berlaku_hingga = DATE_ADD(GREATEST(COALESCE(pro_berlaku_hingga, CURDATE()), CURDATE()), INTERVAL ? DAY)
                         WHERE id_user = ? AND role = 'petani'"
                    );
                    mysqli_stmt_bind_param($stmt_up_user, 'ii', $hari_tambah, $id_petani_req);
                    mysqli_stmt_execute($stmt_up_user);
                    mysqli_stmt_close($stmt_up_user);
                    $notice = 'Pembayaran dikonfirmasi Lunas & Paket Pro (' . $hari_tambah . ' hari) berhasil diaktifkan!';
                } else {
                    $notice = 'Pengajuan Paket Pro ditolak.';
                }
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = 'Gagal memproses pengajuan Paket Pro.';
            }
        }
    }
}

// PROSES KEMBALIKAN KE PAKET GRATIS (JIKA MASA AKTIF HABIS / DICABUT)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_paket'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_petani = (int) ($_POST['id_user'] ?? 0);
    $paket_baru = (string) ($_POST['paket_langganan'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid.';
    } elseif ($id_petani < 1 || $paket_baru !== 'gratis') {
        $error = 'Tindakan paket tidak valid.';
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE users SET paket_langganan = 'gratis', pro_berlaku_hingga = NULL WHERE id_user = ? AND role = 'petani'");
        mysqli_stmt_bind_param($stmt, 'i', $id_petani);
        if (mysqli_stmt_execute($stmt)) {
            $notice = 'Paket petani dikembalikan ke Gratis.';
        } else {
            $error = 'Gagal mengubah paket langganan.';
        }
        mysqli_stmt_close($stmt);
    }
}

$pengajuan_pro_list = mysqli_query(
    $conn,
    "SELECT lp.*, u.nama, u.username, u.nama_kebun
     FROM langganan_petani lp
     JOIN users u ON u.id_user = lp.id_user
     WHERE lp.status_pembayaran = 'Menunggu Konfirmasi'
     ORDER BY lp.dibuat_pada ASC"
);

$query_petani = "SELECT u.id_user, u.nama, u.username, u.nama_kebun, u.kontak, u.alamat_kebun, u.status_akun,
                        u.paket_langganan, u.pro_berlaku_hingga,
                        COALESCE(ks.komplain_tertunda, 0) AS komplain_tertunda,
                        COALESCE(ks.hari_terlama, 0) AS hari_terlama
                 FROM users u
                 LEFT JOIN (
                     SELECT i.id_user,
                            COUNT(DISTINCT kp.id_komplain) AS komplain_tertunda,
                            MAX(TIMESTAMPDIFF(DAY, kp.dibuat_pada, NOW())) AS hari_terlama
                     FROM komplain_pesanan kp
                     JOIN detail_penjualan dp ON dp.id_penjualan = kp.id_penjualan
                     JOIN panen p ON p.id_panen = dp.id_panen
                     JOIN batch_tanam bt ON bt.id_batch = p.id_batch
                     JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                     WHERE kp.status_komplain = 'Menunggu Tanggapan'
                     GROUP BY i.id_user
                 ) AS ks ON ks.id_user = u.id_user
                 WHERE u.role = 'petani'
                 ORDER BY FIELD(u.status_akun, 'beku_jualan', 'pending_mitra', 'mitra_aktif'), (u.paket_langganan = 'pro') DESC, u.id_user DESC";
$petani_list = mysqli_query($conn, $query_petani);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data &amp; Verifikasi Petani - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php">
                <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
                <span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span>
            </a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · admin</span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>

    <main class="page-content">
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Manajemen Mitra, Langganan Pro &amp; Pengawasan Komplain</span>
                <h1>Data &amp; Verifikasi Petani</h1>
                <p>Kelola verifikasi mitra kebun, konfirmasi bukti pembayaran pengajuan Paket Pro (Rp <?= number_format($harga_pro, 0, ',', '.'); ?>/bln), dan pengawasan SLA komplain (<?= (int) $batas_beku_jumlah; ?> komplain atau <?= (int) $batas_beku_hari; ?> hari).</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- PANEL PENGAJUAN UPGRADE PAKET PRO DARI PETANI -->
        <?php if ($pengajuan_pro_list && mysqli_num_rows($pengajuan_pro_list) > 0): ?>
            <article class="dashboard-panel" style="margin-bottom:22px; border-left:5px solid #f59e0b; background:#fffbeb;">
                <div class="dashboard-panel-heading">
                    <div>
                        <h2>★ Pengajuan Upgrade Paket Pro Menunggu Konfirmasi (<?= mysqli_num_rows($pengajuan_pro_list); ?>)</h2>
                        <p>Periksa gambar bukti transfer dan rincian pembayaran berikut sebelum mengaktifkan status Pro mitra petani.</p>
                    </div>
                </div>
                <div class="data-table-wrap">
                    <table class="data-table data-table-compact">
                        <thead>
                            <tr>
                                <th>Waktu Pengajuan</th>
                                <th>Kebun &amp; Petani</th>
                                <th>Durasi &amp; Nominal</th>
                                <th>Metode &amp; Catatan</th>
                                <th>Bukti Transfer</th>
                                <th>Konfirmasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($req = mysqli_fetch_assoc($pengajuan_pro_list)): ?>
                                <tr>
                                    <td><?= date('d/m/Y H:i', strtotime($req['dibuat_pada'])); ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($req['nama_kebun'] ?: $req['nama'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                        <small>@<?= htmlspecialchars($req['username'], ENT_QUOTES, 'UTF-8'); ?></small>
                                    </td>
                                    <td>
                                        <?= (int) $req['durasi_bulan']; ?> Bulan<br>
                                        <strong>Rp <?= number_format((float) $req['nominal'], 0, ',', '.'); ?></strong>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars((string) $req['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                        <small><?= htmlspecialchars((string) ($req['catatan'] ?: 'Tanpa catatan'), ENT_QUOTES, 'UTF-8'); ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($req['bukti_pembayaran'])): ?>
                                            <a href="../assets/images/bukti_pro/<?= htmlspecialchars($req['bukti_pembayaran'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" title="Klik untuk perbesar bukti transfer">
                                                <img src="../assets/images/bukti_pro/<?= htmlspecialchars($req['bukti_pembayaran'], ENT_QUOTES, 'UTF-8'); ?>" alt="Bukti Transfer" style="width:64px; height:64px; object-fit:cover; border-radius:8px; border:1px solid #cbd5e1;">
                                            </a>
                                        <?php else: ?>
                                            <small>-</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                            <form method="post" class="inline-action-form">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id_langganan" value="<?= (int) $req['id_langganan']; ?>">
                                                <input type="hidden" name="keputusan" value="Lunas">
                                                <button class="form-submit" type="submit" name="proses_pengajuan_pro" value="1">Konfirmasi Lunas &amp; Aktifkan Pro</button>
                                            </form>
                                            <form method="post" class="inline-action-form" onsubmit="return confirm('Tolak pengajuan upgrade Pro ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id_langganan" value="<?= (int) $req['id_langganan']; ?>">
                                                <input type="hidden" name="keputusan" value="Ditolak">
                                                <button class="remove-sale-line" type="submit" name="proses_pengajuan_pro" value="1">Tolak</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        <?php endif; ?>

        <article class="dashboard-panel">
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Petani</th>
                            <th>Nama Kebun</th>
                            <th>Paket Langganan</th>
                            <th>SLA Komplain</th>
                            <th>Status Mitra</th>
                            <th>Aksi Verifikasi &amp; Paket</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($petani_list)): ?>
                            <?php
                            $tertunda = (int) ($p['komplain_tertunda'] ?? 0);
                            $hari_lama = max(0, (int) ($p['hari_terlama'] ?? 0));
                            $melewati_beku = ($tertunda >= $batas_beku_jumlah || $hari_lama >= $batas_beku_hari);
                            $melewati_peringatan = ($tertunda >= $batas_peringatan_jumlah || $hari_lama >= $batas_peringatan_hari);

                            if ($p['status_akun'] === 'mitra_aktif') {
                                $teks_status = 'Aktif';
                            } elseif ($p['status_akun'] === 'beku_jualan') {
                                $teks_status = 'Beku Jualan';
                            } else {
                                $teks_status = 'Menunggu Verifikasi';
                            }

                            $is_pro = (($p['paket_langganan'] ?? 'gratis') === 'pro');
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($p['nama'], ENT_QUOTES, 'UTF-8'); ?></strong><br><small>@<?= htmlspecialchars($p['username'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td><?= htmlspecialchars($p['nama_kebun'] ?: 'Belum diisi', ENT_QUOTES, 'UTF-8'); ?><br><small><?= htmlspecialchars($p['kontak'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td>
                                    <?php if ($is_pro): ?>
                                        <span style="display:inline-block; padding:2px 8px; font-size:12px; border-radius:999px; background:#fef3c7; color:#92400e; border:1px solid #f59e0b; font-weight:600;">★ Pro</span>
                                        <?php if (!empty($p['pro_berlaku_hingga'])): ?>
                                            <br><small>s.d. <?= date('d/m/Y', strtotime($p['pro_berlaku_hingga'])); ?></small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="status-badge">Gratis</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= $tertunda; ?> belum dibalas</strong><br>
                                    <?php if ($tertunda > 0): ?>
                                        <small>Terlama: <?= $hari_lama; ?> hari</small><br>
                                    <?php else: ?>
                                        <small>Aman</small><br>
                                    <?php endif; ?>
                                    <?php if ($melewati_beku): ?>
                                        <span class="table-status is-warning">Perlu Bekukan</span>
                                    <?php elseif ($melewati_peringatan): ?>
                                        <span class="table-status is-warning">Peringatan</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="status-badge"><?= htmlspecialchars($teks_status, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <?php if ($p['status_akun'] !== 'mitra_aktif'): ?>
                                            <form method="post" class="inline-action-form">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id_user" value="<?= (int) $p['id_user']; ?>">
                                                <input type="hidden" name="status_akun" value="mitra_aktif">
                                                <button class="form-submit" type="submit" name="ubah_status" value="1">Aktifkan Mitra</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($is_pro): ?>
                                            <form method="post" class="inline-action-form" onsubmit="return confirm('Kembalikan paket petani ini ke Gratis?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id_user" value="<?= (int) $p['id_user']; ?>">
                                                <input type="hidden" name="paket_langganan" value="gratis">
                                                <button class="remove-sale-line" type="submit" name="ubah_paket" value="1">Set Gratis</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($p['status_akun'] !== 'beku_jualan'): ?>
                                            <form method="post" class="inline-action-form" onsubmit="return confirm('Bekukan sementara akses jualan kebun ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id_user" value="<?= (int) $p['id_user']; ?>">
                                                <input type="hidden" name="status_akun" value="beku_jualan">
                                                <button class="remove-sale-line" type="submit" name="ubah_status" value="1">Bekukan Jualan</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </main>
</body>
</html>