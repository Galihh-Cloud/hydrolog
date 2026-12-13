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
        $notice = 'Batch tanam baru berhasil ditambahkan (estimasi panen dihitung otomatis)!';
    } elseif ($_GET['pesan'] === 'berhasil_update') {
        $notice = 'Data batch tanam berhasil diperbarui!';
    } elseif ($_GET['pesan'] === 'berhasil_hapus') {
        $notice = 'Data batch tanam berhasil dihapus!';
    }
}

$daftar_status = ['Semai', 'Tumbuh', 'Panen', 'Selesai'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['tambah']) || isset($_POST['update'])) {
        $is_update    = isset($_POST['update']);
        $id_batch     = (int) ($_POST['id_batch'] ?? 0);
        $tgl_semai    = trim((string) ($_POST['tgl_semai'] ?? ''));
        $tgl_tanam    = trim((string) ($_POST['tgl_tanam'] ?? ''));
        $jumlah_bibit = (int) ($_POST['jumlah_bibit'] ?? 0);
        $status       = trim((string) ($_POST['status'] ?? ''));
        $id_tanaman   = (int) ($_POST['id_tanaman'] ?? 0);
        $id_instalasi = (int) ($_POST['id_instalasi'] ?? 0);

        if (
            ($is_update && $id_batch < 1) ||
            $id_tanaman < 1 ||
            $id_instalasi < 1 ||
            $jumlah_bibit < 1 ||
            !in_array($status, $daftar_status, true) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_semai) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_tanam)
        ) {
            $error = 'Lengkapi semua data batch tanam dengan valid.';
        } else {
            if ($is_admin) {
                $stmt_t = mysqli_prepare($conn, 'SELECT umur_panen_hari FROM tanaman WHERE id_tanaman = ?');
                mysqli_stmt_bind_param($stmt_t, 'i', $id_tanaman);

                $stmt_i = mysqli_prepare($conn, 'SELECT kapasitas_lubang FROM instalasi WHERE id_instalasi = ?');
                mysqli_stmt_bind_param($stmt_i, 'i', $id_instalasi);
            } else {
                $stmt_t = mysqli_prepare($conn, 'SELECT umur_panen_hari FROM tanaman WHERE id_tanaman = ? AND id_user = ?');
                mysqli_stmt_bind_param($stmt_t, 'ii', $id_tanaman, $id_user_login);

                $stmt_i = mysqli_prepare($conn, 'SELECT kapasitas_lubang FROM instalasi WHERE id_instalasi = ? AND id_user = ?');
                mysqli_stmt_bind_param($stmt_i, 'ii', $id_instalasi, $id_user_login);
            }

            mysqli_stmt_execute($stmt_t);
            $d_tanaman = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_t));
            mysqli_stmt_close($stmt_t);

            mysqli_stmt_execute($stmt_i);
            $d_instalasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_i));
            mysqli_stmt_close($stmt_i);

            if (!$d_tanaman || !$d_instalasi) {
                $error = 'Tanaman atau instalasi yang dipilih tidak ditemukan atau bukan milik kebun Anda.';
            } elseif ($jumlah_bibit > (int) $d_instalasi['kapasitas_lubang']) {
                $error = 'Jumlah bibit (' . $jumlah_bibit . ') melebihi kapasitas instalasi (' . (int) $d_instalasi['kapasitas_lubang'] . ' lubang)!';
            } else {
                $umur_hari      = (int) $d_tanaman['umur_panen_hari'];
                $estimasi_panen = date('Y-m-d', strtotime($tgl_tanam . ' + ' . $umur_hari . ' days'));

                if ($is_update) {
                    if ($is_admin) {
                        $stmt_u = mysqli_prepare(
                            $conn,
                            'UPDATE batch_tanam
                             SET tgl_semai = ?, tgl_tanam = ?, estimasi_panen = ?, jumlah_bibit = ?, status = ?, id_tanaman = ?, id_instalasi = ?
                             WHERE id_batch = ?'
                        );
                        mysqli_stmt_bind_param($stmt_u, 'sssisiii', $tgl_semai, $tgl_tanam, $estimasi_panen, $jumlah_bibit, $status, $id_tanaman, $id_instalasi, $id_batch);
                    } else {
                        $stmt_u = mysqli_prepare(
                            $conn,
                            'UPDATE batch_tanam b
                             JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                             SET b.tgl_semai = ?, b.tgl_tanam = ?, b.estimasi_panen = ?, b.jumlah_bibit = ?, b.status = ?, b.id_tanaman = ?, b.id_instalasi = ?
                             WHERE b.id_batch = ? AND i.id_user = ?'
                        );
                        mysqli_stmt_bind_param($stmt_u, 'sssisiiii', $tgl_semai, $tgl_tanam, $estimasi_panen, $jumlah_bibit, $status, $id_tanaman, $id_instalasi, $id_batch, $id_user_login);
                    }

                    if (mysqli_stmt_execute($stmt_u)) {
                        mysqli_stmt_close($stmt_u);
                        header('Location: batch.php?pesan=berhasil_update');
                        exit;
                    }
                    $error = 'Gagal mengubah batch tanam: ' . mysqli_error($conn);
                    mysqli_stmt_close($stmt_u);
                } else {
                    $stmt_c = mysqli_prepare(
                        $conn,
                        'INSERT INTO batch_tanam (tgl_tanam, tgl_semai, estimasi_panen, jumlah_bibit, status, id_tanaman, id_instalasi)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    mysqli_stmt_bind_param($stmt_c, 'sssisii', $tgl_tanam, $tgl_semai, $estimasi_panen, $jumlah_bibit, $status, $id_tanaman, $id_instalasi);
                    if (mysqli_stmt_execute($stmt_c)) {
                        mysqli_stmt_close($stmt_c);
                        header('Location: batch.php?pesan=berhasil_tambah');
                        exit;
                    }
                    $error = 'Gagal menambah batch tanam: ' . mysqli_error($conn);
                    mysqli_stmt_close($stmt_c);
                }
            }
        }
    } elseif (isset($_POST['hapus_batch'])) {
        $id_hapus = (int) ($_POST['id_batch'] ?? 0);
        if ($id_hapus < 1) {
            $error = 'Batch tidak valid.';
        } else {
            try {
                if ($is_admin) {
                    $stmt_d = mysqli_prepare($conn, 'DELETE FROM batch_tanam WHERE id_batch = ?');
                    mysqli_stmt_bind_param($stmt_d, 'i', $id_hapus);
                } else {
                    $stmt_d = mysqli_prepare(
                        $conn,
                        'DELETE b FROM batch_tanam b
                         JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                         WHERE b.id_batch = ? AND i.id_user = ?'
                    );
                    mysqli_stmt_bind_param($stmt_d, 'ii', $id_hapus, $id_user_login);
                }
                mysqli_stmt_execute($stmt_d);
                mysqli_stmt_close($stmt_d);
                header('Location: batch.php?pesan=berhasil_hapus');
                exit;
            } catch (mysqli_sql_exception $e) {
                $error = "Batch #$id_hapus tidak bisa dihapus karena sudah memiliki data monitoring nutrisi, pemakaian bahan, atau panen.";
            }
        }
    }
}

