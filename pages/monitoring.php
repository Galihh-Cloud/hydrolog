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
$notice = '';
if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'berhasil_tambah') {
        $notice = 'Log monitoring nutrisi berhasil disimpan!';
    } elseif ($_GET['pesan'] === 'berhasil_hapus') {
        $notice = 'Log monitoring berhasil dihapus!';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah'])) {
        $id_batch = (int) ($_POST['id_batch'] ?? 0);
        $tanggal  = trim((string) ($_POST['tanggal'] ?? ''));
        $ph       = (float) ($_POST['ph'] ?? 0);
        $ppm      = (int) ($_POST['ppm'] ?? 0);
        $suhu_air = (float) ($_POST['suhu_air'] ?? 0);
        $catatan  = trim((string) ($_POST['catatan'] ?? ''));

        if ($id_batch < 1 || $tanggal === '' || $ph < 0 || $ph > 14 || $ppm < 0) {
            $error = 'Lengkapi data monitoring dengan nilai yang valid.';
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
                $stmt_ins = mysqli_prepare(
                    $conn,
                    'INSERT INTO monitoring_nutrisi (tanggal, ph, ppm, suhu_air, catatan, id_batch) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $catatan_db = $catatan === '' ? null : $catatan;
                mysqli_stmt_bind_param($stmt_ins, 'sdidsi', $tanggal, $ph, $ppm, $suhu_air, $catatan_db, $id_batch);

                if (mysqli_stmt_execute($stmt_ins)) {
                    mysqli_stmt_close($stmt_ins);
                    header('Location: monitoring.php?pesan=berhasil_tambah');
                    exit;
                }
                $error = 'Gagal menyimpan data monitoring: ' . mysqli_error($conn);
                mysqli_stmt_close($stmt_ins);
            }
        }
    } elseif (isset($_POST['hapus_monitoring'])) {
        $id_hapus = (int) ($_POST['id_monitoring'] ?? 0);
        if ($id_hapus < 1) {
            $error = 'Data monitoring tidak valid.';
        } else {
            try {
                if ($is_admin) {
                    $stmt_del = mysqli_prepare($conn, 'DELETE FROM monitoring_nutrisi WHERE id_monitoring = ?');
                    mysqli_stmt_bind_param($stmt_del, 'i', $id_hapus);
                } else {
                    $stmt_del = mysqli_prepare(
                        $conn,
                        'DELETE m FROM monitoring_nutrisi m
                         JOIN batch_tanam b ON b.id_batch = m.id_batch
                         JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                         WHERE m.id_monitoring = ? AND i.id_user = ?'
                    );
                    mysqli_stmt_bind_param($stmt_del, 'ii', $id_hapus, $id_user_login);
                }
                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);
                    header('Location: monitoring.php?pesan=berhasil_hapus');
                    exit;
                }
                $error = 'Data monitoring gagal dihapus: ' . mysqli_error($conn);
                mysqli_stmt_close($stmt_del);
            } catch (mysqli_sql_exception $e) {
                $error = 'Data monitoring gagal dihapus: ' . $e->getMessage();
            }
        }
    }
}

$owner_cond = $is_admin ? '' : " AND instalasi.id_user = $id_user_login";
$owner_where = $is_admin ? '' : " WHERE i.id_user = $id_user_login";

$result_batch = mysqli_query(
    $conn,
    "SELECT batch_tanam.id_batch, tanaman.nama_tanaman, instalasi.nama_instalasi,
            tanaman.ph_min, tanaman.ph_max, tanaman.ppm_min, tanaman.ppm_max
     FROM batch_tanam
     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
     WHERE batch_tanam.status != 'Selesai'$owner_cond
     ORDER BY batch_tanam.id_batch DESC"
);

