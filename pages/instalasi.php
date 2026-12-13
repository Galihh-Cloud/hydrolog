<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id_user_login = (int) $_SESSION['id_user'];
$is_admin = ($_SESSION['role'] ?? '') === 'admin';
$batas_gratis = (int) BATAS_INSTALASI_GRATIS;

// Cek status paket langganan petani
$paket_petani = 'gratis';
$jumlah_instalasi_petani = 0;
if (!$is_admin) {
    $stmt_paket = mysqli_prepare($conn, 'SELECT paket_langganan, pro_berlaku_hingga FROM users WHERE id_user = ?');
    mysqli_stmt_bind_param($stmt_paket, 'i', $id_user_login);
    mysqli_stmt_execute($stmt_paket);
    $u_paket = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_paket));
    mysqli_stmt_close($stmt_paket);

    if ($u_paket) {
        $paket_petani = $u_paket['paket_langganan'] ?? 'gratis';
        if ($paket_petani === 'pro' && !empty($u_paket['pro_berlaku_hingga']) && $u_paket['pro_berlaku_hingga'] < date('Y-m-d')) {
            $paket_petani = 'gratis';
        }
    }

    $stmt_cnt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM instalasi WHERE id_user = ?');
    mysqli_stmt_bind_param($stmt_cnt, 'i', $id_user_login);
    mysqli_stmt_execute($stmt_cnt);
    $row_cnt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cnt));
    $jumlah_instalasi_petani = (int) ($row_cnt['total'] ?? 0);
    mysqli_stmt_close($stmt_cnt);
}

$error = '';

// proses tambah data (create)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $nama_instalasi   = trim((string) ($_POST['nama_instalasi'] ?? ''));
    $lokasi           = trim((string) ($_POST['lokasi'] ?? ''));
    $kapasitas_lubang = (int) ($_POST['kapasitas_lubang'] ?? 0);
    $id_sistem        = (int) ($_POST['id_sistem'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!$is_admin && $paket_petani === 'gratis' && $jumlah_instalasi_petani >= $batas_gratis) {
        $error = "Batas kuota akun Gratis maksimal $batas_gratis instalasi sudah tercapai. Upgrade ke Paket Pro di menu Profil Petani untuk instalasi tanpa batas.";
    } elseif ($nama_instalasi === '' || $lokasi === '' || $kapasitas_lubang < 1 || $id_sistem < 1) {
        $error = 'Lengkapi seluruh data instalasi dengan valid.';
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO instalasi (nama_instalasi, lokasi, kapasitas_lubang, id_sistem, id_user) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssiii', $nama_instalasi, $lokasi, $kapasitas_lubang, $id_sistem, $id_user_login);
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header('Location: instalasi.php?pesan=berhasil_tambah');
            exit;
        }
        $error = 'Gagal menambah data instalasi.';
        mysqli_stmt_close($stmt);
    }
}

// proses ubah data (update)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_instalasi     = (int) ($_POST['id_instalasi'] ?? 0);
    $nama_instalasi   = trim((string) ($_POST['nama_instalasi'] ?? ''));
    $lokasi           = trim((string) ($_POST['lokasi'] ?? ''));
    $kapasitas_lubang = (int) ($_POST['kapasitas_lubang'] ?? 0);
    $id_sistem        = (int) ($_POST['id_sistem'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_instalasi < 1 || $nama_instalasi === '' || $lokasi === '' || $kapasitas_lubang < 1 || $id_sistem < 1) {
        $error = 'Lengkapi seluruh data instalasi dengan valid.';
    } else {
        if ($is_admin) {
            $stmt = mysqli_prepare($conn, 'UPDATE instalasi SET nama_instalasi = ?, lokasi = ?, kapasitas_lubang = ?, id_sistem = ? WHERE id_instalasi = ?');
            mysqli_stmt_bind_param($stmt, 'ssiii', $nama_instalasi, $lokasi, $kapasitas_lubang, $id_sistem, $id_instalasi);
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE instalasi SET nama_instalasi = ?, lokasi = ?, kapasitas_lubang = ?, id_sistem = ? WHERE id_instalasi = ? AND (id_user = ? OR id_user IS NULL)');
            mysqli_stmt_bind_param($stmt, 'ssiiii', $nama_instalasi, $lokasi, $kapasitas_lubang, $id_sistem, $id_instalasi, $id_user_login);
        }

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header('Location: instalasi.php?pesan=berhasil_update');
            exit;
        }
        $error = 'Gagal mengubah data instalasi.';
        mysqli_stmt_close($stmt);
    }
}

