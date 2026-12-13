<?php
require_once '../auth/role_guard.php';
require_roles(['petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id_user = (int) $_SESSION['id_user'];
$harga_pro = (int) HARGA_PAKET_PRO_BULANAN;
$batas_gratis = (int) BATAS_INSTALASI_GRATIS;
$error = '';
$notice = '';

if (isset($_GET['pesan']) && $_GET['pesan'] === 'pengajuan_pro_terkirim') {
    $notice = 'Pengajuan upgrade ke Paket Pro beserta bukti transfer berhasil dikirim! Menunggu konfirmasi Admin.';
}

$stmt_user = mysqli_prepare($conn, 'SELECT nama, username, nama_kebun, kontak, alamat_kebun, foto_profil, status_akun, paket_langganan, pro_berlaku_hingga FROM users WHERE id_user = ?');
mysqli_stmt_bind_param($stmt_user, 'i', $id_user);
mysqli_stmt_execute($stmt_user);
$profil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_user)) ?: [];
mysqli_stmt_close($stmt_user);

// PROSES PENGAJUAN UPGRADE PRO + UPLOAD GAMBAR BUKTI PEMBAYARAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_pro'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $durasi = (int) ($_POST['durasi_bulan'] ?? 1);
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? ''));
    $catatan = trim((string) ($_POST['catatan'] ?? ''));

    $cek_pending = mysqli_query($conn, "SELECT id_langganan FROM langganan_petani WHERE id_user = $id_user AND status_pembayaran = 'Menunggu Konfirmasi' LIMIT 1");
    $ada_pending = ($cek_pending && mysqli_num_rows($cek_pending) > 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($ada_pending) {
        $error = 'Anda masih memiliki pengajuan Paket Pro yang sedang menunggu konfirmasi Admin.';
    } elseif (!in_array($durasi, [1, 3, 6, 12], true)) {
        $error = 'Pilihan durasi langganan tidak valid.';
    } elseif ($metode === '' || strlen($metode) > 50) {
        $error = 'Pilih metode pembayaran terlebih dahulu.';
    } elseif (!isset($_FILES['bukti_pembayaran']) || $_FILES['bukti_pembayaran']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = 'Wajib mengunggah gambar bukti pembayaran / struk transfer.';
    } elseif ($_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal mengunggah gambar bukti pembayaran.';
    } elseif ($_FILES['bukti_pembayaran']['size'] > 2 * 1024 * 1024) {
        $error = 'Ukuran gambar bukti pembayaran maksimal 2 MB.';
    } else {
        $ext = strtolower(pathinfo($_FILES['bukti_pembayaran']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $error = 'Format bukti pembayaran harus gambar JPG, PNG, atau WEBP.';
        } else {
            $dir_bukti = __DIR__ . '/../assets/images/bukti_pro/';
            if (!is_dir($dir_bukti)) {
                mkdir($dir_bukti, 0777, true);
            }
            $nama_bukti = 'bukti_pro_' . $id_user . '_' . time() . '.' . $ext;
            if (!move_uploaded_file($_FILES['bukti_pembayaran']['tmp_name'], $dir_bukti . $nama_bukti)) {
                $error = 'Gagal menyimpan file bukti pembayaran ke server.';
            } else {
                $nominal = (float) ($durasi * $harga_pro);
                $catatan_db = $catatan === '' ? null : substr($catatan, 0, 255);
                $stmt_pro = mysqli_prepare(
                    $conn,
                    "INSERT INTO langganan_petani (id_user, paket, durasi_bulan, nominal, metode_pembayaran, bukti_pembayaran, status_pembayaran, catatan)
                     VALUES (?, 'pro', ?, ?, ?, ?, 'Menunggu Konfirmasi', ?)"
                );
                mysqli_stmt_bind_param($stmt_pro, 'iidsss', $id_user, $durasi, $nominal, $metode, $nama_bukti, $catatan_db);
                if (mysqli_stmt_execute($stmt_pro)) {
                    mysqli_stmt_close($stmt_pro);
                    header('Location: profil_petani.php?pesan=pengajuan_pro_terkirim#paket-pro');
                    exit;
                }
                $error = 'Gagal menyimpan data pengajuan Paket Pro.';
                mysqli_stmt_close($stmt_pro);
            }
        }
    }
}

// PROSES SIMPAN PROFIL PETANI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $nama = trim((string) ($_POST['nama'] ?? ''));
    $nama_kebun = trim((string) ($_POST['nama_kebun'] ?? ''));
    $kontak = trim((string) ($_POST['kontak'] ?? ''));
    $alamat_kebun = trim((string) ($_POST['alamat_kebun'] ?? ''));
    $foto_baru = $profil['foto_profil'] ?? null;

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($nama === '' || $nama_kebun === '' || $kontak === '' || $alamat_kebun === '') {
        $error = 'Nama lengkap, nama kebun, kontak, dan alamat kebun wajib diisi lengkap.';
    } else {
        if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['foto_profil']['error'] !== UPLOAD_ERR_OK) {
                $error = 'Gagal mengunggah foto profil.';
            } elseif ($_FILES['foto_profil']['size'] > 2 * 1024 * 1024) {
                $error = 'Ukuran foto profil maksimal 2 MB.';
            } else {
                $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $error = 'Format foto harus JPG, PNG, atau WEBP.';
                } else {
                    $dir_upload = __DIR__ . '/../assets/images/profil/';
                    if (!is_dir($dir_upload)) {
                        mkdir($dir_upload, 0777, true);
                    }
                    $nama_file = 'petani_' . $id_user . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $dir_upload . $nama_file)) {
                        $foto_baru = $nama_file;
                    } else {
                        $error = 'Gagal menyimpan file foto ke server.';
                    }
                }
            }
        }

        if ($error === '') {
            $stmt = mysqli_prepare($conn, 'UPDATE users SET nama = ?, nama_kebun = ?, kontak = ?, alamat_kebun = ?, foto_profil = ? WHERE id_user = ?');
            mysqli_stmt_bind_param($stmt, 'sssssi', $nama, $nama_kebun, $kontak, $alamat_kebun, $foto_baru, $id_user);

            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['nama'] = $nama;
                $profil['nama'] = $nama;
                $profil['nama_kebun'] = $nama_kebun;
                $profil['kontak'] = $kontak;
                $profil['alamat_kebun'] = $alamat_kebun;
                $profil['foto_profil'] = $foto_baru;
                $notice = 'Profil petani dan data kebun berhasil diperbarui.';
            } else {
                $error = 'Gagal menyimpan perubahan profil.';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

$riwayat_langganan = mysqli_query(
    $conn,
    "SELECT id_langganan, durasi_bulan, nominal, metode_pembayaran, bukti_pembayaran, status_pembayaran, catatan, dibuat_pada, disetujui_pada
     FROM langganan_petani
     WHERE id_user = $id_user
     ORDER BY id_langganan DESC
     LIMIT 5"
);
$pengajuan_pending = null;
$riwayat_rows = [];
if ($riwayat_langganan) {
    while ($rl = mysqli_fetch_assoc($riwayat_langganan)) {
        $riwayat_rows[] = $rl;
        if ($rl['status_pembayaran'] === 'Menunggu Konfirmasi' && $pengajuan_pending === null) {
            $pengajuan_pending = $rl;
        }
    }
}

$inisial = strtoupper(substr($profil['nama_kebun'] ?: $profil['nama'], 0, 1));
$status_akun = $profil['status_akun'] ?? 'pending_mitra';
$is_aktif = ($status_akun === 'mitra_aktif');
$is_beku  = ($status_akun === 'beku_jualan');

$paket_langganan = $profil['paket_langganan'] ?? 'gratis';
$pro_berlaku = $profil['pro_berlaku_hingga'] ?? null;
$is_pro = ($paket_langganan === 'pro' && (empty($pro_berlaku) || $pro_berlaku >= date('Y-m-d')));

if ($is_aktif) {
    $badge_class = 'is-complete';
    $badge_label = '✓ Mitra Penjual Terverifikasi';
} elseif ($is_beku) {
    $badge_class = 'is-unavailable';
    $badge_label = '⛔ Jualan Kebun Dibekukan Sementara';
} else {
    $badge_class = 'is-processing';
    $badge_label = '⏳ Menunggu Verifikasi Admin';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Petani - HydroLog</title>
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
        <section class="dashboard-intro">
            <div>
                <span class="eyebrow">Identitas Mitra &amp; Kebun</span>
                <h1>Profil Petani &amp; Kebun</h1>
                <p>Lengkapi profil kebun Anda agar tampil tepercaya di katalog hasil panen pelanggan.</p>
            </div>
            <div class="dashboard-intro-actions">
                <a class="dashboard-primary-action" href="#paket-pro">
                    <?= $is_pro ? '★ Paket Pro Aktif' : 'Lihat Paket Langganan'; ?>
                </a>
            </div>
        </section>

        <?php if ($is_beku): ?>
            <p class="form-message is-error" role="alert">
                Akses jualan kebun Anda sedang dibekukan sementara akibat komplain tertunda/melewati batas SLA. Silakan tanggapi komplain di menu <a href="pesanan.php">Pesanan &amp; Komplain</a> lalu hubungi Admin untuk mengaktifkan kembali.
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <!-- KARTU UTAMA: PROFIL PETANI & KEBUN -->
        <form method="post" enctype="multipart/form-data" class="dashboard-panel farmer-profile-form" style="max-width:none; margin-bottom:24px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

            <div class="farmer-profile-head">
                <?php if (!empty($profil['foto_profil'])): ?>
                    <img class="farmer-avatar" src="../assets/images/profil/<?= htmlspecialchars($profil['foto_profil'], ENT_QUOTES, 'UTF-8'); ?>" alt="Foto Kebun">
                <?php else: ?>
                    <div class="farmer-avatar farmer-avatar-initial"><?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <div class="farmer-profile-identity">
                    <h2 class="farmer-profile-name">
                        <?= htmlspecialchars($profil['nama_kebun'] ?: $profil['nama'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php if ($is_pro): ?>
                            <span class="farmer-pro-badge">★ Terverifikasi Unggul</span>
                        <?php endif; ?>
                    </h2>
                    <p class="farmer-profile-username">@<?= htmlspecialchars($profil['username'], ENT_QUOTES, 'UTF-8'); ?> · Paket <?= $is_pro ? 'Pro' : 'Gratis'; ?></p>
                    <span class="table-status <?= htmlspecialchars($badge_class, ENT_QUOTES, 'UTF-8'); ?>">
                        <?= htmlspecialchars($badge_label, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px; grid-column:1 / -1;">
                <label class="farmer-field">Foto Profil / Logo Kebun (Opsional, maks 2MB)
                    <input type="file" name="foto_profil" accept="image/png,image/jpeg,image/webp">
                </label>
                <label class="farmer-field">Nama Lengkap Petani
                    <input type="text" name="nama" maxlength="100" required value="<?= htmlspecialchars($profil['nama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label class="farmer-field">Nama Kebun
                    <input type="text" name="nama_kebun" maxlength="150" required placeholder="Contoh: Kebun Hidroponik Bandung Asri" value="<?= htmlspecialchars($profil['nama_kebun'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label class="farmer-field">Nomor Kontak / WhatsApp
                    <input type="text" name="kontak" maxlength="50" required placeholder="Contoh: 081234567890" value="<?= htmlspecialchars($profil['kontak'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </label>
            </div>
            <label class="farmer-field farmer-field-wide">Alamat Lokasi Kebun
                <textarea name="alamat_kebun" rows="3" required placeholder="Alamat kebun produksi"><?= htmlspecialchars($profil['alamat_kebun'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </label>

            <button class="form-submit farmer-submit" style="max-width:220px;" type="submit" name="simpan_profil" value="1">Simpan Profil</button>
        </form>

        <!-- KARTU SEKUNDER: PAKET LANGGANAN & UPGRADE PRO -->
        <article id="paket-pro" class="dashboard-panel farmer-package <?= $is_pro ? 'is-pro' : 'is-free'; ?>">
            <div class="farmer-package-grid">
                <div class="farmer-package-info">
                    <span class="eyebrow"><?= $is_pro ? '★ PAKET AKTIF: MITRA PRO' : 'PAKET SAAT INI: GRATIS (STARTER)'; ?></span>
                    <h2 class="farmer-package-title" style="font-size:20px;">
                        <?= $is_pro ? 'Terverifikasi Unggul (Pro)' : 'Paket Budidaya Dasar (Gratis)'; ?>
                    </h2>
                    <?php if ($is_pro): ?>
                        <p class="farmer-package-note is-active">
                            Masa aktif Pro berlaku hingga: <?= $pro_berlaku ? date('d/m/Y', strtotime($pro_berlaku)) : 'Aktif'; ?>
                        </p>
                        <ul class="farmer-benefit-list">
                            <li>Instalasi hidroponik <strong>tanpa batas</strong> (unlimited)</li>
                            <li>Ekspor <strong>Laporan Budidaya &amp; Penjualan Bulanan (PDF/Print)</strong></li>
                            <li>Badge <strong>★ Terverifikasi Unggul</strong> &amp; posisi teratas di katalog pelanggan</li>
                        </ul>
                        <div class="farmer-package-action">
                            <a href="laporan_bulanan.php" class="form-submit">Buka &amp; Cetak Laporan Bulanan (PDF)</a>
                        </div>
                    <?php else: ?>
                        <p class="farmer-package-note">
                            Anda menggunakan paket gratis (maksimal <strong><?= $batas_gratis; ?> instalasi</strong>). Upgrade ke <strong>Paket Pro (Rp <?= number_format($harga_pro, 0, ',', '.'); ?> / bulan)</strong> untuk membuka fitur tambahan:
                        </p>
                        <ul class="farmer-benefit-list">
                            <li>Instalasi hidroponik <strong>lebih dari <?= $batas_gratis; ?> unit (Unlimited)</strong></li>
                            <li>Ekspor otomatis <strong>Laporan Bulanan PDF</strong> (budidaya, panen, &amp; penjualan)</li>
                            <li>Label <strong>★ Terverifikasi Unggul</strong> dan prioritas urutan teratas di katalog pelanggan</li>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- FORMULIR PENGAJUAN / PERPANJANGAN PAKET PRO -->
                <div class="farmer-upgrade-panel">
                    <?php if ($pengajuan_pending): ?>
                        <span class="table-status is-processing">⏳ Menunggu Konfirmasi Admin</span>
                        <h3 class="farmer-upgrade-title">Pengajuan Upgrade Pro Sedang Diproses</h3>
                        <p class="farmer-upgrade-meta">
                            Durasi: <strong><?= (int) $pengajuan_pending['durasi_bulan']; ?> Bulan</strong> · Nominal: <strong>Rp <?= number_format((float) $pengajuan_pending['nominal'], 0, ',', '.'); ?></strong><br>
                            Metode: <?= htmlspecialchars((string) $pengajuan_pending['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?> · Diajukan <?= date('d/m/Y H:i', strtotime($pengajuan_pending['dibuat_pada'])); ?>
                        </p>
                        <?php if (!empty($pengajuan_pending['bukti_pembayaran'])): ?>
                            <a class="farmer-proof-link" href="../assets/images/bukti_pro/<?= htmlspecialchars($pengajuan_pending['bukti_pembayaran'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank">
                                Lihat Gambar Bukti Transfer
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <h3 class="farmer-upgrade-title">
                            <?= $is_pro ? 'Perpanjang Masa Aktif Pro' : 'Ajukan Upgrade ke Paket Pro'; ?>
                        </h3>
                        <form method="post" enctype="multipart/form-data" class="farmer-upgrade-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                            <label class="farmer-field">Durasi Langganan
                                <select name="durasi_bulan" required>
                                    <option value="1">1 Bulan — Rp <?= number_format($harga_pro * 1, 0, ',', '.'); ?></option>
                                    <option value="3">3 Bulan — Rp <?= number_format($harga_pro * 3, 0, ',', '.'); ?></option>
                                    <option value="6">6 Bulan — Rp <?= number_format($harga_pro * 6, 0, ',', '.'); ?></option>
                                    <option value="12">12 Bulan — Rp <?= number_format($harga_pro * 12, 0, ',', '.'); ?></option>
                                </select>
                            </label>
                            <label class="farmer-field">Metode Pembayaran
                                <select name="metode_pembayaran" required>
                                    <option value="">-- Pilih Metode --</option>
                                    <option value="Transfer Bank (BCA / BRI / BSI)">Transfer Bank (BCA / BRI / BSI)</option>
                                    <option value="QRIS HydroLog">QRIS HydroLog</option>
                                    <option value="E-Wallet (DANA / GoPay / ShopeePay)">E-Wallet (DANA / GoPay / ShopeePay)</option>
                                </select>
                            </label>
                            <label class="farmer-field">Upload Bukti Transfer (JPG/PNG/WEBP, maks 2MB)
                                <input type="file" name="bukti_pembayaran" accept="image/png,image/jpeg,image/webp" required>
                            </label>
                            <label class="farmer-field">Catatan Tambahan (Opsional)
                                <input type="text" name="catatan" maxlength="255" placeholder="Contoh: Transfer a.n. Tirta">
                            </label>
                            <button type="submit" name="ajukan_pro" value="1" class="form-submit farmer-submit">
                                <?= $is_pro ? 'Ajukan Perpanjangan Pro' : 'Kirim Pengajuan Upgrade Pro'; ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($riwayat_rows)): ?>
                <div class="farmer-history">
                    <strong class="farmer-history-title">Riwayat Pengajuan Paket Pro</strong>
                    <div class="data-table-wrap">
                        <table class="data-table data-table-compact">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Durasi</th>
                                    <th>Nominal</th>
                                    <th>Metode</th>
                                    <th>Bukti Bayar</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayat_rows as $rl): ?>
                                    <tr>
                                        <td><?= date('d/m/Y H:i', strtotime($rl['dibuat_pada'])); ?></td>
                                        <td><?= (int) $rl['durasi_bulan']; ?> Bulan</td>
                                        <td>Rp <?= number_format((float) $rl['nominal'], 0, ',', '.'); ?></td>
                                        <td><?= htmlspecialchars((string) $rl['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <?php if (!empty($rl['bukti_pembayaran'])): ?>
                                                <a href="../assets/images/bukti_pro/<?= htmlspecialchars($rl['bukti_pembayaran'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank">Lihat Gambar</a>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="status-badge"><?= htmlspecialchars($rl['status_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </article>
    </main>
</body>
</html>