$data_edit = null;
if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    if ($id_edit > 0) {
        if ($is_admin) {
            $stmt_e = mysqli_prepare($conn, 'SELECT * FROM batch_tanam WHERE id_batch = ?');
            mysqli_stmt_bind_param($stmt_e, 'i', $id_edit);
        } else {
            $stmt_e = mysqli_prepare(
                $conn,
                'SELECT b.* FROM batch_tanam b
                 JOIN instalasi i ON i.id_instalasi = b.id_instalasi
                 WHERE b.id_batch = ? AND i.id_user = ?'
            );
            mysqli_stmt_bind_param($stmt_e, 'ii', $id_edit, $id_user_login);
        }
        mysqli_stmt_execute($stmt_e);
        $data_edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_e));
        mysqli_stmt_close($stmt_e);
    }
}

$owner_where = $is_admin ? '' : " WHERE id_user = $id_user_login";
$owner_join_where = $is_admin ? '' : " WHERE instalasi.id_user = $id_user_login";

$result_tanaman   = mysqli_query($conn, "SELECT * FROM tanaman$owner_where ORDER BY nama_tanaman ASC");
$result_instalasi = mysqli_query($conn, "SELECT * FROM instalasi$owner_where ORDER BY nama_instalasi ASC");
$result_batch     = mysqli_query(
    $conn,
    "SELECT batch_tanam.*, tanaman.nama_tanaman, instalasi.nama_instalasi,
            COALESCE(users.nama_kebun, users.nama, 'Kebun Utama') AS nama_kebun
     FROM batch_tanam
     JOIN tanaman ON batch_tanam.id_tanaman = tanaman.id_tanaman
     JOIN instalasi ON batch_tanam.id_instalasi = instalasi.id_instalasi
     LEFT JOIN users ON users.id_user = instalasi.id_user
     $owner_join_where
     ORDER BY batch_tanam.id_batch DESC"
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Tanam - HydroLog</title>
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
    <h1 data-eyebrow="Siklus Tanam &amp; Traceability">Manajemen Batch Tanam</h1>
    <p>Kelola siklus tanam, kapasitas instalasi, dan estimasi panen kebun.</p>

    <?php if ($notice): ?>
        <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <h3><?= $data_edit ? 'Edit Batch Tanam' : 'Buat Batch Tanam Baru'; ?></h3>
    <form method="POST" action="batch.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
        <?php if ($data_edit): ?>
            <input type="hidden" name="id_batch" value="<?= (int) $data_edit['id_batch']; ?>">
        <?php endif; ?>

        <label>Pilih Tanaman:</label><br>
        <select name="id_tanaman" required>
            <option value="">-- Pilih Tanaman --</option>
            <?php while ($tan = mysqli_fetch_assoc($result_tanaman)): ?>
                <option value="<?= (int) $tan['id_tanaman']; ?>" <?= ($data_edit && (int) $data_edit['id_tanaman'] === (int) $tan['id_tanaman']) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($tan['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?> (Panen: <?= (int) $tan['umur_panen_hari']; ?> hari)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Pilih Instalasi:</label><br>
        <select name="id_instalasi" required>
            <option value="">-- Pilih Instalasi --</option>
            <?php while ($ins = mysqli_fetch_assoc($result_instalasi)): ?>
                <option value="<?= (int) $ins['id_instalasi']; ?>" <?= ($data_edit && (int) $data_edit['id_instalasi'] === (int) $ins['id_instalasi']) ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($ins['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?> (Kapasitas: <?= (int) $ins['kapasitas_lubang']; ?> lubang)
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <label>Tanggal Semai:</label><br>
        <input type="date" name="tgl_semai" required value="<?= htmlspecialchars($data_edit ? (string) $data_edit['tgl_semai'] : '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>

        <label>Tanggal Pindah Tanam:</label><br>
        <input type="date" name="tgl_tanam" required value="<?= htmlspecialchars($data_edit ? (string) $data_edit['tgl_tanam'] : '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>

        <label>Jumlah Bibit (Lubang Terpakai):</label><br>
        <input type="number" name="jumlah_bibit" min="1" required value="<?= htmlspecialchars($data_edit ? (string) $data_edit['jumlah_bibit'] : '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>

        <label>Status Batch:</label><br>
        <select name="status" required>
            <?php foreach ($daftar_status as $st): ?>
                <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8'); ?>" <?= ($data_edit && $data_edit['status'] === $st) ? 'selected' : ''; ?>><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8'); ?></option>
            <?php endforeach; ?>
        </select><br><br>

        <?php if ($data_edit): ?>
            <button type="submit" name="update" value="1">Simpan Perubahan</button>
            <a href="batch.php">Batal</a>
        <?php else: ?>
            <button type="submit" name="tambah" value="1">Simpan Batch Tanam</button>
        <?php endif; ?>
    </form>

    <hr>

    <h3>Daftar Batch Tanam</h3>
    <div class="data-table-wrap">
    <table class="data-table data-table-wide data-table-batch">
        <thead>
            <tr>
                <th>ID Batch</th>
                <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                <th>Tanaman</th>
                <th>Instalasi</th>
                <th>Tgl Semai</th>
                <th>Tgl Tanam</th>
                <th>Estimasi Panen</th>
                <th>Jumlah Bibit</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = mysqli_fetch_assoc($result_batch)): ?>
            <tr>
                <td>#<?= (int) $row['id_batch']; ?></td>
                <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($row['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                <td><?= htmlspecialchars($row['nama_tanaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= htmlspecialchars($row['nama_instalasi'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= htmlspecialchars((string) $row['tgl_semai'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?= htmlspecialchars((string) $row['tgl_tanam'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td><strong><?= htmlspecialchars((string) $row['estimasi_panen'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                <td><?= (int) $row['jumlah_bibit']; ?> bibit</td>
                <td><span class="table-status <?= in_array($row['status'], ['Panen', 'Selesai'], true) ? 'is-complete' : ''; ?>"><?= htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                <td>
                    <a href="batch.php?edit=<?= (int) $row['id_batch']; ?>">Edit</a>
                    <form method="post" class="inline-action-form" onsubmit="return confirm('Yakin ingin menghapus batch ini?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="id_batch" value="<?= (int) $row['id_batch']; ?>">
                        <button type="submit" name="hapus_batch" value="1">Hapus</button>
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