$result_monitoring = mysqli_query(
    $conn,
    "SELECT m.*, b.id_batch, t.nama_tanaman, t.ph_min, t.ph_max, t.ppm_min, t.ppm_max,
            i.nama_instalasi, COALESCE(u.nama_kebun, u.nama, 'Kebun Utama') AS nama_kebun
     FROM monitoring_nutrisi m
     JOIN batch_tanam b ON m.id_batch = b.id_batch
     JOIN tanaman t ON b.id_tanaman = t.id_tanaman
     JOIN instalasi i ON b.id_instalasi = i.id_instalasi
     LEFT JOIN users u ON u.id_user = i.id_user
     $owner_where
     ORDER BY m.tanggal DESC, m.id_monitoring DESC"
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Nutrisi - HydroLog</title>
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
    <h1 data-eyebrow="Pantauan Nutrisi Harian">Monitoring Nutrisi &amp; Lingkungan Harian</h1>
    <p>Catat kondisi air dan pastikan parameter nutrisi tetap sesuai kebutuhan tanaman.</p>

    <?php if ($notice): ?>
        <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <h3>Catat Pengecekan Harian</h3>
    <form method="POST" action="monitoring.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
        <label>Pilih Batch Tanam:</label><br>
        <select name="id_batch" required>
            <option value="">-- Pilih Batch --</option>
            <?php while ($b = mysqli_fetch_assoc($result_batch)): ?>
                <option value="<?= (int) $b['id_batch']; ?>">
                    Batch #<?= (int) $b['id_batch']; ?> - <?= htmlspecialchars($b['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($b['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?> | Ideal: pH <?= htmlspecialchars((string) $b['ph_min'], ENT_QUOTES, 'UTF-8'); ?>-<?= htmlspecialchars((string) $b['ph_max'], ENT_QUOTES, 'UTF-8'); ?>, PPM <?= htmlspecialchars((string) $b['ppm_min'], ENT_QUOTES, 'UTF-8'); ?>-<?= htmlspecialchars((string) $b['ppm_max'], ENT_QUOTES, 'UTF-8'); ?>)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Waktu Pengecekan:</label><br>
        <input type="datetime-local" name="tanggal" required value="<?= date('Y-m-d\TH:i'); ?>"><br><br>

        <label>pH Terukur (Contoh: 6.0):</label><br>
        <input type="number" step="0.01" name="ph" required><br><br>

        <label>PPM / TDS Terukur:</label><br>
        <input type="number" name="ppm" required><br><br>

        <label>Suhu Air (°C):</label><br>
        <input type="number" step="0.1" name="suhu_air" required><br><br>

        <label>Catatan Kondisi:</label><br>
        <input type="text" name="catatan" placeholder="Contoh: Air jernih, akar sehat"><br><br>

        <button type="submit" name="tambah" value="1">Simpan Log Monitoring</button>
    </form>

    <hr>

    <h3>Riwayat Pengecekan Nutrisi</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-wide data-table-monitoring">
        <thead>
            <tr>
                <th>Waktu Cek</th>
                <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                <th>Batch &amp; Tanaman</th>
                <th>pH Ukur (Ideal)</th>
                <th>PPM Ukur (Ideal)</th>
                <th>Suhu Air</th>
                <th>Status Nutrisi</th>
                <th>Catatan</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = mysqli_fetch_assoc($result_monitoring)):
                $ph_ok  = ($row['ph'] >= $row['ph_min'] && $row['ph'] <= $row['ph_max']);
                $ppm_ok = ($row['ppm'] >= $row['ppm_min'] && $row['ppm'] <= $row['ppm_max']);
                $ideal  = ($ph_ok && $ppm_ok);
            ?>
            <tr>
                <td><?= htmlspecialchars((string) $row['tanggal'], ENT_QUOTES, 'UTF-8'); ?></td>
                <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($row['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                <td>#<?= (int) $row['id_batch']; ?> - <?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($row['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?>)</td>
                <td><?= htmlspecialchars((string) $row['ph'], ENT_QUOTES, 'UTF-8'); ?> <small>(<?= htmlspecialchars((string) $row['ph_min'], ENT_QUOTES, 'UTF-8'); ?>-<?= htmlspecialchars((string) $row['ph_max'], ENT_QUOTES, 'UTF-8'); ?>)</small></td>
                <td><?= htmlspecialchars((string) $row['ppm'], ENT_QUOTES, 'UTF-8'); ?> ppm <small>(<?= htmlspecialchars((string) $row['ppm_min'], ENT_QUOTES, 'UTF-8'); ?>-<?= htmlspecialchars((string) $row['ppm_max'], ENT_QUOTES, 'UTF-8'); ?>)</small></td>
                <td><?= htmlspecialchars((string) $row['suhu_air'], ENT_QUOTES, 'UTF-8'); ?> °C</td>
                <td>
                    <?php if ($ideal): ?>
                        <span class="table-status is-complete">IDEAL</span>
                    <?php else: ?>
                        <span class="table-status is-warning">PERLU PENYESUAIAN</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars((string) ($row['catatan'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
                    <form method="post" class="inline-action-form" onsubmit="return confirm('Yakin ingin menghapus log monitoring ini?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="id_monitoring" value="<?= (int) $row['id_monitoring']; ?>">
                        <button type="submit" name="hapus_monitoring" value="1">Hapus</button>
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