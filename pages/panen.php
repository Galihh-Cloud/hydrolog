<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'pelanggan.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = ($_SESSION['role'] ?? '') === 'admin';
$id_user_login = (int) ($_SESSION['id_user'] ?? 0);
$biaya_admin_kg = (float) BIAYA_ADMIN_PER_TRANSAKSI;

$error = '';
$notice = '';
if (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_tambah') {
    $notice = 'Catatan panen dan harga jual berhasil disimpan.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_hapus') {
    $notice = 'Catatan panen berhasil dihapus.';
} elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_update') {
    $notice = 'Catatan panen berhasil diperbarui.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah_panen'])) {
        $id_batch = isset($_POST['id_batch']) ? (int) $_POST['id_batch'] : 0;
        $tgl_panen = isset($_POST['tgl_panen']) ? trim((string) $_POST['tgl_panen']) : '';
        $berat_kg = isset($_POST['berat_kg']) ? (float) $_POST['berat_kg'] : 0;
        $grade = isset($_POST['grade']) ? trim((string) $_POST['grade']) : '';
        $harga_per_kg = isset($_POST['harga_per_kg']) ? (float) $_POST['harga_per_kg'] : 0;

        if ($id_batch < 1 || $berat_kg <= 0 || $harga_per_kg <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_panen) || strlen($grade) > 20) {
            $error = 'Lengkapi batch, tanggal, berat panen, dan harga jual per kg dengan valid.';
        } else {
            try {
                mysqli_begin_transaction($conn);
                if ($is_admin) {
                    $batch_statement = mysqli_prepare($conn, "SELECT b.id_batch FROM batch_tanam b WHERE b.id_batch = ? AND b.status <> 'Selesai' FOR UPDATE");
                    if (!$batch_statement) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($batch_statement, 'i', $id_batch);
                } else {
                    $batch_statement = mysqli_prepare(
                        $conn,
                        "SELECT b.id_batch
                         FROM batch_tanam b
                         JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                         WHERE b.id_batch = ? AND b.status <> 'Selesai' AND i.id_user = ?
                         FOR UPDATE"
                    );
                    if (!$batch_statement) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($batch_statement, 'ii', $id_batch, $id_user_login);
                }

                if (!mysqli_stmt_execute($batch_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($batch_statement));
                }
                mysqli_stmt_store_result($batch_statement);
                if (mysqli_stmt_num_rows($batch_statement) !== 1) {
                    throw new DomainException('Batch tidak ditemukan, sudah ditutup, atau bukan milik kebun Anda.');
                }
                mysqli_stmt_close($batch_statement);

                $insert_statement = mysqli_prepare($conn, 'INSERT INTO panen (tgl_panen, berat_kg, grade, harga_per_kg, id_batch) VALUES (?, ?, NULLIF(?, \'\'), ?, ?)');
                if (!$insert_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($insert_statement, 'sdsdi', $tgl_panen, $berat_kg, $grade, $harga_per_kg, $id_batch);
                if (!mysqli_stmt_execute($insert_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($insert_statement));
                }
                mysqli_stmt_close($insert_statement);

                mysqli_commit($conn);
                header('Location: panen.php?pesan=berhasil_tambah');
                exit;
            } catch (DomainException $exception) {
                mysqli_rollback($conn);
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                error_log('Gagal mencatat panen: ' . $exception->getMessage());
                $error = 'Panen belum berhasil disimpan. Periksa kembali data dan coba lagi.';
            }
        }
    } elseif (isset($_POST['update_panen'])) {
        // Edit panen HANYA untuk harga_per_kg: berlaku ke depan untuk pesanan baru.
        // Transaksi lama tetap memakai snapshot harga di detail_penjualan saat itu.
        // Tanggal, berat, grade, dan batch tidak pernah diubah oleh handler ini.
        $id_panen = isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0;
        $harga_per_kg = isset($_POST['harga_per_kg']) ? (float) $_POST['harga_per_kg'] : 0;

        if ($id_panen < 1 || $harga_per_kg < 100) {
            $error = 'Harga tidak valid: harga jual per kg minimal Rp100.';
        } elseif ($is_admin) {
            $update_statement = mysqli_prepare($conn, "UPDATE panen SET harga_per_kg = ?, diperbarui_pada = NOW() WHERE id_panen = ?");
            mysqli_stmt_bind_param($update_statement, 'di', $harga_per_kg, $id_panen);
            if (mysqli_stmt_execute($update_statement)) {
                mysqli_stmt_close($update_statement);
                header('Location: panen.php?pesan=berhasil_update');
                exit;
            }
            $error = 'Gagal memperbarui harga panen: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8');
            mysqli_stmt_close($update_statement);
        } else {
            $update_statement = mysqli_prepare($conn, "UPDATE panen p JOIN batch_tanam b ON b.id_batch = p.id_batch JOIN instalasi i ON i.id_instalasi = b.id_instalasi SET p.harga_per_kg = ?, p.diperbarui_pada = NOW() WHERE p.id_panen = ? AND i.id_user = ?");
            mysqli_stmt_bind_param($update_statement, 'dii', $harga_per_kg, $id_panen, $id_user_login);
            if (mysqli_stmt_execute($update_statement)) {
                mysqli_stmt_close($update_statement);
                header('Location: panen.php?pesan=berhasil_update');
                exit;
            }
            $error = 'Panen tidak ditemukan atau bukan milik kebun Anda.';
            mysqli_stmt_close($update_statement);
        }
    } elseif (isset($_POST['hapus_panen'])) {
        $id_panen = isset($_POST['id_panen']) ? (int) $_POST['id_panen'] : 0;
        if ($id_panen < 1) {
            $error = 'Catatan panen tidak valid.';
        } else {
            try {
                if ($is_admin) {
                    $delete_statement = mysqli_prepare($conn, 'DELETE FROM panen WHERE id_panen = ?');
                    if (!$delete_statement) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($delete_statement, 'i', $id_panen);
                } else {
                    $delete_statement = mysqli_prepare(
                        $conn,
                        'DELETE p FROM panen p
                         JOIN batch_tanam b ON b.id_batch = p.id_batch
                         JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                         WHERE p.id_panen = ? AND i.id_user = ?'
                    );
                    if (!$delete_statement) {
                        throw new RuntimeException(mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($delete_statement, 'ii', $id_panen, $id_user_login);
                }

                if (!mysqli_stmt_execute($delete_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($delete_statement));
                } elseif (mysqli_stmt_affected_rows($delete_statement) === 0) {
                    throw new DomainException('Catatan panen tidak ditemukan atau Anda tidak memiliki akses.');
                }
                mysqli_stmt_close($delete_statement);
                header('Location: panen.php?pesan=berhasil_hapus');
                exit;
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Gagal menghapus panen: ' . $exception->getMessage());
                $error = 'Panen tidak dapat dihapus. Lot ini mungkin sudah tercatat pada penjualan.';
            }
        }
    }
}

$filter_owner_where = $is_admin ? '' : " AND i.id_user = $id_user_login";
$batches = mysqli_query(
    $conn,
    "SELECT b.id_batch, t.nama_tanaman, i.nama_instalasi
     FROM batch_tanam b
     JOIN tanaman t ON t.id_tanaman = b.id_tanaman
     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
     WHERE b.status <> 'Selesai'$filter_owner_where
     ORDER BY b.id_batch DESC"
);

$harvest_owner_where = $is_admin ? '' : " WHERE i.id_user = $id_user_login";
$harvests = mysqli_query(
    $conn,
    "SELECT p.id_panen, p.tgl_panen, p.berat_kg, p.grade, p.harga_per_kg, b.id_batch, t.nama_tanaman
     FROM panen p
     JOIN batch_tanam b ON b.id_batch = p.id_batch
     JOIN tanaman t ON t.id_tanaman = b.id_tanaman
     JOIN instalasi i ON i.id_instalasi = b.id_instalasi
     $harvest_owner_where
     ORDER BY p.tgl_panen DESC, p.id_panen DESC"
);
if (!$batches || !$harvests) {
    die('Gagal memuat data panen: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    if ($is_admin) {
        $stmt_edit = mysqli_prepare($conn, 'SELECT * FROM panen WHERE id_panen = ?');
        mysqli_stmt_bind_param($stmt_edit, 'i', $id_edit);
    } else {
        $stmt_edit = mysqli_prepare($conn, 'SELECT p.* FROM panen p JOIN batch_tanam b ON b.id_batch = p.id_batch JOIN instalasi i ON i.id_instalasi = b.id_instalasi WHERE p.id_panen = ? AND i.id_user = ?');
        mysqli_stmt_bind_param($stmt_edit, 'ii', $id_edit, $id_user_login);
    }
    mysqli_stmt_execute($stmt_edit);
    $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_edit));
    mysqli_stmt_close($stmt_edit);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panen - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header">
        <div class="header-inner">
            <a class="brand" href="dashboard.php"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span><span class="brand-name">Hydro<span>Log</span><small>MANAJEMEN &amp; TRACEABILITY</small></span></a>
            <div class="header-actions">
                <span class="user-chip"><?= htmlspecialchars($_SESSION['nama'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></span>
                <a class="logout-link" href="../auth/logout.php">Keluar</a>
            </div>
        </div>
        <?php render_app_navigation(basename($_SERVER['PHP_SELF'])); ?>
    </header>
    <main class="page-content">
        <h1 data-eyebrow="Hasil Panen &amp; Grade">Panen</h1>
        <p>Catat hasil panen beserta harga jual dasar petani per kg untuk katalog pelanggan dan traceability penjualan.</p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <h3><?= $data_edit ? 'Edit panen #' . (int) $data_edit['id_panen'] : 'Catat hasil panen'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($data_edit): ?>
                <input type="hidden" name="id_panen" value="<?= (int) $data_edit['id_panen']; ?>">
                <input type="hidden" name="id_batch" value="<?= (int) $data_edit['id_batch']; ?>">
            <?php endif; ?>
            <?php if ($data_edit): ?>
                <p style="margin:0 0 12px; color:#52635c;">Mode edit ini hanya mengubah <strong>harga per kilogram</strong> untuk pesanan berikutnya. Transaksi yang sudah terjadi tetap memakai harga saat itu.<?php if (!empty($data_edit['diperbarui_pada'])): ?> Terakhir diubah: <?= htmlspecialchars(date('d/m/Y H:i', strtotime($data_edit['diperbarui_pada'])), ENT_QUOTES, 'UTF-8'); ?>.<?php endif; ?></p>
            <?php endif; ?>
            <label>Batch dan tanaman:</label><br>
            <select name="id_batch" required <?= $data_edit ? 'disabled' : ''; ?>>
                <option value="">Pilih batch</option>
                <?php while ($batch = mysqli_fetch_assoc($batches)): ?>
                    <option value="<?= (int) $batch['id_batch']; ?>" <?= ($data_edit && (int) $data_edit['id_batch'] === (int) $batch['id_batch']) ? 'selected' : ''; ?>>Batch #<?= (int) $batch['id_batch']; ?> · <?= htmlspecialchars($batch['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> · <?= htmlspecialchars($batch['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></option>
                <?php endwhile; ?>
            </select>
            <?php if ($data_edit): ?><small style="display:block; margin-top:6px; color:#64748b;">Batch asal lot ini tidak dapat diubah saat edit.</small><?php endif; ?>
            <br><br>
            <label>Tanggal panen:</label><br>
            <input type="date" name="tgl_panen" value="<?= $data_edit ? htmlspecialchars((string) $data_edit['tgl_panen'], ENT_QUOTES, 'UTF-8') : date('Y-m-d'); ?>" required <?= $data_edit ? 'disabled' : ''; ?>><br><br>
            <label>Berat panen (kg):</label><br>
            <input type="number" name="berat_kg" min="0.01" step="0.01" value="<?= $data_edit ? htmlspecialchars((string) $data_edit['berat_kg'], ENT_QUOTES, 'UTF-8') : ''; ?>" required <?= $data_edit ? 'disabled' : ''; ?>><br><br>
            <label>Harga dasar petani per kg (Rp):</label><br>
            <input type="number" id="inputHargaDasar" name="harga_per_kg" min="100" step="100" value="<?= $data_edit ? htmlspecialchars((string) $data_edit['harga_per_kg'], ENT_QUOTES, 'UTF-8') : ''; ?>" required placeholder="Contoh: 18000"><br>
            <small id="previewHargaKatalog" style="display:block; margin-top:6px; color:#1f6f43; font-weight:600;">
                Harga tampil di katalog pelanggan: Rp <?= number_format($biaya_admin_kg, 0, ',', '.'); ?> / kg (sudah termasuk biaya layanan platform Rp <?= number_format($biaya_admin_kg, 0, ',', '.'); ?>/kg)
            </small><br>
            <label>Grade (opsional):</label><br>
            <input type="text" name="grade" maxlength="20" value="<?= $data_edit ? htmlspecialchars((string) ($data_edit['grade'] ?? ''), ENT_QUOTES, 'UTF-8') : ''; ?>" placeholder="Contoh: Grade A" <?= $data_edit ? 'disabled' : ''; ?>><br><br>
            <?php if ($data_edit): ?>
                <button type="submit" name="update_panen" value="1">Simpan Perubahan</button>
                <a href="panen.php">Batal</a>
            <?php else: ?>
                <button type="submit" name="tambah_panen" value="1">Simpan panen</button>
            <?php endif; ?>
        </form>

        <h3>Riwayat panen</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead><tr><th>Lot</th><th>Tanggal</th><th>Tanaman</th><th>Batch</th><th>Berat</th><th>Harga Petani / kg</th><th>Harga Katalog (+Admin)</th><th>Grade</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php if (mysqli_num_rows($harvests) === 0): ?>
                        <tr><td colspan="9">Belum ada catatan panen.</td></tr>
                    <?php else: ?>
                        <?php while ($harvest = mysqli_fetch_assoc($harvests)): ?>
                            <?php
                            $harga_petani = (float) $harvest['harga_per_kg'];
                            $harga_katalog = $harga_petani + $biaya_admin_kg;
                            ?>
                            <tr>
                                <td>#<?= (int) $harvest['id_panen']; ?></td>
                                <td><?= htmlspecialchars($harvest['tgl_panen'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?= htmlspecialchars($harvest['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>#<?= (int) $harvest['id_batch']; ?></td>
                                <td><?= number_format((float) $harvest['berat_kg'], 2, ',', '.'); ?> kg</td>
                                <td>Rp <?= number_format($harga_petani, 0, ',', '.'); ?></td>
                                <td><strong>Rp <?= number_format($harga_katalog, 0, ',', '.'); ?></strong> <small style="color:#64748b;">(+Rp <?= number_format($biaya_admin_kg, 0, ',', '.'); ?>)</small></td>
                                <td><?= htmlspecialchars($harvest['grade'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <a href="panen.php?edit=<?= (int) $harvest['id_panen']; ?>">Edit</a>
                                    <form method="post" class="inline-action-form" onsubmit="return confirm('Hapus catatan panen ini?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="id_panen" value="<?= (int) $harvest['id_panen']; ?>">
                                        <button type="submit" name="hapus_panen" value="1">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
    <script>
        (function () {
            const inputHarga = document.getElementById('inputHargaDasar');
            const previewEl = document.getElementById('previewHargaKatalog');
            const feeAdmin = <?= json_encode($biaya_admin_kg); ?>;
            if (inputHarga && previewEl) {
                inputHarga.addEventListener('input', function () {
                    const dasar = parseFloat(inputHarga.value || '0');
                    const katalog = dasar > 0 ? Math.round(dasar + feeAdmin) : feeAdmin;
                    previewEl.textContent = 'Harga tampil di katalog pelanggan: Rp ' + katalog.toLocaleString('id-ID') + ' / kg (Harga petani Rp ' + Math.round(dasar).toLocaleString('id-ID') + ' + Biaya admin Rp ' + feeAdmin.toLocaleString('id-ID') + ')';
                });
            }
        })();
    </script>
</body>
</html>