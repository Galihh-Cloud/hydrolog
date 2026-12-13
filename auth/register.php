<?php
session_start();
require '../config/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$name = '';
$username = '';
$tipe_akun = 'pelanggan';
$nama_kebun = '';
$kontak = '';
$alamat_kebun = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $tipe_akun = (string) ($_POST['tipe_akun'] ?? 'pelanggan');
    $name = trim((string) ($_POST['nama'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password_confirmation = (string) ($_POST['password_confirmation'] ?? '');
    $nama_kebun = trim((string) ($_POST['nama_kebun'] ?? ''));
    $kontak = trim((string) ($_POST['kontak'] ?? ''));
    $alamat_kebun = trim((string) ($_POST['alamat_kebun'] ?? ''));

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif (!in_array($tipe_akun, ['pelanggan', 'petani_mitra'], true)) {
        $error = 'Jenis akun yang dipilih tidak valid.';
    } elseif (preg_match('/^.{1,100}$/u', $name) !== 1) {
        $error = 'Nama wajib diisi dan maksimal 100 karakter.';
    } elseif (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) !== 1) {
        $error = 'Nama pengguna harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Kata sandi harus terdiri dari 8–72 karakter.';
    } elseif ($password !== $password_confirmation) {
        $error = 'Konfirmasi kata sandi tidak cocok.';
    } elseif ($tipe_akun === 'petani_mitra' && ($nama_kebun === '' || $kontak === '' || $alamat_kebun === '')) {
        $error = 'Nama Kebun, Kontak, dan Alamat Kebun wajib diisi lengkap untuk mendaftar sebagai Mitra Petani.';
    } else {
        try {
            mysqli_begin_transaction($conn);
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            if ($tipe_akun === 'pelanggan') {
                $user_statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, username, password, role, status_akun) VALUES (?, ?, ?, 'pelanggan', 'mitra_aktif')"
                );
                if (!$user_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($user_statement, 'sss', $name, $username, $password_hash);
                if (!mysqli_stmt_execute($user_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($user_statement));
                }
                $id_user = mysqli_insert_id($conn);
                mysqli_stmt_close($user_statement);

                $profile_statement = mysqli_prepare(
                    $conn,
                    'INSERT INTO pelanggan (id_user, nama_pelanggan) VALUES (?, ?)'
                );
                if (!$profile_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($profile_statement, 'is', $id_user, $name);
                if (!mysqli_stmt_execute($profile_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($profile_statement));
                }
                mysqli_stmt_close($profile_statement);

                mysqli_commit($conn);
                session_regenerate_id(true);
                $_SESSION['id_user'] = $id_user;
                $_SESSION['nama'] = $name;
                $_SESSION['role'] = 'pelanggan';

                header('Location: ../pages/pelanggan.php');
                exit;
            } else {
                $user_statement = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (nama, username, password, role, nama_kebun, kontak, alamat_kebun, status_akun) VALUES (?, ?, ?, 'petani', ?, ?, ?, 'pending_mitra')"
                );
                if (!$user_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($user_statement, 'ssssss', $name, $username, $password_hash, $nama_kebun, $kontak, $alamat_kebun);
                if (!mysqli_stmt_execute($user_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($user_statement));
                }
                $id_user = mysqli_insert_id($conn);
                mysqli_stmt_close($user_statement);

                $petani_statement = mysqli_prepare($conn, 'INSERT INTO petani (id_user) VALUES (?)');
                if (!$petani_statement) {
                    throw new RuntimeException(mysqli_error($conn));
                }
                mysqli_stmt_bind_param($petani_statement, 'i', $id_user);
                if (!mysqli_stmt_execute($petani_statement)) {
                    throw new RuntimeException(mysqli_stmt_error($petani_statement));
                }
                mysqli_stmt_close($petani_statement);

                mysqli_commit($conn);
                session_regenerate_id(true);
                $_SESSION['id_user'] = $id_user;
                $_SESSION['nama'] = $name;
                $_SESSION['role'] = 'petani';

                header('Location: ../pages/dashboard.php');
                exit;
            }
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat akun: ' . $exception->getMessage());
            $error = (int) $exception->getCode() === 1062
                ? 'Nama pengguna sudah dipakai. Silakan pilih nama pengguna lain.'
                : 'Akun belum berhasil dibuat. Silakan coba kembali.';
        } catch (RuntimeException $exception) {
            mysqli_rollback($conn);
            error_log('Gagal membuat akun: ' . $exception->getMessage());
            $error = 'Akun belum berhasil dibuat. Silakan coba kembali.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body class="login-page register-page">
    <section class="login-story">
        <a class="brand login-brand" href="../index.php" aria-label="Beranda HydroLog">
            <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
            <span class="brand-name">Hydro<span>Log</span><small style="color: rgb(255 255 255 / 72%);">MANAJEMEN &amp; TRACEABILITY</small></span>
        </a>
        <div class="story-content">
            <div class="story-copy">
                <h1>Ekosistem Hidroponik dari Kebun ke Meja Anda.</h1>
                <p>Daftar sebagai pelanggan untuk memesan sayur segar, atau bergabung sebagai mitra petani untuk mencatat budidaya dan menjual hasil panen.</p>
            </div>
        </div>
    </section>

    <main class="login-area">
        <section class="login-card register-card">
            <img class="login-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
            <p class="login-eyebrow">PENDAFTARAN AKUN</p>
            <h2>Buat Akun Baru</h2>
            <p class="login-description">Pilih peran Anda di HydroLog</p>
            <?php if ($error): ?>
                <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="register-form-grid">
                    <div class="register-field register-field-full">
                        <label for="tipe_akun">Daftar Sebagai</label>
                        <select id="tipe_akun" name="tipe_akun">
                            <option value="pelanggan" <?= $tipe_akun === 'pelanggan' ? 'selected' : ''; ?>>Pelanggan (Pembeli Hasil Panen)</option>
                            <option value="petani_mitra" <?= $tipe_akun === 'petani_mitra' ? 'selected' : ''; ?>>Mitra Petani (Budidaya &amp; Penjual)</option>
                        </select>
                    </div>

                    <div class="register-field">
                        <label for="nama">Nama Lengkap</label>
                        <input id="nama" type="text" name="nama" autocomplete="name" maxlength="100" placeholder="Masukkan nama lengkap" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="register-field">
                        <label for="username">Nama Pengguna</label>
                        <input id="username" type="text" name="username" autocomplete="username" minlength="3" maxlength="50" placeholder="Buat nama pengguna" value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div id="kebunFields" class="register-kebun-fields"<?= $tipe_akun === 'petani_mitra' ? '' : ' hidden'; ?>>
                        <div class="register-field">
                            <label for="nama_kebun">Nama Kebun</label>
                            <input id="nama_kebun" type="text" name="nama_kebun" maxlength="150" placeholder="Contoh: Kebun Segar" value="<?= htmlspecialchars($nama_kebun, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>

                        <div class="register-field">
                            <label for="kontak">Kontak / WhatsApp</label>
                            <input id="kontak" type="text" name="kontak" maxlength="50" placeholder="Contoh: 081234567890" value="<?= htmlspecialchars($kontak, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>

                        <div class="register-field register-field-full">
                            <label for="alamat_kebun">Alamat Kebun</label>
                            <input id="alamat_kebun" type="text" name="alamat_kebun" placeholder="Alamat lokasi kebun produksi" value="<?= htmlspecialchars($alamat_kebun, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>

                    <div class="register-field">
                        <label for="password">Kata Sandi</label>
                        <input id="password" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" placeholder="Minimal 8 karakter" required>
                    </div>

                    <div class="register-field">
                        <label for="password_confirmation">Ulangi Kata Sandi</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" placeholder="Ulangi kata sandi" required>
                    </div>
                </div>

                <button type="submit" name="register">Buat Akun <span aria-hidden="true">→</span></button>
            </form>
            <p class="login-signup">Sudah punya akun? <a href="login.php">Masuk</a></p>
        </section>
    </main>

    <script>
        const tipeSelect = document.getElementById('tipe_akun');
        const kebunFields = document.getElementById('kebunFields');
        tipeSelect.addEventListener('change', function () {
            kebunFields.hidden = this.value !== 'petani_mitra';
        });
    </script>
</body>
</html>