// proses hapus data (delete via POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $id_hapus = (int) ($_POST['id_instalasi'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($id_hapus < 1) {
        $error = 'ID instalasi tidak valid.';
    } else {
        try {
            if ($is_admin) {
                $stmt = mysqli_prepare($conn, 'DELETE FROM instalasi WHERE id_instalasi = ?');
                mysqli_stmt_bind_param($stmt, 'i', $id_hapus);
            } else {
                $stmt = mysqli_prepare($conn, 'DELETE FROM instalasi WHERE id_instalasi = ? AND (id_user = ? OR id_user IS NULL)');
                mysqli_stmt_bind_param($stmt, 'ii', $id_hapus, $id_user_login);
            }
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header('Location: instalasi.php?pesan=berhasil_hapus');
                exit;
            }
            mysqli_stmt_close($stmt);
            $error = 'Gagal menghapus data instalasi.';
        } catch (Throwable $e) {
            $error = 'Gagal menghapus data (kemungkinan instalasi masih dipakai di Batch Tanam).';
        }
    }
}

// ambil data untuk di edit (dengan validasi kepemilikan)
$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    if ($is_admin) {
        $stmt_edit = mysqli_prepare($conn, 'SELECT * FROM instalasi WHERE id_instalasi = ?');
        mysqli_stmt_bind_param($stmt_edit, 'i', $id_edit);
    } else {
        $stmt_edit = mysqli_prepare($conn, 'SELECT * FROM instalasi WHERE id_instalasi = ? AND (id_user = ? OR id_user IS NULL)');
        mysqli_stmt_bind_param($stmt_edit, 'ii', $id_edit, $id_user_login);
    }
    mysqli_stmt_execute($stmt_edit);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_edit));
    mysqli_stmt_close($stmt_edit);
}

