<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$is_admin = $_SESSION['role'] === 'admin';
$id_user_login = (int) $_SESSION['id_user'];
$error = '';
$notice = isset($_GET['pesan']) ? 'Perubahan sistem hidroponik berhasil disimpan.' : '';

if (!$is_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['simpan_sistem'])) {
        $id_sistem = isset($_POST['id_sistem']) ? (int) $_POST['id_sistem'] : 0;
        $nama = isset($_POST['nama_sistem']) ? trim((string) $_POST['nama_sistem']) : '';
        $deskripsi = isset($_POST['deskripsi']) ? trim((string) $_POST['deskripsi']) : '';
        if ($nama === '' || strlen($nama) > 100) {
            $error = 'Nama sistem wajib diisi dan maksimal 100 karakter.';
        } else {
            try {
                if ($id_sistem > 0) {
                    $save = mysqli_prepare($conn, 'UPDATE sistem_hidroponik SET nama_sistem = ?, deskripsi = NULLIF(?, \'\') WHERE id_sistem = ? AND id_user = ?');
                    mysqli_stmt_bind_param($save, 'ssii', $nama, $deskripsi, $id_sistem, $id_user_login);
                } else {
                    $save = mysqli_prepare($conn, 'INSERT INTO sistem_hidroponik (id_user, nama_sistem, deskripsi) VALUES (?, ?, NULLIF(?, \'\'))');
                    mysqli_stmt_bind_param($save, 'iss', $id_user_login, $nama, $deskripsi);
                }
                if (!mysqli_stmt_execute($save)) {
                    throw new RuntimeException(mysqli_stmt_error($save));
                }
                mysqli_stmt_close($save);
                header('Location: sistem.php?pesan=berhasil');
                exit;
            } catch (Throwable $exception) {
                error_log('Gagal menyimpan sistem hidroponik: ' . $exception->getMessage());
                $error = 'Sistem hidroponik belum berhasil disimpan.';
            }
        }
    } elseif (isset($_POST['hapus_sistem'])) {
        $id_sistem = isset($_POST['id_sistem']) ? (int) $_POST['id_sistem'] : 0;
        try {
            $delete = mysqli_prepare($conn, 'DELETE FROM sistem_hidroponik WHERE id_sistem = ? AND id_user = ?');
            mysqli_stmt_bind_param($delete, 'ii', $id_sistem, $id_user_login);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);
            header('Location: sistem.php?pesan=berhasil');
            exit;
        } catch (Throwable $exception) {
            error_log('Gagal menghapus sistem hidroponik: ' . $exception->getMessage());
            $error = 'Sistem tidak dapat dihapus karena mungkin masih dipakai instalasi.';
        }
    }
}

$edit = null;
if (!$is_admin && isset($_GET['edit'])) {
    $edit_statement = mysqli_prepare($conn, 'SELECT * FROM sistem_hidroponik WHERE id_sistem = ? AND id_user = ?');
    if ($edit_statement) {
        $edit_id = (int) $_GET['edit'];
        mysqli_stmt_bind_param($edit_statement, 'ii', $edit_id, $id_user_login);
        mysqli_stmt_execute($edit_statement);
        $edit_result = mysqli_stmt_get_result($edit_statement);
        $edit = $edit_result ? mysqli_fetch_assoc($edit_result) : null;
        mysqli_stmt_close($edit_statement);
    }
}

if ($is_admin) {
    $systems = mysqli_query(
        $conn,
        "SELECT s.*, COALESCE(u.nama_kebun, u.nama, 'Tidak diketahui') AS nama_kebun
         FROM sistem_hidroponik s
         LEFT JOIN users u ON u.id_user = s.id_user
         ORDER BY nama_kebun ASC, s.nama_sistem ASC"
    );
} else {
    $systems = mysqli_query($conn, "SELECT * FROM sistem_hidroponik WHERE id_user = $id_user_login ORDER BY nama_sistem");
}
if (!$systems) {
    die('Gagal memuat sistem hidroponik: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Hidroponik - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner"><a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span><span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a><div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div></div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
        <h1 data-eyebrow="<?= $is_admin ? 'Sistem Hidroponik Mitra' : 'Sistem Hidroponik Kebun'; ?>"><?= $is_admin ? 'Pemantauan Sistem Hidroponik Mitra' : 'Sistem hidroponik kebun'; ?></h1>
        <p><?= $is_admin
            ? 'Pantau metode/sistem hidroponik (NFT, DFT, Wick, dll.) yang digunakan oleh masing-masing kebun mitra.'
            : 'Kelola jenis sistem yang dapat dipilih saat membuat instalasi kebun Anda.'; ?></p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <?php if (!$is_admin): ?>
        <h3><?= $edit ? 'Ubah sistem' : 'Tambah sistem'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($edit): ?><input type="hidden" name="id_sistem" value="<?= (int) $edit['id_sistem']; ?>"><?php endif; ?>
            <label>Nama sistem:</label><br><input type="text" name="nama_sistem" maxlength="100" required value="<?= htmlspecialchars($edit['nama_sistem'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Deskripsi:</label><br><textarea name="deskripsi" rows="3"><?= htmlspecialchars($edit['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea><br><br>
            <button type="submit" name="simpan_sistem" value="1">Simpan sistem</button><?php if ($edit): ?><a href="sistem.php">Batal</a><?php endif; ?>
        </form>
        <?php endif; ?>

        <h3>Daftar sistem</h3>
        <div class="data-table-wrap"><table class="data-table data-table-compact">
            <thead>
                <tr>
                    <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                    <th>Nama sistem</th>
                    <th>Deskripsi</th>
                    <?php if (!$is_admin): ?><th>Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody><?php if (mysqli_num_rows($systems) === 0): ?><tr><td colspan="3">Belum ada sistem hidroponik.</td></tr><?php endif; ?>
            <?php while ($system = mysqli_fetch_assoc($systems)): ?>
                <tr>
                    <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($system['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                    <td><?= htmlspecialchars($system['nama_sistem'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?= htmlspecialchars($system['deskripsi'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                    <?php if (!$is_admin): ?>
                    <td><a href="sistem.php?edit=<?= (int) $system['id_sistem']; ?>">Edit</a><form method="post" class="inline-action-form" onsubmit="return confirm('Hapus sistem ini?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="id_sistem" value="<?= (int) $system['id_sistem']; ?>"><button type="submit" name="hapus_sistem" value="1">Hapus</button></form></td>
                    <?php endif; ?>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table></div>
    </main>
</body>
</html>