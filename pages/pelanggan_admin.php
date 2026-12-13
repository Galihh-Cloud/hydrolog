<?php
require_once '../auth/role_guard.php';
require_roles(['admin'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$error = '';
$notice = isset($_GET['pesan']) ? 'Data pelanggan berhasil disimpan.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['simpan_pelanggan'])) {
        $id_pelanggan = isset($_POST['id_pelanggan']) ? (int) $_POST['id_pelanggan'] : 0;
        $id_user = isset($_POST['id_user']) ? (int) $_POST['id_user'] : 0;
        $nama = isset($_POST['nama_pelanggan']) ? trim((string) $_POST['nama_pelanggan']) : '';
        $kontak = isset($_POST['kontak']) ? trim((string) $_POST['kontak']) : '';
        $alamat = isset($_POST['alamat']) ? trim((string) $_POST['alamat']) : '';
        $jenis = isset($_POST['jenis']) ? trim((string) $_POST['jenis']) : '';
        if ($nama === '' || strlen($nama) > 100 || strlen($kontak) > 20 || strlen($jenis) > 30 || strlen($alamat) > 4000) {
            $error = 'Periksa nama, kontak, jenis, dan alamat pelanggan.';
        } else {
            try {
                if ($id_pelanggan > 0) {
                    $save = mysqli_prepare($conn, "UPDATE pelanggan SET id_user = NULLIF(?, 0), nama_pelanggan = ?, kontak = NULLIF(?, ''), alamat = NULLIF(?, ''), jenis = NULLIF(?, '') WHERE id_pelanggan = ?");
                    if (!$save) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($save, 'issssi', $id_user, $nama, $kontak, $alamat, $jenis, $id_pelanggan);
                } else {
                    $save = mysqli_prepare($conn, "INSERT INTO pelanggan (id_user, nama_pelanggan, kontak, alamat, jenis) VALUES (NULLIF(?, 0), ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''))");
                    if (!$save) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($save, 'issss', $id_user, $nama, $kontak, $alamat, $jenis);
                }
                if (!mysqli_stmt_execute($save)) {
                    throw new RuntimeException(mysqli_stmt_error($save));
                }
                mysqli_stmt_close($save);
                header('Location: pelanggan_admin.php?pesan=berhasil');
                exit;
            } catch (Throwable $exception) {
                error_log('Gagal menyimpan pelanggan: ' . $exception->getMessage());
                $error = 'Pelanggan belum berhasil disimpan. Pastikan akun tidak terhubung ke pelanggan lain.';
            }
        }
    } elseif (isset($_POST['hapus_pelanggan'])) {
        $id_pelanggan = isset($_POST['id_pelanggan']) ? (int) $_POST['id_pelanggan'] : 0;
        try {
            $delete = mysqli_prepare($conn, 'DELETE FROM pelanggan WHERE id_pelanggan = ?');
            if (!$delete) {
                throw new RuntimeException(mysqli_error($conn));
            }
            mysqli_stmt_bind_param($delete, 'i', $id_pelanggan);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            }
            mysqli_stmt_close($delete);
            header('Location: pelanggan_admin.php?pesan=berhasil');
            exit;
        } catch (Throwable $exception) {
            error_log('Gagal menghapus pelanggan: ' . $exception->getMessage());
            $error = 'Pelanggan tidak dapat dihapus karena mungkin memiliki riwayat penjualan.';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $edit_statement = mysqli_prepare($conn, 'SELECT * FROM pelanggan WHERE id_pelanggan = ?');
    if ($edit_statement) {
        $edit_id = (int) $_GET['edit'];
        mysqli_stmt_bind_param($edit_statement, 'i', $edit_id);
        mysqli_stmt_execute($edit_statement);
        $edit_result = mysqli_stmt_get_result($edit_statement);
        $edit = $edit_result ? mysqli_fetch_assoc($edit_result) : null;
        mysqli_stmt_close($edit_statement);
    }
}
$linked_user_id = $edit ? (int) ($edit['id_user'] ?? 0) : 0;
$accounts = mysqli_prepare(
    $conn,
    "SELECT u.id_user, u.nama, u.username
     FROM users u
     LEFT JOIN pelanggan p ON p.id_user = u.id_user
     WHERE u.role = 'pelanggan' AND (p.id_pelanggan IS NULL OR u.id_user = ?)
     ORDER BY u.nama"
);
if (!$accounts) {
    die('Gagal memuat akun pelanggan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
mysqli_stmt_bind_param($accounts, 'i', $linked_user_id);
if (!mysqli_stmt_execute($accounts)) {
    die('Gagal memuat akun pelanggan: ' . htmlspecialchars(mysqli_stmt_error($accounts), ENT_QUOTES, 'UTF-8'));
}
$account_rows = mysqli_stmt_get_result($accounts);
$customers = mysqli_query(
    $conn,
    'SELECT p.*, u.username
     FROM pelanggan p
     LEFT JOIN users u ON u.id_user = p.id_user
     ORDER BY p.nama_pelanggan'
);
if (!$customers) {
    die('Gagal memuat daftar pelanggan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner"><a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true">♧</span><span class="brand-name">Hydro<span>log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a><div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div></div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
        <h1 data-eyebrow="Data Pelanggan &amp; Kontak">Data pelanggan</h1>
        <p>Kelola kontak pelanggan penjualan dan hubungkan akun portal pelanggan bila tersedia.</p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <h3><?= $edit ? 'Ubah pelanggan' : 'Tambah pelanggan'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($edit): ?><input type="hidden" name="id_pelanggan" value="<?= (int) $edit['id_pelanggan']; ?>"><?php endif; ?>
            <label>Akun portal (opsional):</label><br><select name="id_user"><option value="0">Tanpa akun portal</option><?php if ($account_rows): while ($account = mysqli_fetch_assoc($account_rows)): ?><option value="<?= (int) $account['id_user']; ?>" <?= (int) ($edit['id_user'] ?? 0) === (int) $account['id_user'] ? 'selected' : ''; ?>><?= htmlspecialchars($account['nama'] . ' · ' . $account['username'], ENT_QUOTES, 'UTF-8'); ?></option><?php endwhile; endif; ?></select><br><br>
            <label>Nama pelanggan:</label><br><input type="text" name="nama_pelanggan" maxlength="100" required value="<?= htmlspecialchars($edit['nama_pelanggan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Jenis pelanggan:</label><br><input type="text" name="jenis" maxlength="30" placeholder="Contoh: Restoran, Pasar" value="<?= htmlspecialchars($edit['jenis'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Kontak:</label><br><input type="text" name="kontak" maxlength="20" value="<?= htmlspecialchars($edit['kontak'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Alamat:</label><br><textarea name="alamat" rows="3" maxlength="4000"><?= htmlspecialchars($edit['alamat'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea><br><br>
            <button type="submit" name="simpan_pelanggan" value="1">Simpan pelanggan</button><?php if ($edit): ?><a href="pelanggan_admin.php">Batal</a><?php endif; ?>
        </form>
        <h3>Daftar pelanggan</h3>
        <div class="data-table-wrap"><table class="data-table data-table-compact">
            <thead><tr><th>Nama</th><th>Jenis</th><th>Kontak</th><th>Akun portal</th><th>Aksi</th></tr></thead>
            <tbody><?php if (mysqli_num_rows($customers) === 0): ?><tr><td colspan="5">Belum ada data pelanggan.</td></tr><?php endif; ?>
            <?php while ($customer = mysqli_fetch_assoc($customers)): ?><tr><td><?= htmlspecialchars($customer['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></td><td><?= htmlspecialchars($customer['jenis'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td><td><?= htmlspecialchars($customer['kontak'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td><td><?= htmlspecialchars($customer['username'] ?? 'Tidak terhubung', ENT_QUOTES, 'UTF-8'); ?></td><td><a href="pelanggan_admin.php?edit=<?= (int) $customer['id_pelanggan']; ?>">Edit</a><form method="post" class="inline-action-form" onsubmit="return confirm('Hapus pelanggan ini?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="id_pelanggan" value="<?= (int) $customer['id_pelanggan']; ?>"><button type="submit" name="hapus_pelanggan" value="1">Hapus</button></form></td></tr><?php endwhile; ?>
            </tbody>
        </table></div>
    </main>
</body>
</html>
