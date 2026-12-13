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

function upload_gambar_tanaman(array $file, ?string $gambar_lama = null): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $gambar_lama];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah gambar tanaman.'];
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran gambar maksimal 2 MB.'];
    }

    $allowed_mimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
    } elseif (function_exists('mime_content_type')) {
        $mime = mime_content_type($file['tmp_name']);
    } else {
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $extension_mimes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
        ];
        $mime = $extension_mimes[$extension] ?? '';
    }

    if (!isset($allowed_mimes[$mime])) {
        return ['ok' => false, 'error' => 'Format gambar harus JPG, PNG, atau WEBP.'];
    }

    $folder = __DIR__ . '/../assets/images/tanaman/';
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    $filename = 'tanaman_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed_mimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file gambar ke server.'];
    }

    if ($gambar_lama && is_file($folder . $gambar_lama)) {
        unlink($folder . $gambar_lama);
    }

    return ['ok' => true, 'filename' => $filename];
}

if (!$is_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah'])) {
        $nama_tanaman    = trim((string) ($_POST['nama_tanaman'] ?? ''));
        $umur_panen_hari = (int) ($_POST['umur_panen_hari'] ?? 0);
        $ph_min          = (float) ($_POST['ph_min'] ?? 0);
        $ph_max          = (float) ($_POST['ph_max'] ?? 0);
        $ppm_min         = (int) ($_POST['ppm_min'] ?? 0);
        $ppm_max         = (int) ($_POST['ppm_max'] ?? 0);

        if ($nama_tanaman === '' || strlen($nama_tanaman) > 100 || $umur_panen_hari < 1 || $ph_min <= 0 || $ph_max < $ph_min || $ppm_min < 0 || $ppm_max < $ppm_min) {
            $error = 'Periksa kembali nama tanaman, umur panen, rentang pH, dan PPM.';
        } else {
            $upload = upload_gambar_tanaman($_FILES['gambar'] ?? []);
            if (!$upload['ok']) {
                $error = $upload['error'];
            } else {
                $stmt = mysqli_prepare($conn, 'INSERT INTO tanaman (id_user, nama_tanaman, umur_panen_hari, ph_min, ph_max, ppm_min, ppm_max, gambar) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($stmt, 'isiddiis', $id_user_login, $nama_tanaman, $umur_panen_hari, $ph_min, $ph_max, $ppm_min, $ppm_max, $upload['filename']);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header('Location: tanaman.php?pesan=berhasil_tambah');
                    exit;
                }
                $error = 'Gagal menambah data tanaman.';
                mysqli_stmt_close($stmt);
            }
        }
    } elseif (isset($_POST['update'])) {
        $id_tanaman      = (int) ($_POST['id_tanaman'] ?? 0);
        $nama_tanaman    = trim((string) ($_POST['nama_tanaman'] ?? ''));
        $umur_panen_hari = (int) ($_POST['umur_panen_hari'] ?? 0);
        $ph_min          = (float) ($_POST['ph_min'] ?? 0);
        $ph_max          = (float) ($_POST['ph_max'] ?? 0);
        $ppm_min         = (int) ($_POST['ppm_min'] ?? 0);
        $ppm_max         = (int) ($_POST['ppm_max'] ?? 0);

        $stmt_lama = mysqli_prepare($conn, 'SELECT gambar FROM tanaman WHERE id_tanaman = ? AND id_user = ?');
        mysqli_stmt_bind_param($stmt_lama, 'ii', $id_tanaman, $id_user_login);
        mysqli_stmt_execute($stmt_lama);
        $row_lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_lama));
        mysqli_stmt_close($stmt_lama);

        if (!$row_lama) {
            $error = 'Data tanaman tidak ditemukan.';
        } elseif ($nama_tanaman === '' || strlen($nama_tanaman) > 100 || $umur_panen_hari < 1 || $ph_min <= 0 || $ph_max < $ph_min || $ppm_min < 0 || $ppm_max < $ppm_min) {
            $error = 'Periksa kembali nama tanaman, umur panen, rentang pH, dan PPM.';
        } else {
            $gambar_lama = $row_lama['gambar'] ?? null;
            $upload = upload_gambar_tanaman($_FILES['gambar'] ?? [], $gambar_lama);
            if (!$upload['ok']) {
                $error = $upload['error'];
            } else {
                $stmt = mysqli_prepare($conn, 'UPDATE tanaman SET nama_tanaman = ?, umur_panen_hari = ?, ph_min = ?, ph_max = ?, ppm_min = ?, ppm_max = ?, gambar = ? WHERE id_tanaman = ? AND id_user = ?');
                mysqli_stmt_bind_param($stmt, 'siddiisii', $nama_tanaman, $umur_panen_hari, $ph_min, $ph_max, $ppm_min, $ppm_max, $upload['filename'], $id_tanaman, $id_user_login);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header('Location: tanaman.php?pesan=berhasil_update');
                    exit;
                }
                $error = 'Gagal mengubah data tanaman.';
                mysqli_stmt_close($stmt);
            }
        }
    } elseif (isset($_POST['hapus'])) {
        $id_hapus = (int) ($_POST['id_tanaman'] ?? 0);
        $stmt_cek = mysqli_prepare($conn, 'SELECT gambar FROM tanaman WHERE id_tanaman = ? AND id_user = ?');
        mysqli_stmt_bind_param($stmt_cek, 'ii', $id_hapus, $id_user_login);
        mysqli_stmt_execute($stmt_cek);
        $row_hapus = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));
        mysqli_stmt_close($stmt_cek);

        if ($row_hapus) {
            try {
                $stmt_del = mysqli_prepare($conn, 'DELETE FROM tanaman WHERE id_tanaman = ? AND id_user = ?');
                mysqli_stmt_bind_param($stmt_del, 'ii', $id_hapus, $id_user_login);
                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);
                    if (!empty($row_hapus['gambar'])) {
                        $path = __DIR__ . '/../assets/images/tanaman/' . $row_hapus['gambar'];
                        if (is_file($path)) {
                            unlink($path);
                        }
                    }
                    header('Location: tanaman.php?pesan=berhasil_hapus');
                    exit;
                }
                mysqli_stmt_close($stmt_del);
                $error = 'Gagal menghapus data tanaman.';
            } catch (Throwable $e) {
                $error = 'Gagal menghapus data (kemungkinan tanaman masih dipakai di Batch Tanam).';
            }
        }
    }
}

