# HydroLog

> **Tumbuh Terukur Sampai ke Tanganmu.**
> Pantau nutrisi, kelola hasil panen, dan pesan langsung dengan jejak batch yang jelas di HydroLog.

HydroLog adalah aplikasi web **manajemen kebun hidroponik dan marketplace hasil panen** berbasis PHP dan MySQL. Petani mitra mengelola tanaman, instalasi, batch tanam, monitoring nutrisi, panen, bahan, hingga pesanan pelanggan, sedangkan pelanggan dapat membeli hasil panen dan menelusuri asal-usul produknya (*traceability*) dari batch tanam sampai panen.

## Daftar Isi

- [Fitur](#fitur)
- [Role Pengguna](#role-pengguna)
- [Teknologi yang Digunakan](#teknologi-yang-digunakan)
- [Prasyarat](#prasyarat)
- [Instalasi](#instalasi)
- [Menjalankan Aplikasi](#menjalankan-aplikasi)
- [Cara Penggunaan](#cara-penggunaan)
- [Monetisasi & Paket](#monetisasi--paket)
- [Database](#database)
- [Struktur Proyek](#struktur-proyek)
- [Keamanan](#keamanan)
- [Troubleshooting](#troubleshooting)

## Fitur

### Petani (mitra kebun)

- **Dashboard ringkasan** — batch berjalan, instalasi, jenis tanaman, hasil panen, pesanan terbaru, dan status paket kebun.
- **Profil petani & kebun** — nama kebun, kontak/WhatsApp, alamat kebun, foto profil, serta pengelolaan paket Gratis/Pro.
- **Data tanaman** — varietas beserta rentang pH/PPM ideal dan umur panen.
- **Sistem & instalasi kebun** — jenis sistem hidroponik dan instalasi per kebun (paket Gratis dibatasi maksimal 5 instalasi).
- **Batch tanam** — siklus semai → tanam → estimasi panen per tanaman dan instalasi, lengkap dengan jumlah bibit dan status batch.
- **Monitoring nutrisi** — pencatatan harian pH, PPM, dan suhu air per batch, dibandingkan dengan rentang ideal tanaman.
- **Inventaris bahan & pemakaian** — stok benih, nutrisi, dan media tanam beserta catatan pemakaiannya.
- **Hama & penyakit** — data hama/penyakit dan catatan serangannya pada kebun.
- **Panen** — pencatatan hasil panen per batch (berat, grade, harga per kg) sebagai lot yang tampil di katalog pelanggan.
- **Pesanan & komplain** — daftar pesanan masuk, pembaruan status, dan tanggapan atas komplain pelanggan.
- **Laporan bulanan** — rekap budidaya dan penjualan per bulan, termasuk perhitungan komisi platform.

### Pelanggan

- **Katalog hasil panen** — lot panen dari mitra aktif dengan harga per kg dan sisa stok.
- **Pemesanan per berat (kg)** — stok otomatis mengurangi berat yang sudah terjual.
- **Status pesanan & notifikasi** — memantau perubahan status pesanan.
- **Komplain pesanan** — mengajukan komplain langsung dari halaman pesanan.
- **Traceability** — menelusuri riwayat pembelian hingga batch tanam dan panen asal produk.
- **Profil & bantuan** — mengelola profil pelanggan dan membuka halaman bantuan.

### Admin platform

- **Verifikasi mitra petani** — akun petani baru berakhir `pending_mitra` dan diaktifkan admin menjadi mitra aktif.
- **Pengelolaan data pelanggan dan petani**.
- **Pemantauan data mitra** — tanaman, sistem hidroponik, inventaris bahan, dan pemakaian bahan milik mitra.
- **Pesanan, laporan monetisasi, dan pengawasan komplain** — termasuk biaya layanan dan komisi platform.

## Role Pengguna

| Role | Akses utama | Halaman setelah login |
|---|---|---|
| `admin` | Mengelola platform, verifikasi mitra, memantau seluruh data dan transaksi | `pages/dashboard.php` |
| `petani` | Mengelola kebun sendiri: batch, nutrisi, panen, bahan, pesanan | `pages/dashboard.php` |
| `pelanggan` | Membeli hasil panen, komplain, traceability | `pages/pelanggan.php` |

Pembatasan akses ditegakkan lewat `auth/role_guard.php` (`require_roles` + navigasi per role), dan `index.php` di root mengalihkan pengguna sesuai role yang sedang login.

## Teknologi yang Digunakan

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8.1+ (native, MySQLi dengan prepared statements) |
| Database | MySQL 8 / MariaDB |
| Frontend | HTML, CSS kustom (`assets/css/style.css`), JavaScript inline |
| Server lokal | Laragon/Apache atau PHP built-in server |
| Desain UI/UX | Pen.dev (`uiux.pen`) |

Tidak ada dependensi Composer — aplikasi bisa langsung dijalankan setelah database terpasang.

## Prasyarat

- PHP 8.1 atau lebih baru dengan ekstensi **MySQLi**
- MySQL 8 atau MariaDB
- Apache/Laragon **atau** PHP built-in server

## Instalasi

### 1. Clone repository

```sh
git clone https://github.com/Galihh-Cloud/hydrolog.git
```

> Di Laragon, clone ke folder `C:\laragon\www\hydrolog` agar bisa diakses lewat virtual host bawaan.

### 2. Buat dan impor database

1. Buat database MySQL kosong bernama **`hydrolog`**.
2. Impor file **`hydrolog.sql`** di root proyek (skema 21 tabel beserta data demo awal untuk ketiga role dan contoh data kebun/transaksi).

Lewat command line:

```sh
mysql -u root -p -e "CREATE DATABASE hydrolog;"
mysql -u root -p hydrolog < hydrolog.sql
```

Di Laragon/phpMyAdmin, buat database `hydrolog` lalu impor `hydrolog.sql` lewat menu **Import**.

### 3. Atur koneksi database

Sesuaikan kredensial pada `config/koneksi.php` bila server MySQL kamu berbeda dari default Laragon:

```php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "hydrolog";
```

Di file yang sama juga terdapat konstanta monetisasi platform (lihat bagian [Monetisasi & Paket](#monetisasi--paket)).

### 4. Pastikan folder upload bisa ditulis

Foto tanaman, foto profil, dan bukti paket Pro disimpan di `assets/images/` (`tanaman/`, `profil/`, `bukti_pro/`) — pastikan PHP dapat menulis ke folder tersebut.

## Menjalankan Aplikasi

**Lewat Laragon:** nyalakan Apache + MySQL, lalu buka proyek di `http://localhost/hydrolog/` (atau virtual host-nya, mis. `http://hydrolog.test`).

**Lewat PHP built-in server** (jalankan dari folder root proyek, MySQL harus berjalan):

```sh
php -S 127.0.0.1:8000
```

Lalu buka **http://127.0.0.1:8000/** di browser. Halaman `/` akan mengalihkan pengguna sesuai role: pelanggan ke portal pelanggan, admin/petani ke dashboard, dan pengguna yang belum login ke halaman login.

## Cara Penggunaan

1. **Petani** mendaftar lewat *Register* (nama kebun, kontak/WhatsApp, alamat kebun) dan menunggu verifikasi admin, kemudian mengelola kebunnya: *Data Tanaman*, *Sistem & Instalasi Kebun*, *Batch Tanam*, *Panen*, *Bahan & Pemakaian*, *Monitoring Nutrisi*, dan *Hama & Penyakit*.
2. **Petani** mencatat hasil panen per batch — lot panen inilah yang tampil di katalog pelanggan. Pastikan `harga_per_kg` terisi (> 0); lot tanpa harga tampil sebagai "Harga Belum Ditentukan" dan tidak bisa dipesan.
3. **Pelanggan** membuka *Katalog*, memilih lot yang tersedia, mengisi jumlah berat (kg), lalu memesan. Pesanan masuk ke halaman petani/admin untuk diproses sampai selesai.
4. **Pelanggan** dapat mengajukan komplain dari halaman pesanannya dan menelusuri asal produk lewat menu *Traceability*; notifikasi perubahan status muncul di menu *Status*.
5. **Admin** memverifikasi mitra petani, mengelola data pelanggan, memantau pesanan & komplain, serta melihat pendapatan platform (biaya layanan dan komisi).

## Monetisasi & Paket

Konstanta monetisasi diatur di `config/koneksi.php`:

| Konstanta | Nilai | Keterangan |
|---|---|---|
| `BIAYA_ADMIN_PER_TRANSAKSI` | Rp2.000 | Biaya layanan platform per kg pada pemesanan pelanggan |
| `PERSEN_KOMISI_PLATFORM` | 5% | Komisi platform dari omzet petani |
| `HARGA_PAKET_PRO_BULANAN` | Rp49.000 | Harga Paket Pro petani per bulan |
| `BATAS_INSTALASI_GRATIS` | 5 | Maksimal instalasi untuk paket Gratis |

## Database

Skema database tersedia di `hydrolog.sql` — 21 tabel:

- **Pengguna:** `users`, `admin`, `petani`, `pelanggan`, `langganan_petani`
- **Kebun:** `tanaman`, `sistem_hidroponik`, `instalasi`, `batch_tanam`
- **Budidaya:** `monitoring_nutrisi`, `panen`, `hama_penyakit`, `serangan_hama`
- **Inventaris:** `bahan`, `benih`, `nutrisi`, `media_tanam`, `pemakaian_bahan`
- **Transaksi:** `penjualan`, `detail_penjualan`, `komplain_pesanan`

## Struktur Proyek

```text
hydrolog/
├── index.php                  # Redirect awal sesuai role yang login
├── auth/
│   ├── login.php              # Login semua role (tagline: "Tumbuh Terukur Sampai ke Tanganmu.")
│   ├── register.php           # Registrasi (petani mitra menunggu verifikasi admin)
│   ├── logout.php
│   └── role_guard.php         # Pembatasan akses per role + navigasi aplikasi
├── config/
│   ├── koneksi.php            # Koneksi MySQLi, konstanta monetisasi, error handler
│   └── pelanggan_helper.php   # Helper profil/CSRF portal pelanggan
├── pages/
│   ├── dashboard.php          # Dashboard admin & petani
│   ├── tanaman.php            # Data tanaman (rentang pH/PPM ideal, umur panen)
│   ├── instalasi.php          # Instalasi kebun
│   ├── sistem.php             # Sistem hidroponik
│   ├── batch.php              # Batch tanam (semai → estimasi panen)
│   ├── panen.php              # Hasil panen (lot untuk katalog)
│   ├── bahan.php              # Inventaris bahan (benih, nutrisi, media tanam)
│   ├── pemakaian.php          # Pemakaian bahan
│   ├── monitoring.php         # Monitoring nutrisi (pH/PPM/suhu, vs rentang ideal)
│   ├── hama.php               # Hama, penyakit & serangannya
│   ├── pesanan.php            # Pesanan, laporan monetisasi & komplain (petani/admin)
│   ├── laporan_bulanan.php    # Laporan budidaya & penjualan bulanan
│   ├── petani_admin.php       # Verifikasi & data mitra (admin)
│   ├── pelanggan_admin.php    # Data pelanggan (admin)
│   ├── profil_petani.php      # Profil & paket kebun petani
│   └── pelanggan*.php         # Portal pelanggan: beranda, katalog, pesanan,
│                              # traceability, notifikasi/status, profil, bantuan
├── assets/
│   ├── css/style.css          # Tema aplikasi
│   └── images/                # Foto tanaman, profil, bukti Pro, maskot, banner
├── uiux-assets/               # Aset gambar desain UI/UX
├── hydrolog.sql               # Skema database (21 tabel) + data demo awal
└── uiux.pen                   # Desain UI/UX (Pen.dev): halaman hi-fi,
                               # wireframe, design system, ER Diagram, bahan tayang
```

## Keamanan

- Kata sandi disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`; login memakai prepared statements dan regenerasi session ID.
- Query utama memakai prepared statements; output ditampilkan kembali dengan escaping (`htmlspecialchars`).
- Akses halaman dibatasi per role melalui `auth/role_guard.php`; form utama dilindungi token CSRF (`hash_equals`), termasuk helper khusus portal pelanggan.
- Error fatal tidak ditampilkan mentah ke pengguna — dicatat ke log server dan diganti halaman error yang ramah (`config/koneksi.php`).
- Untuk produksi: gunakan HTTPS, tetapkan kata sandi yang kuat untuk seluruh akun, dan simpan kredensial database di luar repository.

## Troubleshooting

- **"Koneksi database gagal"** — pastikan MySQL berjalan, database `hydrolog` sudah dibuat, `hydrolog.sql` sudah diimpor, dan kredensial di `config/koneksi.php` benar.
- **Login selalu gagal** — pastikan username dan kata sandi benar, atau buat akun baru lewat *Register*. Akun petani baru harus diverifikasi admin dulu (status awal `pending_mitra`) sebelum bisa dipakai penuh.
- **Produk tampil tapi tidak bisa dipesan** — lot panen tersebut belum memiliki harga (`harga_per_kg` = 0) sehingga tombol pesan nonaktif ("Harga Belum Ditentukan"); lengkapi harga pada pencatatan panennya.
- **Stok di katalog tidak berkurang** — stok tersedia adalah berat panen dikurangi total berat pada `detail_penjualan`; periksa apakah pesanan benar-benar tersimpan di halaman *Pesanan*.
- **Foto tidak tampil** — pastikan file fotonya ada di `assets/images/` sesuai nama pada database dan folder tersebut dapat dibaca/diakses web server.
