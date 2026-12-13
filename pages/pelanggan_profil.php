<?php
require_once '../auth/role_guard.php';
require_roles(['pelanggan'], '../auth/login.php', 'dashboard.php');
require '../config/koneksi.php';
require_once '../config/pelanggan_helper.php';

$id_user = (int) $_SESSION['id_user'];

pelanggan_ensure_csrf();
$profile = pelanggan_require_profile($conn, $id_user);

$profile_name = $profile['nama_pelanggan'];
$profile_contact = $profile['kontak'] ?? '';
$profile_address = $profile['alamat'] ?? '';
$profile_error = '';
$profile_notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $profile_name = isset($_POST['nama_pelanggan']) ? trim((string) $_POST['nama_pelanggan']) : '';
    $profile_contact = isset($_POST['kontak']) ? trim((string) $_POST['kontak']) : '';
    $profile_address = isset($_POST['alamat']) ? trim((string) $_POST['alamat']) : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $profile_error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (preg_match('/^.{1,100}$/u', $profile_name) !== 1) {
        $profile_error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif ($profile_contact !== '' && !preg_match('/^[0-9+().\-\s]{6,20}$/', $profile_contact)) {
        $profile_error = 'Nomor kontak harus berisi 6–20 karakter angka atau tanda telepon yang valid.';
    } elseif (strlen($profile_address) > 4000) {
        $profile_error = 'Alamat terlalu panjang.';
    } else {
        try {
            mysqli_begin_transaction($conn);
            $update_customer = mysqli_prepare(
                $conn,
                "UPDATE pelanggan
                 SET nama_pelanggan = ?, kontak = NULLIF(?, ''), alamat = NULLIF(?, '')
                 WHERE id_user = ?"
            );
            mysqli_stmt_bind_param($update_customer, 'sssi', $profile_name, $profile_contact, $profile_address, $id_user);
            mysqli_stmt_execute($update_customer);
            mysqli_stmt_close($update_customer);

            $update_user = mysqli_prepare($conn, 'UPDATE users SET nama = ? WHERE id_user = ?');
            mysqli_stmt_bind_param($update_user, 'si', $profile_name, $id_user);
            mysqli_stmt_execute($update_user);
            mysqli_stmt_close($update_user);

            mysqli_commit($conn);
            $_SESSION['nama'] = $profile_name;
            $profile['nama_pelanggan'] = $profile_name;
            $profile['kontak'] = $profile_contact;
            $profile['alamat'] = $profile_address;
            $profile_notice = 'Profil berhasil diperbarui.';
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            error_log('Gagal memperbarui profil pelanggan: ' . $exception->getMessage());
            $profile_error = 'Profil belum berhasil disimpan. Silakan coba kembali.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Pelanggan - Hydrolog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>
    <?php pelanggan_render_header(basename($_SERVER['PHP_SELF'])); ?>

    <main class="page-content customer-content">
        <section class="dashboard-intro customer-intro">
            <div>
                <span class="eyebrow">Akun Pelanggan</span>
                <h1>Profil Pelanggan</h1>
                <p>Perbarui nama, nomor kontak, dan alamat pengiriman agar pesanan dapat diproses dengan akurat.</p>
            </div>
            <a class="dashboard-primary-action" href="pelanggan_katalog.php">Lanjut Belanja</a>
        </section>

        <section class="customer-section" aria-labelledby="profile-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="profile-title">Informasi Pengiriman &amp; Kontak</h2>
                    <p>Data di bawah digunakan sebagai tujuan pengiriman setiap pesanan Anda.</p>
                </div>
            </div>
            <?php if ($profile_error): ?>
                <p class="form-message is-error" role="alert"><?= htmlspecialchars($profile_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php elseif ($profile_notice): ?>
                <p class="form-message is-success" role="status"><?= htmlspecialchars($profile_notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="post" class="dashboard-panel customer-profile-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <label class="customer-profile-full">Nama pelanggan
                    <input type="text" name="nama_pelanggan" maxlength="100" required value="<?= htmlspecialchars($profile_name, ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label>Username
                    <input type="text" value="<?= htmlspecialchars($profile['username'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                </label>
                <label>Nomor kontak
                    <input type="tel" name="kontak" maxlength="20" value="<?= htmlspecialchars($profile_contact, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Contoh: 081234567890">
                </label>
                <label class="customer-profile-address">Alamat
                    <textarea name="alamat" rows="3" maxlength="4000" placeholder="Alamat pengiriman"><?= htmlspecialchars($profile_address, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </label>
                <button class="form-submit" type="submit" name="update_profile" value="1">Simpan Profil</button>
            </form>
        </section>
    </main>
</body>
</html>
