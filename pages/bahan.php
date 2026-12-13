<?php
require_once '../auth/role_guard.php';
require_roles(['admin', 'petani'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = $_SESSION['role'] === 'admin';
$id_user_login = (int) $_SESSION['id_user'];

$categories = ['Benih', 'Nutrisi', 'Media Tanam', 'Lainnya'];
$error = '';
$notice = isset($_GET['pesan']) && $_GET['pesan'] === 'berhasil_simpan'
    ? 'Data bahan berhasil disimpan.'
    : '';

if (!$is_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (isset($_POST['hapus_bahan'])) {
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        try {
            $delete = mysqli_prepare($conn, 'DELETE FROM bahan WHERE id_bahan = ? AND id_user = ?');
            mysqli_stmt_bind_param($delete, 'ii', $id_bahan, $id_user_login);
            if (!mysqli_stmt_execute($delete)) {
                throw new RuntimeException(mysqli_stmt_error($delete));
            } elseif (mysqli_stmt_affected_rows($delete) === 0) {
                throw new DomainException('Data bahan tidak ditemukan.');
            }
            mysqli_stmt_close($delete);
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Gagal menghapus bahan: ' . $exception->getMessage());
            $error = 'Bahan tidak dapat dihapus karena mungkin sudah dipakai pada batch.';
        }
    } elseif (isset($_POST['simpan_bahan'])) {
        $id_bahan = isset($_POST['id_bahan']) ? (int) $_POST['id_bahan'] : 0;
        $nama = isset($_POST['nama_bahan']) ? trim((string) $_POST['nama_bahan']) : '';
        $kategori = isset($_POST['kategori']) ? trim((string) $_POST['kategori']) : '';
        $satuan = isset($_POST['satuan']) ? trim((string) $_POST['satuan']) : '';
        $stok = isset($_POST['stok']) ? (float) $_POST['stok'] : -1;
        $harga = isset($_POST['harga_satuan']) ? (float) $_POST['harga_satuan'] : -1;
        $varietas = isset($_POST['varietas']) ? trim((string) $_POST['varietas']) : '';
        $daya_kecambah = isset($_POST['daya_kecambah']) ? (float) $_POST['daya_kecambah'] : -1;
        $jenis_larutan = isset($_POST['jenis_larutan']) ? trim((string) $_POST['jenis_larutan']) : '';
        $konsentrasi = isset($_POST['konsentrasi_ppm']) ? (int) $_POST['konsentrasi_ppm'] : -1;
        $jenis_media = isset($_POST['jenis_media']) ? trim((string) $_POST['jenis_media']) : '';
        $ukuran = isset($_POST['ukuran']) ? trim((string) $_POST['ukuran']) : '';

        $invalid = $nama === '' || strlen($nama) > 100 || !in_array($kategori, $categories, true)
            || $satuan === '' || strlen($satuan) > 20 || $stok < 0 || $harga < 0;
        if ($kategori === 'Benih') {
            $invalid = $invalid || $varietas === '' || strlen($varietas) > 100 || $daya_kecambah < 0 || $daya_kecambah > 100;
        } elseif ($kategori === 'Nutrisi') {
            $invalid = $invalid || $jenis_larutan === '' || strlen($jenis_larutan) > 100 || $konsentrasi < 0;
        } elseif ($kategori === 'Media Tanam') {
            $invalid = $invalid || $jenis_media === '' || strlen($jenis_media) > 100 || $ukuran === '' || strlen($ukuran) > 50;
        }

        if ($invalid) {
            $error = 'Periksa kembali nama, kategori, satuan, stok, harga, dan detail jenis bahan.';
        } else {
            try {
                mysqli_begin_transaction($conn);
                if ($id_bahan > 0) {
                    $save = mysqli_prepare($conn, 'UPDATE bahan SET nama_bahan = ?, kategori = ?, satuan = ?, stok = ?, harga_satuan = ? WHERE id_bahan = ? AND id_user = ?');
                    mysqli_stmt_bind_param($save, 'sssddii', $nama, $kategori, $satuan, $stok, $harga, $id_bahan, $id_user_login);
                } else {
                    $save = mysqli_prepare($conn, 'INSERT INTO bahan (id_user, nama_bahan, kategori, satuan, stok, harga_satuan) VALUES (?, ?, ?, ?, ?, ?)');
                    mysqli_stmt_bind_param($save, 'isssdd', $id_user_login, $nama, $kategori, $satuan, $stok, $harga);
                }
                if (!mysqli_stmt_execute($save)) {
                    throw new RuntimeException(mysqli_stmt_error($save));
                }
                if ($id_bahan === 0) {
                    $id_bahan = (int) mysqli_insert_id($conn);
                }
                mysqli_stmt_close($save);

                foreach (['benih', 'nutrisi', 'media_tanam'] as $subtype_table) {
                    $remove_subtype = mysqli_prepare($conn, "DELETE FROM `$subtype_table` WHERE id_bahan = ?");
                    mysqli_stmt_bind_param($remove_subtype, 'i', $id_bahan);
                    mysqli_stmt_execute($remove_subtype);
                    mysqli_stmt_close($remove_subtype);
                }

                if ($kategori === 'Benih') {
                    $detail = mysqli_prepare($conn, 'INSERT INTO benih (id_bahan, varietas, daya_kecambah) VALUES (?, ?, ?)');
                    mysqli_stmt_bind_param($detail, 'isd', $id_bahan, $varietas, $daya_kecambah);
                } elseif ($kategori === 'Nutrisi') {
                    $detail = mysqli_prepare($conn, 'INSERT INTO nutrisi (id_bahan, jenis_larutan, konsentrasi_ppm) VALUES (?, ?, ?)');
                    mysqli_stmt_bind_param($detail, 'isi', $id_bahan, $jenis_larutan, $konsentrasi);
                } elseif ($kategori === 'Media Tanam') {
                    $detail = mysqli_prepare($conn, 'INSERT INTO media_tanam (id_bahan, jenis_media, ukuran) VALUES (?, ?, ?)');
                    mysqli_stmt_bind_param($detail, 'iss', $id_bahan, $jenis_media, $ukuran);
                }
                if (isset($detail)) {
                    mysqli_stmt_execute($detail);
                    mysqli_stmt_close($detail);
                }
                mysqli_commit($conn);
                header('Location: bahan.php?pesan=berhasil_simpan');
                exit;
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                error_log('Gagal menyimpan bahan: ' . $exception->getMessage());
                $error = 'Data bahan belum berhasil disimpan. Coba kembali.';
            }
        }
    }
}

$edit = null;
if (!$is_admin && isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $edit_statement = mysqli_prepare(
        $conn,
        'SELECT b.*, be.varietas, be.daya_kecambah, n.jenis_larutan, n.konsentrasi_ppm,
                m.jenis_media, m.ukuran
         FROM bahan b
         LEFT JOIN benih be ON be.id_bahan = b.id_bahan
         LEFT JOIN nutrisi n ON n.id_bahan = b.id_bahan
         LEFT JOIN media_tanam m ON m.id_bahan = b.id_bahan
         WHERE b.id_bahan = ? AND b.id_user = ?'
    );
    if ($edit_statement) {
        mysqli_stmt_bind_param($edit_statement, 'ii', $edit_id, $id_user_login);
        mysqli_stmt_execute($edit_statement);
        $edit_result = mysqli_stmt_get_result($edit_statement);
        $edit = $edit_result ? mysqli_fetch_assoc($edit_result) : null;
        mysqli_stmt_close($edit_statement);
    }
}

if ($is_admin) {
    $items = mysqli_query(
        $conn,
        "SELECT b.*, be.varietas, be.daya_kecambah, n.jenis_larutan, n.konsentrasi_ppm, m.jenis_media, m.ukuran,
                COALESCE(u.nama_kebun, u.nama, 'Tidak diketahui') AS nama_kebun
         FROM bahan b
         LEFT JOIN users u ON u.id_user = b.id_user
         LEFT JOIN benih be ON be.id_bahan = b.id_bahan
         LEFT JOIN nutrisi n ON n.id_bahan = b.id_bahan
         LEFT JOIN media_tanam m ON m.id_bahan = b.id_bahan
         ORDER BY nama_kebun ASC, b.nama_bahan ASC"
    );
} else {
    $items = mysqli_query(
        $conn,
        "SELECT b.*, be.varietas, be.daya_kecambah, n.jenis_larutan, n.konsentrasi_ppm, m.jenis_media, m.ukuran
         FROM bahan b
         LEFT JOIN benih be ON be.id_bahan = b.id_bahan
         LEFT JOIN nutrisi n ON n.id_bahan = b.id_bahan
         LEFT JOIN media_tanam m ON m.id_bahan = b.id_bahan
         WHERE b.id_user = $id_user_login
         ORDER BY b.nama_bahan"
    );
}
if (!$items) {
    die('Gagal memuat inventaris bahan: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventaris Bahan - HydroLog</title>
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
        <h1 data-eyebrow="<?= $is_admin ? 'Pemantauan Inventaris Mitra' : 'Inventaris Kebun'; ?>"><?= $is_admin ? 'Pemantauan Inventaris Bahan Mitra' : 'Inventaris Bahan Kebun'; ?></h1>
        <p><?= $is_admin
            ? 'Pantau ketersediaan benih, nutrisi, dan media tanam yang digunakan oleh masing-masing kebun mitra.'
            : 'Kelola stok benih, nutrisi, media tanam, dan bahan operasional kebun Anda.'; ?></p>
        <?php if ($error): ?><p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <?php if ($notice): ?><p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <?php if (!$is_admin): ?>
        <h3><?= $edit ? 'Ubah Data Bahan' : 'Tambah Bahan'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($edit): ?><input type="hidden" name="id_bahan" value="<?= (int) $edit['id_bahan']; ?>"><?php endif; ?>
            <label>Nama Bahan:</label><br><input type="text" name="nama_bahan" maxlength="100" required value="<?= htmlspecialchars($edit['nama_bahan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Kategori:</label><br>
            <select name="kategori" id="kategoriSelect" required>
                <option value="">-- Pilih Kategori --</option>
                <?php foreach ($categories as $category): ?><option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>" <?= ($edit['kategori'] ?? '') === $category ? 'selected' : ''; ?>><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?>
            </select><br><br>
            <label>Satuan:</label><br><input type="text" name="satuan" maxlength="20" required placeholder="Contoh: liter, bungkus, slab" value="<?= htmlspecialchars($edit['satuan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Stok Saat Ini:</label><br><input type="number" name="stok" min="0" step="0.01" required value="<?= htmlspecialchars((string) ($edit['stok'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <label>Harga per Satuan:</label><br><input type="number" name="harga_satuan" min="0" step="0.01" required value="<?= htmlspecialchars((string) ($edit['harga_satuan'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?>"><br><br>
            <fieldset class="subtype-fields">
                <legend>Detail Kategori</legend>
                <p class="subtype-description" id="subtype-description" aria-live="polite">Pilih kategori bahan untuk menampilkan detail yang sesuai.</p>
                <div class="subtype-group" data-category="Benih" hidden>
                    <div class="subtype-field">
                        <label for="varietas">Varietas Benih</label>
                        <input id="varietas" type="text" name="varietas" maxlength="100" placeholder="Contoh: Selada Grand Rapids" value="<?= htmlspecialchars($edit['varietas'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="subtype-field">
                        <label for="daya_kecambah">Daya Kecambah</label>
                        <div class="subtype-input-unit">
                            <input id="daya_kecambah" type="number" name="daya_kecambah" min="0" max="100" step="0.01" placeholder="Contoh: 92" value="<?= htmlspecialchars((string) ($edit['daya_kecambah'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <span>%</span>
                        </div>
                    </div>
                </div>
                <div class="subtype-group" data-category="Nutrisi" hidden>
                    <div class="subtype-field">
                        <label for="jenis_larutan">Jenis Larutan</label>
                        <input id="jenis_larutan" type="text" name="jenis_larutan" maxlength="100" placeholder="Contoh: AB Mix Sayur Daun" value="<?= htmlspecialchars($edit['jenis_larutan'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="subtype-field">
                        <label for="konsentrasi_ppm">Konsentrasi</label>
                        <div class="subtype-input-unit">
                            <input id="konsentrasi_ppm" type="number" name="konsentrasi_ppm" min="0" step="1" placeholder="Contoh: 1200" value="<?= htmlspecialchars((string) ($edit['konsentrasi_ppm'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                            <span>ppm</span>
                        </div>
                    </div>
                </div>
                <div class="subtype-group" data-category="Media Tanam" hidden>
                    <div class="subtype-field">
                        <label for="jenis_media">Jenis Media</label>
                        <input id="jenis_media" type="text" name="jenis_media" maxlength="100" placeholder="Contoh: Rockwool" value="<?= htmlspecialchars($edit['jenis_media'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="subtype-field">
                        <label for="ukuran">Ukuran Media</label>
                        <input id="ukuran" type="text" name="ukuran" maxlength="50" placeholder="Contoh: 100x15x7.5 cm" value="<?= htmlspecialchars($edit['ukuran'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
            </fieldset>
            <button type="submit" name="simpan_bahan" value="1">Simpan Bahan</button>
            <?php if ($edit): ?><a href="bahan.php">Batal</a><?php endif; ?>
        </form>
        <?php endif; ?>

        <h3>Daftar Bahan</h3>
        <div class="data-table-wrap">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <?php if ($is_admin): ?><th>Kebun Mitra</th><?php endif; ?>
                        <th>Nama Bahan</th>
                        <th>Kategori</th>
                        <th>Detail</th>
                        <th>Stok</th>
                        <th>Harga/Satuan</th>
                        <?php if (!$is_admin): ?><th>Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($items) === 0): ?><tr><td colspan="6">Belum ada data bahan.</td></tr><?php endif; ?>
                    <?php while ($item = mysqli_fetch_assoc($items)): ?>
                        <?php
                        $detail_text = $item['varietas'] ?: ($item['jenis_larutan'] ?: ($item['jenis_media'] ?: '—'));
                        if ($item['daya_kecambah'] !== null) {
                            $detail_text .= ' · Daya kecambah ' . number_format((float) $item['daya_kecambah'], 2, ',', '.') . '%';
                        } elseif ($item['konsentrasi_ppm'] !== null) {
                            $detail_text .= ' · ' . (int) $item['konsentrasi_ppm'] . ' ppm';
                        } elseif ($item['ukuran'] !== null) {
                            $detail_text .= ' · ' . $item['ukuran'];
                        }
                        ?>
                        <tr>
                            <?php if ($is_admin): ?><td><strong><?= htmlspecialchars($item['nama_kebun'], ENT_QUOTES, 'UTF-8'); ?></strong></td><?php endif; ?>
                            <td><?= htmlspecialchars($item['nama_bahan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($item['kategori'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($detail_text, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= number_format((float) $item['stok'], 2, ',', '.'); ?> <?= htmlspecialchars($item['satuan'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>Rp <?= number_format((float) $item['harga_satuan'], 0, ',', '.'); ?></td>
                            <?php if (!$is_admin): ?>
                            <td>
                                <a href="bahan.php?edit=<?= (int) $item['id_bahan']; ?>">Edit</a>
                                <form method="post" class="inline-action-form" onsubmit="return confirm('Hapus bahan ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id_bahan" value="<?= (int) $item['id_bahan']; ?>">
                                    <button type="submit" name="hapus_bahan" value="1">Hapus</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
    <?php if (!$is_admin): ?>
    <script>
        const categorySelect = document.getElementById('kategoriSelect');
        const subtypeGroups = document.querySelectorAll('.subtype-group');
        const subtypeDescription = document.getElementById('subtype-description');

        function updateSubtypeFields() {
            const category = categorySelect.value;
            let hasDetails = false;

            subtypeGroups.forEach((group) => {
                const isSelected = group.dataset.category === category;
                group.hidden = !isSelected;
                group.querySelectorAll('input').forEach((input) => {
                    input.required = isSelected;
                });
                hasDetails = hasDetails || isSelected;
            });

            subtypeDescription.classList.toggle('is-empty', Boolean(category) && !hasDetails);
            if (!category) {
                subtypeDescription.textContent = 'Pilih kategori bahan untuk menampilkan detail yang sesuai.';
            } else if (hasDetails) {
                subtypeDescription.textContent = `Lengkapi detail untuk kategori ${category}.`;
            } else {
                subtypeDescription.textContent = 'Kategori Lainnya tidak memerlukan detail tambahan.';
            }
        }

        if (categorySelect) {
            categorySelect.addEventListener('change', updateSubtypeFields);
            updateSubtypeFields();
        }
    </script>
    <?php endif; ?>
</body>
</html>