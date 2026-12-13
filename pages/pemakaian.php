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
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_tambah') {
    $notice = 'Pemakaian bahan berhasil dicatat dan stok diperbarui.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_hapus') {
    $notice = 'Catatan pemakaian dihapus dan stok dikembalikan.';
}

if (!$is_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah_pemakaian'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        $jumlah = isset($_POST['jumlah']) ? (float) $_POST['jumlah'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        if ($id_batch < 1 || $id_bahan < 1 || $jumlah <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $error = 'Batch, bahan, jumlah, dan tanggal harus diisi dengan benar.';
        } else {
            try {
                mysqli_begin_transaction($conn);
                $stock_statement = mysqli_prepare($conn, 'SELECT stok FROM bahan WHERE id_bahan = ? AND id_user = ? FOR UPDATE');
                mysqli_stmt_bind_param($stock_statement, 'ii', $id_bahan, $id_user_login);
                mysqli_stmt_execute($stock_statement);
                $stock_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stock_statement));
                mysqli_stmt_close($stock_statement);
                if (!$stock_row || (float) $stock_row['stok'] < $jumlah) {
                    throw new DomainException('Stok bahan Anda tidak ditemukan atau tidak mencukupi.');
                }

                $batch_statement = mysqli_prepare(
                    $conn,
                    'SELECT bt.id_batch FROM batch_tanam bt
                     JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
                     WHERE bt.id_batch = ? AND i.id_user = ?'
                );
                mysqli_stmt_bind_param($batch_statement, 'ii', $id_batch, $id_user_login);
                mysqli_stmt_execute($batch_statement);
                mysqli_stmt_store_result($batch_statement);
                if (mysqli_stmt_num_rows($batch_statement) !== 1) {
                    throw new DomainException('Batch tanam kebun Anda tidak ditemukan.');
                }
                mysqli_stmt_close($batch_statement);

                $insert = mysqli_prepare($conn, 'INSERT INTO pemakaian_bahan (id_batch, id_bahan, jumlah, tanggal) VALUES (?, ?, ?, ?)');
                mysqli_stmt_bind_param($insert, 'iids', $id_batch, $id_bahan, $jumlah, $tanggal);
                mysqli_stmt_execute($insert);
                mysqli_stmt_close($insert);

                $deduct = mysqli_prepare($conn, 'UPDATE bahan SET stok = stok - ? WHERE id_bahan = ? AND id_user = ? AND stok >= ?');
                mysqli_stmt_bind_param($deduct, 'diid', $jumlah, $id_bahan, $id_user_login, $jumlah);
                if (!mysqli_stmt_execute($deduct) || mysqli_stmt_affected_rows($deduct) !== 1) {
                    throw new DomainException('Stok berubah sebelum transaksi selesai. Silakan coba kembali.');
                }
                mysqli_stmt_close($deduct);
                mysqli_commit($conn);
                header('Location: pemakaian.php?pesan=berhasil_tambah');
                exit;
            } catch (DomainException $exception) {
                mysqli_rollback($conn);
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                error_log('Gagal mencatat pemakaian bahan: ' . $exception->getMessage());
                $error = 'Pemakaian belum berhasil disimpan. Periksa stok dan coba kembali.';
            }
        }
    } elseif (isset($_POST['hapus_pemakaian'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        try {
            mysqli_begin_transaction($conn);
            $find = mysqli_prepare(
                $conn,
                'SELECT pb.jumlah FROM pemakaian_bahan pb
                 JOIN bahan b ON b.id_bahan = pb.id_bahan
                 WHERE pb.id_batch = ? AND pb.id_bahan = ? AND pb.tanggal = ? AND b.id_user = ? FOR UPDATE'
            );
            mysqli_stmt_bind_param($find, 'iisi', $id_batch, $id_bahan, $tanggal, $id_user_login);
            mysqli_stmt_execute($find);
            $usage = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
            mysqli_stmt_close($find);
            if (!$usage) {
                throw new DomainException('Catatan pemakaian tidak ditemukan.');
            }

            $restore = mysqli_prepare($conn, 'UPDATE bahan SET stok = stok + ? WHERE id_bahan = ? AND id_user = ?');
            $quantity = (float) $usage['jumlah'];
            mysqli_stmt_bind_param($restore, 'dii', $quantity, $id_bahan, $id_user_login);
            mysqli_stmt_execute($restore);
            mysqli_stmt_close($restore);

            $delete = mysqli_prepare($conn, 'DELETE FROM pemakaian_bahan WHERE id_batch = ? AND id_bahan = ? AND tanggal = ?');
            mysqli_stmt_bind_param($delete, 'iis', $id_batch, $id_bahan, $tanggal);
            mysqli_stmt_execute($delete);
            mysqli_stmt_close($delete);
            mysqli_commit($conn);
            header('Location: pemakaian.php?pesan=berhasil_hapus');
            exit;
        } catch (DomainException $exception) {
            mysqli_rollback($conn);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal menghapus pemakaian bahan: ' . $exception->getMessage());
            $error = 'Catatan pemakaian belum berhasil dihapus.';
        }
    }
}

if ($is_admin) {
    $usages = mysqli_query(
        $conn,
        "SELECT p.id_batch, p.id_bahan, p.jumlah, p.tanggal, b.nama_bahan, b.satuan,
                t.nama_tanaman, COALESCE(u.nama_kebun, u.nama, 'Tidak diketahui') AS nama_kebun
         FROM pemakaian_bahan p
         JOIN bahan b ON b.id_bahan = p.id_bahan
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         LEFT JOIN users u ON u.id_user = i.id_user
         ORDER BY p.tanggal DESC, p.id_batch DESC"
    );
} else {
    $batches = mysqli_query(
        $conn,
        "SELECT bt.id_batch, t.nama_tanaman
         FROM batch_tanam bt
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         WHERE i.id_user = $id_user_login
         ORDER BY bt.id_batch DESC"
    );
    $materials = mysqli_query($conn, "SELECT id_bahan, nama_bahan, satuan, stok FROM bahan WHERE id_user = $id_user_login ORDER BY nama_bahan");
    $usages = mysqli_query(
        $conn,
        "SELECT p.id_batch, p.id_bahan, p.jumlah, p.tanggal, b.nama_bahan, b.satuan, t.nama_tanaman
         FROM pemakaian_bahan p
         JOIN bahan b ON b.id_bahan = p.id_bahan
         JOIN batch_tanam bt ON bt.id_batch = p.id_batch
         JOIN tanaman t ON t.id_tanaman = bt.id_tanaman
         JOIN instalasi i ON i.id_instalasi = bt.id_instalasi
         WHERE i.id_user = $id_user_login
         ORDER BY p.tanggal DESC, p.id_batch DESC"
    );
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemakaian Bahan Kebun - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header" data-role="<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="header-inner">
            <a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span><span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a>
            <div class="header-actions"><span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars(ucfirst($_SESSION['role']), ENT_QUOTES, 'UTF-8'); ?></span><a class="logout-link" href="../auth/logout.php">Keluar</a></div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
        <h1 data-eyebrow="<?= $is_admin ? 'Pemakaian Bahan Mitra' : 'Catatan Pemakaian Kebun'; ?>"><?= $is_admin ? 'Pemantauan Pemakaian Bahan Mitra' : 'Pemakaian Bahan Kebun'; ?></h1>
        <p><?= $is_admin
            ? 'Pantau riwayat penggunaan nutrisi, benih, dan media tanam pada setiap batch budidaya kebun mitra.'
            : 'Catat bahan yang digunakan per batch; stok inventaris kebun Anda akan berkurang otomatis.'; ?></p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <?php if (!$is_admin): ?>
        <h3>Catat Pemakaian</h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <label>Batch:</label><br><select name="id_batch" required><option value="">-- Pilih Batch --</option><?php while ($batch = mysqli_fetch_assoc($batches)): ?><option value="<?= (int) $batch['id_batch']; ?>">Batch #<?= (int) $batch['id_batch']; ?> · <?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></option><?php endwhile; ?></select><br><br>
            <label>Bahan:</label><br><select name="id_bahan" required><option value="">-- Pilih Bahan --</option><?php while ($material = mysqli_fetch_assoc($materials)): ?><option value="<?= (int) $material['id_bahan']; ?>"><?= htmlspecialchars($material['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?> · Stok <?= number_format((float) $material['stok'], 2, ',', '.'); ?> <?= htmlspecialchars($material['satuan'], ENT_QUOTES, 'UTF-8'); ?></option><?php endwhile; ?></select><br><br>
            <label>Jumlah Dipakai:</label><br><input type="number" name="jumlah" min="0.01" step="0.01" required><br><br>
            <label>Tanggal Pemakaian:</label><br><input type="date" name="tanggal" value="<?= date('Y-m-d'); ?>" required><br><br>
            <button type="submit" name="tambah_pemakaian" value="1">Simpan Pemakaian</button>
        </form>
        <?php endif; ?>

        <h3>Riwayat Pemakaian</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                        <th>Tanggal</th>
                        <th>Batch</th>
                        <th>Bahan</th>
                        <th>Jumlah</th>
                        <?php if (!$is_admin): ?><th>Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($usages) === 0): ?><tr><td colspan="5">Belum ada riwayat pemakaian.</td></tr><?php endif; ?>
                    <?php while ($usage = mysqli_fetch_assoc($usages)): ?>
                        <tr>
                            <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($usage['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                            <td><?= htmlspecialchars($usage['tanggal'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>#<?= (int) $usage['id_batch']; ?> · <?= htmlspecialchars($usage['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($usage['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= number_format((float) $usage['jumlah'], 2, ',', '.'); ?> <?= htmlspecialchars($usage['satuan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php if (!$is_admin): ?>
                            <td>
                                <form method="post" class="inline-action-form" onsubmit="return confirm('Hapus catatan ini dan kembalikan stok bahan?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_batch" value="<?= (int) $usage['id_batch']; ?>">
                                    <input type="hidden" name="id_bahan" value="<?= (int) $usage['id_bahan']; ?>">
                                    <input type="hidden" name="tanggal" value="<?= htmlspecialchars($usage['tanggal'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" name="hapus_pemakaian" value="1">Hapus</button>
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