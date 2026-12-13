<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = ($_SESSION['role'] ?? '') === 'admin';
$id_user_login = (int) ($_SESSION['id_user'] ?? 0);

$error = '';
$notice = isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_simpan'
    ? 'Perubahan data hama dan serangan berhasil diproses.'
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['simpan_hama'])) {
        $id_hama = isset($_POST['id_hama']) ? (int) $_POST['id_hama'] : 0;
        $nama = isset($_POST['nama_hama']) ? trim((string) $_POST['nama_hama']) : '';
        $jenis = isset($_POST['jenis']) ? trim((string) $_POST['jenis']) : '';
        $gejala = isset($_POST['gejala']) ? trim((string) $_POST['gejala']) : '';
        $penanganan = isset($_POST['penanganan']) ? trim((string) $_POST['penanganan']) : '';
        if ($nama === '' || strlen($nama) > 100 || !in_array($jenis, ['Hama', 'Penyakit'], true) || $gejala === '' || $penanganan === '') {
            $error = 'Nama, jenis, gejala, dan penanganan perlu diisi dengan benar.';
        } else {
            if ($id_hama > 0) {
                $save = mysqli_prepare($conn, 'UPDATE hama_penyakit SET nama_hama = ?, jenis = ?, gejala = ?, penanganan = ? WHERE id_hama = ?');
                if ($save) {
                    mysqli_stmt_bind_param($save, 'ssssi', $nama, $jenis, $gejala, $penanganan, $id_hama);
                }
            } else {
                $save = mysqli_prepare($conn, 'INSERT INTO hama_penyakit (nama_hama, jenis, gejala, penanganan) VALUES (?, ?, ?, ?)');
                if ($save) {
                    mysqli_stmt_bind_param($save, 'ssss', $nama, $jenis, $gejala, $penanganan);
                }
            }
            try {
                if (!$save || !mysqli_stmt_execute($save)) {
                    throw new RuntimeException($save ? mysqli_stmt_error($save) : mysqli_error($conn));
                }
                mysqli_stmt_close($save);
                header('Location: hama.php?pesan=berhasil_simpan');
                exit;
            } catch (Throwable $exception) {
                error_log('Gagal menyimpan data hama/penyakit: ' . $exception->getMessage());
                $error = 'Gagal menyimpan data hama/penyakit.';
            }
        }
    } elseif (isset($_POST['tambah_serangan'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_hama = isset($_POST['serangan_id_hama']) ? (int) $_POST['serangan_id_hama'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        $tingkat = isset($_POST['tingkat_serangan']) ? trim((string) $_POST['tingkat_serangan']) : '';
        $tindakan = isset($_POST['tindakan']) ? trim((string) $_POST['tindakan']) : '';
        if ($id_batch < 1 || $id_hama < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !in_array($tingkat, ['Ringan', 'Sedang', 'Berat'], true) || $tindakan === '') {
            $error = 'Isi batch, hama/penyakit, tanggal, tingkat serangan, dan tindakan.';
        } else {
            if ($is_admin) {
                $stmt_b = mysqli_prepare($conn, 'SELECT id_batch FROM batch_tanam WHERE id_batch = ?');
                mysqli_stmt_bind_param($stmt_b, 'i', $id_batch);
            } else {
                $stmt_b = mysqli_prepare(
                    $conn,
                    'SELECT b.id_batch FROM batch_tanam b
                     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                     WHERE b.id_batch = ? AND i.id_user = ?'
                );
                mysqli_stmt_bind_param($stmt_b, 'ii', $id_batch, $id_user_login);
            }
            mysqli_stmt_execute($stmt_b);
            mysqli_stmt_store_result($stmt_b);
            $valid_batch = mysqli_stmt_num_rows($stmt_b) === 1;
            mysqli_stmt_close($stmt_b);

            if (!$valid_batch) {
                $error = 'Batch tanam tidak ditemukan atau bukan milik kebun Anda.';
            } else {
                try {
                    $save = mysqli_prepare($conn, 'INSERT INTO serangan_hama (id_batch, id_hama, tanggal, tingkat_serangan, tindakan) VALUES (?, ?, ?, ?, ?)');
                    if (!$save) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($save, 'iisss', $id_batch, $id_hama, $tanggal, $tingkat, $tindakan);
                    if (!mysqli_stmt_execute($save)) {
                        throw new RuntimeException(mysqli_stmt_error($save));
                    }
                    mysqli_stmt_close($save);
                    header('Location: hama.php?pesan=berhasil_simpan');
                    exit;
                } catch (Throwable $exception) {
                    error_log('Gagal mencatat serangan hama: ' . $exception->getMessage());
                    $error = 'Serangan belum tersimpan. Periksa apakah catatan dengan batch, hama, dan tanggal yang sama sudah ada.';
                }
            }
        }
    } elseif (isset($_POST['hapus_serangan'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_hama = isset($_POST['serangan_id_hama']) ? (int) $_POST['serangan_id_hama'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        try {
            if ($is_admin) {
                $delete = mysqli_prepare($conn, 'DELETE FROM serangan_hama WHERE id_batch = ? AND id_hama = ? AND tanggal = ?');
                mysqli_stmt_bind_param($delete, 'iis', $id_batch, $id_hama, $tanggal);
            } else {
                $delete = mysqli_prepare(
                    $conn,
                    'DELETE s FROM serangan_hama s
                     JOIN batch_tanam b ON b.id_batch = s.id_batch
                     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                     WHERE s.id_batch = ? AND s.id_hama = ? AND s.tanggal = ? AND i.id_user = ?'
                );
                mysqli_stmt_bind_param($delete, 'iisi', $id_batch, $id_hama, $tanggal, $id_user_login);
            }
            if (!$delete || !mysqli_stmt_execute($delete)) {
                throw new RuntimeException($delete ? mysqli_stmt_error($delete) : mysqli_error($conn));
            }
            mysqli_stmt_close($delete);
            header('Location: hama.php?pesan=berhasil_simpan');
            exit;
        } catch (Throwable $exception) {
            error_log('Gagal menghapus catatan serangan: ' . $exception->getMessage());
            $error = 'Catatan serangan belum berhasil dihapus.';
        }
    } elseif (isset($_POST['hapus_hama'])) {
        $id_hama = isset($_POST['id_hama']) ? (int) $_POST['id_hama'] : 0;
        try {
            $delete = mysqli_prepare($conn, 'DELETE FROM hama_penyakit WHERE id_hama = ?');
            if (!$delete) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($delete, 'i', $id_hama);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);
            header('Location: hama.php?pesan=berhasil_simpan');
            exit;
        } catch (Throwable $exception) {
            error_log('Gagal menghapus referensi hama: ' . $exception->getMessage());
            $error = 'Data tidak dapat dihapus karena sudah dipakai dalam riwayat serangan.';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $edit_statement = mysqli_prepare($conn, 'SELECT * FROM hama_penyakit WHERE id_hama = ?');
    if ($edit_statement) {
        mysqli_stmt_bind_param($edit_statement, 'i', $id_edit);
        mysqli_stmt_execute($edit_statement);
        $edit_result = mysqli_stmt_get_result($edit_statement);
        $edit = $edit_result ? mysqli_fetch_assoc($edit_result) : null;
        mysqli_stmt_close($edit_statement);
    }
}

$owner_where = $is_admin ? '' : " WHERE i.id_user = $id_user_login";
$pests = mysqli_query($conn, 'SELECT * FROM hama_penyakit ORDER BY jenis, nama_hama');
$batches = mysqli_query(
    $conn,
    "SELECT b.id_batch, t.nama_tanaman
     FROM batch_tanam b
     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
     JOIN tanaman t ON t.id_tanaman = b.id_tanaman
     $owner_where
     ORDER BY b.id_batch DESC"
);
$attacks = mysqli_query(
    $conn,
    "SELECT s.id_batch, s.id_hama, s.tanggal, s.tingkat_serangan, s.tindakan, h.nama_hama, h.jenis,
            COALESCE(u.nama_kebun, u.nama, 'Kebun Utama') AS nama_kebun
     FROM serangan_hama s
     JOIN hama_penyakit h ON h.id_hama = s.id_hama
     JOIN batch_tanam b ON b.id_batch = s.id_batch
     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
     LEFT JOIN users u ON u.id_user = i.id_user
     $owner_where
     ORDER BY s.tanggal DESC"
);
if (!$pests || !$batches || !$attacks) {
    die('Gagal memuat data hama dan penyakit: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hama &amp; Penyakit - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span><span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a>
            <div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
        <h1 data-eyebrow="Hama &amp; Penyakit Tanaman">Hama &amp; penyakit</h1>
        <p>Kelola referensi gangguan tanaman dan catat serangannya per batch.</p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <h3><?= $edit ? 'Ubah referensi' : 'Tambah referensi hama/penyakit'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($edit): ?><input type="hidden" name="id_hama" value="<?= (int) $edit['id_hama']; ?>"><?php endif; ?>
            <label>Nama:</label><br><input type="text" name="nama_hama" maxlength="100" required value="<?= htmlspecialchars($edit['nama_hama'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Jenis:</label><br><select name="jenis" required><option value="">Pilih jenis</option><option value="Hama" <?= ($edit['jenis'] ?? '') === 'Hama' ? 'selected' : ''; ?>>Hama</option><option value="Penyakit" <?= ($edit['jenis'] ?? '') === 'Penyakit' ? 'selected' : ''; ?>>Penyakit</option></select><br><br>
            <label>Gejala:</label><br><textarea name="gejala" rows="3" required><?= htmlspecialchars($edit['gejala'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea><br><br>
            <label>Penanganan:</label><br><textarea name="penanganan" rows="3" required><?= htmlspecialchars($edit['penanganan'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea><br><br>
            <button type="submit" name="simpan_hama" value="1">Simpan referensi</button>
            <?php if ($edit): ?><a href="hama.php">Batal</a><?php endif; ?>
        </form>

        <h3>Daftar referensi</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead><tr><th>Nama</th><th>Jenis</th><th>Gejala</th><th>Penanganan</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (mysqli_num_rows($pests) === 0): ?><tr><td colspan="5">Belum ada referensi hama/penyakit.</td></tr><?php endif; ?>
                    <?php while ($pest = mysqli_fetch_assoc($pests)): ?>
                        <tr>
                            <td><?= htmlspecialchars($pest['nama_hama'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($pest['jenis'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($pest['gejala'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($pest['penanganan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><a href="hama.php?edit=<?= (int) $pest['id_hama']; ?>">Edit</a><form method="post" class="inline-action-form" onsubmit="return confirm('Hapus referensi ini?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="id_hama" value="<?= (int) $pest['id_hama']; ?>"><button type="submit" name="hapus_hama" value="1">Hapus</button></form></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <h3>Catat serangan pada batch</h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <label>Batch:</label><br><select name="id_batch" required><option value="">Pilih batch</option><?php while ($batch = mysqli_fetch_assoc($batches)): ?><option value="<?= (int) $batch['id_batch']; ?>">Batch #<?= (int) $batch['id_batch']; ?> · <?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></option><?php endwhile; ?></select><br><br>
            <label>Hama/penyakit:</label><br><select name="serangan_id_hama" required><option value="">Pilih referensi</option><?php mysqli_data_seek($pests, 0); while ($pest = mysqli_fetch_assoc($pests)): ?><option value="<?= (int) $pest['id_hama']; ?>"><?= htmlspecialchars($pest['nama_hama'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($pest['jenis'], ENT_QUOTES, 'UTF-8'); ?>)</option><?php endwhile; ?></select><br><br>
            <label>Tanggal:</label><br><input type="date" name="tanggal" value="<?= date('Y-m-d'); ?>" required><br><br>
            <label>Tingkat serangan:</label><br><select name="tingkat_serangan" required><option value="">Pilih tingkat</option><option>Ringan</option><option>Sedang</option><option>Berat</option></select><br><br>
            <label>Tindakan:</label><br><textarea name="tindakan" rows="3" required></textarea><br><br>
            <button type="submit" name="tambah_serangan" value="1">Simpan serangan</button>
        </form>

        <h3>Riwayat serangan</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                        <th>Batch</th>
                        <th>Hama/penyakit</th>
                        <th>Tingkat</th>
                        <th>Tindakan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($attacks) === 0): ?><tr><td colspan="6">Belum ada catatan serangan.</td></tr><?php endif; ?>
                    <?php while ($attack = mysqli_fetch_assoc($attacks)): ?>
                        <tr>
                            <td><?= htmlspecialchars($attack['tanggal'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($attack['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                            <td>#<?= (int) $attack['id_batch']; ?></td>
                            <td><?= htmlspecialchars($attack['nama_hama'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($attack['jenis'], ENT_QUOTES, 'UTF-8'); ?>)</td>
                            <td><?= htmlspecialchars($attack['tingkat_serangan'], ENT_QUOTES, 'UTF-8'); ?></td><td><?= htmlspecialchars($attack['tindakan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><form method="post" class="inline-action-form" onsubmit="return confirm('Hapus catatan serangan ini?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="id_batch" value="<?= (int) $attack['id_batch']; ?>"><input type="hidden" name="serangan_id_hama" value="<?= (int) $attack['id_hama']; ?>"><input type="hidden" name="tanggal" value="<?= htmlspecialchars($attack['tanggal'], ENT_QUOTES, 'UTF-8'); ?>"><button type="submit" name="hapus_serangan" value="1">Hapus</button></form></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>