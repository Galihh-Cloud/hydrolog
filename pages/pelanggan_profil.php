<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'katalog.php');
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id_user = (int) $_SESSION['id_user'];
$error = '';
$notice = '';

$stmt_user = mysqli_prepare($conn, 'SELECT nama, username, kontak, alamat_kebun AS alamat_pelanggan, foto_profil FROM users WHERE id_user = ?');
mysqli_stmt_bind_param($stmt_user, 'i', $id_user);
mysqli_stmt_execute($stmt_user);
$profil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_user)) ?: [];
mysqli_stmt_close($stmt_user);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $nama = trim((string) ($_POST['nama'] ?? ''));
    $kontak = trim((string) ($_POST['kontak'] ?? ''));
    $alamat = trim((string) ($_POST['alamat'] ?? ''));
    $foto_baru = $profil['foto_profil'] ?? null;

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($nama === '' || $kontak === '' || $alamat === '') {
        $error = 'Nama penerima, nomor kontak aktif, dan alamat tujuan pengiriman wajib diisi lengkap.';
    } else {
        if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['foto_profil']['error'] !== UPLOAD_ERR_OK) {
                $error = 'Gagal mengunggah foto profil.';
            } elseif ($_FILES['foto_profil']['size'] > 2 * 1024 * 1024) {
                $error = 'Ukuran foto profil maksimal 2 MB.';
            } else {
                $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $error = 'Format foto harus JPG, PNG, atau WEBP.';
                } else {
                    $dir_upload = __DIR__ . '/../assets/images/profil/';
                    if (!is_dir($dir_upload)) {
                        mkdir($dir_upload, 0777, true);
                    }
                    $nama_file = 'pelanggan_' . $id_user . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $dir_upload . $nama_file)) {
                        $foto_baru = $nama_file;
                    } else {
                        $error = 'Gagal menyimpan file foto ke server.';
                    }
                }
            }
        }

        if ($error === '') {
            $stmt = mysqli_prepare($conn, 'UPDATE users SET nama = ?, kontak = ?, alamat_kebun = ?, foto_profil = ? WHERE id_user = ?');
            mysqli_stmt_bind_param($stmt, 'ssssi', $nama, $kontak, $alamat, $foto_baru, $id_user);

            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['nama'] = $nama;
                $profil['nama'] = $nama;
                $profil['kontak'] = $kontak;
                $profil['alamat_pelanggan'] = $alamat;
                $profil['foto_profil'] = $foto_baru;
                $notice = 'Profil pelanggan dan informasi pengiriman berhasil diperbarui.';
            } else {
                $error = 'Gagal menyimpan perubahan profil.';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

$nama_pelanggan = $profil['nama'] ?? ($_SESSION['nama'] ?? 'Pelanggan');
$kontak_pelanggan = $profil['kontak'] ?? '';
$alamat_pelanggan = $profil['alamat_pelanggan'] ?? '';
$inisial = strtoupper(substr($nama_pelanggan, 0, 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Pelanggan - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <header class="app-header customer-header" data-role="<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="header-inner">
            <a class="brand" href="katalog.php">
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

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Akun &amp; Pengiriman</span>
                <h1>Profil Pelanggan</h1>
                <p>Lengkapi data penerima, nomor kontak aktif, dan alamat tujuan agar pengantaran hasil panen berjalan lancar.</p>
            </div>
        </section>

        <?php if ($error): ?>
            <p class="form-message is-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php elseif ($notice): ?>
            <p class="form-message is-success" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>

        <div class="customer-profile-layout">
            <form method="post" enctype="multipart/form-data" class="dashboard-panel customer-profile-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="farmer-profile-head">
                    <?php if (!empty($profil['foto_profil'])): ?>
                        <img class="farmer-avatar" src="../assets/images/profil/<?= htmlspecialchars($profil['foto_profil'], ENT_QUOTES, 'UTF-8'); ?>" alt="Foto Pelanggan">
                    <?php else: ?>
                        <div class="farmer-avatar farmer-avatar-initial"><?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="farmer-profile-identity">
                        <h2 class="farmer-profile-name"><?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p class="farmer-profile-username">@<?= htmlspecialchars($profil['username'] ?? 'pelanggan', ENT_QUOTES, 'UTF-8'); ?> · Akun Pelanggan</p>
                        <span class="table-status is-complete">✓ Pelanggan Terdaftar</span>
                    </div>
                </div>

                <label class="customer-profile-full">
                    Foto Profil (Opsional, maks 2MB)
                    <input type="file" name="foto_profil" accept="image/png,image/jpeg,image/webp">
                </label>

                <label>
                    Nama Penerima
                    <input type="text" name="nama" maxlength="100" required value="<?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Nama lengkap penerima pesanan">
                </label>

                <label>
                    Nomor Kontak / WhatsApp Aktif
                    <input type="text" name="kontak" maxlength="50" required value="<?= htmlspecialchars($kontak_pelanggan, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: 081234567890">
                </label>

                <label class="customer-profile-address">
                    Alamat Tujuan Pengiriman
                    <textarea name="alamat" rows="3" required placeholder="Alamat lengkap pengiriman hasil panen"><?= htmlspecialchars($alamat_pelanggan, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </label>

                <button type="submit" name="simpan_profil" value="1" class="form-submit">Simpan Profil</button>
            </form>

            <aside class="customer-profile-aside">
                <article class="dashboard-panel customer-profile-card">
                    <h3>Informasi Pengiriman</h3>
                    <p>Pastikan nomor kontak aktif dan alamat lengkap agar kurir kebun dapat mengantar hasil panen tanpa kendala.</p>
                    <dl class="customer-profile-meta">
                        <div>
                            <dt>Nama Penerima</dt>
                            <dd><?= htmlspecialchars($nama_pelanggan ?: 'Pelanggan', ENT_QUOTES, 'UTF-8'); ?></dd>
                        </div>
                        <div>
                            <dt>Kontak Aktif</dt>
                            <dd><?= htmlspecialchars($kontak_pelanggan ?: 'Belum diisi', ENT_QUOTES, 'UTF-8'); ?></dd>
                        </div>
                        <div>
                            <dt>Alamat Tujuan</dt>
                            <dd><?= htmlspecialchars($alamat_pelanggan ?: 'Belum diisi', ENT_QUOTES, 'UTF-8'); ?></dd>
                        </div>
                    </dl>
                </article>
            </aside>
        </div>
    </main>
</body>
</html>