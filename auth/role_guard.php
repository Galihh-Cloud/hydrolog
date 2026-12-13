<?php
function require_roles(array $allowed_roles, string $login_url, string $fallback_url): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['id_user'], $_SESSION['role'], $_SESSION['nama'])) {
        header("Location: " . $login_url);
        exit;
    }

    if (!in_array($_SESSION['role'], $allowed_roles, true)) {
        header("Location: " . $fallback_url);
        exit;
    }
}

function render_app_navigation(string $current_page): void
{
    $navigation_by_role = [
        'admin' => [
            'dashboard.php' => 'Ringkasan',
            'pelanggan_admin.php' => 'Data Pelanggan',
            'petani_admin.php' => 'Data Petani',
            'pesanan.php' => 'Pesanan & Komplain',
            'tanaman.php' => 'Data Tanaman',
            'sistem.php' => 'Sistem Hidroponik',
            'bahan.php' => 'Inventaris Bahan',
            'pemakaian.php' => 'Pemakaian Bahan',
        ],
        'petani' => [
            'dashboard.php' => 'Ringkasan',
            'profil_petani.php' => 'Profil Petani',
            'batch.php' => 'Batch Tanam',
            'panen.php' => 'Panen',
            'pesanan.php' => 'Pesanan & Komplain',
            'monitoring.php' => 'Monitoring Nutrisi',
            'bahan.php' => 'Inventaris Bahan',
            'pemakaian.php' => 'Pemakaian Bahan',
            'hama.php' => 'Hama & Penyakit',
            'tanaman.php' => 'Data Tanaman',
            'sistem.php' => 'Sistem Hidroponik',
            'instalasi.php' => 'Instalasi Kebun',
        ],
        'pelanggan' => [
            'pelanggan.php' => 'Ringkasan',
            'pelanggan_katalog.php' => 'Katalog',
            'pelanggan_pesanan.php' => 'Pesanan & Komplain',
            'pelanggan_traceability.php' => 'Traceability',
            'pelanggan_notifikasi.php' => 'Notifikasi',
            'pelanggan_profil.php' => 'Profil',
            'pelanggan_bantuan.php' => 'Bantuan',
        ],
    ];
    $role = $_SESSION['role'] ?? '';
    if (!isset($navigation_by_role[$role])) {
        throw new LogicException('Role tidak memiliki menu navigasi.');
    }

    $nav_class = $role === 'pelanggan' ? 'app-nav customer-nav' : 'app-nav';
    $nav_label = $role === 'pelanggan' ? 'Navigasi pelanggan' : 'Navigasi utama';
    echo '<nav class="' . $nav_class . '" aria-label="' . $nav_label . '" data-role="'
        . htmlspecialchars($role, ENT_QUOTES, 'UTF-8')
        . '">';
    foreach ($navigation_by_role[$role] as $page => $label) {
        $current = $page === $current_page ? ' aria-current="page"' : '';
        echo '<a href="' . htmlspecialchars($page, ENT_QUOTES, 'UTF-8') . '"' . $current . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }
    echo '</nav>';
}