// ambil data dropdown sistem hidroponik & tabel instalasi (join)
$result_sistem = mysqli_query($conn, "SELECT * FROM sistem_hidroponik ORDER BY nama_sistem ASC");
$filter_instalasi = $is_admin ? '' : "WHERE instalasi.id_user = $id_user_login OR instalasi.id_user IS NULL";
$result_instalasi = mysqli_query($conn, "SELECT instalasi.*, sistem_hidroponik.nama_sistem, users.nama AS nama_pemilik, users.nama_kebun 
                                         FROM instalasi 
                                         JOIN sistem_hidroponik ON instalasi.id_sistem = sistem_hidroponik.id_sistem 
                                         LEFT JOIN users ON instalasi.id_user = users.id_user
                                         $filter_instalasi
                                         ORDER BY instalasi.id_instalasi ASC");
$kuota_penuh = (!$is_admin && $paket_petani === 'gratis' && $jumlah_instalasi_petani >= $batas_gratis && !$data_edit);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Instalasi - Hydrolog</title>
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
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
    <h1 data-eyebrow="Master Instalasi Kebun">Data Master Instalasi Hidroponik</h1>
    <p>Kelola lokasi, kapasitas tanam, dan sistem hidroponik yang digunakan.</p>

    <?php if (!$is_admin): ?>
        <div class="dashboard-panel farmer-quota-bar">
            <div>
                <strong>Kuota Instalasi Paket <?= $paket_petani === 'pro' ? 'Pro (Tanpa Batas)' : 'Gratis'; ?>:</strong>
                <span><?= $jumlah_instalasi_petani; ?><?= $paket_petani === 'gratis' ? " / $batas_gratis instalasi terpakai" : ' instalasi aktif'; ?></span>
            </div>
            <?php if ($paket_petani === 'gratis'): ?>
                <a href="profil_petani.php#paket-pro" class="form-submit">Upgrade Pro (Unlimited + Laporan PDF)</a>
            <?php else: ?>
                <a href="laporan_bulanan.php" class="form-submit">Cetak Laporan Bulanan (PDF)</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['pesan'])): ?>
        <p class="form-message is-success" role="status">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Data instalasi berhasil ditambahkan!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data instalasi berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data instalasi berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <!-- FORM TAMBAH / EDIT INSTALASI -->
    <h3><?= $data_edit ? "Edit Data Instalasi" : "Tambah Instalasi Baru"; ?></h3>
    <?php if ($kuota_penuh): ?>
        <p class="form-message is-error" role="alert">
            Anda sudah mencapai batas maksimal <strong><?= $batas_gratis; ?> instalasi</strong> untuk akun Gratis. Silakan <a href="profil_petani.php#paket-pro">Upgrade ke Paket Pro</a> untuk membuka instalasi tanpa batas, badge Mitra Unggulan, dan ekspor laporan PDF bulanan.
        </p>
    <?php else: ?>
        <form method="POST" action="instalasi.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($data_edit): ?>
                <input type="hidden" name="id_instalasi" value="<?= (int) $data_edit['id_instalasi']; ?>">
            <?php endif; ?>

            <label>Nama Instalasi (contoh: GH-A Rak 2):</label><br>
            <input type="text" name="nama_instalasi" required value="<?= $data_edit ? htmlspecialchars($data_edit['nama_instalasi'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

            <label>Lokasi:</label><br>
            <input type="text" name="lokasi" required value="<?= $data_edit ? htmlspecialchars($data_edit['lokasi'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

            <label>Kapasitas Lubang Tanam:</label><br>
            <input type="number" name="kapasitas_lubang" min="1" required value="<?= $data_edit ? (int) $data_edit['kapasitas_lubang'] : ''; ?>"><br><br>

            <label>Sistem Hidroponik:</label><br>
            <select name="id_sistem" required>
                <option value="">-- Pilih Sistem --</option>
                <?php while ($sis = mysqli_fetch_assoc($result_sistem)): ?>
                    <option value="<?= (int) $sis['id_sistem']; ?>" <?= ($data_edit && $data_edit['id_sistem'] == $sis['id_sistem']) ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($sis['nama_sistem'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endwhile; ?>
            </select><br><br>

            <?php if ($data_edit): ?>
                <button type="submit" name="update" value="1">Simpan Perubahan</button>
                <a href="instalasi.php">Batal</a>
            <?php else: ?>
                <button type="submit" name="tambah" value="1">Tambah Instalasi</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <hr>

    <!-- TABEL DAFTAR INSTALASI -->
    <h3>Daftar Instalasi</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-compact">
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Instalasi</th>
                <th>Kebun / Pemilik</th>
                <th>Lokasi</th>
                <th>Kapasitas Lubang</th>
                <th>Sistem Hidroponik</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; while ($row = mysqli_fetch_assoc($result_instalasi)): ?>
            <tr>
                <td><?= $no++; ?></td>
                <td><?= htmlspecialchars($row['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= htmlspecialchars($row['nama_kebun'] ?: ($row['nama_pemilik'] ?: 'Kebun Utama'), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= htmlspecialchars($row['lokasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= (int) $row['kapasitas_lubang']; ?> lubang</td>
                <td><?= htmlspecialchars($row['nama_sistem'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <a href="instalasi.php?edit=<?= (int) $row['id_instalasi']; ?>">Edit</a>
                    <form method="post" class="inline-action-form" onsubmit="return confirm('Yakin ingin menghapus instalasi ini?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="id_instalasi" value="<?= (int) $row['id_instalasi']; ?>">
                        <button type="submit" name="hapus" value="1">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>