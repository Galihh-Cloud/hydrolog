<?php
date_default_timezone_set('Asia/Jakarta');

$host = "localhost";
$user = "root";
$pass = "";
$db   = "hydrolog";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
mysqli_query($conn, "SET time_zone = '+07:00'");

// Konfigurasi Monetisasi & Paket Freemium HydroLog
define('BIAYA_ADMIN_PER_TRANSAKSI', 2000); // Rp 2.000 biaya layanan/admin platform
define('PERSEN_KOMISI_PLATFORM', 0.05);    // 5% komisi dari omzet petani
define('HARGA_PAKET_PRO_BULANAN', 49000);  // Rp 49.000 / bulan untuk Petani Pro
define('BATAS_INSTALASI_GRATIS', 5);       // Maksimal 5 instalasi untuk Petani Gratis
define('KOMISI_PLATFORM_PERSEN', PERSEN_KOMISI_PLATFORM); // Alias kompatibilitas laporan

// Kompatibilitas PHP < 8.0 untuk fungsi str_contains() yang dipakai di laporan.
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

// Jangan tampilkan fatal error mentah (termasuk mysqli_sql_exception) ke pengguna.
set_exception_handler(function (Throwable $exception): void {
    error_log(
        '[Hydrolog] ' . get_class($exception) . ': ' . $exception->getMessage()
        . ' di ' . $exception->getFile() . ':' . $exception->getLine()
    );

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }

    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Terjadi kesalahan - HydroLog</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;'
        . 'background:#0b2e25;color:#fff;font-family:Inter,"Segoe UI",Arial,sans-serif;text-align:center}'
        . 'div{max-width:480px}h1{margin:0 0 10px;font-size:24px}p{margin:0 0 20px;color:#b8cec4;font-size:14px}'
        . 'a{display:inline-block;padding:11px 20px;border-radius:10px;background:#f8b927;color:#10392d;'
        . 'font-weight:800;text-decoration:none}</style></head><body><div>'
        . '<h1>Terjadi kesalahan</h1>'
        . '<p>Halaman belum dapat ditampilkan. Kesalahan sudah dicatat; silakan muat ulang atau kembali ke dashboard.</p>'
        . '<a href="javascript:history.back()">Kembali</a></div></body></html>';
});
?>