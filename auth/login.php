<?php
session_start();
require '../config/koneksi.php';

$error = '';
if (isset($_POST['login'])) {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $statement = mysqli_prepare($conn, 'SELECT id_user, nama, password, role FROM users WHERE username = ? LIMIT 1');
    if (!$statement) {
        die('Gagal menyiapkan proses masuk: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }

    mysqli_stmt_bind_param($statement, 's', $username);
    if (!mysqli_stmt_execute($statement)) {
        die('Gagal memeriksa akun: ' . htmlspecialchars(mysqli_stmt_error($statement), ENT_QUOTES, 'UTF-8'));
    }
    $result = mysqli_stmt_get_result($statement);
    $user = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($statement);

    $stored_password = $user ? (string) $user['password'] : '';
    // Hanya hash bcrypt/argon yang diterima; password plain-text lama wajib di-hash ulang di database.
    $password_valid = $user && password_verify($password, $stored_password);

    if ($password_valid && in_array($user['role'], ['admin', 'petani', 'pelanggan'], true)) {
        session_regenerate_id(true);
        $_SESSION['id_user'] = $user['id_user'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['role'] = $user['role'];

        $destination = $user['role'] === 'pelanggan' ? '../pages/pelanggan.php' : '../pages/dashboard.php';
        header('Location: ' . $destination);
        exit;
    }

    $error = 'Username atau kata sandi salah.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - HydroLog</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body class="login-page">
    <section class="login-story">
        <a class="brand login-brand" href="../index.php" aria-label="Beranda HydroLog">
            <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg></span>
            <span class="brand-name">Hydro<span>Log</span><small style="color: rgb(255 255 255 / 72%);">MANAJEMEN &amp; TRACEABILITY</small></span>
        </a>
        <div class="story-content">
            <div class="story-copy">
                <h1>Tumbuh Terukur<br>Sampai ke Tanganmu.</h1>
                <p>PPantau nutrisi, kelola hasil panen, dan pesan langsung dengan jejak batch yang jelas di HydroLog.</p>
            </div>
            <div class="login-features">
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M19.5 4.5c-7 .2-11.8 3.8-11.8 9 0 2.5 1.7 4.3 4.1 4.3 5.1 0 7.5-6.2 7.7-13.3Z"></path><path d="m5 20 9.2-9.2"></path></svg>
                    </span>
                    <span><strong>Batch Tanam</strong><small>Kelola siklus tanam</small></span>
                </article>
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.5S5.5 11 5.5 15.5a6.5 6.5 0 0 0 13 0C18.5 11 12 3.5 12 3.5Z"></path></svg>
                    </span>
                    <span><strong>Monitoring Nutrisi</strong><small>Catat pH dan PPM</small></span>
                </article>
                <article class="login-feature">
                    <span class="login-feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><rect x="3.5" y="5.5" width="17" height="15" rx="2.5"></rect><path d="M3.5 10h17M8 3.5v4M16 3.5v4M8 14.5h3M8 17.5h6"></path></svg>
                    </span>
                    <span><strong>Jadwal Panen</strong><small>Pantau target panen</small></span>
                </article>
            </div>
        </div>
    </section>

    <main class="login-area">
        <div class="login-side">
            <section class="login-card">
                <img class="login-mascot" src="../assets/images/hydrolog-mascot.png" alt="" aria-hidden="true">
                <h2>Masuk ke HydroLog</h2>
                <p class="login-description">Gunakan akun Anda untuk membuka dashboard.</p>
                <?php if ($error): ?>
                    <p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>
                <form method="POST" action="">
                    <label for="username">Nama Pengguna</label>
                    <span class="login-input-wrap">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="3.5"></circle><path d="M5 20v-1.5a7 7 0 0 1 14 0V20Z"></path></svg>
                        <input id="username" type="text" name="username" autocomplete="username" placeholder="Masukkan nama pengguna" required>
                    </span>
                    <label for="password">Kata Sandi</label>
                    <span class="login-input-wrap login-password-wrap" id="passwordField">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5" y="10" width="14" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg>
                        <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
                        <button class="login-password-toggle" id="passwordToggle" type="button" aria-label="Tampilkan kata sandi" aria-pressed="false">
                            <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2.5 12S6 5.8 12 5.8 21.5 12 21.5 12 18 18.2 12 18.2 2.5 12 2.5 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 3 18 18"></path><path d="M10.7 6.1A9.6 9.6 0 0 1 12 6c6 0 9.5 6 9.5 6a16.8 16.8 0 0 1-3.2 3.7M6.3 8A16.5 16.5 0 0 0 2.5 12S6 18.2 12 18.2c1.4 0 2.7-.3 3.8-.8"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>
                        </button>
                    </span>
                    <button type="submit" name="login">Masuk <span aria-hidden="true">→</span></button>
                </form>
            </section>
            <p class="login-signup">Belum punya akun? <a href="register.php">Buat Akun Baru</a></p>
        </div>
    </main>

    <script>
        const passwordInput = document.getElementById('password');
        const passwordField = document.getElementById('passwordField');
        const passwordToggle = document.getElementById('passwordToggle');

        if (passwordInput && passwordField && passwordToggle) {
            passwordToggle.addEventListener('click', function () {
                const showPassword = passwordInput.type === 'password';
                passwordInput.type = showPassword ? 'text' : 'password';
                passwordField.classList.toggle('is-visible', showPassword);
                passwordToggle.setAttribute('aria-pressed', String(showPassword));
                passwordToggle.setAttribute('aria-label', showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            });
        }
    </script>
</body>
</html>