$data_edit = null;
if (!$is_admin && isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    $stmt_edit = mysqli_prepare($conn, 'SELECT * FROM tanaman WHERE id_tanaman = ? AND id_user = ?');
    mysqli_stmt_bind_param($stmt_edit, 'ii', $id_edit, $id_user_login);
    mysqli_stmt_execute($stmt_edit);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_edit));
    mysqli_stmt_close($stmt_edit);
}

if ($is_admin) {
    $result_tanaman = mysqli_query(
        $conn,
        "SELECT t.*, COALESCE(u.nama_kebun, u.nama, 'Tidak diketahui') AS nama_kebun
         FROM tanaman t
         LEFT JOIN users u ON u.id_user = t.id_user
         ORDER BY nama_kebun ASC, t.id_tanaman ASC"
    );
} else {
    $result_tanaman = mysqli_query($conn, "SELECT * FROM tanaman WHERE id_user = $id_user_login ORDER BY id_tanaman ASC");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Tanaman - Hydrolog</title>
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
    <h1 data-eyebrow="<?= $is_admin ? 'Data Tanaman Mitra' : 'Varietas Tanaman Kebun'; ?>"><?= $is_admin ? 'Pemantauan Tanaman Mitra' : 'Data Tanaman Kebun'; ?></h1>
    <p><?= $is_admin
        ? 'Pantau varietas tanaman beserta standar nutrisi yang dibudidayakan oleh masing-masing kebun mitra.'
        : 'Atur jenis tanaman, foto katalog, dan parameter pertumbuhan hidroponik di kebun Anda.'; ?></p>

    <?php if (isset($_GET['pesan'])): ?>
        <p class="form-message is-success">
            <?php
            if ($_GET['pesan'] == 'berhasil_tambah') echo "Data tanaman berhasil ditambahkan!";
            elseif ($_GET['pesan'] == 'berhasil_update') echo "Data tanaman berhasil diperbarui!";
            elseif ($_GET['pesan'] == 'berhasil_hapus') echo "Data tanaman berhasil dihapus!";
            ?>
        </p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="form-message is-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if (!$is_admin): ?>
    <h3><?= $data_edit ? "Edit Data Tanaman" : "Tambah Tanaman Baru"; ?></h3>
    <form method="POST" action="tanaman.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_tanaman" value="<?= (int) $data_edit['id_tanaman']; ?>">
        <?php endif; ?>

        <label>Nama Tanaman:</label><br>
        <input type="text" name="nama_tanaman" required value="<?= $data_edit ? htmlspecialchars($data_edit['nama_tanaman'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>Foto Tanaman (untuk Katalog Panen, JPG/PNG/WEBP maks 2MB):</label><br>
        <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp"><br>
        <?php if (!empty($data_edit['gambar'])): ?>
            <small>Foto saat ini: <?= htmlspecialchars($data_edit['gambar'], ENT_QUOTES, 'UTF-8'); ?></small><br><br>
        <?php endif; ?>

        <label>Umur Panen (Hari):</label><br>
        <input type="number" name="umur_panen_hari" min="1" required value="<?= $data_edit ? (int) $data_edit['umur_panen_hari'] : ''; ?>"><br><br>

        <label>pH Minimal (contoh: 5.5):</label><br>
        <input type="number" step="0.01" name="ph_min" required value="<?= $data_edit ? htmlspecialchars((string) $data_edit['ph_min'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>pH Maksimal (contoh: 6.5):</label><br>
        <input type="number" step="0.01" name="ph_max" required value="<?= $data_edit ? htmlspecialchars((string) $data_edit['ph_max'], ENT_QUOTES, 'UTF-8') : ''; ?>"><br><br>

        <label>PPM Minimal:</label><br>
        <input type="number" name="ppm_min" min="0" required value="<?= $data_edit ? (int) $data_edit['ppm_min'] : ''; ?>"><br><br>

        <label>PPM Maksimal:</label><br>
        <input type="number" name="ppm_max" min="0" required value="<?= $data_edit ? (int) $data_edit['ppm_max'] : ''; ?>"><br><br>

        <?php if ($data_edit): ?>
            <button type="submit" name="update" value="1">Simpan Perubahan</button>
            <a href="tanaman.php">Batal</a>
        <?php else: ?>
            <button type="submit" name="tambah" value="1">Tambah Tanaman</button>
        <?php endif; ?>
    </form>
    <hr>
    <?php endif; ?>

    <h3>Daftar Tanaman</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-compact">
        <thead>
            <tr>
                <th>No</th>
                <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                <th>Foto</th>
                <th>Nama Tanaman</th>
                <th>Umur Panen</th>
                <th>Rentang pH Ideal</th>
                <th>Rentang PPM Ideal</th>
                <?php if (!$is_admin): ?><th>Aksi</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (mysqli_num_rows($result_tanaman) === 0): ?>
                <tr><td colspan="7">Belum ada data tanaman.</td></tr>
            <?php endif; ?>
            <?php $no = 1; while ($row = mysqli_fetch_assoc($result_tanaman)): ?>
            <tr>
                <td><?= $no++; ?></td>
                <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($row['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                <td>
                    <?php if (!empty($row['gambar'])): ?>
                        <img class="plant-thumb" src="../assets/images/tanaman/<?= htmlspecialchars($row['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php else: ?>
                        <span>—</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= (int) $row['umur_panen_hari']; ?> hari</td>
                <td><?= htmlspecialchars((string) $row['ph_min'], ENT_QUOTES, 'UTF-8'); ?> - <?= htmlspecialchars((string) $row['ph_max'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= (int) $row['ppm_min']; ?> - <?= (int) $row['ppm_max']; ?> ppm</td>
                <?php if (!$is_admin): ?>
                <td>
                    <a href="tanaman.php?edit=<?= (int) $row['id_tanaman']; ?>">Edit</a>
                    <form method="post" class="inline-action-form" onsubmit="return confirm('Yakin ingin menghapus tanaman ini?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="id_tanaman" value="<?= (int) $row['id_tanaman']; ?>">
                        <button type="submit" name="hapus" value="1">Hapus</button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    </div>
    </main>
</body>
</html>